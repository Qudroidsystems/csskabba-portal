<?php

namespace App\Http\Controllers\Admission;

use App\Http\Controllers\Controller;
use App\Mail\AdmissionMail;
use App\Models\Admission\AdmissionApplication as Application;
use App\Models\Admission\AdmissionField;
use App\Models\Admission\AdmissionFile;
use App\Models\Admission\AdmissionSection;
use App\Models\Admission\AdmissionTemplate;
use App\Models\Schoolsession;
use App\Models\Student;
use App\Services\Admission\AdmissionEnrolment;
use App\Services\Admission\AdmissionForm;
use App\Services\Admission\AdmissionMailer;
use App\Services\Admission\AdmissionService;
use App\Services\Website\WebsiteContent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Portal › Admissions: the applications desk, the form builder, settings and
 * the e-mails sent at each stage.
 */
class AdmissionAdminController extends Controller
{
    public function __construct(protected AdmissionService $service)
    {
        $read = ['index', 'show', 'export', 'file', 'letter'];
        $this->middleware('permission:View admissions|Manage admissions', ['only' => $read]);
        $this->middleware('permission:Manage admissions', ['except' => $read]);
    }

    // ── applications ────────────────────────────────────────────────────

    protected function filtered(Request $request)
    {
        return Application::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->get('status')))
            ->when($request->filled('class'), fn ($q) => $q->where('class_sought', $request->get('class')))
            ->when($request->filled('session'), fn ($q) => $q->where('session_id', $request->get('session')))
            ->when($request->filled('payment'), fn ($q) => $q->where('payment_status', $request->get('payment')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $like = '%' . addcslashes(trim($request->get('q')), '%_\\') . '%';
                $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('number', 'like', $like)->orWhere('email', 'like', $like)->orWhere('phone', 'like', $like));
            });
    }

    public function index(Request $request)
    {
        $counts = Application::when($request->filled('session'), fn ($q) => $q->where('session_id', $request->get('session')))
            ->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        return view('admissions.admin.index', [
            'pagetitle' => 'Admissions',
            'rows' => $this->filtered($request)->with('session')->latest('id')->paginate(30)->withQueryString(),
            'counts' => $counts,
            'classes' => Application::whereNotNull('class_sought')->distinct()->orderBy('class_sought')->pluck('class_sought'),
            'sessions' => Schoolsession::whereIn('id', Application::distinct()->pluck('session_id'))->orderByDesc('id')->pluck('session', 'id'),
        ]);
    }

    public function show(Application $application)
    {
        if (!$application->seen_at) $application->forceFill(['seen_at' => now()])->save();
        $application->load(['files', 'events.user', 'session', 'student']);
        $dob = $application->answer('dateofbirth');
        return view('admissions.admin.show', [
            'pagetitle' => $application->displayName(),
            'a' => $application,
            'sections' => collect($application->answers)->groupBy('section'),
            'twins' => $application->name ? Application::where('id', '!=', $application->id)->where('name', $application->name)
                ->get()->filter(fn ($o) => !$dob || !$o->answer('dateofbirth') || $o->answer('dateofbirth') === $dob) : collect(),
            'fields' => AdmissionField::where('enabled', true)->orderBy('section_id')->orderBy('sort')->get(['key', 'label', 'type']),
            'templates' => AdmissionTemplate::where('enabled', true)->pluck('key')->all(),
            'arms' => DB::table('schoolclass as c')->leftJoin('schoolarm as r', 'r.id', '=', 'c.arm')->orderBy('c.schoolclass')->orderBy('r.arm')->get(['c.id', 'c.schoolclass', 'r.arm']),
            'terms' => DB::table('schoolterm')->orderBy('id')->get(['id', 'term', 'status']),
            'sessions' => Schoolsession::orderByDesc('id')->get(['id', 'session', 'status']),
            'houses' => DB::table('schoolhouses')->orderBy('house')->get(['id', 'house']),
            'mailProblem' => AdmissionMailer::problem(),
        ]);
    }

    /** Rules for the extra details some stages need. */
    protected function stageRules(): array
    {
        return [
            'status' => ['required', Rule::in(array_diff(array_keys(Application::STATUSES), ['enrolled', 'submitted']))],
            'message' => 'nullable|string|max:2000|required_if:status,more_info',
            'exam_date' => 'nullable|date|required_if:status,assessment',
            'exam_time' => 'nullable|string|max:40', 'exam_venue' => 'nullable|string|max:200',
            'offered_class' => 'nullable|string|max:150', 'offer_deadline' => 'nullable|date|after_or_equal:today',
            'request_fields' => 'nullable|array', 'request_fields.*' => 'string|exists:admission_fields,key',
        ];
    }

    protected const STAGE_MESSAGES = [
        'message.required_if' => 'Write what you need from the applicant.', 'exam_date.required_if' => 'Choose the assessment date.',
    ];

    public function status(Request $request, Application $application)
    {
        $data = $request->validate($this->stageRules(), self::STAGE_MESSAGES);
        if ($application->status === 'enrolled') return back()->with('error', 'This applicant is already a student, so the application can no longer change.');
        $mail = $this->service->move($application, $data['status'], $data, $request->boolean('send_email'));
        return $this->withMailResult(back(), 'Status changed to "' . $application->label() . '".', $mail);
    }

    protected function withMailResult($redirect, string $done, ?array $mail)
    {
        if (!$mail) return $redirect->with('success', $done);
        if ($mail['result'] === 'sent') return $redirect->with('success', $done . ' The applicant was e-mailed.');
        return $redirect->with('success', $done)->with('error', 'The applicant was NOT e-mailed: ' . $mail['error']);
    }

    public function bulk(Request $request)
    {
        $data = $request->validate($this->stageRules() + ['ids' => 'required|array|max:100', 'ids.*' => 'integer'], self::STAGE_MESSAGES);
        @set_time_limit(300);
        $moved = $sent = $failed = 0;
        foreach (Application::whereIn('id', $data['ids'])->where('status', '!=', 'enrolled')->get() as $app) {
            // Everyone keeps the class they applied for.
            $mail = $this->service->move($app, $data['status'], array_diff_key($data, ['offered_class' => 1]), $request->boolean('send_email'));
            $moved++;
            if ($mail) $mail['result'] === 'sent' ? $sent++ : $failed++;
        }
        $r = back()->with('success', "{$moved} application(s) moved to \"" . Application::STATUSES[$data['status']][0] . '".' . ($sent ? " {$sent} e-mail(s) sent." : ''));
        return $failed ? $r->with('error', "{$failed} e-mail(s) did not go out. Open the application's history to see why.") : $r;
    }

    public function score(Request $request, Application $application)
    {
        $data = $request->validate(['exam_score' => 'nullable|numeric|min:0|max:1000']);
        $application->update(['exam_score' => $data['exam_score'] ?? null]);
        $this->service->log($application, 'note', 'Assessment score: ' . ($data['exam_score'] ?? 'cleared'), null, false, auth()->id());
        return back()->with('success', 'Score saved.');
    }

    public function note(Request $request, Application $application)
    {
        $data = $request->validate(['note' => 'required|string|max:3000']);
        $this->service->log($application, 'note', 'Staff note', $data['note'], false, auth()->id());
        return back()->with('success', 'Note added. Only staff can see it.');
    }

    public function email(Request $request, Application $application, AdmissionMailer $mailer)
    {
        $data = $request->validate(['subject' => 'required|string|max:200', 'body' => 'required|string|max:5000']);
        $mail = $mailer->custom($application, $data['subject'], $data['body']);
        return $mail['result'] === 'sent' ? back()->with('success', 'E-mail sent.') : back()->with('error', 'The e-mail did not go out: ' . $mail['error']);
    }

    public function payment(Request $request, Application $application)
    {
        abort_if($application->payment_status === 'none', 422, 'No application fee is due.');
        $paid = $request->boolean('paid');
        $mail = $this->service->confirmPayment($application, $paid);
        return $this->withMailResult(back(), $paid ? 'Payment confirmed.' : 'Payment marked as not received.', $mail);
    }

    public function enrol(Request $request, Application $application, AdmissionEnrolment $enrolment)
    {
        $data = $request->validate([
            'firstname' => 'required|string|max:255', 'lastname' => 'required|string|max:255', 'othername' => 'nullable|string|max:255',
            'gender' => 'required|in:Male,Female', 'schoolclassid' => 'required|exists:schoolclass,id', 'termid' => 'required|exists:schoolterm,id',
            'sessionid' => 'required|exists:schoolsession,id', 'schoolhouseid' => 'nullable|exists:schoolhouses,id',
            'admissionNo' => 'nullable|string|max:255|unique:studentRegistration,admissionNo', 'admissionDate' => 'required|date|before_or_equal:today',
            'student_category' => 'required|in:Day,Boarding',
        ], ['admissionNo.unique' => 'Admission number :input is already in use. Leave it empty to generate one.']);
        abort_unless(in_array($application->status, ['offered', 'accepted'], true), 422, 'Offer admission before enrolling the applicant.');

        $student = $enrolment->enrol($application, $data);
        $application->refresh();
        $application->offered_class = DB::table('schoolclass')->where('id', $data['schoolclassid'])->value('schoolclass');
        $mail = $this->service->move($application, 'enrolled', [], $request->boolean('send_email'));
        return $this->withMailResult(back(), "{$student->lastname} {$student->firstname} is now a student with admission number {$student->admissionNo}.", $mail);
    }

    public function letter(Application $application)
    {
        $letter = $this->service->letter($application);
        abort_unless($letter, 404, 'There is no letter until admission is offered.');
        return view('website.admission-letter', ['letter' => $letter]);
    }

    public function file(AdmissionFile $file)
    {
        abort_unless(Storage::disk('local')->exists($file->path), 404, 'The file is missing on the server.');
        return Storage::disk('local')->response($file->path, $file->original_name, [
            'Content-Type' => $file->mime ?: 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function destroy(Application $application)
    {
        $this->service->delete($application);
        return redirect()->route('admissions.admin.index')->with('success', "Application {$application->number} and its documents were deleted.");
    }

    public function export(Request $request)
    {
        $apps = $this->filtered($request)->with('session')->orderBy('id')->get();
        $columns = $apps->flatMap(fn ($a) => collect($a->answers)->pluck('label', 'key'));
        // A cell starting with = + - @ would run as a formula in Excel.
        $safe = fn ($v) => is_string($v) && preg_match('/^[=+\-@\t\r]/', $v) && !preg_match('/^\+?[\d\s\-()]+$/', $v) ? "'" . $v : $v;
        return response()->streamDownload(function () use ($apps, $columns, $safe) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, array_map($safe, array_merge(['Application no', 'Date', 'Status', 'Session', 'Payment', 'Score'], $columns->values()->all())));
            foreach ($apps as $a) {
                $by = collect($a->answers)->keyBy('key');
                fputcsv($out, array_map($safe, array_merge(
                    [$a->number, $a->created_at->format('Y-m-d H:i'), $a->label(), $a->session?->session, $a->payment_status, $a->exam_score],
                    $columns->keys()->map(fn ($k) => isset($by[$k]) ? AdmissionService::display($by[$k]) : '')->all()
                )));
            }
            fclose($out);
        }, 'admissions-' . date('Ymd') . '.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    // ── form builder ────────────────────────────────────────────────────

    public function form()
    {
        return view('admissions.admin.form', [
            'pagetitle' => 'Application form',
            'sections' => AdmissionSection::with('fields')->orderBy('sort')->orderBy('id')->get(),
            'warnings' => $this->formWarnings(),
        ]);
    }

    /** Things that stop working when certain questions are off. */
    protected function formWarnings(): array
    {
        $on = AdmissionField::where('enabled', true)->get();
        $out = [];
        if (!$on->contains('type', 'email')) $out[] = 'No e-mail question is shown, so applicants cannot receive status e-mails.';
        elseif (!$on->contains(fn ($f) => $f->type === 'email' && $f->required)) $out[] = 'No e-mail question is compulsory. Applicants who leave it empty will not receive status e-mails.';
        if (!$on->contains(fn ($f) => in_array($f->key, ['firstname', 'lastname'], true))) $out[] = 'Neither first name nor last name is shown, so applications are listed by number only.';
        if (!$on->contains('type', 'class')) $out[] = 'The class question is hidden, so you will not know which class each applicant wants.';
        return $out;
    }

    public function saveSection(Request $request, ?AdmissionSection $section = null)
    {
        $data = $request->validate(['title' => 'required|string|max:150', 'description' => 'nullable|string|max:500']);
        $section ??= new AdmissionSection(['sort' => (int) AdmissionSection::max('sort') + 1]);
        $section->fill(['title' => $data['title'], 'description' => $data['description'] ?? null])->save();
        return back()->with('success', 'Section saved.');
    }

    public function deleteSection(AdmissionSection $section)
    {
        if ($section->fields()->exists()) return back()->with('error', 'Move or delete the questions in this section first.');
        $section->delete();
        return back()->with('success', 'Section deleted.');
    }

    public function saveField(Request $request, ?AdmissionField $field = null)
    {
        $new = !$field;
        $field ??= new AdmissionField(['enabled' => true, 'is_system' => false]);
        $request->merge(['options' => collect(preg_split('/\R/', (string) $request->input('options')))->map(fn ($o) => trim($o))->filter()->unique()->values()->all()]);
        $type = $field->is_system ? $field->type : $request->input('type');
        $data = $request->validate([
            'label' => 'required|string|max:200', 'section_id' => 'required|exists:admission_sections,id', 'help' => 'nullable|string|max:300',
            'width' => 'required|in:half,full',
            'type' => $field->is_system ? 'nullable' : ['required', Rule::in(array_keys(AdmissionField::TYPES))],
            'options' => in_array($type, AdmissionField::WITH_OPTIONS, true) ? 'required|array|min:2|max:100' : 'nullable|array',
            'options.*' => 'string|max:150',
        ], ['options.required' => 'Write at least two choices, one per line.', 'options.min' => 'Write at least two choices, one per line.']);

        if ($new) {
            $base = 'x_' . (Str::slug(Str::limit($data['label'], 40, ''), '_') ?: 'field');
            $key = $base;
            for ($i = 2; AdmissionField::where('key', $key)->exists(); $i++) $key = $base . '_' . $i;
            $field->key = $key;
        }
        if ($new || $field->section_id !== (int) $data['section_id']) {
            $field->sort = (int) AdmissionField::where('section_id', $data['section_id'])->max('sort') + 1;
        }
        $field->fill([
            'label' => $data['label'], 'section_id' => $data['section_id'], 'type' => $type, 'help' => $data['help'] ?? null, 'width' => $data['width'],
            'options' => in_array($type, AdmissionField::WITH_OPTIONS, true) ? $data['options'] : null, 'required' => $request->boolean('required'),
        ])->save();
        return back()->with('success', $new ? 'Question added.' : 'Question saved.');
    }

    /** The "Show" and "Compulsory" switches. */
    public function toggleField(Request $request, AdmissionField $field)
    {
        $data = $request->validate(['what' => 'required|in:enabled,required', 'on' => 'required|boolean']);
        $field->update([$data['what'] => (bool) $data['on']]);
        return response()->json(['ok' => true, 'warnings' => $this->formWarnings()]);
    }

    public function deleteField(AdmissionField $field)
    {
        if ($field->is_system) return back()->with('error', 'Built-in questions can be hidden but not deleted.');
        $field->delete();
        return back()->with('success', 'Question deleted. Answers already received are kept.');
    }

    /** New order of sections, or of the questions in a section. */
    public function order(Request $request)
    {
        $data = $request->validate(['what' => 'required|in:sections,fields', 'ids' => 'required|array', 'ids.*' => 'integer']);
        $model = $data['what'] === 'sections' ? AdmissionSection::class : AdmissionField::class;
        foreach ($data['ids'] as $i => $id) $model::whereKey($id)->update(['sort' => $i + 1]);
        return response()->json(['ok' => true]);
    }

    // ── settings & e-mails ──────────────────────────────────────────────

    public function settings()
    {
        return view('admissions.admin.settings', [
            'pagetitle' => 'Admission settings', 's' => AdmissionForm::settings(), 'allClasses' => AdmissionForm::allClasses(),
            'chosen' => (array) json_decode((string) AdmissionForm::get('classes', '[]'), true),
            'sessions' => Schoolsession::orderByDesc('id')->get(['id', 'session', 'status']),
        ]);
    }

    public function saveSettings(Request $request)
    {
        $data = $request->validate([
            'opens_on' => 'nullable|date', 'closes_on' => 'nullable|date|after_or_equal:opens_on', 'session_id' => 'nullable|exists:schoolsession,id',
            'classes' => 'nullable|array', 'classes.*' => 'string|max:150', 'intro' => 'nullable|string|max:2000', 'closed_message' => 'nullable|string|max:1000',
            'number_prefix' => 'required|alpha_num|max:10', 'notify_emails' => 'nullable|string|max:500',
            'fee_amount' => 'nullable|numeric|min:0|max:10000000|required_if_accepted:fee_enabled', 'fee_instructions' => 'nullable|string|max:2000',
            'declaration' => 'nullable|string|max:1000', 'offer_days' => 'required|integer|min:1|max:365', 'max_file_mb' => 'required|integer|min:1|max:20',
            'letter_body' => 'required|string|max:10000', 'letter_name' => 'nullable|string|max:150', 'letter_title' => 'nullable|string|max:150',
        ], ['fee_amount.required_if_accepted' => 'Enter the application fee, or switch it off.']);
        foreach (array_filter(array_map('trim', explode(',', $data['notify_emails'] ?? ''))) as $e) {
            if (!filter_var($e, FILTER_VALIDATE_EMAIL)) return back()->withInput()->withErrors(['notify_emails' => "\"{$e}\" is not a valid e-mail address."]);
        }
        $values = array_map(fn ($v) => $v ?? '', $data);
        $values['classes'] = array_values($data['classes'] ?? []);
        $values['open'] = $request->boolean('open') ? '1' : '0';
        $values['fee_enabled'] = $request->boolean('fee_enabled') ? '1' : '0';
        AdmissionForm::put($values);
        return back()->with('success', 'Admission settings saved.');
    }

    public function emails()
    {
        return view('admissions.admin.emails', [
            'pagetitle' => 'Admission e-mails', 'templates' => AdmissionTemplate::orderBy('id')->get(), 'mailProblem' => AdmissionMailer::problem(),
        ]);
    }

    public function saveEmails(Request $request)
    {
        $data = $request->validate(['t' => 'required|array', 't.*.subject' => 'required|string|max:200', 't.*.body' => 'required|string|max:5000']);
        foreach ($data['t'] as $id => $t) {
            AdmissionTemplate::whereKey($id)->update(['subject' => $t['subject'], 'body' => $t['body'], 'enabled' => $request->boolean("t.$id.enabled")]);
        }
        return back()->with('success', 'E-mails saved.');
    }

    public function testEmail(Request $request)
    {
        $data = $request->validate(['to' => 'required|email|max:150']);
        if ($p = AdmissionMailer::problem()) return back()->with('error', $p);
        try {
            Mail::to($data['to'])->send(new AdmissionMail('Admissions test e-mail', 'If you can read this, admission e-mails from ' . WebsiteContent::school()->name . ' are working.'));
        } catch (\Throwable $e) {
            return back()->with('error', 'The mail server refused it: ' . mb_substr($e->getMessage(), 0, 250));
        }
        return back()->with('success', "Test e-mail sent to {$data['to']}. Check the inbox and the spam folder.");
    }
}
