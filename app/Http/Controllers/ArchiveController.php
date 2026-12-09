<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Paper;
use App\Models\SearchTerm;
use App\Support\PlaceholderPdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Database\Seeders\ChmsuSeeder as Ref;

/**
 * The public face of the archive. Every action here is reachable without an
 * account except the release of a full document.
 */
class ArchiveController extends Controller
{
    /** One wording, written once: the log line is also how a request is found again. */
    private const COPY_REQUEST = 'requested a copy of ';

    public function home()
    {
        $approved = Paper::approved();

        return view('home', [
            'title'      => 'Home',
            'total'      => (clone $approved)->count(),
            'releasable' => (clone $approved)->where('access_level', '<>', 'withheld')->count(),
            'colleges'   => (clone $approved)->distinct()->count('college'),
            'screened'   => \App\Models\Proposal::count(),
            'recent'     => (clone $approved)->latest('id')->limit(6)->get(),
        ]);
    }

    /** Objective 2 - search filtering by year, adviser, college and subject area. */
    public function search(Request $request)
    {
        $filters = $request->only(['q', 'year', 'adviser', 'college', 'subject_area', 'campus', 'category']);

        if (filled($filters['q'] ?? null)) {
            SearchTerm::create(['term' => $filters['q']]);
        }

        $started = microtime(true);
        $results = Paper::approved()->filtered($filters)
                        ->orderByDesc('year_published')->orderBy('title')->get();
        $elapsed = (microtime(true) - $started) * 1000;

        /* Options come from the approved holdings, so the panel never offers a
           choice that would return nothing. */
        $options = fn (string $column) => Paper::approved()->whereNotNull($column)
            ->where($column, '<>', '')->distinct()->orderBy($column)->pluck($column);

        return view('search', [
            'title'   => 'Search',
            'wide'    => true,
            'results' => $results,
            'elapsed' => $elapsed,
            'filters' => array_filter($filters),
            'facets'  => [
                'year'         => ['Year published',   $options('year_published')],
                'college'      => ['College',          $options('college')],
                'subject_area' => ['Subject area',     $options('subject_area')],
                'adviser'      => ['Adviser',          $options('adviser')],
                'campus'       => ['Campus of origin', $options('campus')],
                'category'     => ['Category (v1)',    $options('category')],
            ],
        ]);
    }

    /**
     * Objective 2 - tiered access. The description is public and carries the
     * metadata an external search service reads; the document is separate.
     */
    public function record(Paper $paper)
    {
        abort_unless($paper->visibleTo(auth()->user()), 404);

        /* A reviewer reading a submission is not a visit to the archive. */
        if ($paper->status === 'approved') {
            $paper->increment('views');
        }

        $url = route('record', $paper);
        $dc = [
            'DC.title'       => $paper->title,
            'DC.creator'     => $paper->authors . ($paper->co_authors ? ', ' . $paper->co_authors : ''),
            'DC.contributor' => $paper->adviser,
            'DC.subject'     => $paper->subject_area . ', ' . $paper->keywords,
            'DC.description' => $paper->abstract,
            'DC.publisher'   => 'Carlos Hilado Memorial State University - ' . $paper->campus . ' Campus',
            'DC.date'        => (string) $paper->year_published,
            'DC.type'        => 'Text/Thesis',
            'DC.format'      => 'application/pdf',
            'DC.identifier'  => $url,
            'DC.language'    => 'en',
            'DC.rights'      => $paper->isWithheld()
                ? 'Description openly available; full text withheld, requests to the adviser'
                : 'Description openly available; full text to authenticated institutional users',
        ];

        return view('record', [
            'title'     => $paper->title,
            'paper'     => $paper,
            'dc'        => $dc,
            'url'       => $url,
            'jsonLd'    => $this->jsonLd($paper, $url),
            'requested' => $paper->isWithheld() ? $this->copyRequest($paper) : null,
            /* 'document' while it is under review, the generated specimen once
               it is in the archive, nothing where the author withheld it. */
            'preview'   => match (true) {
                $paper->status !== 'approved' => $this->documentPath($paper) ? 'document' : null,
                $paper->isWithheld()          => null,
                default                       => 'specimen',
            },
        ]);
    }

    /**
     * The schema.org description a harvester reads.
     *
     * Built here rather than in the template for two reasons. Blade treats
     * "@context" as one of its own directives and rewrites it, which corrupts the
     * document; and a title containing "</script>" would otherwise close this block
     * early and run whatever followed it. JSON_HEX_TAG encodes < and > so no
     * deposited text can break out of the element.
     */
    private function jsonLd(Paper $paper, string $url): string
    {
        return json_encode([
            '@context'      => 'https://schema.org',
            '@type'         => 'Thesis',
            'name'          => $paper->title,
            'author'        => $paper->authors,
            'datePublished' => (string) $paper->year_published,
            'abstract'      => $paper->abstract,
            'inLanguage'    => 'en',
            'url'           => $url,
            'publisher'     => [
                '@type' => 'CollegeOrUniversity',
                'name'  => 'Carlos Hilado Memorial State University - ' . $paper->campus . ' Campus',
            ],
            /* The description is free; the document is not. Saying otherwise sends a
               harvester's users into a sign-in wall, which indexing services penalise. */
            'isAccessibleForFree' => false,
        ], JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_HEX_TAG | JSON_HEX_AMP
         | JSON_HEX_APOS | JSON_HEX_QUOT);
    }

    /** Release of a full document, gated and logged. */
    public function download(Paper $paper)
    {
        abort_unless($paper->visibleTo(auth()->user()), 404);

        if (! $paper->releasableTo(auth()->user())) {
            if (! auth()->check()) {
                return redirect()->route('login')->with('warn', 'Sign in to download the full document.');
            }
            abort(403, 'The full document of this holding is withheld.');
        }

        $path = $this->documentPath($paper);
        abort_unless($path !== null, 404, 'The deposited file is missing.');

        $paper->increment('downloads');
        ActivityLog::record('downloaded the full document of "' . \Str::limit($paper->title, 60) . '"');

        return response()->download($path, \Str::slug($paper->title) . '.pdf', [
            'Content-Type' => 'application/pdf',
        ]);
    }

    /**
     * A reader asking the adviser for a withheld document. The archive does not
     * hold the document to release, so this records the ask where the research
     * office reads it; the adviser still sends the copy directly.
     *
     * ponytail: the audit log is the store. A copy_requests table earns its
     * place when the office wants states on these (sent, declined) rather than
     * a list of who asked for what.
     */
    public function requestCopy(Paper $paper)
    {
        abort_unless($paper->status === 'approved' && $paper->isWithheld(), 404);

        if ($this->copyRequest($paper)) {
            return back()->with('warn', 'You have already asked for a copy of this study.');
        }

        ActivityLog::record(self::COPY_REQUEST . '"' . \Str::limit($paper->title, 60)
            . '" from ' . $paper->adviser);

        return back()->with('success', 'Your request is recorded. ' . $paper->adviser
            . ' releases a withheld document directly, so expect the copy from the adviser '
            . 'and not from this archive.');
    }

    /** The signed-in reader's own request for this study, if they made one. */
    private function copyRequest(Paper $paper): ?ActivityLog
    {
        if (! $user = auth()->user()) {
            return null;
        }

        return ActivityLog::where('user_id', $user->id)
            ->where('action', 'like', self::COPY_REQUEST . '"' . \Str::limit($paper->title, 60) . '"%')
            ->latest('id')
            ->first();
    }

    /**
     * The first five pages, shown inline on the record page without a sign-in.
     * A preview is the public half of the tiered access: enough to judge
     * whether the study is the one you need, not the study itself. A withheld
     * holding has no preview at all - the author withheld the document.
     */
    public function preview(Paper $paper)
    {
        abort_unless($paper->visibleTo(auth()->user()), 404);

        /* Under review, the deposited file itself: reading it is the whole
           point of the approval queue, and the tier the author asked for is
           not settled until the holding is approved. An approved holding shows
           the generated five pages instead, so the tier still decides who gets
           the document. */
        if ($paper->status !== 'approved') {
            $path = $this->documentPath($paper);
            abort_unless($path !== null, 404, 'The deposited file is missing.');

            return response()->file($path, ['Content-Type' => 'application/pdf']);
        }

        abort_if($paper->isWithheld(), 404);

        return response(PlaceholderPdf::build($this->previewPages($paper)), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . \Str::slug($paper->title) . '-preview.pdf"',
        ]);
    }

    /**
     * Where a deposited document actually sits. An upload lands on the deposits
     * disk; the seeded demo holdings share one placeholder in the directory
     * above it. Looking in only one of the two is why an uploaded paper read as
     * missing however it was reached.
     */
    private function documentPath(Paper $paper): ?string
    {
        $name = basename($paper->file_path ?: 'sample.pdf');

        foreach (['app/private/deposits/', 'app/private/'] as $directory) {
            if (is_file($path = storage_path($directory . $name))) {
                return $path;
            }
        }

        return null;
    }

    /** Title page, then Chapter 1 over four pages. */
    private function previewPages(Paper $paper): array
    {
        $wrap = fn (string $text, int $width = 78) => explode("
", wordwrap($text, $width));
        $authors = $paper->authors . ($paper->co_authors ? ', ' . $paper->co_authors : '');

        return [
            array_merge(
                ['', 'CARLOS HILADO MEMORIAL STATE UNIVERSITY', $paper->campus . ' Campus',
                 $paper->college, '', '', ''],
                array_map(fn ($line) => '*' . $line, $wrap(strtoupper($paper->title), 60)),
                ['', '', 'A research study presented to the faculty of the',
                 $paper->college . ', Carlos Hilado Memorial State University -',
                 $paper->campus . ' Campus, in partial fulfilment of the requirements',
                 'for the degree.', '', ''],
                $wrap('By: ' . $authors),
                ['Adviser: ' . $paper->adviser, '', $paper->year_published],
            ),
            array_merge(
                ['*CHAPTER 1', '*THE PROBLEM AND ITS BACKGROUND', '', '*Introduction', ''],
                $wrap('This study, ' . $paper->title . ', was conducted at Carlos Hilado '
                    . 'Memorial State University - ' . $paper->campus . ' Campus under the '
                    . $paper->college . '. It examines a problem the researchers observed in '
                    . 'practice and sets out what the study did about it.'),
                [''],
                $wrap('The chapter states the problem the study addresses, the questions it '
                    . 'answers, the limits the researchers set on it, and the terms used '
                    . 'throughout the paper in a particular sense.'),
            ),
            array_merge(
                ['*Statement of the Problem', ''],
                $wrap('This study sought to answer the following questions:'),
                ['',
                 '1. What is the profile of the respondents?',
                 '2. What is the present practice, and what problems does it carry?',
                 '3. What design addresses those problems?',
                 '4. How acceptable is the design to the intended users?',
                 '5. Is there a significant difference between the assessments',
                 '   of the groups of respondents?',
                 '', ''],
                $wrap('Subject area: ' . $paper->subject_area
                    . ($paper->keywords ? '. Keywords: ' . $paper->keywords : '')),
            ),
            array_merge(
                ['*Scope and Delimitation', ''],
                $wrap('The study covered ' . $paper->subject_area . ' within the '
                    . $paper->college . ' during the academic year ending '
                    . $paper->year_published . '. Respondents outside that population were '
                    . 'not included, and findings are read against that limit.'),
                ['', '*Significance of the Study', ''],
                $wrap('The results serve the students, faculty and administrators of the '
                    . 'campus, and future researchers who take up the same subject area. '
                    . 'The repository record of this study is what makes that reuse '
                    . 'possible: a topic already covered here can be found before a new '
                    . 'proposal is written.'),
            ),
            array_merge(
                ['*Definition of Terms', ''],
                $wrap('The following terms are used in this study in the sense given here '
                    . 'rather than in their ordinary dictionary sense.'),
                ['', '*Respondents', ''],
                $wrap('The individuals from whom the data of this study were gathered.'),
                ['', '*Acceptability', ''],
                $wrap('The degree to which the intended users judged the output of the '
                    . 'study fit for the purpose it was designed for.'),
                ['', '', '--------------------------------------------------------------',
                 'Preview ends here. The remaining chapters are in the full document.',
                 'Specimen text: this proof of concept generates the preview from the',
                 'record rather than from a deposited file.'],
            ),
        ];
    }

    /** What a crawler reads. Withheld holdings are listed: the study still exists. */
    public function sitemap()
    {
        $papers = Paper::approved()->orderBy('id')->get(['id', 'created_at']);

        return response()
            ->view('sitemap', ['papers' => $papers])
            ->header('Content-Type', 'application/xml; charset=utf-8');
    }
}
