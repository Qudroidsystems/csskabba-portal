<?php

namespace App\Http\Middleware;

use App\Support\ScoreEntryAccess;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Guards the teachers' score sheets. The sheet is named by ids in the address
 * and in the posted data, so each one is checked: only the subject teacher, a
 * colleague they gave permission to, or an admin with score entry rights gets
 * through.
 */
class EnsureScoreEntryAccess
{
    /** These read the sheet that was opened last from the session, not the request. */
    private const FROM_SESSION = ['results', 'export', 'mockResults', 'mockExport'];

    /** Removing a student's row is left to the subject teacher. */
    private const OWNER_ONLY = ['destroy', 'mockDestroy'];

    public function handle(Request $request, Closure $next)
    {
        $user   = $request->user();
        $action = $request->route()->getActionMethod();
        $isMock = str_starts_with($action, 'mock');

        $rowIds = $this->rowIds($request);
        if ($rowIds === null) return $this->deny($request, 'Some of the score rows sent are not valid.', 422);

        if (!$this->isScoreAdmin($request)) {
            $sheets = $this->sheetIds($request, $action, $isMock, $rowIds);

            foreach ($sheets as $sheetId) {
                $owner = ScoreEntryAccess::ownerId($sheetId);

                if ($owner !== (int) $user->id) {
                    if (!ScoreEntryAccess::canEnter((int) $user->id, $sheetId)) {
                        return $this->deny($request, 'This score sheet is not assigned to you, or the permission to enter its scores has ended.');
                    }
                    if (in_array($action, self::OWNER_ONLY, true)) {
                        return $this->deny($request, 'Only the subject teacher can remove a student from this score sheet.');
                    }
                }

                // Scores are filed under the subject teacher, never under anyone else.
                $staffId = $request->route('staffid') ?? $request->input('staff_id');
                if ($staffId !== null && (int) $staffId !== $owner) {
                    return $this->deny($request, 'This score sheet belongs to a different subject teacher.');
                }
            }
        }

        $response = $next($request);

        if (!$isMock && !$request->isMethod('GET') && !in_array($action, self::OWNER_ONLY, true)
            && $response instanceof JsonResponse && ($response->getData(true)['success'] ?? false)) {
            ScoreEntryAccess::stamp($rowIds, (int) $user->id);
        }

        return $response;
    }

    private function isScoreAdmin(Request $request): bool
    {
        return $request->user()->can('Update admin-score-entry')
            || ($request->isMethod('GET') && $request->user()->can('View admin-score-entry'));
    }

    /** @return int[]|null  null when an id is not a plain number */
    private function rowIds(Request $request): ?array
    {
        $ids = [$request->route('id'), $request->input('id'), $request->input('broadsheet_id')];
        foreach ((array) $request->input('scores', []) as $row) {
            $ids[] = is_array($row) ? ($row['id'] ?? null) : 'invalid';
        }
        $ids = array_filter($ids, fn ($id) => $id !== null && $id !== '');

        foreach ($ids as $id) {
            if (!is_scalar($id) || !ctype_digit((string) $id)) return null;
        }

        return array_values(array_unique(array_map('intval', $ids)));
    }

    /** @return int[] */
    private function sheetIds(Request $request, string $action, bool $isMock, array $rowIds): array
    {
        $ids = [$request->route('subjectclassid'), $request->input('subjectclass_id')];

        if ($rowIds) {
            // A row without a subject class gives 0, which nobody owns.
            $rows = DB::table($isMock ? 'broadsheetmock' : 'broadsheets')->whereIn('id', $rowIds)->pluck('subjectclass_id');
            foreach ($rows as $id) $ids[] = (int) $id;
        }

        $ids = array_filter($ids, fn ($id) => $id !== null && $id !== '');
        if (!$ids || in_array($action, self::FROM_SESSION, true)) $ids[] = session('subjectclass_id');

        return array_values(array_unique(array_map('intval', array_filter($ids, fn ($id) => $id !== null))));
    }

    private function deny(Request $request, string $message, int $status = 403)
    {
        if ($request->expectsJson() || !$request->isMethod('GET') || str_ends_with(strtolower($request->route()->getActionMethod()), 'results')) {
            return response()->json(['success' => false, 'message' => $message], $status);
        }

        abort($status, $message);
    }
}
