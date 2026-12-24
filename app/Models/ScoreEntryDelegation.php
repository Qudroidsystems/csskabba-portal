<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Permission for a staff member to enter a subject teacher's scores, once an admin approves it. */
class ScoreEntryDelegation extends Model
{
    public const PENDING  = 'pending';
    public const APPROVED = 'approved';
    public const DECLINED = 'declined';

    protected $fillable = [
        'subjectclass_id', 'owner_id', 'delegate_id', 'status', 'requested_by',
        'decided_by', 'decided_at', 'decline_reason', 'expires_on', 'revoked_at', 'revoked_by',
    ];

    protected $casts = [
        'expires_on' => 'date',
        'decided_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function delegate()
    {
        return $this->belongsTo(User::class, 'delegate_id');
    }

    /** Waiting or approved: not declined, not removed and not past its last day. */
    public function scopeLive(Builder $query): Builder
    {
        return $query->whereIn('score_entry_delegations.status', [self::PENDING, self::APPROVED])
            ->whereNull('score_entry_delegations.revoked_at')
            ->where(fn ($q) => $q->whereNull('score_entry_delegations.expires_on')
                ->orWhere('score_entry_delegations.expires_on', '>=', now()->toDateString()));
    }

    /** In force now. Only these let anyone enter scores. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->live()->where('score_entry_delegations.status', self::APPROVED);
    }
}
