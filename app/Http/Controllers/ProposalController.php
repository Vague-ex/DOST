<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Paper;
use App\Models\Proposal;
use App\Models\ProposalMatch;
use App\Services\SimilarityService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Database\Seeders\ChmsuSeeder as Ref;

/**
 * Proposal screening — the check that happens BEFORE the research is done.
 *
 * This is deliberately not the deposit flow. A student arrives here with a
 * proposed title and nothing written, the archive is searched for work already
 * covering the ground, and the adviser approves the topic, narrows it, or sends
 * it back. Nothing is deposited and no document is uploaded. By the time the
 * finished paper arrives, one or two semesters later, the topic has been settled
 * and re-running detection would be pointless: the paper is already bound.
 */
class ProposalController extends Controller
{
    public function __construct(private readonly SimilarityService $similarity)
    {
    }

    public function create()
    {
        return view('proposals.create', [
            'title'    => 'Screen a Proposed Topic',
            'advisers' => $this->advisers(),
            'colleges' => Ref::COLLEGES,
            'mine'     => auth()->user()->proposals()->latest()->limit(5)->get(),
        ]);
    }

    /**
     * Saves the proposal, screens it, and writes the result. The matches are
     * written in the same request as the screening so the audit trail cannot
     * diverge from what the student was shown.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'title'      => ['required', 'string', 'min:12', 'max:300'],
            'abstract'   => ['required', 'string', 'min:60'],
            'adviser_id' => ['required', 'exists:users,id'],
            'college'    => ['required', 'in:' . implode(',', Ref::COLLEGES)],
        ]);

        $proposal = Proposal::create([
            ...$data,
            'student_id' => $request->user()->id,
            'status'     => 'screened',
        ]);

        $this->screen($proposal);

        ActivityLog::record('screened the proposed topic "' . Str::limit($proposal->title, 60) . '"');

        return redirect()->route('proposals.show', $proposal);
    }

    /**
     * The screening result: ranked matches with their scores, and the advisers
     * who have in fact supervised work in the area.
     */
    public function show(Proposal $proposal)
    {
        $user = auth()->user();
        abort_unless(
            $proposal->student_id === $user->id || $user->isStaff(),
            403,
            'This screening belongs to another student.'
        );

        $matches = $proposal->matches()->with('record')->get()
            /* A holding deleted since the screening leaves a row with no record.
               The score stays in the trail; there is just nothing to link to. */
            ->filter(fn (ProposalMatch $m) => $m->record !== null)->values();

        return view('proposals.show', [
            'title'      => 'Screening Result',
            'wide'       => true,
            'proposal'   => $proposal,
            'matches'    => $matches,
            'flagged'    => $matches->where('flagged', true),
            'threshold'  => (float) config('screening.threshold'),
            'suggested'  => $this->suggestedAdvisers($matches),
            'canDecide'  => $proposal->decidableBy($user),
        ]);
    }

    /** The adviser's decision. Written once; the proposal then leaves the queue. */
    public function decision(Request $request, Proposal $proposal)
    {
        abort_unless($proposal->decidableBy($request->user()), 403,
            'Only the adviser named on this proposal may decide on it.');

        $data = $request->validate([
            'decision' => ['required', 'in:approved,returned,rejected'],
            'note'     => ['required', 'string', 'min:10', 'max:2000'],
        ]);

        $proposal->update([
            'status'        => $data['decision'],
            'decision_note' => $data['note'],
            'decided_at'    => now(),
        ]);

        ActivityLog::record(ucfirst($data['decision']) . ' the proposed topic "'
            . Str::limit($proposal->title, 60) . '"');

        return redirect()->route('proposals.show', $proposal)
            ->with('success', 'Decision recorded: the topic was ' . $data['decision'] . '.');
    }

    /** Proposals waiting on this adviser, oldest first — the queue is a backlog. */
    public function queue(Request $request)
    {
        $user = $request->user();

        $pending = Proposal::awaiting()
            ->when($user->isAdviser() && ! $user->hasRole('admin', 'librarian'),
                fn ($q) => $q->where('adviser_id', $user->id))
            ->with(['student', 'adviser'])
            ->withCount(['matches as flagged_count' => fn ($q) => $q->where('flagged', true)])
            ->oldest()
            ->get();

        return view('proposals.queue', [
            'title'   => 'Proposals Awaiting Decision',
            'wide'    => true,
            'pending' => $pending,
            'decided' => Proposal::whereIn('status', ['approved', 'returned', 'rejected'])
                ->when($user->isAdviser() && ! $user->hasRole('admin', 'librarian'),
                    fn ($q) => $q->where('adviser_id', $user->id))
                ->with('student')->latest('decided_at')->limit(15)->get(),
        ]);
    }

    /**
     * Runs the comparison and writes one row per match.
     *
     * The rows are the audit trail: the research office can show that a proposal
     * was screened, which studies came back, and at what score. They are never
     * updated afterwards — re-screening a proposal replaces the set, so a
     * decision is always read against the evidence that was in front of the
     * adviser at the time.
     */
    private function screen(Proposal $proposal): void
    {
        $scores = $this->similarity->score($proposal->title, $proposal->abstract);

        $rows = [];
        $now = now();
        foreach ($scores as $recordId => $score) {
            $rows[] = [
                'proposal_id' => $proposal->id,
                'record_id'   => $recordId,
                'score'       => $score,
                'method'      => 'tfidf',
                'flagged'     => $this->similarity->isFlagged($score),
                'created_at'  => $now,
                'updated_at'  => $now,
            ];
        }

        if ($rows !== []) {
            ProposalMatch::insert($rows);
        }
    }

    /**
     * Optional, and free: the advisers who supervised the studies that came
     * back. Same rows, no extra query — if three of the five closest studies in
     * the archive were supervised by one person, that is who the student should
     * be talking to.
     */
    private function suggestedAdvisers($matches): array
    {
        return $matches->where('flagged', true)
            ->pluck('record.adviser')
            ->filter()
            ->countBy()
            ->sortDesc()
            ->take(3)
            ->all();
    }

    /** Advisers a student may address a proposal to, their own college first. */
    private function advisers()
    {
        $college = auth()->user()->college;

        return \App\Models\User::query()
            ->whereIn('role', ['adviser', 'faculty'])
            ->orderByRaw('CASE WHEN college = ? THEN 0 ELSE 1 END', [$college])
            ->orderBy('name')
            ->get(['id', 'name', 'college']);
    }
}
