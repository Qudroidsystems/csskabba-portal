<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\SchoolInformation;
use App\Services\Website\WebsiteContent as W;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Data for the school's separate public website (the "school website" project at
 * www.<school>, one install per school). Protected by a shared key
 * (X-Website-Key = WEBSITE_API_KEY), see App\Http\Middleware\VerifyWebsiteKey.
 *
 *   GET /api/v1/website/feed   school details, numbers, classes, subjects, public events
 *   GET /api/v1/website/staff  public staff profiles for "Our people" (see staff())
 */
class WebsiteFeedController extends ApiController
{
    public function feed()
    {
        $s = SchoolInformation::getActiveSchool() ?? SchoolInformation::first();

        $count = function (string $table, ?callable $q = null): int {
            try { return Schema::hasTable($table) ? (int) ($q ? $q(DB::table($table)) : DB::table($table))->count() : 0; } catch (\Throwable $e) { return 0; }
        };
        $students = $count('studentRegistration', fn ($q) => $q->where(fn ($w) => $w->whereNull('statusId')->orWhere('statusId', 1)));
        if (!$students) $students = $count('studentRegistration');

        $a = W::academics();
        $levels = collect($a['levels'])->map(fn ($classes, $name) => ['name' => (string) $name, 'classes' => collect($classes)->values()->all()])->values()->all();

        $events = [];
        try {
            if (Schema::hasTable('calendar_events') && Schema::hasColumn('calendar_events', 'is_public')) {
                $events = DB::table('calendar_events')->where('is_public', 1)->where('is_active', 1)
                    ->whereDate('end_date', '>=', request()->query('from', now()->subMonths(2)->toDateString()))
                    ->whereDate('start_date', '<=', request()->query('to', now()->addMonths(12)->toDateString()))
                    ->orderBy('start_date')->limit(300)->get()
                    ->map(fn ($e) => [
                        'title' => $e->title, 'start_date' => $e->start_date, 'end_date' => $e->end_date,
                        'start_time' => $e->start_time ? substr((string) $e->start_time, 0, 5) : null, 'all_day' => (bool) $e->all_day,
                        'location' => $e->location, 'description' => strip_tags((string) $e->description), 'color' => $e->color,
                    ])->all();
            }
        } catch (\Throwable $e) {}

        return $this->ok([
            'school' => [
                'name'     => $s->school_name ?? config('app.name'),
                'motto'    => $s->school_motto ?? null,
                'address'  => $s->school_address ?? null,
                'phones'   => W::phones($s->school_phones ?? []),
                'email'    => $s->school_email ?? null,
                'website'  => $s->school_website ?? null,
                'logo_url' => $this->url($s->school_logo ?? null) ?: $this->url($s->app_logo ?? null),
                'next_term_begins' => optional($s?->date_next_term_begins)->toDateString(),
                'score_model' => config('services.mobile.score_model', 'dynamic'),
            ],
            'stats' => [
                'students' => $students,
                'staff'    => $count('staffbioinfo', fn ($q) => $q->whereNull('deleted_at')),
                'classes'  => $count('schoolclass'),
                'subjects' => $count('subject'),
            ],
            'academics' => ['levels' => $levels, 'subjects' => collect($a['subjects'])->values()->all()],
            'events'    => $events,
        ]);
    }

    /**
     * Working staff with the details that may be shown to the public: name, role,
     * department, photo, subjects taught and qualifications. Nothing else from the
     * staff record (phone, address, birth date, bank, ids, certificates) is sent.
     */
    public function staff()
    {
        if (!Schema::hasTable('staffbioinfo')) return $this->ok([]);

        $cols = Schema::getColumnListing('staffbioinfo');
        $userCols = Schema::getColumnListing('users');
        $pick = fn (string $c) => in_array($c, $cols, true) ? 'b.' . $c : DB::raw("NULL as $c");

        $rows = DB::table('staffbioinfo as b')->join('users as u', 'u.id', '=', 'b.userid')
            ->when(in_array('deleted_at', $cols, true), fn ($q) => $q->whereNull('b.deleted_at'))
            ->when(in_array('status', $cols, true), fn ($q) => $q->where(fn ($w) => $w->whereNull('b.status')->orWhere('b.status', 'active')))
            ->when(in_array('is_disabled', $userCols, true), fn ($q) => $q->where(fn ($w) => $w->whereNull('u.is_disabled')->orWhere('u.is_disabled', 0)))
            ->when(in_array('student_id', $userCols, true), fn ($q) => $q->whereNull('u.student_id'))
            ->orderBy('u.name')->orderBy('b.id')
            ->get(['u.id', 'u.name', $pick('title'), $pick('job_title'), $pick('position'), $pick('department'), $pick('qualification')])
            ->unique('id')->values();

        $pictures = Schema::hasTable('staffpicture')
            ? DB::table('staffpicture')->whereNotNull('picture')->orderBy('id')->pluck('picture', 'staffId') : collect();
        $subjects = $this->subjectsByStaff();
        $qualifications = Schema::hasTable('staff_qualifications')
            ? DB::table('staff_qualifications')->orderByDesc('year_obtained')->get(['user_id', 'qualification', 'field_of_study', 'institution'])->groupBy('user_id') : collect();

        return $this->ok($rows->map(function ($r) use ($pictures, $subjects, $qualifications) {
            // "title" holds either Mr/Mrs/Dr… or, from the staff's own profile page, their job title.
            $title = trim((string) $r->title);
            $honorific = preg_match('/^(mr|mrs|ms|miss|mallam|malam|dr|prof|engr|barr|arc|pst|pastor|rev|rev\.? (fr|sr)|fr|sr|chief|alhaji|alhaja|hajia|sir|dame)\.?$/i', $title) === 1;
            $name = trim((string) $r->name);
            if ($honorific && !str_starts_with(strtolower($name), strtolower(rtrim($title, '.')) . ' ')
                && !str_starts_with(strtolower($name), strtolower(rtrim($title, '.')) . '.')) $name = $title . ' ' . $name;

            $quals = collect($qualifications[$r->id] ?? [])->map(function ($q) {
                $line = trim((string) $q->qualification);
                if (trim((string) $q->field_of_study) !== '') $line .= ($line === '' ? '' : ' ') . trim($q->field_of_study);
                if (trim((string) $q->institution) !== '') $line .= ($line === '' ? '' : ', ') . trim($q->institution);
                return $line;
            })->filter()->unique()->values();
            if ($quals->isEmpty() && trim((string) $r->qualification) !== '') $quals = collect([trim($r->qualification)]);

            $picture = basename((string) ($pictures[$r->id] ?? ''));
            return [
                'id' => (int) $r->id, 'name' => $name,
                'role' => trim((string) $r->job_title) ?: ($honorific ? '' : $title) ?: trim((string) $r->position) ?: null,
                'department' => trim((string) $r->department) ?: null,
                'photo_url' => $picture !== '' && $picture !== 'unnamed.jpg' ? $this->url('staff_avatars/' . $picture) : null,
                'subjects' => $subjects[$r->id] ?? [],
                'qualifications' => $quals->all(),
            ];
        })->values());
    }

    /** Subjects each staff member teaches this session (or the last session with allocations): [user id => [names]]. */
    protected function subjectsByStaff(): array
    {
        try {
            $sessions = DB::table('subjectteacher')->distinct()->pluck('sessionid')->map(fn ($s) => (int) $s);
            $current = (int) DB::table('schoolsession')->where('status', 'Current')->value('id');
            $session = $sessions->contains($current) ? $current : $sessions->max();
            if (!$session) return [];
            return DB::table('subjectteacher as t')->join('subject as s', 's.id', '=', 't.subjectid')
                ->where('t.sessionid', $session)->distinct()->orderBy('s.subject')->get(['t.staffid', 's.subject'])
                ->groupBy('staffid')->map(fn ($g) => $g->pluck('subject')->map(fn ($s) => trim((string) $s))->filter()->unique()->values()->all())->all();
        } catch (\Throwable $e) {
            return [];
        }
    }

    protected function url(?string $path): ?string
    {
        if (!$path) return null;
        if (filter_var($path, FILTER_VALIDATE_URL)) return $path;
        try { if (Storage::disk('public')->exists($path)) return asset('storage/' . $path); } catch (\Throwable $e) {}
        return is_file(public_path($path)) ? asset($path) : null;
    }
}
