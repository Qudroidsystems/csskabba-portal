@extends('layouts.master')

@php $S = \App\Models\Admission\AdmissionApplication::STATUSES; @endphp

@section('content')
<div class="main-content"><div class="page-content"><div class="container-fluid">
    <x-cb.hero title="Admission e-mails" icon="ri-mail-send-line" subtitle="What applicants receive each time their application moves to a new stage." />
    @include('admissions.admin._nav')
    @if($mailProblem)<div class="cb-banner warning"><i class="ri-mail-close-line"></i><div><b>Applicants are not getting e-mails.</b> {{ $mailProblem }}</div></div>@endif

    <div class="row g-3">
        <div class="col-xl-8"><form method="POST" action="{{ route('admissions.admin.emails.save') }}">@csrf
            <div class="accordion mb-3" id="tpl">
            @foreach($templates as $t)
                <div class="accordion-item">
                    <h2 class="accordion-header"><button class="accordion-button collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#t{{ $t->id }}"><b class="me-2">{{ $t->key === 'payment_confirmed' ? 'Payment confirmed' : ($S[$t->key][0] ?? $t->key) }}</b>@if(!$t->enabled)<span class="badge bg-secondary">Off</span>@endif</button></h2>
                    <div id="t{{ $t->id }}" class="accordion-collapse collapse" data-bs-parent="#tpl"><div class="accordion-body">
                        <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" name="t[{{ $t->id }}][enabled]" value="1" id="e{{ $t->id }}" @checked($t->enabled)><label class="form-check-label" for="e{{ $t->id }}">Send this e-mail</label></div>
                        <label class="form-label" for="u{{ $t->id }}">Subject</label><input class="form-control mb-3" id="u{{ $t->id }}" name="t[{{ $t->id }}][subject]" required maxlength="200" value="{{ old("t.$t->id.subject", $t->subject) }}">
                        <label class="form-label" for="b{{ $t->id }}">Message</label><textarea class="form-control" id="b{{ $t->id }}" name="t[{{ $t->id }}][body]" required maxlength="5000" rows="9">{{ old("t.$t->id.body", $t->body) }}</textarea>
                    </div></div>
                </div>
            @endforeach
            </div>
            <button class="btn btn-primary">Save e-mails</button>
        </form></div>
        <div class="col-xl-4">
            <x-cb.card title="Words you can use" icon="ri-braces-line" class="mb-3"><p class="small">These are replaced with the applicant's details.</p>
                @foreach(\App\Services\Admission\AdmissionMailer::PLACEHOLDERS as $k => $l)<div class="small mb-1"><code>{{ '{' . $k . '}' }}</code> {{ $l }}</div>@endforeach</x-cb.card>
            <x-cb.card title="Send a test" icon="ri-send-plane-line"><form method="POST" action="{{ route('admissions.admin.emails.test') }}" class="input-group">@csrf<input type="email" class="form-control" name="to" required placeholder="Your e-mail" aria-label="Your e-mail" value="{{ auth()->user()->email }}"><button class="btn btn-light border">Send</button></form></x-cb.card>
        </div>
    </div>
</div></div></div>
@endsection
