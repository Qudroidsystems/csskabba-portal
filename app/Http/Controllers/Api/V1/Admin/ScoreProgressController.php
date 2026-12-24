<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Api\V1\Staff\SubjectController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Management: score-entry progress for the term, per teacher, with the
 * sheets that are still empty or unfinished. Same counting rules as a
 * teacher's own "My subjects" (SubjectController::attachProgress).
 * Needs "View management dashboard".
 */
class ScoreProgressController extends SubjectController
{
    /** GET admin/score-progress?term_id&session_id */
    public function progress(Request $request)
    {
        try {
            if (!$request->user()->can('View management dashboard')) return $this->fail('Not allowed.', 403, 'forbidden');
        } catch (\Throwable $e) {
            return $this->fail('Not allowed.', 403, 'forbidden');
        }

        $sessionId = (int) ($request->get('session_id') ?: $this->currentSessionId());
        $termId    = (int) ($request->get('term_id') ?: $this->currentTermId());

        $rows = DB::table('subjectteacher as st')
            ->join('subject as s', 's.id', '=', 'st.subjectid')
            ->join('users as u', 'u.id', '=', 'st.staffid')
            ->join('subjectclass as sjc', 'sjc.subjectteacherid', '=', 'st.id')
            ->leftJoin('schoolclass as sc', 'sc.id', '=', 'sjc.schoolclassid')
            ->leftJoin('schoolarm as arm', 'arm.id', '=', 'sc.arm')
            ->where('st.sessionid', $sessionId)->where('st.termid', $termId)
            ->orderBy('u.name')->orderBy('s.subject')->orderBy('sc.schoolclass')
            ->get(['st.staffid', 'u.name as teacher', 'u.phone_number', 'sjc.id as subjectclass_id', 's.subject',
                   'sc.id as schoolclass_id', 'sc.schoolclass', 'arm.arm', 'st.termid', 'st.sessionid']);

        $rows = $this->attachProgress($rows)->filter(fn ($r) => $r->status !== 'no_students');

        $teachers = $rows->groupBy('staffid')->map(function ($g) {
            $first = $g->first();
            return [
                'staff_id'    => (int) $first->staffid,
                'name'        => $first->teacher,
                'phone'       => $first->phone_number ?? null,
                'sheets'      => $g->count(),
                'complete'    => $g->where('status', 'complete')->count(),
                'not_started' => $g->where('status', 'not_started')->count(),
                'progress'    => (int) round($g->avg('progress')),
                'pending'     => $g->where('status', '!=', 'complete')->map(fn ($r) => [
                    'subject'    => $r->subject,
                    'class_name' => trim(($r->schoolclass ?? '') . ' ' . ($r->arm ?? '')),
                    'entered'    => (int) $r->entered,
                    'students'   => (int) $r->students,
                    'progress'   => (int) $r->progress,
                ])->values(),
            ];
        })->sortBy('progress')->values();

        return $this->ok($teachers, null, 200, [
            'term_id'     => $termId,
            'session_id'  => $sessionId,
            'sheets'      => $rows->count(),
            'complete'    => $rows->where('status', 'complete')->count(),
            'not_started' => $rows->where('status', 'not_started')->count(),
            'progress'    => $rows->count() ? (int) round($rows->avg('progress')) : 0,
        ]);
    }
}
