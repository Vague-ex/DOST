<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One holding that came back when a proposal was screened, with the score it
 * scored and whether that score cleared the flag threshold.
 *
 * Written once, at screening time, and never updated: recalculating it later
 * against a grown archive would rewrite history and destroy the point of
 * keeping it. If a proposal needs re-screening it gets a new row set.
 */
class ProposalMatch extends Model
{
    protected $fillable = ['proposal_id', 'record_id', 'score', 'method', 'flagged'];

    protected function casts(): array
    {
        return ['score' => 'float', 'flagged' => 'boolean'];
    }

    public function proposal(): BelongsTo
    {
        return $this->belongsTo(Proposal::class);
    }

    public function record(): BelongsTo
    {
        return $this->belongsTo(Paper::class, 'record_id');
    }

    public function percent(): string
    {
        return number_format($this->score * 100, 1) . '%';
    }
}
