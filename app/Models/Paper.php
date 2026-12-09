<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Builder;

class Paper extends Model
{
    use HasFactory;

    protected $fillable = [
        'title', 'authors', 'co_authors', 'adviser', 'keywords', 'year_published',
        'agency', 'category', 'abstract', 'file_path',
        'campus', 'college', 'subject_area', 'access_level',
        'status', 'submitted_by', 'proposal_id', 'decision_note', 'decided_at',
    ];

    protected function casts(): array
    {
        return [
            'decided_at' => 'datetime',
            'year_published' => 'integer',
            'views' => 'integer',
            'downloads' => 'integer',
            'likes' => 'integer',
        ];
    }

    public function depositor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'submitted_by');
    }

    /* ── scopes ─────────────────────────────────────────────────────── */

    public function scopeApproved(Builder $q): Builder
    {
        return $q->where('status', 'approved');
    }

    public function scopePending(Builder $q): Builder
    {
        return $q->where('status', 'pending');
    }

    /**
     * Objective 3 - search filtering. Each filter is applied together with the
     * others, and an absent filter is simply skipped.
     */
    public function scopeFiltered(Builder $q, array $f): Builder
    {
        if (!empty($f['q'])) {
            $term = '%' . $f['q'] . '%';
            $q->where(function (Builder $w) use ($term) {
                foreach (['title', 'authors', 'co_authors', 'abstract', 'keywords'] as $col) {
                    $w->orWhere($col, 'like', $term);
                }
            });
        }
        foreach ([
            'year' => 'year_published', 'adviser' => 'adviser', 'college' => 'college',
            'subject_area' => 'subject_area', 'campus' => 'campus', 'category' => 'category',
        ] as $key => $column) {
            if (!empty($f[$key])) {
                $q->where($column, $f[$key]);
            }
        }
        return $q;
    }

    /* ── tiered access (Objective 5) ─────────────────────────────────── */

    /**
     * Who may open this holding at all. The archive is public from approval
     * onward; before that the submission belongs to the person who deposited it
     * and to the staff who have to read it in order to approve it.
     */
    public function visibleTo(?User $user): bool
    {
        if ($this->status === 'approved') {
            return true;
        }

        return $user !== null && ($user->isStaff() || $this->submitted_by === $user->id);
    }

    /**
     * The description of every approved holding is public. Only the document is
     * tiered: a restricted holding is released to any authenticated institutional
     * user, a withheld one to no one but the administrator who holds custody.
     */
    public function releasableTo(?User $user): bool
    {
        /* A submission still awaiting approval is released to whoever may see
           it, whatever tier the author chose. Approving a document you are not
           allowed to read is not a review. */
        if ($this->status !== 'approved') {
            return $this->visibleTo($user);
        }

        if ($this->access_level === 'withheld') {
            return $user?->isAdmin() ?? false;
        }

        return $user !== null;
    }

    public function isWithheld(): bool
    {
        return $this->access_level === 'withheld';
    }

    /* ── duplicate detection (Objective 4) ───────────────────────────── */

    /**
     * Compares a normalised title against every existing holding and returns
     * matches at or above the threshold, closest first. A flagged submission is
     * reported to the depositor rather than rejected outright.
     *
     * ponytail: string similarity over titles, O(n) per deposit. Fine at the
     * scale this archive operates at; revisit if holdings reach five figures.
     */
    public static function findDuplicates(string $title, ?int $exceptId = null, int $threshold = 70): array
    {
        $normalise = fn (string $s) => preg_replace('/[^a-z0-9 ]/', '', strtolower(trim($s)));
        $needle = $normalise($title);
        if ($needle === '') {
            return [];
        }

        $hits = [];
        static::query()
            ->when($exceptId, fn (Builder $q) => $q->whereKeyNot($exceptId))
            ->select('id', 'title', 'year_published', 'campus')
            ->each(function (Paper $paper) use ($needle, $normalise, $threshold, &$hits) {
                similar_text($needle, $normalise($paper->title), $percent);
                if ($percent >= $threshold) {
                    $paper->similarity = round($percent, 1);
                    $hits[] = $paper;
                }
            });

        usort($hits, fn ($a, $b) => $b->similarity <=> $a->similarity);
        return $hits;
    }
}
