<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'role',
        'campus',
        'college',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /* ── roles ───────────────────────────────────────────────────────── */

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    /** Decides on proposed topics. A research adviser is a faculty member;
     *  v1 had both names for the one role and the migration folded them. */
    public function isAdviser(): bool
    {
        return $this->role === 'adviser';
    }

    /** Reads the analytics and may decide on any proposal. */
    public function isLibrarian(): bool
    {
        return $this->role === 'librarian';
    }

    public function isStaff(): bool
    {
        return $this->isAdmin() || $this->isLibrarian() || $this->isAdviser();
    }

    public function hasRole(string ...$roles): bool
    {
        return in_array($this->role, $roles, true);
    }

    /**
     * Where a role lands after signing in. Students have no dashboard, so
     * sending everyone there puts them straight into a refusal.
     */
    public function homeRoute(): string
    {
        return match (true) {
            $this->isAdmin()      => 'dashboard',
            $this->isLibrarian()  => 'analytics',
            /* An adviser's work here is the queue of topics waiting on them. */
            $this->isAdviser()    => 'adviser.queue',
            default               => 'home',
        };
    }

    /** Holdings this user deposited. */
    public function papers(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Paper::class, 'submitted_by');
    }

    /** Topics this user has proposed. */
    public function proposals(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Proposal::class, 'student_id');
    }

    /** Topics addressed to this user for a decision. */
    public function advisedProposals(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Proposal::class, 'adviser_id');
    }
}
