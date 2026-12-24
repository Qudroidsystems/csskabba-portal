<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\SchoolNotice;
use App\Models\User;
use App\Services\Api\StudentAccess;
use App\Services\Messaging\NoticeAudienceService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * School notices (portal → Notices) for the app's Notices feed.
 *
 * A user sees a sent notice when its audience includes them: parents and
 * students through the children / own student record, staff through
 * "include staff", and anyone who can manage notices sees every notice.
 * Read state is the matching portal notification (key "notice:<id>").
 */
class NoticesController extends ApiController
{
    public function __construct(protected NoticeAudienceService $audience) {}

    /** GET notices?filter=all|upcoming&page= */
    public function index(Request $request)
    {
        if (!Schema::hasTable('school_notices')) return $this->ok([]);

        $user  = $request->user();
        $limit = 25;
        $page  = max(1, (int) $request->get('page', 1));

        $q = SchoolNotice::query()->where('status', 'sent')->orderByDesc('sent_at')->orderByDesc('id');
        if ($request->get('filter') === 'upcoming') {
            $q->whereNotNull('event_date')->whereDate(DB::raw('COALESCE(event_end_date, event_date)'), '>=', today());
        }

        // Filter in PHP (audiences are JSON); look at a bounded window of recent notices.
        $visible = $q->limit(300)->get()->filter(fn ($n) => $this->canSee($user, $n))->values();
        $total   = $visible->count();
        $items   = $visible->slice(($page - 1) * $limit, $limit)->values();

        $read = $this->readKeys($user, $items->pluck('id')->all());

        return $this->ok($items->map(fn ($n) => $this->present($n, $read))->all(), null, 200, [
            'page' => $page, 'per_page' => $limit, 'total' => $total, 'has_more' => $page * $limit < $total,
            'unread' => $this->unreadCount($user, $visible),
        ]);
    }

    public function show(Request $request, int $notice)
    {
        $n = SchoolNotice::where('status', 'sent')->find($notice);
        if (!$n || !$this->canSee($request->user(), $n)) return $this->fail('Notice not found.', 404, 'not_found');

        $this->markRead($request->user(), $n->id);
        $row = $this->present($n, [$n->id => true]);
        $row['message'] = $this->plain($n->message);
        return $this->ok($row);
    }

    public function read(Request $request, int $notice)
    {
        $this->markRead($request->user(), $notice);
        return $this->ok(null, 'Marked as read.');
    }

    // ── helpers ─────────────────────────────────────────────────────────

    protected function canSee(User $user, SchoolNotice $n): bool
    {
        try {
            if ($user->can('View notices') || $user->can('Create notices') || $user->hasRole(['Super Admin', 'super-admin', 'Admin', 'admin'])) return true;
        } catch (\Throwable $e) {}

        $a = (array) ($n->audience ?? []);
        $isStaff = empty($user->student_id) && !$this->isParentOnly($user);
        if ($isStaff && !empty($a['include_staff'])) return true;

        $mine = $this->myStudentIds($user);
        if (!$mine) return false;
        if (($a['scope'] ?? 'school') === 'none') return false;
        if (($a['scope'] ?? 'school') === 'school') return true;

        $ids = Cache::remember('api:notice-students:' . $n->id . ':' . optional($n->updated_at)->timestamp, now()->addMinutes(30),
            fn () => $this->audience->studentIds($a));
        return (bool) array_intersect($mine, $ids);
    }

    protected function myStudentIds(User $user): array
    {
        static $memo = [];
        return $memo[$user->id] ??= StudentAccess::mine($user)->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    protected function isParentOnly(User $user): bool
    {
        $roles = $user->getRoleNames()->map(fn ($r) => strtolower($r));
        return $roles->isNotEmpty() && $roles->every(fn ($r) => in_array($r, ['parent', 'student'], true));
    }

    protected function present(SchoolNotice $n, array $read): array
    {
        $text = $this->plain($n->message);
        return [
            'id'          => $n->id,
            'type'        => $n->type,
            'type_label'  => $n->typeLabel(),
            'title'       => $n->title,
            'preview'     => mb_strimwidth($text, 0, 180, '…'),
            'event_date'  => optional($n->event_date)->toDateString(),
            'event_end_date' => optional($n->event_end_date)->toDateString(),
            'event_time'  => $n->event_time,
            'sent_at'     => optional($n->sent_at)->toIso8601String(),
            'read'        => !empty($read[$n->id]),
        ];
    }

    /** Notice text with the template placeholders and HTML removed. */
    protected function plain(?string $message): string
    {
        $s = strip_tags((string) $message);
        $s = preg_replace('/\{\{?\s*[a-z_]+\s*\}?\}/i', '', $s);
        return trim(preg_replace("/[ \t]+/", ' ', $s));
    }

    /** notice id => true for the notices this user has read. */
    protected function readKeys(User $user, array $ids): array
    {
        if (!$ids || !Schema::hasTable('notifications')) return [];
        $out = [];
        DB::table('notifications')->where('notifiable_type', User::class)->where('notifiable_id', $user->id)
            ->whereNotNull('read_at')->where('data', 'like', '%"key":"notice:%')->pluck('data')
            ->each(function ($d) use (&$out) {
                $key = json_decode($d, true)['key'] ?? '';
                if (str_starts_with($key, 'notice:')) $out[(int) substr($key, 7)] = true;
            });
        // A notice that never reached this user as a notification counts as read once opened (cache flag).
        foreach ($ids as $id) {
            if (Cache::has("api:notice-read:{$user->id}:{$id}")) $out[$id] = true;
        }
        return $out;
    }

    protected function unreadCount(User $user, $visible): int
    {
        $read = $this->readKeys($user, $visible->pluck('id')->all());
        return $visible->filter(fn ($n) => empty($read[$n->id]))->count();
    }

    protected function markRead(User $user, int $id): void
    {
        Cache::put("api:notice-read:{$user->id}:{$id}", 1, now()->addYear());
        if (!Schema::hasTable('notifications')) return;
        DB::table('notifications')->where('notifiable_type', User::class)->where('notifiable_id', $user->id)
            ->whereNull('read_at')->where('data', 'like', '%"key":"notice:' . $id . '"%')
            ->update(['read_at' => now()]);
    }
}
