<?php

namespace App\Services;

use App\Models\ScoreEntryDelegation;
use App\Models\User;
use App\Services\Messaging\PortalNotifier;
use App\Support\ScoreEntryAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Exceptions\PermissionDoesNotExist;

/**
 * Sharing score entry, from request to removal. A share made by someone who may
 * approve is in force at once; anyone else's waits until an admin approves it.
 */
class ScoreDelegationService
{
    public const APPROVE = 'Approve score-delegations';

    /** Anyone with a working role; students and parents are left out. */
    public static function staffQuery(): Builder
    {
        return User::whereHas('roles', fn ($q) => $q->whereNotIn('name', ['Student', 'Parent']));
    }

    /**
     * Ask for, or directly give, permission to enter an owner's scores.
     *
     * @param  int[]  $sheetIds  subject classes, all belonging to $ownerId
     * @return int  how many now wait for approval
     */
    public function share(User $actor, int $ownerId, array $sheetIds, User $delegate, ?string $expiresOn): int
    {
        $canApprove = $actor->can(self::APPROVE);

        $waiting = DB::transaction(function () use ($actor, $ownerId, $sheetIds, $delegate, $expiresOn, $canApprove) {
            $waiting = [];
            foreach ($sheetIds as $sheetId) {
                $live = ScoreEntryDelegation::live()->lockForUpdate()
                    ->where(['subjectclass_id' => $sheetId, 'owner_id' => $ownerId, 'delegate_id' => $delegate->id])->get();
                $approved = $live->firstWhere('status', ScoreEntryDelegation::APPROVED);

                // Ending an approved permission sooner needs no new approval.
                if ($approved && ($canApprove || $this->endsNoLater($expiresOn, $approved))) {
                    $approved->update(['expires_on' => $expiresOn]);
                    $live->where('id', '!=', $approved->id)->each(fn ($d) => $this->end($d, $actor));
                    continue;
                }

                // A longer one waits beside the approved one, which keeps working meanwhile.
                $row = $live->firstWhere('status', ScoreEntryDelegation::PENDING) ?? new ScoreEntryDelegation([
                    'subjectclass_id' => $sheetId, 'owner_id' => $ownerId, 'delegate_id' => $delegate->id,
                    'status' => ScoreEntryDelegation::PENDING, 'requested_by' => $actor->id,
                ]);
                $row->expires_on = $expiresOn;
                if ($canApprove) {
                    $row->fill(['status' => ScoreEntryDelegation::APPROVED, 'decided_by' => $actor->id, 'decided_at' => now()]);
                }
                $row->save();
                if (!$canApprove) $waiting[] = $sheetId;
            }

            return $waiting;
        });

        $owner = User::find($ownerId);
        if ($waiting) {
            $this->notify($this->approverIds(), $actor, 'Score entry request waiting for approval',
                "{$actor->name} asked for {$delegate->name} to enter scores for {$owner?->name}: {$this->labels($waiting)}.",
                route('score-delegations.index'));
        }
        if ($canApprove) {
            $this->notify([$delegate->id], $actor, 'You can now enter scores',
                "You can enter scores for {$owner?->name}: {$this->labels($sheetIds)}.", route('myresultroom.index'));
            $this->notify([$ownerId], $actor, 'Score entry shared',
                "{$delegate->name} can now enter scores for you: {$this->labels($sheetIds)}.", route('myresultroom.index'));
        }

        return count($waiting);
    }

    /**
     * @param  int[]  $ids
     * @return array{0: int, 1: int}  approved, skipped (already decided, removed, expired, or the subject has a new teacher)
     */
    public function approve(User $actor, array $ids): array
    {
        $approved = DB::transaction(function () use ($actor, $ids) {
            return $this->pending($ids)
                ->filter(fn ($d) => ScoreEntryAccess::ownerId((int) $d->subjectclass_id) === (int) $d->owner_id)
                ->each(function ($d) use ($actor) {
                    // It replaces what this person already had for the subject.
                    ScoreEntryDelegation::active()
                        ->where(['subjectclass_id' => $d->subjectclass_id, 'owner_id' => $d->owner_id, 'delegate_id' => $d->delegate_id])
                        ->get()->each(fn ($old) => $this->end($old, $actor));

                    $d->update(['status' => ScoreEntryDelegation::APPROVED, 'decided_by' => $actor->id, 'decided_at' => now()]);
                });
        });

        $this->eachPair($approved, function ($ownerId, $delegate, $owner, $labels) use ($actor) {
            $this->notify([$delegate?->id], $actor, 'You can now enter scores',
                "You can enter scores for {$owner?->name}: {$labels}.", route('myresultroom.index'));
            $this->notify([$ownerId], $actor, 'Score entry approved',
                "{$delegate?->name} can now enter scores for you: {$labels}.", route('myresultroom.index'));
        });

        return [$approved->count(), count($ids) - $approved->count()];
    }

    /** @param int[] $ids */
    public function decline(User $actor, array $ids, ?string $reason): int
    {
        $declined = DB::transaction(fn () => $this->pending($ids)->each(fn ($d) => $d->update([
            'status' => ScoreEntryDelegation::DECLINED, 'decided_by' => $actor->id, 'decided_at' => now(), 'decline_reason' => $reason,
        ])));

        $this->eachPair($declined, fn ($ownerId, $delegate, $owner, $labels) => $this->notify([$ownerId], $actor, 'Score entry request declined',
            "{$delegate?->name} was not approved to enter scores for {$labels}." . ($reason ? " Reason: {$reason}" : ''), route('myresultroom.index')));

        return $declined->count();
    }

    public function revoke(User $actor, ScoreEntryDelegation $delegation): void
    {
        if ($delegation->revoked_at || $delegation->status === ScoreEntryDelegation::DECLINED) return;

        $wasApproved = $delegation->status === ScoreEntryDelegation::APPROVED;
        $this->end($delegation, $actor);

        $this->eachPair(collect([$delegation]), function ($ownerId, $delegate, $owner, $labels) use ($actor, $wasApproved) {
            if ($wasApproved) {
                $this->notify([$delegate?->id], $actor, 'Score entry permission ended', "You can no longer enter scores for {$owner?->name}: {$labels}.");
            }
            $this->notify([$ownerId], $actor, 'Score entry permission removed', "{$delegate?->name} is no longer set to enter scores for you: {$labels}.");
        });
    }

    /** "Physics (JSS 1 A), Chemistry (JSS 1 A)" */
    public function labels(array $sheetIds): string
    {
        return DB::table('subjectclass as sjc')
            ->join('subject as s', 's.id', '=', 'sjc.subjectid')
            ->leftJoin('schoolclass as c', 'c.id', '=', 'sjc.schoolclassid')
            ->leftJoin('schoolarm as a', 'a.id', '=', 'c.arm')
            ->whereIn('sjc.id', $sheetIds)->orderBy('s.subject')
            ->get(['s.subject', 'c.schoolclass', 'a.arm'])
            ->map(fn ($r) => "{$r->subject} (" . trim("{$r->schoolclass} {$r->arm}") . ')')->implode(', ');
    }

    /** @param int[] $ids */
    private function pending(array $ids): Collection
    {
        return ScoreEntryDelegation::live()->lockForUpdate()
            ->whereIn('id', $ids)->where('status', ScoreEntryDelegation::PENDING)->get();
    }

    private function endsNoLater(?string $new, ScoreEntryDelegation $approved): bool
    {
        return $approved->expires_on === null || ($new !== null && $new <= $approved->expires_on->toDateString());
    }

    private function end(ScoreEntryDelegation $delegation, User $actor): void
    {
        $delegation->update(['revoked_at' => now(), 'revoked_by' => $actor->id]);
    }

    /** One call per teacher and staff member, so a request for five subjects sends one message. */
    private function eachPair(Collection $rows, callable $callback): void
    {
        $users = User::whereIn('id', $rows->pluck('owner_id')->merge($rows->pluck('delegate_id'))->unique())->get()->keyBy('id');

        foreach ($rows->groupBy(fn ($d) => "{$d->owner_id}-{$d->delegate_id}") as $pair) {
            $first = $pair->first();
            $callback((int) $first->owner_id, $users[$first->delegate_id] ?? null, $users[$first->owner_id] ?? null,
                $this->labels($pair->pluck('subjectclass_id')->all()));
        }
    }

    /** @return int[] */
    private function approverIds(): array
    {
        try {
            return User::permission(self::APPROVE)->pluck('id')->all();
        } catch (PermissionDoesNotExist) {
            return [];
        }
    }

    /** Nobody is told about something they did themselves. */
    private function notify(array $userIds, User $actor, string $title, string $body, ?string $url = null): void
    {
        PortalNotifier::toUsers(array_diff(array_filter($userIds), [$actor->id]), $title, $body, $url, 'approval');
    }
}
