<?php

namespace App\Support;

use App\Models\ScoreEntryDelegation;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who may enter scores for a subject class: its subject teacher, and any staff
 * member an admin has approved to enter them for that teacher. Used by the portal's score
 * sheets and by the mobile API.
 *
 * Scores always stay in the subject teacher's name (broadsheets.staff_id), so
 * nothing about results, positions or vetting changes when a colleague types
 * them in. The person who saved them is kept in last_modified_by.
 */
class ScoreEntryAccess
{
    /** The current subject teacher of a subject class. */
    public static function ownerId(int $subjectclassId): ?int
    {
        $id = DB::table('subjectclass as sjc')
            ->join('subjectteacher as st', 'st.id', '=', 'sjc.subjectteacherid')
            ->where('sjc.id', $subjectclassId)
            ->value('st.staffid');

        return $id === null ? null : (int) $id;
    }

    public static function canEnter(int $userId, int $subjectclassId): bool
    {
        return self::ownerId($subjectclassId) === $userId
            || in_array($subjectclassId, self::sharedWith($userId), true);
    }

    /**
     * Subject class ids other teachers have shared with this user. A permission
     * stops counting once the subject is reassigned to a different teacher.
     *
     * @return int[]
     */
    public static function sharedWith(int $userId): array
    {
        return self::query(fn () => ScoreEntryDelegation::active()
            ->join('subjectclass as sjc', 'sjc.id', '=', 'score_entry_delegations.subjectclass_id')
            ->join('subjectteacher as st', 'st.id', '=', 'sjc.subjectteacherid')
            ->whereColumn('st.staffid', 'score_entry_delegations.owner_id')
            ->where('score_entry_delegations.delegate_id', $userId)
            ->distinct()
            ->pluck('sjc.id')->map(fn ($id) => (int) $id)->all(), []);
    }

    /**
     * The people an owner has shared with, approved or still waiting for an
     * admin, grouped by subject class id.
     *
     * @param  int[]  $subjectclassIds
     */
    public static function sharesFor(int $ownerId, array $subjectclassIds): Collection
    {
        if (!$subjectclassIds) return collect();

        return self::query(fn () => ScoreEntryDelegation::live()->with('delegate:id,name')
            ->where('owner_id', $ownerId)
            ->whereIn('subjectclass_id', $subjectclassIds)
            ->orderBy('id')->get()
            ->groupBy('subjectclass_id')
            ->map(fn ($rows) => $rows->map(fn ($d) => [
                'id'         => (int) $d->id,
                'name'       => $d->delegate->name ?? 'Former staff member',
                'expires_on' => $d->expires_on?->format('j M Y'),
                'pending'    => $d->status === ScoreEntryDelegation::PENDING,
            ])->values()), collect());
    }

    /**
     * Record who last saved these terminal score rows.
     *
     * @param  int[]  $broadsheetIds
     */
    public static function stamp(array $broadsheetIds, int $userId): void
    {
        if (!$broadsheetIds) return;

        DB::table('broadsheets')->whereIn('id', $broadsheetIds)
            ->update(['last_modified_by' => $userId, 'last_modified_at' => now()]);
    }

    /** Score entry must keep working for teachers if the files are uploaded before the migrations run. */
    private static function query(callable $callback, mixed $default): mixed
    {
        try {
            return $callback();
        } catch (QueryException $e) {
            if (in_array($e->getCode(), ['42S02', '42S22'], true)) return $default; // table or column not there yet

            throw $e;
        }
    }
}
