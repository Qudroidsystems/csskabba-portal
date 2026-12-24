<?php

namespace App\Services;

use App\Models\HybridSubject;
use App\Models\Schoolclass;
use App\Models\Schoolterm;
use App\Services\Results\ResultDisplay;
use App\Support\Ranking;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Hybrid subjects (e.g. Prevocational Studies = (Home Economics + Agric.) / 2).
 *
 * Teachers keep entering scores in their own subjects (the "sources"). This
 * service adds up each student's source scores, divides by the number the admin
 * chose and stores the answer as an ordinary broadsheet row for the hybrid
 * subject, so positions, brought-forward, grades and report cards treat it like
 * any other subject. Source rows are never changed.
 *
 *  - Anything that totals, averages or prints subjects uses the query macro
 *    ->withoutHybridSources() so source subjects are not counted twice.
 *  - Saving a source score marks the class for recalculation, which runs at the
 *    end of the request (see AppServiceProvider). Report pages also call
 *    syncClass() first, which covers bulk and database-level changes.
 *  - The rows behind a hybrid carry hybrid_subject_id on subjectclass and
 *    subjectteacher; the models hide them so nobody can enter scores in them.
 */
class HybridSubjects
{
    protected static ?bool $ready = null;
    protected static ?Collection $configs = null;
    protected static ?array $hybridClassIds = null;

    /** Rows waiting for recalculation: broadsheet ids, record|term pairs and class|session pairs. */
    protected static array $dirty = ['broadsheets' => [], 'records' => [], 'classes' => []];

    /** Class|session|term already checked in this request. */
    protected static array $synced = [];

    // =========================================================================
    // SETUP LOOKUPS
    // =========================================================================

    /** False until the migration has run, so the portal keeps working before it. */
    public static function ready(): bool
    {
        if (self::$ready === null) {
            try {
                self::$ready = Schema::hasTable('hybrid_subject_classes');
            } catch (\Throwable $e) {
                return false;
            }
        }
        return self::$ready;
    }

    /** Active hybrids as light objects: id, subject_id, sources[], classes[], ... */
    public static function configs(): Collection
    {
        if (self::$configs !== null) return self::$configs;
        if (!self::ready()) return collect();

        $rows = DB::table('hybrid_subjects as h')->join('subject as s', 's.id', '=', 'h.subject_id')
            ->where('h.is_active', 1)->orderBy('h.id')->get(['h.*', 's.subject as name']);
        if ($rows->isEmpty()) return self::$configs = collect();

        $sources = DB::table('hybrid_subject_sources')->get()->groupBy('hybrid_subject_id');
        $classes = DB::table('hybrid_subject_classes')->get()->groupBy('hybrid_subject_id');

        return self::$configs = $rows->map(fn ($h) => (object) [
            'id'             => (int) $h->id,
            'subject_id'     => (int) $h->subject_id,
            'name'           => $h->name,
            'session_id'     => (int) $h->session_id,
            'term_id'        => $h->term_id === null ? null : (int) $h->term_id,
            'divisor'        => (float) $h->divisor > 0 ? (float) $h->divisor : 1.0,
            'show_tag'       => (bool) $h->show_tag,
            'report_display' => $h->report_display,
            'sources'        => ($sources[$h->id] ?? collect())->pluck('subject_id')->map(fn ($v) => (int) $v)->all(),
            'classes'        => ($classes[$h->id] ?? collect())->pluck('schoolclass_id')->map(fn ($v) => (int) $v)->all(),
        ]);
    }

    /** Hybrids that apply to one class, session and (optionally) term. */
    public static function forClass(int $classId, int $sessionId, ?int $termId = null): Collection
    {
        return self::configs()->filter(fn ($h) => $h->session_id === $sessionId
            && in_array($classId, $h->classes, true)
            && ($termId === null || $h->term_id === null || $h->term_id === $termId))->values();
    }

    public static function forget(): void
    {
        self::$ready = null;
        self::$configs = null;
        self::$hybridClassIds = null;
        self::$synced = [];
    }

    // =========================================================================
    // READING RESULTS
    // =========================================================================

    /**
     * Leaves out broadsheet rows whose subject is combined into a hybrid for
     * that class, session and term. Use on every query that counts, totals or
     * prints subjects. $b and $br are the table names or aliases in the query;
     * pass null for $br when the query does not join broadsheet_records.
     */
    public static function excludeSources($query, string $b = 'broadsheets', ?string $br = 'broadsheet_records')
    {
        if (self::configs()->isEmpty()) return $query;

        return $query->whereNotExists(function ($q) use ($b, $br) {
            $q->select(DB::raw(1))->from('hybrid_subjects as hyb');
            if ($br === null) {
                $br = 'hyb_br';
                $q->join('broadsheet_records as hyb_br', 'hyb_br.session_id', '=', 'hyb.session_id')
                    ->whereColumn('hyb_br.id', "$b.broadsheet_record_id");
            }
            $q
                ->join('hybrid_subject_sources as hyb_s', 'hyb_s.hybrid_subject_id', '=', 'hyb.id')
                ->join('hybrid_subject_classes as hyb_c', 'hyb_c.hybrid_subject_id', '=', 'hyb.id')
                ->where('hyb.is_active', 1)
                ->whereColumn('hyb.session_id', "$br.session_id")
                ->whereColumn('hyb_s.subject_id', "$br.subject_id")
                ->whereColumn('hyb_c.schoolclass_id', "$br.schoolclass_id")
                ->where(fn ($t) => $t->whereNull('hyb.term_id')->orWhereColumn('hyb.term_id', "$b.term_id"));
        });
    }

    /** Leaves out the hybrid's own rows, for reports about what teachers taught. */
    public static function excludeHybrids($query, string $b = 'broadsheets')
    {
        if (self::configs()->isEmpty()) return $query;

        return $query->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('subjectclass as hyb_sc')
            ->whereColumn('hyb_sc.id', "$b.subjectclass_id")->whereNotNull('hyb_sc.hybrid_subject_id'));
    }

    /**
     * Swaps source subjects for their hybrid, so a rule such as "Home Economics
     * is compulsory" is judged on the hybrid that replaced it.
     */
    public static function mapSubjectId($subjectId, $classId, $sessionId, $termId)
    {
        foreach (self::forClass((int) $classId, (int) $sessionId, (int) $termId) as $h) {
            if (in_array((int) $subjectId, $h->sources, true)) return $h->subject_id;
        }
        return $subjectId;
    }

    public static function mapSubjectIds(array $subjectIds, $classId, $sessionId, $termId): array
    {
        return array_values(array_unique(array_map(
            fn ($id) => self::mapSubjectId($id, $classId, $sessionId, $termId), $subjectIds
        )));
    }

    /**
     * The same for one list that covers several arms. When only some arms
     * combine the subject, no single rule fits all of them, so it is left out.
     */
    public static function mapSubjectIdsForClasses(array $subjectIds, array $classIds, $sessionId, $termId = null): array
    {
        $out = [];
        foreach ($subjectIds as $id) {
            $mapped = array_unique(array_map(fn ($c) => (int) self::mapSubjectId($id, $c, $sessionId, $termId), $classIds ?: [0]));
            if (count($mapped) === 1) $out[] = reset($mapped);
        }
        return array_values(array_unique($out));
    }

    /** Compulsory-subject rows (subjectId, min_grade) pointed at the hybrid, one row per subject. */
    public static function mapCompulsory(Collection $rows, $classId, $sessionId, $termId): Collection
    {
        if (self::forClass((int) $classId, (int) $sessionId, (int) $termId)->isEmpty()) return $rows;

        foreach ($rows as $row) {
            $id = self::mapSubjectId($row->subjectId, $classId, $sessionId, $termId);
            if ((int) $id === (int) $row->subjectId) continue;
            $row->subjectId = $id;
            if ($row instanceof \Illuminate\Database\Eloquent\Model) $row->unsetRelation('subject');
        }
        return $rows->sortByDesc(fn ($r) => !empty($r->min_grade))->unique('subjectId')->values();
    }

    /** Promotion rules that name a combined subject, pointed at the hybrid. */
    public static function mapRules(array $rules, $classId, $sessionId, $termId): array
    {
        foreach ($rules as &$rule) {
            foreach ($rule['compulsory_section']['subjects'] ?? [] as $i => $s) {
                if (empty($s['subject_id'])) continue;
                $rule['compulsory_section']['subjects'][$i]['subject_id'] = self::mapSubjectId($s['subject_id'], $classId, $sessionId, $termId);
            }
        }
        return $rules;
    }

    /** Subjects a class's results show, with combined subjects counted as their hybrid. */
    public static function countSubjects(iterable $subjectIds, $classId, $sessionId, $termId = null): int
    {
        return count(self::mapSubjectIds(collect($subjectIds)->map(fn ($v) => (int) $v)->all(), $classId, $sessionId, $termId));
    }

    /** Hybrid subjects left over from another session or term, which this one does not use. */
    protected static function unusedHybrids(array $classIds, array $activeIds): array
    {
        if (!self::ready()) return [];
        $ids = DB::table('subjectclass')->whereIn('schoolclassid', $classIds)->whereNotNull('hybrid_subject_id')
            ->distinct()->pluck('subjectid')->map(fn ($v) => (int) $v)->diff($activeIds);
        if ($ids->isEmpty()) return [];
        $taught = DB::table('subjectclass')->whereIn('schoolclassid', $classIds)->whereNull('hybrid_subject_id')
            ->whereIn('subjectid', $ids)->distinct()->pluck('subjectid')->map(fn ($v) => (int) $v);
        return $ids->diff($taught)->flip()->all();
    }

    /** Same as broadsheetSubjects() for a list of {id, subject}: drops combined subjects and sets ->is_hybrid. */
    public static function classSubjects(Collection $subjects, $classId, $sessionId, $termId): Collection
    {
        $configs = self::forClass((int) $classId, (int) $sessionId, (int) $termId);
        $hidden = array_fill_keys($configs->pluck('sources')->flatten()->all(), true)
            + self::unusedHybrids([(int) $classId], $configs->pluck('subject_id')->all());
        $tagged = $configs->where('show_tag', true)->pluck('subject_id')->flip();

        return $subjects->reject(fn ($s) => isset($hidden[(int) $s->id]))
            ->each(function ($s) use ($tagged) { $s->is_hybrid = isset($tagged[(int) $s->id]); })->values();
    }

    /** Adds "(Hybrid)" to subject_name on rows from several classes or terms, such as a transcript. */
    public static function labelRows(Collection $rows): Collection
    {
        if (self::configs()->isEmpty()) return $rows;
        return $rows->each(function ($r) {
            foreach (self::forClass((int) $r->schoolclass_id, (int) $r->session_id, (int) $r->term_id) as $h) {
                if ($h->show_tag && $h->subject_id === (int) $r->subject_id) $r->subject_name .= ' (Hybrid)';
            }
        });
    }

    /**
     * Prepares a broadsheet's subject columns: drops subjects combined in every
     * class shown and labels the hybrids. $subjects is [subject_id => [...]].
     */
    public static function broadsheetSubjects(array $subjects, array $classIds, $sessionId, $termId): array
    {
        $perClass = $active = [];
        foreach ($classIds as $classId) {
            $found = [];
            foreach (self::forClass((int) $classId, (int) $sessionId, (int) $termId) as $h) {
                foreach ($h->sources as $id) $found[$id] = true;
                $active[] = $h->subject_id;
                if ($h->show_tag && isset($subjects[$h->subject_id]['subject_name'])
                    && !str_ends_with($subjects[$h->subject_id]['subject_name'], '(Hybrid)')) {
                    $subjects[$h->subject_id]['subject_name'] .= ' (Hybrid)';
                }
            }
            $perClass[] = $found;
        }
        $hidden = count($perClass) > 1 ? array_intersect_key(...$perClass) : ($perClass[0] ?? []);

        return array_diff_key($subjects, $hidden, self::unusedHybrids($classIds, $active));
    }

    /**
     * How each subject on one student's result relates to a hybrid.
     *
     * hybrids: [hybrid subject_id => tag, display, divisor, parts[{subject_id, subject, total, grade}]]
     * sources: [source subject_id => ['hybrid_id' => subject_id, 'hybrid' => name]]
     */
    public static function describe(int $studentId, int $classId, int $sessionId, int $termId): array
    {
        $out = ['hybrids' => [], 'sources' => []];
        $configs = self::forClass($classId, $sessionId, $termId);
        if ($configs->isEmpty()) return $out;

        $rows = DB::table('broadsheets as b')->join('broadsheet_records as br', 'br.id', '=', 'b.broadsheet_record_id')
            ->join('subject as s', 's.id', '=', 'br.subject_id')
            ->where('br.student_id', $studentId)->where('br.session_id', $sessionId)
            ->where('br.schoolclass_id', $classId)->where('b.term_id', $termId)
            ->whereIn('br.subject_id', $configs->pluck('sources')->flatten()->unique()->values()->all())
            ->orderBy('b.id')->get(['br.subject_id', 's.subject', 'b.total', 'b.grade'])->keyBy('subject_id');

        foreach ($configs as $h) {
            $parts = $rows->only($h->sources)->sortBy('subject')->map(fn ($r) => (object) [
                'subject_id' => (int) $r->subject_id,
                'subject'    => $r->subject,
                'total'      => round((float) $r->total, 1),
                'grade'      => $r->grade,
            ])->values();

            $out['hybrids'][$h->subject_id] = (object) [
                'name'    => $h->name,
                'tag'     => $h->show_tag,
                'display' => $h->report_display,
                'divisor' => $h->divisor,
                'parts'   => $parts,
                'formula' => '(' . $parts->map(fn ($p) => $p->subject . ' ' . self::plain($p->total))->implode(' + ')
                    . ') ÷ ' . self::plain($h->divisor),
            ];
            foreach ($h->sources as $id) {
                $out['sources'][$id] = ['hybrid_id' => $h->subject_id, 'hybrid' => $h->name];
            }
        }
        return $out;
    }

    /** Adds ->hybrid (or null) to each score, for the report-card views. */
    public static function decorate($scores, $studentId, $classId, $sessionId, $termId)
    {
        $info = self::describe((int) $studentId, (int) $classId, (int) $sessionId, (int) $termId);
        foreach ($scores as $score) {
            $score->hybrid = $info['hybrids'][(int) $score->subject_id] ?? null;
        }
        return $scores;
    }

    /**
     * Marks the rows of a result list and puts each combined subject directly
     * under its hybrid. Rows gain is_hybrid, hybrid_formula and combined_into.
     */
    public static function arrange(Collection $rows, array $info, callable $subjectId, callable $mark): Collection
    {
        $order = $rows->values();
        $children = $order->filter(fn ($r) => isset($info['sources'][$subjectId($r)]))
            ->groupBy(fn ($r) => $info['sources'][$subjectId($r)]['hybrid_id']);
        $present = $order->map($subjectId)->flip();

        $out = collect();
        foreach ($order as $row) {
            $id = $subjectId($row);
            $source = $info['sources'][$id] ?? null;
            if ($source && isset($present[$source['hybrid_id']])) continue;

            $hybrid = $info['hybrids'][$id] ?? null;
            $out->push($mark($row, $hybrid, null));
            if ($hybrid) {
                foreach ($children[$id] ?? [] as $child) $out->push($mark($child, null, $hybrid->name));
            }
        }
        return $out;
    }

    /** Whether a subjectclass row is a hybrid's own, where scores are calculated and never typed in. */
    public static function isHybridClass($subjectclassId): bool
    {
        if (!$subjectclassId || !self::ready()) return false;
        self::$hybridClassIds ??= DB::table('subjectclass')->whereNotNull('hybrid_subject_id')->pluck('id')->flip()->all();
        return isset(self::$hybridClassIds[$subjectclassId]);
    }

    /** Whether a subject is combined into a hybrid for this class and term. */
    public static function isCombined($subjectId, $classId, $sessionId, $termId): bool
    {
        return self::forClass((int) $classId, (int) $sessionId, (int) $termId)
            ->contains(fn ($h) => in_array((int) $subjectId, $h->sources, true));
    }

    /** Name for places that can only show text, such as the mobile apps. */
    public static function displayName(string $name, bool $isHybrid, ?string $combinedInto): string
    {
        if ($isHybrid) return "$name (Hybrid)";
        return $combinedInto ? "$name (part of $combinedInto)" : $name;
    }

    /**
     * Adds a student's hybrids to their list of registered subjects, which only
     * holds the subjects teachers take. $onlyHybrids also drops the combined
     * ones, for printed reports.
     */
    public static function withHybrids(Collection $registered, $classId, $sessionId, $termId, bool $onlyHybrids = false): Collection
    {
        foreach (self::forClass((int) $classId, (int) $sessionId, (int) $termId) as $h) {
            if (!$registered->contains(fn ($s) => in_array((int) $s->subject_id, $h->sources, true))) continue;
            if ($onlyHybrids) $registered = $registered->reject(fn ($s) => in_array((int) $s->subject_id, $h->sources, true));
            $registered = $registered->push((object) [
                'subject_id'   => $h->subject_id,
                'subject_name' => $h->name,
                'subject_code' => DB::table('subject')->where('id', $h->subject_id)->value('subject_code'),
            ]);
        }
        return $registered->values();
    }

    public static function plain($n): string
    {
        return rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.');
    }

    // =========================================================================
    // KEEPING RESULTS UP TO DATE
    // =========================================================================

    public static function touchBroadsheet($broadsheetId): void
    {
        if ($broadsheetId && self::configs()->isNotEmpty()) self::$dirty['broadsheets'][(int) $broadsheetId] = true;
    }

    public static function touchRecord($recordId, $termId): void
    {
        if ($recordId && self::configs()->isNotEmpty()) self::$dirty['records'][$recordId . '|' . $termId] = true;
    }

    /** For bulk changes that do not go through the models. */
    public static function touchClass($classId, $sessionId): void
    {
        if ($classId && self::configs()->isNotEmpty()) self::$dirty['classes'][(int) $classId . '|' . (int) $sessionId] = true;
    }

    /** Recalculates everything touched so far. Runs at the end of a request, command or job. */
    public static function flush(): void
    {
        $dirty = self::$dirty;
        self::$dirty = ['broadsheets' => [], 'records' => [], 'classes' => []];
        if (!array_filter($dirty)) return;

        $jobs = [];
        $add = function ($classId, $sessionId, $termId, $subjectId) use (&$jobs) {
            foreach (self::forClass((int) $classId, (int) $sessionId, $termId) as $h) {
                if ($subjectId === null || in_array((int) $subjectId, $h->sources, true)) {
                    $jobs[$h->id . '|' . $classId] = min($jobs[$h->id . '|' . $classId] ?? PHP_INT_MAX, (int) $termId);
                }
            }
        };

        foreach (array_chunk(array_keys($dirty['broadsheets']), 500) as $ids) {
            DB::table('broadsheets as b')->join('broadsheet_records as br', 'br.id', '=', 'b.broadsheet_record_id')
                ->whereIn('b.id', $ids)->distinct()
                ->get(['br.schoolclass_id', 'br.session_id', 'br.subject_id', 'b.term_id'])
                ->each(fn ($r) => $add($r->schoolclass_id, $r->session_id, (int) $r->term_id, $r->subject_id));
        }
        foreach (array_keys($dirty['records']) as $key) {
            [$recordId, $termId] = explode('|', $key);
            $r = DB::table('broadsheet_records')->where('id', $recordId)->first();
            if ($r) $add($r->schoolclass_id, $r->session_id, (int) $termId, $r->subject_id);
        }
        foreach (array_keys($dirty['classes']) as $key) {
            [$classId, $sessionId] = explode('|', $key);
            $add($classId, $sessionId, null, null);
        }

        $byId = self::configs()->keyBy('id');
        foreach ($jobs as $key => $fromTerm) {
            [$hybridId, $classId] = explode('|', $key);
            try {
                self::syncHybridClass($byId[(int) $hybridId], (int) $classId, $fromTerm);
            } catch (\Throwable $e) {
                report($e); // the next report view tries again
            }
        }
    }

    /**
     * Makes sure one class's hybrid results match the source scores. Cheap when
     * nothing changed; writes only the rows that differ.
     */
    public static function syncClass($classId, $sessionId, $termId = null): void
    {
        foreach (self::forClass((int) $classId, (int) $sessionId, $termId ? (int) $termId : null) as $h) {
            $key = "$h->id|$classId|$termId";
            if (isset(self::$synced[$key])) continue;
            self::$synced[$key] = true;
            try {
                self::syncHybridClass($h, (int) $classId, 0, $termId ? (int) $termId : null);
            } catch (\Throwable $e) {
                report($e);
            }
        }
    }

    /** Brings one student's results up to date before their portal shows them. */
    public static function syncStudent(int $studentId): void
    {
        if (self::configs()->isEmpty()) return;
        DB::table('broadsheet_records')->where('student_id', $studentId)->distinct()
            ->get(['schoolclass_id', 'session_id'])
            ->each(fn ($r) => self::syncClass($r->schoolclass_id, $r->session_id));
    }

    public static function syncClasses(iterable $classIds, $sessionId, $termId = null): void
    {
        foreach ($classIds as $classId) self::syncClass($classId, $sessionId, $termId);
    }

    /**
     * Rebuilds a hybrid after its setup changed: removes results for classes,
     * terms or a subject it no longer covers, then recalculates the rest.
     *
     * @return int students with a hybrid result
     */
    public static function rebuild(int $hybridId): int
    {
        self::forget();
        $h = self::configs()->firstWhere('id', $hybridId);

        $stale = DB::table('subjectclass')->where('hybrid_subject_id', $hybridId);
        if ($h) {
            $stale->where(fn ($q) => $q->whereNotIn('schoolclassid', $h->classes)
                ->orWhere('subjectid', '<>', $h->subject_id)
                ->orWhere('session', '<>', (string) $h->session_id)
                ->when($h->term_id, fn ($q2) => $q2->orWhere('termid', '<>', (string) $h->term_id)));
        }
        self::removeAssignments($stale->pluck('id')->all());
        if (!$h) return 0;

        foreach ($h->classes as $classId) self::syncHybridClass($h, $classId, 0, null, true);

        return DB::table('broadsheets as b')->join('subjectclass as sc', 'sc.id', '=', 'b.subjectclass_id')
            ->join('broadsheet_records as br', 'br.id', '=', 'b.broadsheet_record_id')
            ->where('sc.hybrid_subject_id', $hybridId)->distinct()->count('br.student_id');
    }

    /** Deletes a hybrid's calculated rows only; $ids must be its own subjectclass rows. */
    protected static function removeAssignments(array $ids): void
    {
        $ids = DB::table('subjectclass')->whereIn('id', $ids)->whereNotNull('hybrid_subject_id')->pluck('id')->all();
        if (!$ids) return;

        DB::transaction(function () use ($ids) {
            self::deleteRows(DB::table('broadsheets')->whereIn('subjectclass_id', $ids)->pluck('id')->all());
            DB::table('subjectRegistrationStatus')->whereIn('subjectclassid', $ids)->delete();
            $teacherIds = DB::table('subjectclass')->whereIn('id', $ids)->pluck('subjectteacherid')->unique()->all();
            DB::table('subjectclass')->whereIn('id', $ids)->delete();
            DB::table('subjectteacher')->whereIn('id', $teacherIds)->whereNotNull('hybrid_subject_id')
                ->whereNotIn('id', DB::table('subjectclass')->select('subjectteacherid'))->delete();
        });
    }

    protected static function deleteRows(array $broadsheetIds): void
    {
        foreach (array_chunk($broadsheetIds, 500) as $ids) {
            $records = DB::table('broadsheets')->whereIn('id', $ids)->pluck('broadsheet_record_id')->unique()->all();
            DB::table('broadsheet_assessment_scores')->whereIn('broadsheet_id', $ids)->delete();
            DB::table('broadsheet_sub_assessment_scores')->whereIn('broadsheet_id', $ids)->delete();
            DB::table('subjectRegistrationStatus')->whereIn('broadsheetid', $ids)->delete();
            DB::table('broadsheets')->whereIn('id', $ids)->delete();
            DB::table('broadsheet_records')->whereIn('id', $records)
                ->whereNotIn('id', DB::table('broadsheets')->select('broadsheet_record_id')->whereIn('broadsheet_record_id', $records))
                ->delete();
        }
    }

    /**
     * One hybrid in one class. Later terms follow an earlier one because their
     * brought-forward comes from it.
     */
    protected static function syncHybridClass(object $h, int $classId, int $fromTerm = 0, ?int $onlyTerm = null, bool $force = false): void
    {
        $lock = Cache::lock("hybrid-subject-$h->id-$classId", 60);
        if (!$lock->block(15)) return;

        try {
            $terms = $h->term_id ? [$h->term_id] : Schoolterm::orderBy('id')->pluck('id')->map(fn ($v) => (int) $v)->all();
            foreach ($terms as $termId) {
                if ($termId < $fromTerm || ($onlyTerm && $termId !== $onlyTerm)) continue;
                $changed = DB::transaction(fn () => self::syncTerm($h, $classId, $termId));
                if ($changed || $force) self::rank($h, $classId, $termId);
            }
        } finally {
            $lock->release();
        }
    }

    /** @return bool whether any stored value changed */
    protected static function syncTerm(object $h, int $classId, int $termId): bool
    {
        $fixed = ResultDisplay::scoreModel() === 'fixed'; // CA1-CA3 + exam, or the class's own assessments
        $columns = ['b.*', 'br.student_id', 'br.subject_id'];

        $base = fn () => DB::table('broadsheets as b')
            ->join('broadsheet_records as br', 'br.id', '=', 'b.broadsheet_record_id')
            ->where('br.schoolclass_id', $classId)->where('br.session_id', $h->session_id);

        // The newest row wins if a sheet was ever duplicated.
        $sources = $base()->where('b.term_id', $termId)->whereIn('br.subject_id', $h->sources)
            ->orderBy('b.id')->get($columns)->groupBy('student_id')->map(fn ($g) => $g->keyBy('subject_id'));

        $assignment = DB::table('subjectclass')->where('hybrid_subject_id', $h->id)
            ->where('schoolclassid', $classId)->where('termid', (string) $termId)->orderBy('id')->first();

        if ($sources->isEmpty()) {
            if (!$assignment) return false;
            self::removeAssignments([$assignment->id]);
            return true;
        }
        $assignmentId = $assignment->id ?? self::createAssignment($h, $classId, $termId);

        $current = $base()->where('b.subjectclass_id', $assignmentId)->orderBy('b.id')->get($columns)->keyBy('student_id');
        $previous = $termId > 1
            ? $base()->where('b.term_id', $termId - 1)->whereIn('br.subject_id', array_merge($h->sources, [$h->subject_id]))
                ->orderBy('b.id')->get(['br.student_id', 'br.subject_id', 'b.cum', 'b.total'])
                ->groupBy('student_id')->map(fn ($g) => $g->keyBy('subject_id'))
            : collect();

        $category = self::gradeCategory($classId);
        $parts = self::partScores($sources, $fixed);
        $changed = false;
        $now = now();

        $gone = $current->reject(fn ($row, $studentId) => $sources->has($studentId));
        if ($gone->isNotEmpty()) {
            self::deleteRows($gone->pluck('id')->all());
            $changed = true;
        }

        foreach ($sources as $studentId => $rows) {
            $values = ['staff_id' => null];

            if ($fixed) {
                foreach (['ca1', 'ca2', 'ca3', 'exam'] as $f) $values[$f] = self::share($rows->sum(fn ($r) => (float) $r->$f), $h, 100);
                $values['total'] = round((($values['ca1'] + $values['ca2'] + $values['ca3']) / 3 + $values['exam']) / 2, 1);
                $absent = array_filter(['ca1', 'ca2', 'ca3', 'exam'], fn ($f) => $rows->every(
                    fn ($r) => (float) $r->$f == 0.0 && in_array($f, array_map('trim', explode(',', (string) $r->absent_fields)), true)
                ));
                $values['absent_fields'] = $absent ? implode(',', $absent) : null;
            } else {
                $assessments = [];
                foreach ($parts['main'][$studentId] ?? [] as $assessmentId => $p) {
                    $assessments[$assessmentId] = ['score' => self::share($p['score'], $h, $p['max']), 'is_absent' => $p['absent']];
                }
                // Same rule as an ordinary scoresheet: the total is the sum of the assessments.
                $values['total'] = $assessments
                    ? round(array_sum(array_column($assessments, 'score')), 2)
                    : self::share($rows->sum(fn ($r) => (float) $r->total), $h, 100);
            }

            $values['bf'] = self::broughtForward($h, $rows, $previous[$studentId] ?? collect(), $termId);
            if ($fixed) {
                $values['cum'] = $termId === 1 ? $values['total'] : round(($values['bf'] + $values['total']) / 2, 2);
                $values['cum_ave'] = $values['cum']; // already an average here
                $gradeOn = $values['cum'];
            } else {
                $values['cum'] = round($values['total'] + $values['bf'], 2);
                $values['cum_ave'] = round($values['cum'] / max(1, $termId), 2);
                $gradeOn = $values['total'];
            }

            // A hybrid counts as vetted once every subject in it has been vetted.
            $values['vettedstatus'] = $rows->every(fn ($r) => (string) $r->vettedstatus === '1') ? '1' : null;

            $row = $current[$studentId] ?? null;
            if ($row && !self::differs($row, $values)) {
                $id = (int) $row->id;
            } else {
                $values['grade'] = $category->calculateGrade($gradeOn);
                $values['remark'] = self::remark($values['grade']);
                $values['updated_at'] = $now;
                if ($row) {
                    $id = (int) $row->id;
                    DB::table('broadsheets')->where('id', $id)->update($values);
                } else {
                    $id = self::createRow($h, $assignmentId, (int) $studentId, $classId, $termId, $values, $now);
                }
                $changed = true;
            }

            if (!$fixed) {
                $changed = self::saveParts('broadsheet_assessment_scores', $id, 'assessment_id', $assessments) || $changed;
                $subs = [];
                foreach ($parts['sub'][$studentId] ?? [] as $subId => $p) {
                    $subs[$subId] = ['score' => self::share($p['score'], $h, $p['max']), 'assessment_id' => $p['assessment_id']];
                }
                $changed = self::saveParts('broadsheet_sub_assessment_scores', $id, 'sub_assessment_id', $subs) || $changed;
            }
        }

        return $changed;
    }

    /** Sum of the source scores ÷ the admin's number, never above the most a subject can score. */
    protected static function share(float $sum, object $h, float $max): float
    {
        return round(min($sum / $h->divisor, $max), 2);
    }

    /** Source assessment scores added up per student: ['main' => [student => [assessment => ...]], 'sub' => ...]. */
    protected static function partScores(Collection $sources, bool $fixed): array
    {
        $out = ['main' => [], 'sub' => []];
        if ($fixed) return $out;

        $studentOf = [];
        foreach ($sources as $studentId => $rows) {
            foreach ($rows as $r) $studentOf[(int) $r->id] = $studentId;
        }
        $hasAbsent = Schema::hasColumn('broadsheet_assessment_scores', 'is_absent');

        foreach (array_chunk(array_keys($studentOf), 500) as $ids) {
            $main = DB::table('broadsheet_assessment_scores as s')->join('assessments as a', 'a.id', '=', 's.assessment_id')
                ->whereIn('s.broadsheet_id', $ids)->orderBy('a.id')->get(['s.*', 'a.max_score']);
            foreach ($main as $r) {
                $p = &$out['main'][$studentOf[(int) $r->broadsheet_id]][(int) $r->assessment_id];
                $p ??= ['score' => 0.0, 'absent' => true, 'max' => (float) $r->max_score];
                $p['score'] += (float) $r->score;
                $p['absent'] = $p['absent'] && $hasAbsent && $r->is_absent && (float) $r->score == 0.0;
                unset($p);
            }
            $sub = DB::table('broadsheet_sub_assessment_scores as s')->join('sub_assessments as a', 'a.id', '=', 's.sub_assessment_id')
                ->whereIn('s.broadsheet_id', $ids)->get(['s.*', 'a.max_score']);
            foreach ($sub as $r) {
                $p = &$out['sub'][$studentOf[(int) $r->broadsheet_id]][(int) $r->sub_assessment_id];
                $p ??= ['score' => 0.0, 'max' => (float) $r->max_score, 'assessment_id' => (int) $r->assessment_id];
                $p['score'] += (float) $r->score;
                unset($p);
            }
        }
        return $out;
    }

    protected static function saveParts(string $table, int $broadsheetId, string $key, array $wanted): bool
    {
        $have = DB::table($table)->where('broadsheet_id', $broadsheetId)->get()->keyBy($key);
        $changed = false;
        foreach ($wanted as $partId => $values) {
            if (array_key_exists('is_absent', $values) && !Schema::hasColumn($table, 'is_absent')) unset($values['is_absent']);
            $old = $have[$partId] ?? null;
            if (!$old) {
                DB::table($table)->insert($values + ['broadsheet_id' => $broadsheetId, $key => $partId, 'created_at' => now(), 'updated_at' => now()]);
                $changed = true;
            } elseif (self::differs($old, $values)) {
                DB::table($table)->where('id', $old->id)->update($values + ['updated_at' => now()]);
                $changed = true;
            }
        }
        $extra = $have->except(array_keys($wanted))->pluck('id')->all();
        if ($extra) {
            DB::table($table)->whereIn('id', $extra)->delete();
            $changed = true;
        }
        return $changed;
    }

    /**
     * The hybrid's own previous term when there is one; otherwise the source
     * subjects' previous terms combined the same way, so a hybrid that starts in
     * second term still carries first term forward.
     */
    protected static function broughtForward(object $h, Collection $rows, Collection $previous, int $termId): float
    {
        if ($termId === 1) return 0.0;

        $value = function ($prev) {
            if (!$prev) return 0.0;
            return (float) $prev->cum != 0.0 ? (float) $prev->cum : (float) $prev->total;
        };
        if ($own = $previous[$h->subject_id] ?? null) return round($value($own), 2);

        $sum = 0.0;
        foreach ($rows as $subjectId => $r) $sum += $value($previous[$subjectId] ?? null) ?: (float) $r->bf;

        return round($sum / $h->divisor, 2);
    }

    protected static function differs(object $row, array $values): bool
    {
        foreach ($values as $key => $new) {
            $old = $row->$key ?? null;
            if (is_float($new) || is_bool($new)) {
                if ($old === null || abs((float) $old - (float) $new) > 0.004) return true;
            } elseif ((string) $old !== (string) $new) {
                return true;
            }
        }
        return false;
    }

    protected static function createAssignment(object $h, int $classId, int $termId): int
    {
        $now = now();
        // Staff 0: a hybrid has no teacher of its own; its scores come from the source teachers.
        $key = ['hybrid_subject_id' => $h->id, 'subjectid' => (string) $h->subject_id, 'termid' => (string) $termId, 'sessionid' => (string) $h->session_id];
        $teacherId = DB::table('subjectteacher')->where($key)->value('id')
            ?? DB::table('subjectteacher')->insertGetId($key + ['staffid' => '0', 'created_at' => $now, 'updated_at' => $now]);

        $row = [
            'schoolclassid' => $classId, 'subjectid' => $h->subject_id, 'subjectteacherid' => $teacherId,
            'termid' => (string) $termId, 'session' => (string) $h->session_id, 'hybrid_subject_id' => $h->id,
            'teacher_editing_enabled' => 0, 'created_at' => $now, 'updated_at' => $now,
        ];
        if (Schema::hasColumn('subjectclass', 'sessionid')) $row['sessionid'] = $h->session_id;

        return DB::table('subjectclass')->insertGetId($row);
    }

    protected static function createRow(object $h, int $assignmentId, int $studentId, int $classId, int $termId, array $values, $now): int
    {
        $record = ['student_id' => $studentId, 'subject_id' => $h->subject_id, 'schoolclass_id' => $classId, 'session_id' => $h->session_id];
        $recordId = DB::table('broadsheet_records')->where($record)->value('id')
            ?? DB::table('broadsheet_records')->insertGetId($record + ['created_at' => $now, 'updated_at' => $now]);

        $id = DB::table('broadsheets')->insertGetId($values + [
            'broadsheet_record_id' => $recordId, 'term_id' => $termId, 'subjectclass_id' => $assignmentId, 'created_at' => $now,
        ]);
        DB::table('subjectRegistrationStatus')->insert([
            'broadsheetid' => $id, 'studentid' => $studentId, 'subjectclassid' => $assignmentId, 'staffid' => '0',
            'termid' => $termId, 'sessionid' => $h->session_id, 'Status' => 1, 'created_at' => $now, 'updated_at' => $now,
        ]);
        return $id;
    }

    /** Lowest, highest, average and positions, across every arm that has this hybrid. */
    protected static function rank(object $h, int $classId, int $termId): void
    {
        $name = DB::table('schoolclass')->where('id', $classId)->value('schoolclass');
        $arms = DB::table('schoolclass')->where('schoolclass', $name)->pluck('id');

        $rows = DB::table('broadsheets as b')->join('broadsheet_records as br', 'br.id', '=', 'b.broadsheet_record_id')
            ->where('br.subject_id', $h->subject_id)->where('br.session_id', $h->session_id)
            ->whereIn('br.schoolclass_id', $arms)->where('b.term_id', $termId)
            ->get(['b.id', 'b.cum', 'b.cum_ave', 'b.total', 'br.schoolclass_id']);
        if ($rows->isEmpty()) return;

        Ranking::writePositions($rows, 'cum', 'subject_position_class');
        Ranking::writePositions($rows, 'total', 'subject_position_class_total');

        $measure = ResultDisplay::scoreModel() === 'fixed' ? 'cum' : 'cum_ave';
        foreach ($rows->groupBy('schoolclass_id') as $arm) {
            Ranking::writePositions($arm, 'total', 'arm_position');
            Ranking::writePositions($arm, 'cum', 'arm_position_cum');
            DB::table('broadsheets')->whereIn('id', $arm->pluck('id'))->update([
                'cmin' => $arm->min(fn ($r) => (float) $r->$measure),
                'cmax' => $arm->max(fn ($r) => (float) $r->$measure),
                'avg'  => round($arm->avg(fn ($r) => (float) $r->$measure), 1),
            ]);
        }
    }

    /** One category model on both portals (TopClass links one, CSS Kabba a list). */
    protected static function gradeCategory(int $classId): object
    {
        $category = Schoolclass::with('classcategories')->find($classId)?->classcategories;
        // A class with no category yet is graded on the junior scale, as on the score sheets.
        return ($category instanceof Collection ? $category->first() : $category) ?? new \App\Models\Classcategory();
    }

    protected static function remark(?string $grade): ?string
    {
        return match (true) {
            $grade === null                                       => null,
            in_array($grade, ['A', 'A1'], true)                   => 'Excellent',
            in_array($grade, ['B', 'B2', 'B3'], true)             => 'Very Good',
            in_array($grade, ['C', 'C4', 'C5', 'C6'], true)       => 'Good',
            in_array($grade, ['D', 'D7', 'E8'], true)             => 'Pass',
            default                                               => 'Fail',
        };
    }
}
