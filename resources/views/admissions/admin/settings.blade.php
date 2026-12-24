@extends('layouts.master')

@php $v = fn ($k) => old($k, $s[$k] ?? ''); @endphp

@section('content')
<div class="main-content"><div class="page-content"><div class="container-fluid">
    <x-cb.hero title="Admission settings" icon="ri-settings-4-line" subtitle="When applications are open, for which classes, the application fee and the admission letter." />
    @include('admissions.admin._nav')

    <form method="POST" action="{{ route('admissions.admin.settings.save') }}">@csrf
    <div class="row g-3">
        <div class="col-xl-6">
            <x-cb.card title="Applications" icon="ri-door-open-line" class="mb-3">
                <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" name="open" value="1" id="open" @checked($v('open') === '1')><label class="form-check-label" for="open">Accept applications on the website</label></div>
                <div class="row g-3 mb-3">
                    <div class="col-6"><label class="form-label" for="o1">Opens on (optional)</label><input type="date" class="form-control" id="o1" name="opens_on" value="{{ $v('opens_on') }}"></div>
                    <div class="col-6"><label class="form-label" for="o2">Closes on (optional)</label><input type="date" class="form-control" id="o2" name="closes_on" value="{{ $v('closes_on') }}"></div>
                    <div class="col-12"><label class="form-label" for="o3">Admitting for session</label><select class="form-select" id="o3" name="session_id"><option value="">The current session</option>@foreach($sessions as $x)<option value="{{ $x->id }}" @selected((string) $v('session_id') === (string) $x->id)>{{ $x->session }}{{ $x->status === 'Current' ? ' (current)' : '' }}</option>@endforeach</select></div>
                </div>
                <span class="form-label d-block">Classes open for admission</span>
                <div class="d-flex flex-wrap gap-3 mb-1">@foreach($allClasses as $i => $c)<div class="form-check"><input class="form-check-input" type="checkbox" name="classes[]" value="{{ $c }}" id="c{{ $i }}" @checked(in_array($c, old('classes', $chosen), true))><label class="form-check-label" for="c{{ $i }}">{{ $c }}</label></div>@endforeach</div>
                <div class="form-text mb-3">Tick none to offer every class.</div>
                <label class="form-label" for="o4">Text above the form</label><textarea class="form-control mb-3" id="o4" name="intro" rows="3" maxlength="2000">{{ $v('intro') }}</textarea>
                <label class="form-label" for="o5">Message when applications are closed</label><textarea class="form-control mb-3" id="o5" name="closed_message" rows="2" maxlength="1000">{{ $v('closed_message') }}</textarea>
                <label class="form-label" for="o6">Declaration the applicant must tick (empty = none)</label><textarea class="form-control" id="o6" name="declaration" rows="2" maxlength="1000">{{ $v('declaration') }}</textarea>
            </x-cb.card>
            <x-cb.card title="Office" icon="ri-building-line">
                <label class="form-label" for="o7">Tell these addresses about new applications</label><input class="form-control" id="o7" name="notify_emails" maxlength="500" value="{{ $v('notify_emails') }}" placeholder="admissions@school.ng, principal@school.ng"><div class="form-text mb-3">Separate with commas. Staff with the "Manage admissions" permission also get a portal alert.</div>
                <div class="row g-3"><div class="col-6"><label class="form-label" for="o8">Application numbers start with</label><input class="form-control" id="o8" name="number_prefix" required maxlength="10" value="{{ $v('number_prefix') }}"></div>
                <div class="col-6"><label class="form-label" for="o9">Largest file (MB)</label><input type="number" min="1" max="20" class="form-control" id="o9" name="max_file_mb" required value="{{ $v('max_file_mb') }}"><div class="form-text">This server accepts up to {{ ini_get('upload_max_filesize') }} per file.</div></div></div>
            </x-cb.card>
        </div>
        <div class="col-xl-6">
            <x-cb.card title="Application fee" icon="ri-bank-card-line" class="mb-3">
                <div class="form-check form-switch mb-3"><input class="form-check-input" type="checkbox" role="switch" name="fee_enabled" value="1" id="p0" @checked($v('fee_enabled') === '1')><label class="form-check-label" for="p0">Charge an application fee</label></div>
                <label class="form-label" for="p1">Amount (₦)</label><input type="number" step="0.01" min="0" class="form-control mb-3" id="p1" name="fee_amount" value="{{ $v('fee_amount') }}">
                <label class="form-label" for="p2">How to pay</label><textarea class="form-control" id="p2" name="fee_instructions" rows="4" maxlength="2000" placeholder="Bank, account number, account name">{{ $v('fee_instructions') }}</textarea>
                <div class="form-text">Applicants pay into the school's account, then send the reference or receipt from their application page. You confirm it here.</div>
            </x-cb.card>
            <x-cb.card title="Offers and admission letter" icon="ri-award-line">
                <label class="form-label" for="l0">Days to accept an offer</label><input type="number" min="1" max="365" class="form-control mb-3" id="l0" name="offer_days" required value="{{ $v('offer_days') }}">
                <label class="form-label" for="l1">Letter</label><textarea class="form-control" id="l1" name="letter_body" rows="12" required maxlength="10000">{{ $v('letter_body') }}</textarea><div class="form-text mb-3">The school's name, logo and address are added at the top. You can use {name}, {number}, {class}, {session}, {school}, {offer_deadline} and {admission_no}.</div>
                <div class="row g-3"><div class="col-6"><label class="form-label" for="l2">Signed by</label><input class="form-control" id="l2" name="letter_name" maxlength="150" value="{{ $v('letter_name') }}"></div><div class="col-6"><label class="form-label" for="l3">Title</label><input class="form-control" id="l3" name="letter_title" maxlength="150" value="{{ $v('letter_title') }}"></div></div>
            </x-cb.card>
        </div>
    </div>
    <button class="btn btn-primary mt-3">Save settings</button>
    </form>
</div></div></div>
@endsection
