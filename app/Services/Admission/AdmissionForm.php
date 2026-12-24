<?php

namespace App\Services\Admission;

use App\Models\Admission\AdmissionField;
use App\Models\Admission\AdmissionSection;
use App\Models\Schoolsession;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Admission settings, and the application form as the admin designed it. */
class AdmissionForm
{
    protected static ?array $settings = null;

    // ── settings ────────────────────────────────────────────────────────

    public static function ready(): bool
    {
        try {
            return Schema::hasTable('admission_templates') && Schema::hasTable('admission_fields');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function settings(): array
    {
        return self::$settings ??= array_merge(AdmissionDefaults::SETTINGS, array_map('strval', DB::table('admission_settings')->pluck('value', 'key')->all()));
    }

    public static function get(string $key, $default = null)
    {
        $v = self::settings()[$key] ?? '';
        return $v === '' ? $default : $v;
    }

    public static function put(array $values): void
    {
        foreach ($values as $k => $v) {
            DB::table('admission_settings')->updateOrInsert(['key' => $k], ['value' => is_array($v) ? json_encode($v) : (string) $v, 'updated_at' => now()]);
        }
        self::$settings = null;
    }

    public static function flush(): void
    {
        self::$settings = null;
    }

    /** Open now? (the switch, and the opening / closing dates when set) */
    public static function isOpen(): bool
    {
        if (self::get('open', '0') !== '1') return false;
        $from = self::get('opens_on');
        $to = self::get('closes_on');
        if ($from && Carbon::parse($from)->startOfDay()->isFuture()) return false;
        return !($to && Carbon::parse($to)->endOfDay()->isPast());
    }

    public static function sessionId(): ?int
    {
        $id = (int) self::get('session_id', 0);
        if ($id) return $id;
        $current = Schoolsession::where('status', 'Current')->value('id');
        return $current ? (int) $current : null;
    }

    public static function sessionName(): ?string
    {
        $id = self::sessionId();
        return $id ? Schoolsession::whereKey($id)->value('session') : null;
    }

    /** Class names in the portal, e.g. JSS 1 (without arms). */
    public static function allClasses(): array
    {
        return DB::table('schoolclass')->distinct()->orderBy('schoolclass')->pluck('schoolclass')->map(fn ($c) => trim($c))->filter()->unique()->values()->all();
    }

    /** Classes applicants may choose: the ones ticked in settings, or all. */
    public static function classes(): array
    {
        $chosen = array_values(array_filter((array) json_decode((string) self::get('classes', '[]'), true)));
        return $chosen ?: self::allClasses();
    }

    public static function maxFileMb(): int
    {
        return max(1, min(20, (int) self::get('max_file_mb', 5)));
    }

    public static function feeAmount(): ?float
    {
        $a = (float) self::get('fee_amount', 0);
        return self::get('fee_enabled', '0') === '1' && $a > 0 ? $a : null;
    }

    // ── the form ────────────────────────────────────────────────────────

    /** @return array<string,array<int,string>> state => LGAs */
    public static function states(): array
    {
        static $map;
        if ($map !== null) return $map;
        $rows = json_decode((string) @file_get_contents(public_path('states_lgas.json')), true) ?: [];
        return $map = array_column($rows, 'lgas', 'state');
    }

    /** @return \Illuminate\Support\Collection<int,AdmissionField> visible questions, in form order */
    public static function fields()
    {
        return AdmissionSection::with(['fields' => fn ($q) => $q->where('enabled', true)])->orderBy('sort')->orderBy('id')->get()
            ->flatMap(fn ($s) => $s->fields->each(fn ($f) => $f->setRelation('section', $s->withoutRelations())))->values();
    }

    /** Everything a website needs to draw the form. */
    public static function payload(): array
    {
        $fields = self::fields();
        $open = self::isOpen();
        $closes = self::get('closes_on');
        return [
            'open' => $open,
            'closed_message' => self::get('closed_message', AdmissionDefaults::SETTINGS['closed_message']),
            'intro' => self::get('intro'),
            'session' => self::sessionName(),
            'closes_on' => $closes ? Carbon::parse($closes)->format('j F Y') : null,
            'fee' => self::feeAmount(),
            'declaration' => self::get('declaration'),
            'max_mb' => self::maxFileMb(),
            'lgas' => $fields->contains('type', 'lga') ? self::states() : null,
            'sections' => $fields->groupBy('section_id')->map(fn ($g) => [
                'title' => $g->first()->section->title, 'description' => $g->first()->section->description,
                'fields' => $g->map(fn ($f) => self::describe($f))->values()->all(),
            ])->values()->all(),
        ];
    }

    public static function describe(AdmissionField $f): array
    {
        return [
            'key' => $f->key, 'label' => $f->label, 'type' => $f->type, 'required' => $f->required, 'help' => $f->help,
            'width' => $f->width, 'options' => self::options($f),
        ];
    }

    public static function options(AdmissionField $f): array
    {
        return match ($f->type) {
            'class' => self::classes(),
            'state' => array_keys(self::states()),
            default => array_values($f->options ?? []),
        };
    }

    // ── checking answers ────────────────────────────────────────────────

    /**
     * Checks what was sent against the admin's rules.
     *
     * @param iterable<AdmissionField>     $fields
     * @param array<string,mixed>          $input   by field key
     * @param array<string,UploadedFile>   $files   by field key
     * @return array<string,mixed> clean values by key (uploads left out)
     */
    public static function check(iterable $fields, array $input, array $files): array
    {
        $rules = [];
        $names = [];
        $data = [];
        foreach ($fields as $f) {
            $req = $f->required ? 'required' : 'nullable';
            $at = 'f.' . $f->key;
            $names[$at] = $f->label;
            $value = $f->isUpload() ? ($files[$f->key] ?? null) : ($input[$f->key] ?? null);
            if (is_string($value)) $value = trim($value) === '' ? null : trim($value);
            $data[$f->key] = $value;
            $options = \Illuminate\Validation\Rule::in(self::options($f));
            $rules[$at] = match ($f->type) {
                'textarea' => [$req, 'string', 'max:3000'],
                'email'    => [$req, 'string', 'email', 'max:150'],
                'phone'    => [$req, 'string', 'regex:/^\+?[0-9][0-9\s\-()]{6,19}$/'],
                'number'   => [$req, 'numeric'],
                'date'     => array_merge([$req, 'date_format:Y-m-d'], $f->key === 'dateofbirth' ? ['before:today', 'after:1950-01-01'] : []),
                'class'    => self::options($f) ? [$req, 'string', $options] : [$req, 'string', 'max:150'],
                'select', 'radio', 'state' => [$req, 'string', $options],
                'lga'      => [$req, 'string', 'max:100', function ($a, $v, $fail) use ($input) {
                    $list = self::states()[$input['state'] ?? ''] ?? null;
                    if ($list !== null && !in_array($v, $list, true)) $fail('Choose a local government in the selected state.');
                }],
                'checkbox' => [$req, 'array'],
                'photo'    => [$req, 'file', 'mimes:jpg,jpeg,png,webp', 'max:' . self::maxFileMb() * 1024],
                'file'     => [$req, 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:' . self::maxFileMb() * 1024],
                default    => [$req, 'string', 'max:255'],
            };
            if ($f->type === 'checkbox') {
                $rules[$at . '.*'] = ['string', $options];
                $names[$at . '.*'] = $f->label;
            }
        }
        $validator = Validator::make(['f' => $data], $rules, [
            'required' => ':attribute is compulsory.',
            'email' => 'Enter a valid e-mail address for :attribute.',
            'regex' => 'Enter a valid phone number for :attribute.',
            'in' => 'Choose one of the options for :attribute.',
            'mimes' => ':attribute must be a :values file.',
            'max.file' => ':attribute is too large. The limit is ' . self::maxFileMb() . ' MB.',
            'uploaded' => ':attribute could not be uploaded. Try a smaller file.',
            'before' => ':attribute must be in the past.',
        ], $names);
        if ($validator->fails()) throw new ValidationException($validator);

        foreach ($fields as $f) if ($f->isUpload()) unset($data[$f->key]);
        return $data;
    }
}
