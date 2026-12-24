@extends('website.layout', ['pageTitle' => 'Check your application'])

@push('head')<link href="{{ asset('website/admissions.css') }}?v={{ @filemtime(public_path('website/admissions.css')) }}" rel="stylesheet">@endpush

@section('content')
    @include('website.partials.page-hero', ['title' => 'Check your application', 'lead' => 'See where your application has reached, answer an offer or send what the school asked for.', 'crumbs' => [['Admissions', route('site.admissions')], ['Check your application', null]]])
    <section class="section">
        <div class="container" style="max-width:560px">
            <form class="panel form" method="POST" action="{{ route('site.admission.track.find') }}">@csrf
                <div><label for="number">Application number</label><input id="number" name="number" required maxlength="40" value="{{ old('number') }}" placeholder="e.g. ADM/{{ date('Y') }}/0001" autocomplete="off"></div>
                <div><label for="contact">E-mail or phone used on the form</label><input id="contact" name="contact" required maxlength="150" value="{{ old('contact') }}"></div>
                @if($errors->any())<div class="err" role="alert">{{ $errors->first() }}</div>@endif
                <div><button class="btn btn-primary" type="submit">Open my application <i class="ri-arrow-right-line"></i></button></div>
            </form>
            <p class="center" style="margin-top:22px">Not applied yet? <a href="{{ route('site.admissions') }}#apply">Fill the form</a></p>
        </div>
    </section>
@endsection
