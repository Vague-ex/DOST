<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Backup;
use App\Models\Paper;
use App\Models\Proposal;
use App\Models\SearchTerm;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class StaffController extends Controller
{
    /** The v1 dashboard, with the v2 indicators added beneath it. */
    public function dashboard()
    {
        $top = fn (string $column) => Paper::approved()
            ->orderByDesc($column)->limit(4)->get(['id', 'title', $column]);

        return view('dashboard', [
            'title'       => 'Dashboard',
            'papers'      => Paper::count(),
            'pending'     => Paper::pending()->count(),
            'users'       => User::count(),
            'views'       => Paper::sum('views'),
            'downloads'   => Paper::sum('downloads'),
            'likes'       => Paper::sum('likes'),
            'approved'    => Paper::approved()->count(),
            'withheld'    => Paper::approved()->where('access_level', 'withheld')->count(),
            'campuses'    => Paper::distinct()->count('campus'),
            'byCategory'  => Paper::select('category', DB::raw('SUM(views) as v'))
                                  ->groupBy('category')->orderByDesc('v')->get(),
            'downloaded'  => $top('downloads'),
            'viewed'      => $top('views'),
            'liked'       => $top('likes'),
            'searched'    => SearchTerm::select('term', DB::raw('COUNT(*) as n'))
                                  ->groupBy('term')->orderByDesc('n')->limit(4)->get(),
            'lastBackup'  => Backup::latest()->first(),
        ]);
    }

    /** The approval queue, re-checking each pending submission for duplicates. */
    public function publications()
    {
        $user = auth()->user();

        $papers = $user->isStaff()
            ? Paper::orderByRaw("status = 'approved'")->latest('created_at')->get()
            : Paper::where('submitted_by', $user->id)->orderBy('status')->latest('created_at')->get();

        /* Re-checked now, not at deposit, so a duplicate that entered before the
           check existed is still caught at the point of approval. */
        $duplicates = [];
        foreach ($papers->where('status', 'pending') as $paper) {
            $hits = Paper::findDuplicates($paper->title, $paper->id);
            if ($hits) {
                $duplicates[$paper->id] = $hits[0];
            }
        }

        return view('papers.publications', [
            'title'      => $user->isStaff() ? 'All Publications' : 'My Deposits',
            'wide'       => true,
            'papers'     => $papers,
            'duplicates' => $duplicates,
            'ownOnly'    => ! $user->isStaff(),
        ]);
    }

    /**
     * The verdict on a deposited paper. Approving publishes it; returning sends
     * it back for the student to correct and deposit again; rejecting closes it.
     * The last two carry a written reason, because a submission that comes back
     * without one tells the student nothing about what to do next.
     */
    public function decide(Request $request, Paper $paper)
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,returned,rejected'],
            'note'     => ['nullable', 'string', 'max:500'],
        ]);

        abort_unless($paper->status === 'pending', 403, 'This submission has already been decided.');

        if ($data['decision'] !== 'approved' && blank($data['note'] ?? null)) {
            return back()->withErrors([
                'note' => 'Say why the paper is being ' . $data['decision']
                        . ', so the student knows what to do next.',
            ]);
        }

        $paper->update([
            'status'        => $data['decision'],
            'decision_note' => $data['note'] ?: null,
            'decided_at'    => now(),
        ]);

        ActivityLog::record($data['decision'] . ' the deposited paper "'
            . \Str::limit($paper->title, 60) . '"');

        return back()->with(
            $data['decision'] === 'approved' ? 'success' : 'warn',
            match ($data['decision']) {
                'approved' => 'Holding approved and published to the archive.',
                'returned' => 'Returned to the depositor. They can correct it and deposit again '
                            . 'against the same approved proposal.',
                'rejected' => 'Rejected. The submission stays on record with the reason, and is '
                            . 'not published to the archive.',
            },
        );
    }

    public function destroy(Paper $paper)
    {
        $paper->delete();
        ActivityLog::record('removed a research paper');

        return back()->with('warn', 'Holding removed.');
    }

    /**
     * Outcome 3 - archive composition. Possible only because deposit captures
     * origin; v1 recorded none of these fields.
     */
    public function reports(Request $request)
    {
        $dimensions = [
            'college'        => 'College',
            /* No campus dimension: the repository serves Talisay alone, so a
               breakdown by campus is one row saying 'Talisay, 100%'. */
            'subject_area'   => 'Subject area',
            'year_published' => 'Year published',
            'access_level'   => 'Access level',
        ];

        $compose = fn (string $column) => Paper::approved()
            ->select($column . ' as k', DB::raw('COUNT(*) as n'),
                     DB::raw("SUM(access_level <> 'withheld') as releasable"),
                     DB::raw('SUM(downloads) as downloads'))
            ->groupBy($column)->orderByDesc('n')->orderBy('k')->get();

        if ($column = $request->query('export')) {
            abort_unless(array_key_exists($column, $dimensions), 404);
            ActivityLog::record('exported the archive composition report by ' . $column);

            $rows = $compose($column);
            return response()->streamDownload(function () use ($rows, $dimensions, $column) {
                $out = fopen('php://output', 'w');
                fputcsv($out, [$dimensions[$column], 'Holdings', 'Full document releasable', 'Downloads']);
                foreach ($rows as $r) {
                    fputcsv($out, [$r->k, $r->n, $r->releasable, $r->downloads]);
                }
                fclose($out);
            }, 'asset-composition-' . $column . '-' . date('Ymd') . '.csv', ['Content-Type' => 'text/csv']);
        }

        return view('reports', [
            'title'      => 'Research Output Analytics',
            'wide'       => true,
            'total'      => Paper::approved()->count(),
            'dimensions' => $dimensions,
            'composed'   => collect($dimensions)->mapWithKeys(fn ($l, $c) => [$c => $compose($c)]),
            'quarters'   => $this->depositsByQuarter(),
            'screening'  => $this->screeningActivity(),
        ]);
    }

    /**
     * What screening has actually caught. This is the number the research office
     * is asked for: not how many studies the archive holds, but how many topics
     * were checked before the work started and how many of those came back
     * covering ground already covered.
     */
    private function screeningActivity(): array
    {
        $byStatus = Proposal::selectRaw('status, COUNT(*) as n')
            ->groupBy('status')->pluck('n', 'status');

        $screened = (int) $byStatus->sum();
        $withFlag = Proposal::whereHas('matches', fn ($q) => $q->where('flagged', true))->count();

        return [
            'screened'  => $screened,
            'with_flag' => $withFlag,
            /* The share of proposals that arrived on ground already covered. */
            'flag_rate' => $screened ? round($withFlag / $screened * 100, 1) : 0.0,
            'by_status' => $byStatus,
            'awaiting'  => (int) ($byStatus['screened'] ?? 0),
            /* Topics the archive talked a student out of before they spent a year
               on them — the outcome the whole feature exists to produce. */
            'diverted'  => (int) (($byStatus['returned'] ?? 0) + ($byStatus['rejected'] ?? 0)),
            'linked'    => Paper::whereNotNull('proposal_id')->count(),
        ];
    }

    private function depositsByQuarter()
    {
        $quarter = DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y', created_at) || ' Q' || ((CAST(strftime('%m', created_at) AS INTEGER) + 2) / 3)"
            : "CONCAT(YEAR(created_at), ' Q', QUARTER(created_at))";

        return Paper::approved()
            ->select(DB::raw($quarter . ' as k'), DB::raw('COUNT(*) as n'))
            ->groupBy(DB::raw($quarter))
            ->orderBy(DB::raw('MIN(created_at)'))
            ->get();
    }

    /** The audit trail, retained from v1 and extended. */
    public function logs()
    {
        return view('admin.logs', [
            'title' => 'System Logs',
            'wide'  => true,
            'logs'  => ActivityLog::latest('created_at')->latest('id')->limit(200)->get(),
        ]);
    }
}
