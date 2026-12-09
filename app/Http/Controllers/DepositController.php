<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Paper;
use App\Models\Proposal;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Database\Seeders\ChmsuSeeder as Ref;

/**
 * Deposit — at graduation, one or two semesters after the topic was screened.
 *
 * There is deliberately no duplicate check here, and that is the whole point of
 * separating the two moments. The paper arriving at this form is finished,
 * printed and bound; a screen telling its author that someone else wrote
 * something similar is three semesters too late to act on and would only teach
 * depositors to click past the warning. The check belongs at the proposal, where
 * a topic can still change. All this form does is confirm that the finished work
 * is the work that was approved, and note it if the title has drifted.
 *
 * Origin is prefilled from the depositor's account, so campus and college are
 * captured as a matter of course rather than typed each time.
 */
class DepositController extends Controller
{
    public function create()
    {
        return view('papers.deposit', $this->formData());
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'proposal_id'    => ['nullable', 'integer', 'exists:proposals,id'],
            'title'          => ['required', 'string', 'max:300'],
            'authors'        => ['required', 'string', 'max:400'],
            'co_authors'     => ['nullable', 'string', 'max:400'],
            'adviser'        => ['required', 'string', 'max:160'],
            'kw1'            => ['nullable', 'string', 'max:80'],
            'kw2'            => ['nullable', 'string', 'max:80'],
            'kw3'            => ['nullable', 'string', 'max:80'],
            'year_published' => ['required', 'integer', 'min:1980', 'max:' . (date('Y') + 1)],
            'agency'         => ['nullable', 'string', 'max:160'],
            'category'       => ['required', 'in:' . implode(',', Ref::CATEGORIES)],
            'campus'         => ['required', 'in:' . implode(',', Ref::CAMPUSES)],
            'college'        => ['required', 'in:' . implode(',', Ref::COLLEGES)],
            'subject_area'   => ['required', 'in:' . implode(',', Ref::SUBJECT_AREAS)],
            'access_level'   => ['required', 'in:restricted,withheld'],
            'abstract'       => ['required', 'string'],
            'consent'        => ['accepted'],
            /* Only the bytes decide: a file claiming to be a PDF is not enough. */
            'document'       => ['nullable', 'file', 'mimes:pdf', 'mimetypes:application/pdf', 'max:20480'],
        ]);

        $proposal = $this->approvedProposal($request, $data['proposal_id'] ?? null);

        /* A student deposits against the topic their adviser cleared. Librarians
           and administrators encode the physical backlog, which predates
           screening entirely and has no proposal to link to. */
        if (! $proposal && $request->user()->hasRole('student')) {
            return back()->withInput()->withErrors([
                'proposal_id' => 'Select the approved proposal this paper was written under. '
                               . 'If the topic was never screened, have it screened first.',
            ]);
        }

        /* A returned submission is corrected and sent again, not duplicated:
           the same holding goes back to pending with whatever was fixed, and
           the reviewer's note comes off it. */
        $returned = $proposal?->paper()->where('status', 'returned')->first();

        $path = $returned->file_path ?? 'sample.pdf';
        if ($request->hasFile('document')) {
            /* The stored name is ours and always ends .pdf; nothing the browser
               sent decides where the file lands or what it is called. */
            $path = basename($request->file('document')->store('', 'deposits'));
        }

        $attributes = [
            /* proposal_id is dropped here and set below from the looked-up
               proposal, so the raw input cannot attach a holding to someone
               else's approved topic by mass assignment. */
            ...collect($data)->except(['kw1', 'kw2', 'kw3', 'consent', 'document', 'proposal_id'])->all(),
            'keywords'      => implode(', ', array_filter([$data['kw1'] ?? '', $data['kw2'] ?? '', $data['kw3'] ?? ''])),
            'file_path'     => $path,
            'status'        => $request->user()->isAdmin() ? 'approved' : 'pending',
            'proposal_id'   => $proposal?->id,
            'decision_note' => null,
            'decided_at'    => null,
        ];

        if ($returned) {
            $returned->update($attributes);
            $paper = $returned;
        } else {
            $paper = Paper::create($attributes + ['submitted_by' => $request->user()->id]);
        }

        ActivityLog::record('added new research paper "' . Str::limit($paper->title, 60) . '"');

        $message = $request->user()->isAdmin()
            ? 'Holding deposited and approved.'
            : 'Holding deposited. It is queued for approval.';

        if ($drift = $this->titleDrift($proposal, $paper->title)) {
            $message .= ' ' . $drift;
        }

        return redirect()->route('publications')->with('success', $message);
    }

    /**
     * Not a gate — a note. If the deposited title no longer resembles the one
     * that was approved, the study may have become a different study, and the
     * research office would rather read that in the record than discover it two
     * years later. The deposit goes through either way.
     */
    private function titleDrift(?Proposal $proposal, string $deposited): ?string
    {
        if (! $proposal) {
            return null;
        }

        similar_text(strtolower($proposal->title), strtolower($deposited), $percent);
        if ($percent >= 70) {
            return null;
        }

        return 'Noted: the deposited title differs substantially from the approved proposal '
             . '"' . Str::limit($proposal->title, 70) . '".';
    }

    /** The depositor's own approved proposal, or none. */
    private function approvedProposal(Request $request, ?int $id): ?Proposal
    {
        if (! $id) {
            return null;
        }

        return Proposal::where('id', $id)
            ->where('student_id', $request->user()->id)
            ->where('status', 'approved')
            ->first();
    }

    private function formData(): array
    {
        return [
            'title'     => 'Deposit a Finished Paper',
            'campuses'  => Ref::CAMPUSES,
            'colleges'  => Ref::COLLEGES,
            'subjects'  => Ref::SUBJECT_AREAS,
            'cats'      => Ref::CATEGORIES,
            /* Approved proposals with nothing deposited against them yet, plus
               the ones whose deposit was returned to be corrected. */
            'proposals' => auth()->user()->proposals()
                ->where('status', 'approved')
                ->where(fn ($q) => $q->whereDoesntHave('paper')
                    ->orWhereHas('paper', fn ($p) => $p->where('status', 'returned')))
                ->orderBy('title')->get(),
        ];
    }
}
