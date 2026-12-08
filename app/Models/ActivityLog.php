<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/**
 * The audit trail. Retained from v1 and extended in v2 to record document
 * releases, backup verifications and report exports.
 */
class ActivityLog extends Model
{
    protected $table = 'logs';

    protected $fillable = ['user_id', 'name', 'action'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Write an entry for the signed-in user, or for a guest where there is none. */
    public static function record(string $action): self
    {
        $user = Auth::user();

        return static::create([
            'user_id' => $user?->id,
            'name'    => $user?->name ?? 'guest',
            'action'  => $action,
        ]);
    }
}
