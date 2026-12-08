<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A proposed topic, screened before the work begins. A proposal is not a
 * holding: nothing is deposited here, and the student may still be told to
 * narrow or change the subject.
 */
class Proposal extends Model
{
    protected $fillable = [
        'student_id', 'title', 'abstract', 'adviser_id', 'college',
        'status', 'decided_at', 'decision_note',
    ];

    protected function casts(): array
    {
        return ['decided_at' => 'datetime'];
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(User::class, 'student_id');
    }

    public function adviser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'adviser_id');
    }

    /** The screening audit trail, highest score first. */
    public function matches(): HasMany
    {
        return $this->hasMany(ProposalMatch::class)->orderByDesc('score');
    }

    /** The holding deposited against this proposal, once the work is finished. */
    public function paper(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Paper::class, 'proposal_id');
    }

    public function scopeAwaiting(Builder $q): Builder
    {
        return $q->where('status', 'screened');
    }

    public function isDecided(): bool
    {
        return in_array($this->status, ['approved', 'returned', 'rejected'], true);
    }

    /**
     * Whether this proposal may be acted on by the given user. An adviser decides
     * only on proposals addressed to them; a librarian or administrator may
     * decide on any, which is how a topic moves when an adviser is on leave.
     */
    public function decidableBy(?User $user): bool
    {
        if (! $user || $this->isDecided()) {
            return false;
        }
        return $user->hasRole('admin', 'librarian')
            || ($user->isAdviser() && $this->adviser_id === $user->id);
    }
}
