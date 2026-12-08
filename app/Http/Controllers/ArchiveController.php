<?php

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Paper;
use App\Models\SearchTerm;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Database\Seeders\ChmsuSeeder as Ref;

/**
 * The public face of the archive. Every action here is reachable without an
 * account except the release of a full document.
 */
class ArchiveController extends Controller
{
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
        abort_unless($paper->status === 'approved', 404);
        $paper->increment('views');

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
            'title'  => $paper->title,
            'paper'  => $paper,
            'dc'     => $dc,
            'url'    => $url,
            'jsonLd' => $this->jsonLd($paper, $url),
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
        abort_unless($paper->status === 'approved', 404);

        if (! $paper->releasableTo(auth()->user())) {
            if (! auth()->check()) {
                return redirect()->route('login')->with('warn', 'Sign in to download the full document.');
            }
            abort(403, 'The full document of this holding is withheld.');
        }

        $path = storage_path('app/private/' . basename($paper->file_path ?: 'sample.pdf'));
        abort_unless(is_file($path), 404, 'The deposited file is missing.');

        $paper->increment('downloads');
        ActivityLog::record('downloaded the full document of "' . \Str::limit($paper->title, 60) . '"');

        return response()->download($path, \Str::slug($paper->title) . '.pdf', [
            'Content-Type' => 'application/pdf',
        ]);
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
