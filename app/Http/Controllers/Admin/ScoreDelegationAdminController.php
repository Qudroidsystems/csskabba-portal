<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ScoreEntryDelegation;
use App\Models\Schoolsession;
use App\Models\Schoolterm;
use App\Services\ScoreDelegationService;
use App\Support\ListFilter;
use App\Support\ScoreEntryAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Admin side of shared score entry: approve or decline requests, share for a teacher, remove. */
class ScoreDelegationAdminController extends Controller
{
    private const TABS = ['waiting', 'active', 'ended'];

    public function __construct(private ScoreDelegationService $delegations)
    {
        $this->middleware('permission:View score-delegations|Approve score-delegations|Create score-delegations|Delete score-delegations')->only('index');
        $this->middleware('permission:Approve score-delegations')->only(['approve', 'decline']);
        $this->middleware('permission:Create score-delegations')->only(['store', 'people', 'subjects']);
        $this->middleware('permission:Delete score-delegations')->only('destroy');
    }

    public function index(Request $request)
    {
        $request->validate([
            'q' => 'nullable|string|max:100', 'session' => 'nullable|integer', 'term' => 'nullable|integer',
        ]);
        $tab = in_array($request->tab, self::TABS, true) ? $request->tab : 'waiting';

        $rows = $this->tab($tab)
            ->leftJoin('subjectclass as sjc', 'sjc.id', '=', 'score_entry_delegations.subjectclass_id')
            ->leftJoin('subjectteacher as st', 'st.id', '=', 'sjc.subjectteacherid')
            ->leftJoin('subject', 'subject.id', '=', 'sjc.subjectid')
            ->leftJoin('schoolclass', 'schoolclass.id', '=', 'sjc.schoolclassid')
            ->leftJoin('schoolarm', 'schoolarm.id', '=', 'schoolclass.arm')
            ->leftJoin('schoolterm', 'schoolterm.id', '=', 'st.termid')
            ->leftJoin('schoolsession', 'schoolsession.id', '=', 'st.sessionid')
            ->leftJoin('users as owner', 'owner.id', '=', 'score_entry_delegations.owner_id')
            ->leftJoin('users as person', 'person.id', '=', 'score_entry_delegations.delegate_id')
            ->leftJoin('users as decider', 'decider.id', '=', 'score_entry_delegations.decided_by')
            ->leftJoin('users as remover', 'remover.id', '=', 'score_entry_delegations.revoked_by')
            ->when($request->filled('session'), fn ($q) => $q->where('st.sessionid', $request->session))
            ->when($request->filled('term'), fn ($q) => $q->where('st.termid', $request->term));

        ListFilter::search($rows, (string) $request->q, [
            'owner.name', 'person.name', 'subject.subject', 'subject.subject_code', ListFilter::CLASS_LABEL,
        ]);

        $rows = $rows->orderByDesc('score_entry_delegations.id')->select([
            'score_entry_delegations.*', 'subject.subject', 'schoolclass.schoolclass', 'schoolarm.arm',
            'schoolterm.term', 'schoolsession.session', 'owner.name as owner_name', 'person.name as person_name',
            'decider.name as decider_name', 'remover.name as remover_name',
        ])->paginate(25)->withQueryString();

        return view('score-delegations.index', [
            'pagetitle' => 'Shared Score Entry',
            'rows'      => $rows,
            'tab'       => $tab,
            'counts'    => collect(self::TABS)->mapWithKeys(fn ($t) => [$t => $this->tab($t)->count()]),
            'terms'     => Schoolterm::orderBy('id')->get(),
            'sessions'  => Schoolsession::orderByDesc('id')->get(),
        ]);
    }

    public function approve(Request $request)
    {
        [$approved, $skipped] = $this->delegations->approve($request->user(), $this->ids($request));

        $message = $approved === 1 ? '1 request approved.' : "{$approved} requests approved.";
        if ($skipped) {
            $message .= " {$skipped} could not be approved because it was already handled, has expired, or the subject now has a different teacher.";
        }

        return back()->with($approved ? 'success' : 'error', $message);
    }

    public function decline(Request $request)
    {
        $ids = $this->ids($request);
        $request->validate(['reason' => 'nullable|string|max:500']);
        $declined = $this->delegations->decline($request->user(), $ids, $request->reason);

        return back()->with($declined ? 'success' : 'error',
            $declined ? ($declined === 1 ? '1 request declined.' : "{$declined} requests declined.") : 'These requests were already handled.');
    }

    public function destroy(Request $request, ScoreEntryDelegation $delegation)
    {
        $this->delegations->revoke($request->user(), $delegation);

        return back()->with('success', 'Permission removed.');
    }

    /** Share a teacher's subjects for them. */
    public function store(Request $request)
    {
        $data = $request->validate([
            'owner_id'          => 'required|integer',
            'delegate_id'       => 'required|integer|different:owner_id',
            'subjectclass_ids'  => 'required|array|min:1|max:100',
            'subjectclass_ids.*' => 'integer',
            'expires_on'        => 'nullable|date_format:Y-m-d|after_or_equal:today',
        ], [
            'owner_id.required'         => 'Please choose the subject teacher.',
            'delegate_id.required'      => 'Please choose who will enter the scores.',
            'delegate_id.different'     => 'Please choose someone other than the subject teacher.',
            'subjectclass_ids.required' => 'Please tick at least one subject.',
            'expires_on.after_or_equal' => 'The last day cannot be in the past.',
        ]);

        $sheetIds = array_values(array_unique(array_map('intval', $data['subjectclass_ids'])));
        foreach ($sheetIds as $sheetId) {
            if (ScoreEntryAccess::ownerId($sheetId) !== (int) $data['owner_id']) {
                return response()->json(['success' => false, 'message' => 'One of these subjects is no longer assigned to that teacher. Please choose again.'], 422);
            }
        }

        $delegate = ScoreDelegationService::staffQuery()->find($data['delegate_id']);
        if (!$delegate) {
            return response()->json(['success' => false, 'message' => 'Please choose a member of staff.'], 422);
        }

        $waiting = $this->delegations->share($request->user(), (int) $data['owner_id'], $sheetIds, $delegate, $data['expires_on'] ?? null);
        $message = $waiting ? 'Request saved. It works once someone with approval rights approves it.' : "{$delegate->name} can now enter these scores.";
        session()->flash('success', $message);

        return response()->json(['success' => true, 'message' => $message, 'tab' => $waiting ? 'waiting' : 'active']);
    }

    /** Staff by name; with teachers=1, only those with subjects in the term. */
    public function people(Request $request)
    {
        $request->validate(['q' => 'nullable|string|max:100', 'teachers' => 'nullable|boolean', 'term' => 'nullable|integer', 'session' => 'nullable|integer']);

        $people = $request->boolean('teachers')
            ? \App\Models\User::whereIn('id', DB::table('subjectteacher')->where('termid', $request->term)->where('sessionid', $request->session)->select('staffid'))
            : ScoreDelegationService::staffQuery();
        ListFilter::search($people, (string) $request->q, ['users.name']);

        return response()->json(['people' => $people->orderBy('name')->limit(30)->get(['id', 'name'])]);
    }

    /** A teacher's subject classes in one term. */
    public function subjects(Request $request)
    {
        $request->validate(['teacher' => 'required|integer', 'term' => 'required|integer', 'session' => 'required|integer']);

        return response()->json(['subjects' => DB::table('subjectclass as sjc')
            ->join('subjectteacher as st', 'st.id', '=', 'sjc.subjectteacherid')
            ->join('subject as s', 's.id', '=', 'sjc.subjectid')
            ->leftJoin('schoolclass as c', 'c.id', '=', 'sjc.schoolclassid')
            ->leftJoin('schoolarm as a', 'a.id', '=', 'c.arm')
            ->where(['st.staffid' => $request->teacher, 'st.termid' => $request->term, 'st.sessionid' => $request->session])
            ->orderBy('s.subject')->orderBy('c.schoolclass')->orderBy('a.arm')
            ->get(['sjc.id', 's.subject', 'c.schoolclass', 'a.arm'])
            ->map(fn ($r) => ['id' => (int) $r->id, 'label' => $r->subject . ', ' . trim("{$r->schoolclass} {$r->arm}")])]);
    }

    private function tab(string $tab)
    {
        $query = ScoreEntryDelegation::query();

        return match ($tab) {
            'waiting' => $query->live()->where('score_entry_delegations.status', ScoreEntryDelegation::PENDING),
            'active'  => $query->active(),
            'ended'   => $query->whereNotIn('score_entry_delegations.id', ScoreEntryDelegation::live()->select('score_entry_delegations.id')),
        };
    }

    /** @return int[] */
    private function ids(Request $request): array
    {
        $request->validate(['ids' => 'required|array|min:1|max:200', 'ids.*' => 'integer'], ['ids.required' => 'Please tick at least one request.']);

        return array_values(array_unique(array_map('intval', $request->ids)));
    }
}
