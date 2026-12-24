<?php

namespace App\Http\Controllers;

use App\Models\HybridSubject;
use App\Models\Schoolsession;
use App\Models\Schoolterm;
use App\Models\Subject;
use App\Services\HybridSubjects;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Setup of hybrid subjects: which subjects are combined, for which classes,
 * what to divide by and how the report card shows them.
 */
class HybridSubjectController extends Controller
{
    public function __construct()
    {
        $this->middleware('permission:View subject-class', ['only' => ['index', 'show']]);
        $this->middleware('permission:Create subject-class', ['only' => ['store', 'copy']]);
        $this->middleware('permission:Update subject-class', ['only' => ['update', 'recalculate']]);
        $this->middleware('permission:Delete subject-class', ['only' => ['destroy']]);
    }

    public function index(Request $request)
    {
        $sessions = Schoolsession::orderByDesc('id')->get(['id', 'session', 'status']);
        $currentId = (int) ($sessions->firstWhere('status', 'Current')->id ?? $sessions->first()->id ?? 0);
        $sessionId = (int) ($request->get('session_id') ?: $currentId);

        $ready = HybridSubjects::ready();
        $editing = $ready && $request->filled('edit')
            ? HybridSubject::with(['subject', 'sources', 'classes'])->find($request->get('edit')) : null;

        return view('hybridsubject.index', [
            'pagetitle' => 'Hybrid Subjects',
            'ready'     => $ready,
            'sessions'  => $sessions,
            'sessionId' => $sessionId,
            'terms'     => Schoolterm::orderBy('id')->get(['id', 'term']),
            'classes'   => $this->classes(),
            'subjects'  => Subject::orderBy('subject')->get(['id', 'subject', 'subject_code']),
            'hybrids'   => $ready
                ? HybridSubject::with(['subject', 'sources', 'classes'])->where('session_id', $sessionId)->orderBy('id')->get()
                : collect(),
            'counts'    => $ready ? $this->studentCounts() : collect(),
            'editing'   => $editing,
        ]);
    }

    public function store(Request $request)
    {
        return $this->save($request, new HybridSubject(['created_by' => $request->user()->id]));
    }

    public function update(Request $request, HybridSubject $hybrid)
    {
        return $this->save($request, $hybrid);
    }

    /** Every student's source scores beside the hybrid result, one class and term at a time. */
    public function show(Request $request, HybridSubject $hybrid)
    {
        $hybrid->load(['subject', 'sources', 'classes']);
        $names = $this->classes()->keyBy('id');
        $terms = Schoolterm::when($hybrid->term_id, fn ($q) => $q->where('id', $hybrid->term_id))->orderBy('id')->get(['id', 'term']);

        $classId = (int) ($request->get('class_id') ?: $hybrid->classes->first()?->id);
        abort_unless($hybrid->classes->contains('id', $classId), 404);

        $withScores = DB::table('broadsheets as b')->join('subjectclass as sc', 'sc.id', '=', 'b.subjectclass_id')
            ->where('sc.hybrid_subject_id', $hybrid->id)->where('sc.schoolclassid', $classId)->max('b.term_id');
        $termId = (int) ($request->get('term_id') ?: $withScores ?: $terms->first()?->id);

        HybridSubjects::syncClass($classId, $hybrid->session_id, $termId);

        $scores = DB::table('broadsheets as b')->join('broadsheet_records as br', 'br.id', '=', 'b.broadsheet_record_id')
            ->join('studentRegistration as s', 's.id', '=', 'br.student_id')
            ->where('br.schoolclass_id', $classId)->where('br.session_id', $hybrid->session_id)->where('b.term_id', $termId)
            ->whereIn('br.subject_id', $hybrid->sources->pluck('id')->push($hybrid->subject_id))
            ->orderBy('s.lastname')->orderBy('s.firstname')->orderBy('b.id')
            ->get(['br.student_id', 'br.subject_id', 's.admissionNo', 's.firstname', 's.lastname', 'b.total', 'b.grade', 'b.subject_position_class_total as position']);

        return view('hybridsubject.show', [
            'pagetitle' => 'Hybrid Subjects',
            'hybrid'    => $hybrid,
            'session'   => Schoolsession::find($hybrid->session_id),
            'terms'     => $terms,
            'classes'   => $hybrid->classes->map(fn ($c) => $names[$c->id] ?? null)->filter()->values(),
            'classId'   => $classId,
            'termId'    => $termId,
            'students'  => $scores->groupBy('student_id')->map(fn ($g) => (object) [
                'name'   => trim($g[0]->lastname . ' ' . $g[0]->firstname),
                'number' => $g[0]->admissionNo,
                'scores' => $g->keyBy('subject_id'),
            ])->values(),
        ]);
    }

    public function recalculate(HybridSubject $hybrid)
    {
        $students = HybridSubjects::rebuild($hybrid->id);
        return back()->with('success', "Recalculated {$hybrid->subject->subject} for {$students} student(s).");
    }

    public function destroy(HybridSubject $hybrid)
    {
        $name = $hybrid->subject->subject ?? 'Hybrid subject';
        $sessionId = $hybrid->session_id;

        // Clear the calculated results first: they are found through the setup row.
        $hybrid->update(['is_active' => false]);
        HybridSubjects::rebuild($hybrid->id);
        $hybrid->delete();
        HybridSubjects::forget();

        return redirect()->route('hybridsubject.index', ['session_id' => $sessionId])
            ->with('success', "{$name} removed. The combined subjects show separately again and no teacher's score was changed.");
    }

    public function copy(Request $request, HybridSubject $hybrid)
    {
        $data = $request->validate(['session_id' => 'required|integer|exists:schoolsession,id']);
        $sources = $hybrid->sources->pluck('id')->all();
        $classes = $hybrid->classes->pluck('id')->all();
        $this->guardOverlaps($hybrid->subject_id, $sources, $classes, (int) $data['session_id'], $hybrid->term_id, null);

        $copy = $hybrid->replicate();
        DB::transaction(function () use ($copy, $data, $request, $sources, $classes) {
            $copy->fill(['session_id' => $data['session_id'], 'created_by' => $request->user()->id])->save();
            $copy->sources()->sync($sources);
            $copy->classes()->sync($classes);
        });
        HybridSubjects::rebuild($copy->id);

        return redirect()->route('hybridsubject.index', ['session_id' => $copy->session_id])->with('success', 'Hybrid subject copied to this session.');
    }

    // ── helpers ─────────────────────────────────────────────────────────

    protected function save(Request $request, HybridSubject $hybrid)
    {
        $data = $request->validate([
            'name'           => 'required|string|max:190',
            'subject_code'   => 'nullable|string|max:50',
            'session_id'     => 'required|integer|exists:schoolsession,id',
            'term_id'        => 'nullable|integer|exists:schoolterm,id',
            'sources'        => 'required|array|min:2',
            'sources.*'      => 'integer|distinct|exists:subject,id',
            'classes'        => 'required|array|min:1',
            'classes.*'      => 'integer|distinct|exists:schoolclass,id',
            'divisor'        => 'required|numeric|min:1|max:100',
            'report_display' => 'required|in:' . implode(',', array_keys(HybridSubject::DISPLAYS)),
        ], [
            'name.required'    => 'Enter the name of the hybrid subject.',
            'sources.required' => 'Choose the subjects to combine.',
            'sources.min'      => 'Choose at least two subjects to combine.',
            'classes.required' => 'Choose at least one class.',
            'divisor.min'      => 'The number to divide by must be 1 or more.',
        ]);

        $name = trim(preg_replace('/\s+/', ' ', $data['name']));
        $subject = Subject::whereRaw('LOWER(subject) = ?', [mb_strtolower($name)])->first();
        $sources = array_map('intval', $data['sources']);
        $classes = array_map('intval', $data['classes']);
        $termId  = !empty($data['term_id']) ? (int) $data['term_id'] : null;

        if ($subject && in_array($subject->id, $sources, true)) {
            throw ValidationException::withMessages(['name' => "{$subject->subject} is one of the subjects being combined. Give the hybrid subject its own name."]);
        }
        $active = $request->boolean('is_active');
        if ($active) $this->guardOverlaps($subject?->id, $sources, $classes, (int) $data['session_id'], $termId, $hybrid->id);

        DB::transaction(function () use ($hybrid, $subject, $name, $data, $termId, $sources, $classes, $request, $active) {
            $subject ??= Subject::create([
                'subject'      => $name,
                'subject_code' => ($data['subject_code'] ?? null) ?: strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 3)),
                'remark'       => 'Hybrid subject',
            ]);
            $hybrid->fill([
                'subject_id'     => $subject->id,
                'session_id'     => $data['session_id'],
                'term_id'        => $termId,
                'divisor'        => $data['divisor'],
                'show_tag'       => $request->boolean('show_tag'),
                'report_display' => $data['report_display'],
                'is_active'      => $active,
            ])->save();
            $hybrid->sources()->sync($sources);
            $hybrid->classes()->sync($classes);
        });

        $students = HybridSubjects::rebuild($hybrid->id);

        return redirect()->route('hybridsubject.index', ['session_id' => $hybrid->session_id])->with('success', $active
            ? "{$name} saved. Results worked out for {$students} student(s); they update by themselves as teachers enter scores."
            : "{$name} saved but switched off, so the subjects show separately.");
    }

    /** Stops setups that would count a subject twice or clash with scores a teacher enters. */
    protected function guardOverlaps(?int $subjectId, array $sources, array $classes, int $sessionId, ?int $termId, ?int $ignoreId): void
    {
        $classNames = $this->classes()->pluck('name', 'id');
        $list = fn ($ids) => collect($ids)->unique()->map(fn ($id) => $classNames[$id] ?? $id)->sort()->implode(', ');

        HybridSubjects::forget();
        foreach (HybridSubjects::configs() as $other) {
            if ($other->id === $ignoreId || $other->session_id !== $sessionId) continue;
            if ($termId && $other->term_id && $termId !== $other->term_id) continue;
            $shared = array_intersect($classes, $other->classes);
            if (!$shared) continue;

            if ($subjectId === $other->subject_id) {
                throw ValidationException::withMessages(['name' => "{$other->name} is already set up for {$list($shared)}. Edit that one instead."]);
            }
            $clash = array_intersect($sources, $other->sources);
            if ($clash) {
                $names = Subject::whereIn('id', $clash)->orderBy('subject')->pluck('subject')->implode(', ');
                throw ValidationException::withMessages(['sources' => "{$names} is already combined into {$other->name} for {$list($shared)}."]);
            }
            if (in_array($other->subject_id, $sources, true) || ($subjectId && in_array($subjectId, $other->sources, true))) {
                throw ValidationException::withMessages(['sources' => "A hybrid subject cannot be part of another hybrid ({$other->name}, {$list($shared)})."]);
            }
        }

        if (!$subjectId) return;
        $taught = DB::table('subjectclass as sc')->join('subjectteacher as st', 'st.id', '=', 'sc.subjectteacherid')
            ->whereNull('sc.hybrid_subject_id')->where('st.subjectid', $subjectId)->where('st.sessionid', $sessionId)
            ->when($termId, fn ($q) => $q->where('st.termid', $termId))
            ->whereIn('sc.schoolclassid', $classes)->pluck('sc.schoolclassid');
        if ($taught->isNotEmpty()) {
            throw ValidationException::withMessages(['name' => "That subject is already assigned to a teacher in {$list($taught)}. Use another name, or remove the assignment under Assign Class Subject first."]);
        }
    }

    protected function classes(): Collection
    {
        return DB::table('schoolclass as c')->leftJoin('schoolarm as a', 'a.id', '=', 'c.arm')
            ->orderBy('c.schoolclass')->orderBy('a.arm')
            ->get(['c.id', 'c.schoolclass as level', DB::raw("TRIM(CONCAT(COALESCE(c.schoolclass,''), ' ', COALESCE(a.arm,''))) as name")]);
    }

    protected function studentCounts(): Collection
    {
        return DB::table('broadsheets as b')->join('subjectclass as sc', 'sc.id', '=', 'b.subjectclass_id')
            ->join('broadsheet_records as br', 'br.id', '=', 'b.broadsheet_record_id')
            ->whereNotNull('sc.hybrid_subject_id')->groupBy('sc.hybrid_subject_id')
            ->selectRaw('sc.hybrid_subject_id, COUNT(DISTINCT br.student_id) as students')
            ->pluck('students', 'hybrid_subject_id');
    }
}
