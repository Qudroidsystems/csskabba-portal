<?php

namespace App\Http\Controllers;

use App\Models\ScoreEntryDelegation;
use App\Models\User;
use App\Support\ScoreEntryAccess;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * "Share score entry" on My Result Room: a subject teacher gives a colleague
 * permission to enter scores for their own subject classes, and takes it back.
 */
class ScoreEntryDelegationController extends Controller
{
    /** Staff to choose from, by name. */
    public function staff(Request $request): JsonResponse
    {
        abort_unless(DB::table('subjectteacher')->where('staffid', $request->user()->id)->exists(), 403);

        $request->validate(['q' => 'nullable|string|max:100']);
        $words = preg_split('/\s+/', trim((string) $request->q), -1, PREG_SPLIT_NO_EMPTY);

        $staff = $this->staffQuery()->whereKeyNot($request->user()->id);
        foreach ($words as $word) {
            $staff->where('name', 'like', '%' . addcslashes($word, '%_\\') . '%');
        }

        return response()->json(['success' => true, 'staff' => $staff->orderBy('name')->limit(30)->get(['id', 'name'])]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'delegate_id'       => 'required|integer',
            'subjectclass_ids'  => 'required|array|min:1|max:100',
            'subjectclass_ids.*' => 'integer',
            'expires_on'        => 'nullable|date_format:Y-m-d|after_or_equal:today',
        ], [
            'delegate_id.required'      => 'Please choose a staff member.',
            'subjectclass_ids.required' => 'Please tick at least one subject.',
            'expires_on.after_or_equal' => 'The last day cannot be in the past.',
        ]);

        $ownerId  = (int) $request->user()->id;
        $sheetIds = array_values(array_unique(array_map('intval', $data['subjectclass_ids'])));

        $owned = DB::table('subjectclass as sjc')
            ->join('subjectteacher as st', 'st.id', '=', 'sjc.subjectteacherid')
            ->whereIn('sjc.id', $sheetIds)->where('st.staffid', $ownerId)
            ->distinct()->count('sjc.id');
        if ($owned !== count($sheetIds)) {
            return response()->json(['success' => false, 'message' => 'You can only share subjects that are assigned to you.'], 403);
        }

        $delegate = $this->staffQuery()->whereKeyNot($ownerId)->find($data['delegate_id']);
        if (!$delegate) {
            return response()->json(['success' => false, 'message' => 'Please choose another member of staff.'], 422);
        }

        DB::transaction(function () use ($sheetIds, $ownerId, $delegate, $data) {
            foreach ($sheetIds as $sheetId) {
                ScoreEntryDelegation::updateOrCreate(
                    ['subjectclass_id' => $sheetId, 'owner_id' => $ownerId, 'delegate_id' => $delegate->id, 'revoked_at' => null],
                    ['expires_on' => $data['expires_on'] ?? null]
                );
            }
        });

        return response()->json([
            'success' => true,
            'message' => "{$delegate->name} can now enter scores for " . count($sheetIds) . (count($sheetIds) === 1 ? ' subject.' : ' subjects.'),
            'shares'  => $this->shares($ownerId, $sheetIds),
        ]);
    }

    public function destroy(Request $request, int $delegation): JsonResponse
    {
        $row = ScoreEntryDelegation::where('owner_id', $request->user()->id)->findOrFail($delegation);
        if (!$row->revoked_at) {
            $row->update(['revoked_at' => now(), 'revoked_by' => $request->user()->id]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Permission removed.',
            'shares'  => $this->shares((int) $row->owner_id, [(int) $row->subjectclass_id]),
        ]);
    }

    /** Every requested subject class id with its people, empty lists included. */
    private function shares(int $ownerId, array $sheetIds): array
    {
        $shares = ScoreEntryAccess::sharesFor($ownerId, $sheetIds);

        return array_map(fn ($id) => ['subjectclassid' => $id, 'shared_with' => $shares[$id] ?? []], $sheetIds);
    }

    /** Anyone with a working role; students and parents are left out. */
    private function staffQuery()
    {
        return User::whereHas('roles', fn ($q) => $q->whereNotIn('name', ['Student', 'Parent']));
    }
}
