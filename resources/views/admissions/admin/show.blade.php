@extends('layouts.master')

@php
    use App\Services\Admission\AdmissionService;
    $manage = auth()->user()->can('Manage admissions');
    $photo = $a->files->first(fn ($f) => $f->isImage() && $f->field_key === 'passport');
    $wa = \App\Services\Messaging\MessagingService::normalizePhone($a->phone);
    $canEnrol = $manage && in_array($a->status, ['offered', 'accepted'], true);
    $cur = $a->offered_class ?: $a->class_sought;
@endphp

@section('content')
<div class="main-content"><div class="page-content"><div class="container-fluid">
    <x-cb.hero :title="$a->displayName()" icon="ri-user-add-line" :subtitle="implode(' · ', array_filter([$a->number, $cur, $a->session?->session, 'Sent ' . $a->created_at->format('d M Y, H:i')]))" :back="route('admissions.admin.index')" back-label="Applications">
        <x-slot:pills><span class="cb-meta-pill"><span class="badge bg-{{ $a->colour() }}">{{ $a->label() }}</span></span></x-slot:pills>
    </x-cb.hero>
    @include('admissions.admin._nav')
    @if($mailProblem && $manage)<div class="cb-banner warning"><i class="ri-mail-close-line"></i><div>{{ $mailProblem }}</div></div>@endif
    @if($twins->count())<div class="cb-banner warning"><i class="ri-file-copy-line"></i><div>Another application has the same name: @foreach($twins as $t)<a href="{{ route('admissions.admin.show', $t->id) }}">{{ $t->number }} ({{ $t->label() }})</a>@if(!$loop->last), @endif @endforeach</div></div>@endif

    <div class="row g-3">
        <div class="col-xl-8">
            <x-cb.card title="Application" icon="ri-file-user-line">
                @if($photo)<img src="{{ route('admissions.admin.file', $photo->id) }}" alt="Passport photograph" class="rounded float-end ms-3 mb-2" style="width:120px;height:150px;object-fit:cover">@endif
                @foreach($sections as $title => $rows)
                    <h6 class="{{ $loop->first ? '' : 'mt-4' }}">{{ $title }}</h6>
                    <div class="row g-2" @if($loop->first && $photo) style="margin-right:135px" @endif>
                        @foreach($rows as $r)<div class="col-sm-6"><div class="small text-muted">{{ $r['label'] }}</div><div class="fw-medium text-break">{!! nl2br(e(AdmissionService::display($r))) ?: '<span class="text-muted">Not given</span>' !!}</div></div>@endforeach
                    </div>
                @endforeach
                <h6 class="mt-4">Files received</h6>
                @forelse($a->files as $f)
                    <a class="d-flex align-items-center gap-2 border rounded p-2 mb-2 text-reset" href="{{ route('admissions.admin.file', $f->id) }}" target="_blank" rel="noopener"><i class="{{ $f->isImage() ? 'ri-image-line' : 'ri-file-pdf-2-line' }} fs-5"></i><span class="flex-grow-1 text-break">{{ $f->label }}<span class="small text-muted d-block">{{ $f->original_name }}, {{ max(1, round($f->size / 1024)) }} KB</span></span><i class="ri-external-link-line"></i></a>
                @empty<p class="text-muted mb-0">No documents were sent.</p>@endforelse
            </x-cb.card>

            <x-cb.card title="History" icon="ri-history-line" class="mt-3">
                @foreach($a->events as $e)
                    <div class="border-bottom py-2">
                        <div class="d-flex justify-content-between gap-2 flex-wrap"><span class="fw-semibold"><i class="{{ ['email' => 'ri-mail-line', 'note' => 'ri-sticky-note-line', 'payment' => 'ri-bank-card-line', 'applicant' => 'ri-user-line'][$e->type] ?? 'ri-arrow-right-circle-line' }} me-1"></i>{{ $e->title }}
                            @if($e->email_result)<span class="badge {{ $e->email_result === 'sent' ? 'bg-success' : 'bg-danger' }}">{{ ['sent' => 'Sent', 'failed' => 'Failed', 'skipped' => 'Not sent', 'logged' => 'Not delivered'][$e->email_result] }}</span>@endif</span>
                            <span class="small text-muted">{{ $e->user?->name ? $e->user->name . ', ' : '' }}{{ $e->created_at->format('d M Y, H:i') }}</span></div>
                        @if($e->type === 'email')<details class="small"><summary>Read the e-mail</summary><div class="mt-1 text-break" style="white-space:pre-line">{{ $e->body }}</div></details>
                        @elseif($e->body)<div class="small text-break" style="white-space:pre-line">{{ $e->body }}</div>@endif
                    </div>
                @endforeach
            </x-cb.card>
        </div>

        <div class="col-xl-4">
            @if($a->student)
                <x-cb.card title="Registered student" icon="ri-graduation-cap-line" class="mb-3"><p class="mb-2">Admission number <b>{{ $a->student->admissionNo }}</b></p><a class="btn btn-primary btn-sm" href="{{ route('student.show', $a->student_id) }}">Open student record</a></x-cb.card>
            @endif
            @if($canEnrol)
                <x-cb.card title="Register as a student" icon="ri-graduation-cap-line" class="mb-3"><p>Creates the student record from this form, with the class, photo and parent details filled in.</p><button class="btn btn-success w-100" data-bs-toggle="modal" data-bs-target="#enrol"><i class="ri-user-follow-line me-1"></i>Enrol</button></x-cb.card>
            @endif
            @if($manage && $a->status !== 'enrolled')
                <x-cb.card title="Change stage" icon="ri-route-line" class="mb-3"><form method="POST" action="{{ route('admissions.admin.status', $a->id) }}">@csrf @include('admissions.admin._stage', ['single' => $a])<button class="btn btn-primary w-100">Change stage</button></form></x-cb.card>
            @endif

            <x-cb.card title="Contact" icon="ri-contacts-line" class="mb-3">
                <div class="mb-1"><i class="ri-mail-line me-1"></i>@if($a->email)<a href="mailto:{{ $a->email }}" class="text-break">{{ $a->email }}</a>@else<span class="text-muted">No e-mail given</span>@endif</div>
                <div class="mb-3"><i class="ri-phone-line me-1"></i>@if($a->phone)<a href="tel:{{ $a->phone }}">{{ $a->phone }}</a>@if($wa) · <a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener">WhatsApp</a>@endif @else<span class="text-muted">No phone given</span>@endif</div>
                @if($manage)<div class="d-flex flex-wrap gap-2"><button class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#mail" @disabled(!$a->email)>Write an e-mail</button><button class="btn btn-sm btn-light" id="copy" data-link="{{ $a->trackUrl() }}">Copy applicant's link</button></div>@endif
                @if(in_array($a->status, ['offered', 'accepted', 'enrolled'], true))<a class="btn btn-sm btn-light mt-2" target="_blank" href="{{ route('admissions.admin.letter', $a->id) }}">Admission letter</a>@endif
            </x-cb.card>

            @if($a->fee_amount)
                <x-cb.card title="Application fee" icon="ri-bank-card-line" class="mb-3">
                    <p>₦{{ number_format($a->fee_amount, 2) }}: <b>{{ ['unpaid' => 'not paid', 'submitted' => 'applicant says it is paid', 'paid' => 'paid'][$a->payment_status] ?? '' }}</b>@if($a->payment_reference)<br><span class="small">Reference: {{ $a->payment_reference }}</span>@endif</p>
                    @if($manage)<form method="POST" action="{{ route('admissions.admin.payment', $a->id) }}" class="d-flex gap-2">@csrf
                        @if($a->payment_status !== 'paid')<button name="paid" value="1" class="btn btn-sm btn-success">Confirm payment</button>@endif
                        @if($a->payment_status !== 'unpaid')<button name="paid" value="0" class="btn btn-sm btn-light">Mark as not paid</button>@endif</form>@endif
                </x-cb.card>
            @endif

            @if($a->exam_date || $a->exam_score !== null)
                <x-cb.card title="Assessment" icon="ri-calendar-check-line" class="mb-3">
                    <p>{{ implode(', ', array_filter([$a->exam_date?->format('D, d M Y'), $a->exam_time, $a->exam_venue])) }}</p>
                    @if($manage)<form method="POST" action="{{ route('admissions.admin.score', $a->id) }}" class="input-group">@csrf<input type="number" step="0.01" min="0" max="1000" name="exam_score" class="form-control" value="{{ $a->exam_score !== null ? $a->exam_score + 0 : '' }}" placeholder="Score" aria-label="Score"><button class="btn btn-light border">Save score</button></form>
                    @elseif($a->exam_score !== null)<b>Score: {{ $a->exam_score + 0 }}</b>@endif
                </x-cb.card>
            @endif

            @if($manage)
                <x-cb.card title="Staff note" icon="ri-sticky-note-line" class="mb-3"><form method="POST" action="{{ route('admissions.admin.note', $a->id) }}">@csrf<textarea class="form-control mb-2" name="note" rows="2" required maxlength="3000" placeholder="Only staff see this" aria-label="Staff note"></textarea><button class="btn btn-sm btn-light">Add note</button></form></x-cb.card>
                <form method="POST" action="{{ route('admissions.admin.delete', $a->id) }}" onsubmit="return confirm('Delete this application, its documents and its history? This cannot be undone.')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete application</button></form>
            @endif
        </div>
    </div>

    @if($manage)
    <div class="modal fade" id="mail" tabindex="-1" aria-labelledby="mailT" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" method="POST" action="{{ route('admissions.admin.email', $a->id) }}">@csrf
        <div class="modal-header"><h5 class="modal-title" id="mailT">E-mail {{ $a->email }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body"><label class="form-label" for="ms">Subject</label><input id="ms" class="form-control mb-3" name="subject" required maxlength="200" value="Your application ({{ $a->number }})"><label class="form-label" for="mb">Message</label><textarea id="mb" class="form-control" name="body" rows="7" required maxlength="5000">Dear Parent/Guardian,

</textarea><div class="form-text">A button to the applicant's page is added below your message.</div></div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Send</button></div>
    </form></div></div>
    @endif

    @if($canEnrol)
    <div class="modal fade" id="enrol" tabindex="-1" aria-labelledby="enrolT" aria-hidden="true"><div class="modal-dialog modal-lg"><form class="modal-content" method="POST" action="{{ route('admissions.admin.enrol', $a->id) }}">@csrf
        <div class="modal-header"><h5 class="modal-title" id="enrolT">Register {{ $a->displayName() }}</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body"><div class="row g-3">
            <div class="col-md-4"><label class="form-label" for="en1">Last name</label><input id="en1" class="form-control" name="lastname" required value="{{ old('lastname', $a->answer('lastname')) }}"></div>
            <div class="col-md-4"><label class="form-label" for="en2">First name</label><input id="en2" class="form-control" name="firstname" required value="{{ old('firstname', $a->answer('firstname')) }}"></div>
            <div class="col-md-4"><label class="form-label" for="en3">Other names</label><input id="en3" class="form-control" name="othername" value="{{ old('othername', $a->answer('othername')) }}"></div>
            <div class="col-md-4"><label class="form-label" for="en4">Gender</label><select id="en4" class="form-select" name="gender" required><option value="">Choose…</option>@foreach(['Male', 'Female'] as $g)<option @selected(old('gender', $a->answer('gender')) === $g)>{{ $g }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label" for="en5">Class and arm</label><select id="en5" class="form-select" name="schoolclassid" required><option value="">Choose…</option>@foreach($arms as $c)<option value="{{ $c->id }}" @selected(old('schoolclassid') ? (string) old('schoolclassid') === (string) $c->id : $arms->where('schoolclass', $cur)->count() === 1 && $c->schoolclass === $cur)>{{ $c->schoolclass }} {{ $c->arm }}{{ $c->schoolclass === $cur ? ' (offered)' : '' }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label" for="en6">Day or boarding</label><select id="en6" class="form-select" name="student_category" required>@foreach(['Day', 'Boarding'] as $g)<option @selected(old('student_category', $a->answer('student_category', 'Day')) === $g)>{{ $g }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label" for="en7">Session</label><select id="en7" class="form-select" name="sessionid" required>@foreach($sessions as $s)<option value="{{ $s->id }}" @selected((int) old('sessionid', $a->session_id) === $s->id)>{{ $s->session }}{{ $s->status === 'Current' ? ' (current)' : '' }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label" for="en8">Term</label><select id="en8" class="form-select" name="termid" required>@foreach($terms as $t)<option value="{{ $t->id }}" @selected(old('termid') ? (int) old('termid') === $t->id : $t->status)>{{ $t->term }}</option>@endforeach</select></div>
            <div class="col-md-4"><label class="form-label" for="en9">House</label><select id="en9" class="form-select" name="schoolhouseid"><option value="">None yet</option>@foreach($houses as $h)<option value="{{ $h->id }}" @selected((int) old('schoolhouseid') === $h->id)>{{ $h->house }}</option>@endforeach</select></div>
            <div class="col-md-6"><label class="form-label" for="en10">Admission number</label><input id="en10" class="form-control" name="admissionNo" value="{{ old('admissionNo') }}" placeholder="Leave empty to generate the next one"></div>
            <div class="col-md-6"><label class="form-label" for="en11">Admission date</label><input type="date" id="en11" class="form-control" name="admissionDate" required max="{{ today()->toDateString() }}" value="{{ old('admissionDate', today()->toDateString()) }}"></div>
            <div class="col-12"><div class="form-check"><input class="form-check-input" type="checkbox" name="send_email" value="1" id="en12" checked><label class="form-check-label" for="en12">Send the welcome e-mail with the admission number</label></div></div>
        </div></div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-success">Enrol student</button></div>
    </form></div></div>
    @if($errors->any() && old('admissionDate'))<script>window.addEventListener('load', () => bootstrap.Modal.getOrCreateInstance('#enrol').show());</script>@endif
    @endif
</div></div></div>
<script>
document.getElementById('copy')?.addEventListener('click', async e => {
    const b = e.currentTarget;
    try { await navigator.clipboard.writeText(b.dataset.link); b.textContent = 'Copied'; } catch (x) { window.prompt('Copy this link', b.dataset.link); }
});
</script>
@endsection
