<?php

return [
    /*
     * Above this cosine score a match is flagged for the adviser's attention.
     * 0.45 is a starting point chosen on the CHMSU holdings; it is meant to be
     * recalibrated against labelled pairs once the research office has judged a
     * few dozen real screenings, which is why it lives here and not in the code.
     */
    'threshold' => (float) env('SCREENING_THRESHOLD', 0.45),

    /* Matches returned per screening. Past twenty the tail is noise. */
    'limit' => (int) env('SCREENING_LIMIT', 20),

    /* Minimum document frequency for a term to enter the vocabulary. At 1 every
       typo and proper name becomes a high-IDF term and dominates the score. */
    'min_df' => 2,
];
