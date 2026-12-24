<?php

namespace App\Services\Admission;

use App\Mail\AdmissionMail;
use App\Models\Admission\AdmissionApplication as Application;
use App\Models\Admission\AdmissionTemplate;
use App\Models\MessagingSetting;
use App\Services\Website\WebsiteContent;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/** Sends the admission e-mails and records on the application whether each one went out. */
class AdmissionMailer
{
    public const PLACEHOLDERS = [
        'name' => "Applicant's name", 'number' => 'Application number', 'class' => 'Class', 'session' => 'Session', 'school' => 'School name',
        'status' => 'Status', 'message' => 'The message you type when changing the status', 'exam_date' => 'Assessment date',
        'exam_time' => 'Assessment time', 'exam_venue' => 'Assessment venue', 'offer_deadline' => 'Last day to accept',
        'admission_no' => 'Admission number (after enrolment)', 'payment' => 'Application fee and how to pay (blank when there is no fee)',
    ];

    /** Why e-mails can't reach applicants right now (null = ready). */
    public static function problem(): ?string
    {
        $mailer = config('mail.default');
        $transport = config("mail.mailers.$mailer.transport", $mailer);
        if (in_array($transport, ['log', 'array'], true)) {
            return "The portal's mail server is not set up (MAIL_MAILER is \"{$mailer}\" in the .env file), so e-mails are only written to the log and never reach applicants.";
        }
        if (!MessagingSetting::for('email')->is_active) return 'E-mail is switched off under Notification Settings.';
        return null;
    }

    /** Puts the application's details into a text with {placeholders}. */
    public function fill(string $text, Application $app, ?string $message = null): string
    {
        $values = [
            'name' => $app->displayName(), 'number' => $app->number, 'class' => $app->offered_class ?: $app->class_sought ?: 'the class requested',
            'session' => $app->session?->session ?? '', 'school' => WebsiteContent::school()->name, 'status' => $app->label(),
            'message' => $message ?? '', 'exam_date' => $app->exam_date?->format('l, j F Y') ?? 'To be announced',
            'exam_time' => $app->exam_time ?: 'To be announced', 'exam_venue' => $app->exam_venue ?: 'The school',
            'offer_deadline' => $app->offer_deadline?->format('j F Y') ?? '', 'admission_no' => $app->student?->admissionNo ?? '',
            'payment' => $app->fee_amount && $app->payment_status !== 'paid'
                ? 'Application fee: ₦' . number_format($app->fee_amount, 2) . "\n" . AdmissionForm::get('fee_instructions', '') . "\nAfter paying, send your payment reference or receipt with the button below." : '',
        ];
        $out = strtr($text, collect($values)->mapWithKeys(fn ($v, $k) => ['{' . $k . '}' => (string) $v])->all());
        return trim(preg_replace("/\n{3,}/", "\n\n", str_replace("\r", '', $out)));
    }

    /** @return array{result:string, error:?string} result: sent | logged | skipped | failed */
    public function send(Application $app, string $key, ?string $message = null): array
    {
        $t = AdmissionTemplate::where('key', $key)->first();
        if (!$t || !$t->enabled) return ['result' => 'skipped', 'error' => 'This e-mail is switched off under E-mails.'];

        $subject = str_replace("\n", ' ', $this->fill($t->subject, $app, $message));
        $body = $this->fill($t->body, $app, $message);
        // A message the template has no place for is still delivered.
        if ($message && !str_contains($t->body, '{message}')) $body .= "\n\n" . $message;
        return $this->deliver($app, $subject, $body);
    }

    /** One-off e-mail written by staff. */
    public function custom(Application $app, string $subject, string $body): array
    {
        return $this->deliver($app, $this->fill($subject, $app), $this->fill($body, $app));
    }

    protected function deliver(Application $app, string $subject, string $body): array
    {
        $r = ['result' => 'sent', 'error' => null];
        $problem = self::problem();
        if (!$app->email) {
            $r = ['result' => 'skipped', 'error' => 'The applicant gave no e-mail address.'];
        } elseif ($problem && !str_contains($problem, 'MAIL_MAILER')) {
            $r = ['result' => 'skipped', 'error' => $problem];
        } else {
            try {
                Mail::to($app->email)->send(new AdmissionMail($subject, $body, $app->trackUrl(), $app->number));
                if ($problem) $r = ['result' => 'logged', 'error' => $problem];
            } catch (\Throwable $e) {
                Log::error('[admissions] e-mail failed', ['application' => $app->number, 'error' => $e->getMessage()]);
                $r = ['result' => 'failed', 'error' => 'The mail server refused it: ' . mb_substr($e->getMessage(), 0, 250)];
            }
        }
        $app->events()->create([
            'type' => 'email', 'title' => mb_substr($subject, 0, 200), 'email_result' => $r['result'], 'user_id' => auth()->id(),
            'body' => ($app->email ? "To: {$app->email}\n\n" : '') . $body . ($r['error'] ? "\n\n[{$r['error']}]" : ''),
        ]);
        return $r;
    }

    /** Alert to the admissions office addresses in Settings. */
    public function office(string $title, string $body): void
    {
        $to = array_values(array_filter(array_map('trim', explode(',', (string) AdmissionForm::get('notify_emails', ''))), fn ($e) => filter_var($e, FILTER_VALIDATE_EMAIL)));
        if (!$to) return;
        try {
            Mail::to($to)->send(new AdmissionMail($title, $body));
        } catch (\Throwable $e) {
            Log::warning('[admissions] office e-mail failed', ['error' => $e->getMessage()]);
        }
    }
}
