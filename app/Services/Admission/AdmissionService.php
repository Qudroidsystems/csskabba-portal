<?php

namespace App\Services\Admission;

use App\Models\Admission\AdmissionApplication as Application;
use App\Models\Admission\AdmissionField;
use App\Models\Admission\AdmissionFile;
use App\Services\Messaging\PortalNotifier;
use App\Services\Website\WebsiteContent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Receives applications, answers applicants, and moves applications from stage to stage. */
class AdmissionService
{
    public function __construct(protected AdmissionMailer $mailer) {}

    // ── applying ────────────────────────────────────────────────────────

    /**
     * @param array<string,mixed>        $input answers by field key
     * @param array<string,UploadedFile> $files uploads by field key
     * @param array{site_url?:?string, submission_id?:?string, ip?:?string} $meta
     */
    public function submit(array $input, array $files, array $meta = []): Application
    {
        if (!AdmissionForm::isOpen()) {
            throw ValidationException::withMessages(['form' => AdmissionForm::get('closed_message', 'Applications are closed.')]);
        }
        $submission = preg_match('/^[A-Za-z0-9-]{16,64}$/', (string) ($meta['submission_id'] ?? '')) ? $meta['submission_id'] : null;
        if ($submission && ($existing = Application::where('submission_id', $submission)->first())) return $existing;

        $fields = AdmissionForm::fields();
        $values = AdmissionForm::check($fields, $input, $files);
        $fee = AdmissionForm::feeAmount();

        try {
            $app = DB::transaction(function () use ($fields, $values, $files, $meta, $submission, $fee) {
                $app = new Application([
                    'token' => Str::random(48), 'submission_id' => $submission, 'status' => 'submitted',
                    'session_id' => AdmissionForm::sessionId(), 'fee_amount' => $fee, 'payment_status' => $fee ? 'unpaid' : 'none',
                    'site_url' => $meta['site_url'] ?? url('/'), 'ip' => $meta['ip'] ?? null,
                ]);
                $app->answers = $this->snapshot($fields, $values);
                $this->summarise($app);
                $app->save();
                $this->storeFiles($app, $fields, $files);
                $app->number = $this->nextNumber();
                $app->save();
                $this->log($app, 'status', 'Application submitted', null, true);
                return $app;
            }, 3);
        } catch (UniqueConstraintViolationException $e) {
            // The same form sent twice at once: the first one won.
            if ($submission && ($existing = Application::where('submission_id', $submission)->first())) return $existing;
            throw $e;
        }

        $this->tellStaff('New admission application', "{$app->displayName()} applied for " . ($app->class_sought ?: 'admission') . " ({$app->number}).", $app);
        // The applicant doesn't wait for the mail server.
        dispatch(fn () => app(AdmissionMailer::class)->send($app->fresh(), 'submitted'))->afterResponse();
        return $app;
    }

    protected function snapshot(iterable $fields, array $values): array
    {
        $out = [];
        foreach ($fields as $f) {
            if ($f->isUpload()) continue;
            $out[] = ['key' => $f->key, 'label' => $f->label, 'type' => $f->type, 'section' => $f->section->title, 'value' => $values[$f->key] ?? null];
        }
        return $out;
    }

    /** Copies the answers used in lists and e-mails into their own columns. */
    protected function summarise(Application $app): void
    {
        $name = trim(implode(' ', array_filter([$app->answer('lastname'), $app->answer('firstname'), $app->answer('othername')])));
        $firstOf = function (string $type) use ($app) {
            foreach ($app->answers as $a) if ($a['type'] === $type && !empty($a['value'])) return $a['value'];
            return null;
        };
        $app->name = $name !== '' ? mb_substr($name, 0, 200) : null;
        $app->class_sought = $firstOf('class');
        $app->email = $app->answer('contact_email') ?: $app->answer('email') ?: $firstOf('email');
        $app->phone = $app->answer('contact_phone') ?: $firstOf('phone');
    }

    /** Locked while counting, so two applications can't get the same number. */
    protected function nextNumber(): string
    {
        $prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) AdmissionForm::get('number_prefix', 'ADM'))) ?: 'ADM';
        $start = $prefix . '/' . now()->year . '/';
        $last = Application::where('number', 'like', $start . '%')->lockForUpdate()->pluck('number')
            ->map(fn ($n) => (int) substr($n, strlen($start)))->max();
        return $start . sprintf('%04d', (int) $last + 1);
    }

    protected function storeFiles(Application $app, iterable $fields, array $files): void
    {
        foreach ($fields as $f) {
            $file = $files[$f->key] ?? null;
            if ($f->isUpload() && $file instanceof UploadedFile) $this->storeFile($app, $f->key, $f->label, $file);
        }
    }

    protected function storeFile(Application $app, string $key, string $label, UploadedFile $file): void
    {
        $ext = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$file->getMimeType()] ?? 'bin';
        $path = $file->storeAs('admissions/' . $app->id, Str::random(24) . '.' . $ext, 'local');
        if (!$path) throw new \RuntimeException('The file could not be saved.');
        $old = $app->files()->where('field_key', $key)->get();
        AdmissionFile::create([
            'application_id' => $app->id, 'field_key' => $key, 'label' => $label, 'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName() ?: 'document', -200), 'mime' => $file->getMimeType(), 'size' => (int) $file->getSize(),
        ]);
        foreach ($old as $o) {
            Storage::disk('local')->delete($o->path);
            $o->delete();
        }
    }

    // ── the applicant's own page ────────────────────────────────────────

    public function byToken(string $token): ?Application
    {
        return preg_match('/^[A-Za-z0-9]{40,64}$/', $token) ? Application::where('token', $token)->first() : null;
    }

    /** Finds an application from its number and the e-mail or phone it was made with. */
    public function lookup(string $number, string $contact): ?Application
    {
        $app = Application::where('number', strtoupper(trim($number)))->first();
        if (!$app) return null;
        $contact = strtolower(trim($contact));
        if ($app->email && strtolower($app->email) === $contact) return $app;
        $digits = fn ($v) => substr(preg_replace('/\D/', '', (string) $v), -10);
        $phones = collect($app->answers)->where('type', 'phone')->pluck('value')->push($app->phone)->map($digits)->filter(fn ($d) => strlen($d) >= 7);
        return strlen($digits($contact)) >= 7 && $phones->contains($digits($contact)) ? $app : null;
    }

    /** What the applicant may see (also what the public website receives). */
    public function publicPayload(Application $app): array
    {
        $requested = [];
        if ($app->status === 'more_info') {
            $keys = (array) ($app->requested['fields'] ?? []);
            $requested = AdmissionField::whereIn('key', $keys)->orderBy('sort')->get()->map(function ($f) use ($app) {
                return ['required' => true] + AdmissionForm::describe($f) + ['value' => $f->isUpload() ? null : $app->answer($f->key)];
            })->all();
        }
        $class = $app->offered_class ?: $app->class_sought;
        return [
            'token' => $app->token, 'number' => $app->number, 'name' => $app->displayName(), 'class' => $class,
            'session' => $app->session?->session, 'status' => $app->status, 'status_label' => $app->label(),
            'status_text' => Application::STATUSES[$app->status][3] ?? '', 'note' => $app->public_note,
            'submitted_on' => $app->created_at->format('j M Y'),
            'closed' => in_array($app->status, Application::CLOSED, true),
            'exam' => $app->status === 'assessment' ? ['date' => $app->exam_date?->format('l, j F Y'), 'time' => $app->exam_time, 'venue' => $app->exam_venue] : null,
            'offer_deadline' => $app->offer_deadline?->format('j F Y'), 'offer_expired' => $app->offerExpired(),
            'has_letter' => in_array($app->status, ['offered', 'accepted', 'enrolled'], true),
            'admission_no' => $app->status === 'enrolled' ? $app->student?->admissionNo : null,
            'fee' => $app->fee_amount ? [
                'amount' => $app->fee_amount, 'status' => $app->payment_status, 'reference' => $app->payment_reference,
                'instructions' => AdmissionForm::get('fee_instructions'),
            ] : null,
            'requested' => $requested, 'requested_note' => $app->status === 'more_info' ? ($app->requested['note'] ?? null) : null,
            'answers' => collect($app->answers)->filter(fn ($a) => !empty($a['value']))->map(fn ($a) => [
                'section' => $a['section'], 'label' => $a['label'], 'value' => self::display($a),
            ])->values()->all(),
            'files' => $app->files->map(fn ($f) => ['label' => $f->label, 'name' => $f->original_name])->all(),
            'history' => $app->events()->where('is_public', true)->get()->map(fn ($e) => [
                'title' => $e->title, 'body' => $e->body, 'at' => $e->created_at->format('j M Y, g:ia'),
            ])->all(),
            'lgas' => collect($requested)->contains('type', 'lga') ? AdmissionForm::states() : null,
            'max_mb' => AdmissionForm::maxFileMb(),
        ];
    }

    public static function display(array $answer): string
    {
        $v = $answer['value'] ?? '';
        if (is_array($v)) return implode(', ', $v);
        if ($answer['type'] === 'date' && $v) {
            try { return \Carbon\Carbon::parse($v)->format('j F Y'); } catch (\Throwable $e) {}
        }
        return (string) $v;
    }

    /** The admission letter, once a place has been offered. */
    public function letter(Application $app): ?array
    {
        if (!in_array($app->status, ['offered', 'accepted', 'enrolled'], true)) return null;
        $school = WebsiteContent::school();
        return [
            'body' => $this->mailer->fill((string) AdmissionForm::get('letter_body', AdmissionDefaults::SETTINGS['letter_body']), $app),
            'number' => $app->number, 'name' => $app->displayName(), 'date' => ($app->decided_at ?? $app->updated_at)->format('j F Y'),
            'signatory' => AdmissionForm::get('letter_name'), 'signatory_title' => AdmissionForm::get('letter_title'),
            'school' => ['name' => $school->name, 'motto' => $school->motto, 'address' => $school->address, 'phones' => $school->phones, 'email' => $school->email],
        ];
    }

    /** accept | decline | withdraw | update | payment, sent from the applicant's page. */
    public function respond(Application $app, string $action, array $input = [], array $files = []): Application
    {
        $refuse = fn (string $m) => throw ValidationException::withMessages(['form' => $m]);

        if ($action === 'accept' || $action === 'decline') {
            if ($app->status !== 'offered') $refuse('There is no offer waiting for your answer.');
            if ($action === 'accept' && $app->offerExpired()) $refuse('The date for accepting this offer has passed. Please contact the school.');
            $this->move($app, $action === 'accept' ? 'accepted' : 'declined', byApplicant: true);
            $this->tellStaff($action === 'accept' ? 'Admission offer accepted' : 'Admission offer declined', "{$app->displayName()} ({$app->number})", $app);
        } elseif ($action === 'withdraw') {
            if (in_array($app->status, Application::CLOSED, true)) $refuse('This application is already closed.');
            $this->move($app, 'withdrawn', byApplicant: true);
            $this->tellStaff('Admission application withdrawn', "{$app->displayName()} ({$app->number})", $app);
        } elseif ($action === 'update') {
            if ($app->status !== 'more_info') $refuse('No information is needed at the moment.');
            $keys = (array) ($app->requested['fields'] ?? []);
            $fields = AdmissionField::with('section')->whereIn('key', $keys)->get()->each(fn ($f) => $f->required = true);
            // The state isn't asked again when only the LGA is: check the LGA against the saved one.
            $values = AdmissionForm::check($fields, $input + ['state' => $app->answer('state')], $files);
            $reply = trim((string) ($input['_reply'] ?? ''));
            if (!$keys && $reply === '') $refuse('Please write your reply.');
            DB::transaction(function () use ($app, $fields, $values, $files, $reply) {
                $answers = collect($app->answers)->keyBy('key');
                foreach ($this->snapshot($fields, $values) as $a) $answers[$a['key']] = $a;
                $app->answers = $answers->values()->all();
                $this->summarise($app);
                $this->storeFiles($app, $fields, $files);
                $app->fill(['status' => 'under_review', 'requested' => null, 'public_note' => null, 'seen_at' => null])->save();
                $this->log($app, 'applicant', 'Applicant sent the information requested', mb_substr($reply, 0, 2000) ?: null, true);
            });
            $this->tellStaff('Applicant sent more information', "{$app->displayName()} ({$app->number})", $app);
        } elseif ($action === 'payment') {
            if (!in_array($app->payment_status, ['unpaid', 'submitted'], true)) $refuse('No payment is due.');
            $data = validator(['reference' => $input['reference'] ?? null, 'proof' => $files['proof'] ?? null], [
                'reference' => 'required_without:proof|nullable|string|max:120',
                'proof' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp|max:' . AdmissionForm::maxFileMb() * 1024,
            ], ['reference.required_without' => 'Enter the payment reference or attach the receipt.'])->validate();
            if (!empty($data['proof'])) $this->storeFile($app, '_payment', 'Proof of payment', $data['proof']);
            $app->fill(['payment_status' => 'submitted', 'payment_reference' => $data['reference'] ?? $app->payment_reference, 'seen_at' => null])->save();
            $this->log($app, 'payment', 'Payment details sent', $data['reference'] ?? null, true);
            $this->tellStaff('Admission fee payment to confirm', "{$app->displayName()} ({$app->number})", $app);
        } else {
            $refuse('Unknown request.');
        }
        return $app->fresh();
    }

    // ── staff side ──────────────────────────────────────────────────────

    /**
     * Moves an application to a stage, records it, and e-mails the applicant.
     * $details: message, exam_date, exam_time, exam_venue, offered_class, offer_deadline, request_fields.
     * @return array{result:string, error:?string}|null what happened to the e-mail (null = not asked for)
     */
    public function move(Application $app, string $status, array $details = [], bool $email = true, bool $byApplicant = false): ?array
    {
        $message = trim((string) ($details['message'] ?? '')) ?: null;
        $app->status = $status;
        $app->public_note = $message;
        $app->requested = $status === 'more_info' ? ['fields' => array_values((array) ($details['request_fields'] ?? [])), 'note' => $message] : null;
        if ($status === 'assessment') {
            $app->fill(['exam_date' => $details['exam_date'] ?? null, 'exam_time' => $details['exam_time'] ?? null, 'exam_venue' => $details['exam_venue'] ?? null]);
        }
        if ($status === 'offered') {
            $app->offered_class = ($details['offered_class'] ?? null) ?: $app->class_sought;
            $app->offer_deadline = ($details['offer_deadline'] ?? null) ?: now()->addDays(max(1, (int) AdmissionForm::get('offer_days', 14)))->toDateString();
        }
        if (in_array($status, ['offered', 'rejected', 'waitlisted'], true)) $app->decided_at = now();
        if ($byApplicant) $app->seen_at = null;
        $app->save();

        $this->log($app, 'status', Application::STATUSES[$status][0], $message, true, $byApplicant ? null : auth()->id());
        if (!$email) return null;
        if ($byApplicant) {
            dispatch(fn () => app(AdmissionMailer::class)->send($app->fresh(), $status))->afterResponse();
            return null;
        }
        return $this->mailer->send($app, $status, $message);
    }

    public function confirmPayment(Application $app, bool $paid, bool $email = true): ?array
    {
        $app->payment_status = $paid ? 'paid' : 'unpaid';
        $app->save();
        $this->log($app, 'payment', $paid ? 'Payment confirmed' : 'Payment not confirmed', null, true, auth()->id());
        return $paid && $email ? $this->mailer->send($app, 'payment_confirmed') : null;
    }

    public function log(Application $app, string $type, string $title, ?string $body = null, bool $public = false, ?int $userId = null): void
    {
        $app->events()->create(['type' => $type, 'title' => $title, 'body' => $body, 'is_public' => $public, 'user_id' => $userId]);
    }

    public function delete(Application $app): void
    {
        Storage::disk('local')->deleteDirectory('admissions/' . $app->id);
        $app->delete();
    }

    /** Portal bell for everyone with admissions access, and an e-mail to the admissions office addresses. */
    protected function tellStaff(string $title, string $body, Application $app): void
    {
        $url = route('admissions.admin.show', $app->id);
        try {
            $perm = DB::table('permissions')->where('name', 'Manage admissions')->value('id');
            $ids = DB::table('model_has_permissions')->where('permission_id', $perm)->pluck('model_id')
                ->merge(DB::table('model_has_roles as mr')->join('role_has_permissions as rp', 'rp.role_id', '=', 'mr.role_id')->where('rp.permission_id', $perm)->pluck('mr.model_id'))
                ->unique()->values()->all();
            if ($ids) PortalNotifier::toUsers($ids, $title, $body, $url, 'system', 'admission:' . $app->id . ':' . now()->format('YmdHis'));
        } catch (\Throwable $e) {
            Log::warning('[admissions] portal alert failed', ['error' => $e->getMessage()]);
        }
        dispatch(fn () => app(AdmissionMailer::class)->office($title, $body . "\n\nOpen it in the portal: " . $url))->afterResponse();
    }
}
