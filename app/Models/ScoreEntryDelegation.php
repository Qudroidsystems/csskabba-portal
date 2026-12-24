<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Permission from a subject teacher for another staff member to enter their scores. */
class ScoreEntryDelegation extends Model
{
    protected $fillable = ['subjectclass_id', 'owner_id', 'delegate_id', 'expires_on', 'revoked_at', 'revoked_by'];

    protected $casts = [
        'expires_on' => 'date',
        'revoked_at' => 'datetime',
    ];

    public function delegate()
    {
        return $this->belongsTo(User::class, 'delegate_id');
    }

    /** Not removed and not past its last day. */
    public function scopeActive(Builder $query): Builder
    {
        return $query->whereNull('score_entry_delegations.revoked_at')
            ->where(fn ($q) => $q->whereNull('score_entry_delegations.expires_on')
                ->orWhere('score_entry_delegations.expires_on', '>=', now()->toDateString()));
    }
}
