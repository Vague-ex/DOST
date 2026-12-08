<?php

namespace App\Services;

use App\Models\Paper;

/**
 * Ranks existing holdings against a proposed topic.
 *
 * TF-IDF cosine over unigrams and bigrams. The bigrams are what let the
 * comparison see phrases rather than a bag of words, and the IDF weighting is
 * what stops "system", which is in half the archive, from counting for as much
 * as "hardware". The pairing matters: a supply management study for a hardware
 * store scores above the threshold against an inventory proposal even though
 * the word "inventory" never appears in it, which is the whole reason this is
 * not a title string comparison.
 *
 * ponytail: the corpus TF-IDF is rebuilt in memory on every screening. At the
 * few hundred to few thousand holdings a campus archive holds that is a handful
 * of milliseconds, and it has the property a cached vector table does not —
 * the IDF is always current with the corpus, so a screening can never be scored
 * against stale document frequencies. Persist per-record vectors (and
 * recompute IDF on deposit) if the holdings pass roughly five figures.
 */
class SimilarityService
{
    /**
     * English stop words. Deliberately short: this is thesis-title English, and
     * an aggressive list strips the domain words ("management", "system") that
     * IDF is already handling properly.
     */
    private const STOP_WORDS = [
        'a', 'an', 'the', 'and', 'or', 'but', 'if', 'then', 'than', 'so', 'as',
        'of', 'for', 'to', 'in', 'on', 'at', 'by', 'with', 'from', 'into', 'onto',
        'about', 'between', 'among', 'during', 'through', 'over', 'under', 'upon',
        'per', 'via', 'is', 'are', 'was', 'were', 'be', 'been', 'being', 'am',
        'it', 'its', 'this', 'that', 'these', 'those', 'their', 'his', 'her',
        'they', 'them', 'he', 'she', 'we', 'you', 'i', 'my', 'our', 'your',
        'not', 'no', 'nor', 'can', 'will', 'shall', 'may', 'might', 'would',
        'should', 'could', 'do', 'does', 'did', 'has', 'have', 'had',
        'which', 'who', 'whom', 'whose', 'what', 'when', 'where', 'why', 'how',
        'all', 'any', 'both', 'each', 'few', 'more', 'most', 'other', 'some',
        'such', 'only', 'own', 'same', 'too', 'very', 'also', 'there', 'here',
        's', 't',
    ];

    /**
     * Words a CHMSU study contains because it is a CHMSU study.
     *
     * These have to be stripped explicitly, because IDF cannot see what is wrong
     * with them. IDF measures rarity, and "Negros Occidental" is rare enough
     * across the corpus to score as a distinctive term — so a proposal whose own
     * subject vocabulary is absent from the archive collapses onto its geography
     * and comes back matched against every unrelated study conducted in the same
     * province. The place is where the work was done, not what it was about.
     *
     * Add to this list, do not add to the English stop words: this one is a
     * property of a single institution's holdings and travels nowhere else.
     */
    private const INSTITUTIONAL_WORDS = [
        'negros', 'occidental', 'talisay', 'bacolod', 'silay', 'binalbagan',
        'alijis', 'fortune', 'towne', 'visayas', 'philippines', 'chmsu',
        'carlos', 'hilado', 'memorial', 'state', 'university', 'campus',
        'city', 'province', 'municipality',
        /* Research-report boilerplate, in every title and every abstract. */
        'study', 'studies', 'selected', 'research', 'thesis', 'undergraduate',
    ];

    /**
     * Scores every holding against the proposed title and abstract.
     *
     * @return array<int,float> record id => cosine score, descending, capped
     */
    public function score(string $title, ?string $abstract = null): array
    {
        $queryTerms = $this->terms($title . ' ' . ($abstract ?? ''));
        if ($queryTerms === []) {
            return [];
        }

        $documents = $this->corpus();
        if ($documents === []) {
            return [];
        }

        $idf = $this->inverseDocumentFrequency($documents);
        $query = $this->vector($queryTerms, $idf);
        if ($query === []) {
            /* Every term in the proposal is either a stop word or appears in
               fewer holdings than min_df. Nothing to compare against — a genuinely
               novel vocabulary, which is a pass, not an error. */
            return [];
        }

        $scores = [];
        foreach ($documents as $id => $terms) {
            $cosine = 0.0;
            foreach ($this->vector($terms, $idf) as $term => $weight) {
                if (isset($query[$term])) {
                    $cosine += $weight * $query[$term];
                }
            }
            if ($cosine > 0) {
                $scores[$id] = round($cosine, 4);
            }
        }

        arsort($scores);

        return array_slice($scores, 0, (int) config('screening.limit', 20), true);
    }

    /** Whether a score is high enough to put in front of the adviser. */
    public function isFlagged(float $score): bool
    {
        return $score >= (float) config('screening.threshold', 0.45);
    }

    /**
     * Every holding as a term list. Pending deposits are included: a topic
     * another student is already writing up is exactly what screening is for.
     *
     * @return array<int,array<int,string>>
     */
    private function corpus(): array
    {
        $documents = [];
        Paper::query()->select('id', 'title', 'abstract')
            ->each(function (Paper $paper) use (&$documents) {
                $terms = $this->terms($paper->title . ' ' . ($paper->abstract ?? ''));
                if ($terms !== []) {
                    $documents[$paper->id] = $terms;
                }
            });

        return $documents;
    }

    /**
     * Unigrams and bigrams, lowercased, punctuation stripped, stop words removed.
     *
     * The bigrams are formed after stop word removal, so "System for a Hardware
     * Store" yields "system hardware" and "hardware store" — the phrase survives
     * the filler words rather than being broken by them.
     *
     * @return array<int,string>
     */
    private function terms(string $text): array
    {
        $words = preg_split(
            '/\s+/',
            trim(preg_replace('/[^a-z0-9]+/', ' ', strtolower($text))),
            -1,
            PREG_SPLIT_NO_EMPTY
        ) ?: [];

        $words = array_values(array_filter($words, fn (string $w) => strlen($w) > 1
            && ! in_array($w, self::STOP_WORDS, true)
            && ! in_array($w, self::INSTITUTIONAL_WORDS, true)));

        $terms = $words;
        for ($i = 0, $last = count($words) - 1; $i < $last; $i++) {
            $terms[] = $words[$i] . ' ' . $words[$i + 1];
        }

        return $terms;
    }

    /**
     * Smoothed IDF, as though one document containing every term were added to
     * the corpus: ln((1 + n) / (1 + df)) + 1. The smoothing is what keeps a term
     * present in every holding from collapsing to a zero weight.
     *
     * Terms below min_df are dropped here rather than filtered later, so they
     * are absent from both the query vector and the document vectors and cannot
     * contribute to either norm.
     *
     * @param  array<int,array<int,string>>  $documents
     * @return array<string,float>
     */
    private function inverseDocumentFrequency(array $documents): array
    {
        $frequency = [];
        foreach ($documents as $terms) {
            foreach (array_unique($terms) as $term) {
                $frequency[$term] = ($frequency[$term] ?? 0) + 1;
            }
        }

        $total = count($documents);
        $minimum = (int) config('screening.min_df', 2);

        $idf = [];
        foreach ($frequency as $term => $df) {
            if ($df >= $minimum) {
                $idf[$term] = log((1 + $total) / (1 + $df)) + 1;
            }
        }

        return $idf;
    }

    /**
     * An L2-normalised TF-IDF vector with sublinear term frequency.
     *
     * Sublinear TF (1 + ln tf) is there because a title that says "inventory"
     * three times is not three times as much about inventory. Normalising means
     * the dot product of two vectors is their cosine, so a long abstract does
     * not outscore a short title on length alone.
     *
     * @param  array<int,string>  $terms
     * @param  array<string,float>  $idf
     * @return array<string,float>
     */
    private function vector(array $terms, array $idf): array
    {
        $vector = [];
        foreach (array_count_values($terms) as $term => $count) {
            if (isset($idf[$term])) {
                $vector[$term] = (1 + log($count)) * $idf[$term];
            }
        }

        $norm = sqrt(array_sum(array_map(fn (float $w) => $w * $w, $vector)));
        if ($norm <= 0) {
            return [];
        }

        return array_map(fn (float $w) => $w / $norm, $vector);
    }
}
