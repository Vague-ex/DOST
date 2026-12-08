<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Objective 2 - a backup is only a backup once its integrity is proved at the
 * moment of use. The digest recorded when the dump is written is what later
 * verification recomputes.
 */
class Backup extends Model
{
    protected $fillable = ['filename', 'size_bytes', 'rows_captured', 'sha256', 'status', 'verified_at'];

    protected function casts(): array
    {
        return [
            'verified_at'   => 'datetime',
            'size_bytes'    => 'integer',
            'rows_captured' => 'integer',
        ];
    }

    public function isVerified(): bool
    {
        return $this->status === 'verified';
    }
}
