<?php

namespace App\Http\Controllers\Api\V1;

use App\Models\SchoolInformation;
use App\Services\Website\WebsiteContent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Public school details for the app's splash and sign-in screens. */
class SchoolController extends ApiController
{
    public function show()
    {
        $s = SchoolInformation::getActiveSchool() ?? SchoolInformation::first();

        $url = function (?string $path) {
            if (!$path) return null;
            if (filter_var($path, FILTER_VALIDATE_URL)) return $path;
            try {
                if (Storage::disk('public')->exists($path)) return asset('storage/' . $path);
            } catch (\Throwable $e) {}
            return asset($path);
        };

        return $this->ok([
            'name'      => $s->school_name ?? config('app.name'),
            'motto'     => $s->school_motto ?? null,
            'address'   => $s->school_address ?? null,
            'phones'    => array_values(array_filter((array) ($s->school_phones ?? []))),
            'email'     => $s->school_email ?? null,
            'website'   => $s->school_website ?? null,
            'logo_url'  => $url($s->app_logo ?? null) ?? $url($s->school_logo ?? null),
            'next_term_begins' => optional($s?->date_next_term_begins)->toDateString(),
            'current'   => $this->currentPeriod(),
            'sessions'  => DB::table('schoolsession')->orderByDesc('id')->get(['id', 'session', 'status']),
            'terms'     => DB::table('schoolterm')->orderBy('id')->get(['id', 'term']),
            'portal_url'  => rtrim(url('/'), '/'),
            'api_version' => 'v1',
            // 'dynamic' = CSS Kabba-type portal (Vite Schools app); 'fixed' = TopClass-type portal (TopClass Schools app).
            'score_model' => config('services.mobile.score_model', 'dynamic'),
            'gpa' => config('services.mobile.score_model', 'dynamic') !== 'fixed',
            'app' => $this->appInfo(),
            // The school's colours (Website → Settings), used to brand the app.
            'brand' => [
                'primary'   => $this->colour('primary_color'),
                'secondary' => $this->colour('secondary_color'),
                'accent'    => $this->colour('accent_color'),
            ],
        ]);
    }

    /**
     * App versions and download links, set by the school under Website → Mobile app.
     * The app compares its own version with min_version and, if it is older,
     * shows a "please update" screen with the download link for that device.
     */
    protected function colour(string $key): ?string
    {
        try { $v = WebsiteContent::get($key); } catch (\Throwable $e) { return null; }
        return is_string($v) && preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? strtoupper($v) : null;
    }

    protected function appInfo(): array
    {
        $get = function (string $key) {
            try { return WebsiteContent::get($key); } catch (\Throwable $e) { return null; }
        };

        $apk = null;
        try {
            $path = $get('app_apk');
            if ($path && Storage::disk('public')->exists($path)) $apk = route('site.app.apk');
        } catch (\Throwable $e) {}

        return [
            'latest_version' => $get('app_version') ?: null,
            'min_version'    => $get('app_min_version') ?: null,
            'update_message' => $get('app_update_message') ?: null,
            'android_url'    => $get('app_play_url') ?: $apk,
            'ios_url'        => $get('app_ios_url') ?: null,
            'windows_url'    => $get('app_windows_url') ?: null,
            'mac_url'        => $get('app_mac_url') ?: null,
        ];
    }
}
