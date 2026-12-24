{{-- The application form the admin designed under portal › Admissions › Form. $form: see AdmissionForm::payload(). --}}
@push('head')<link href="{{ asset('website/admissions.css') }}?v={{ @filemtime(public_path('website/admissions.css')) }}" rel="stylesheet">@endpush
<section class="section cream" id="apply">
    <div class="container" style="max-width:900px">
        <div class="section-head center" style="margin-bottom:32px">
            <span class="eyebrow">Apply online</span>
            <h2>Application form @if($form['session'])<span class="adm-session">{{ $form['session'] }}</span>@endif</h2>
            @if($form['open'])
                <p class="lead">{{ $form['intro'] }}</p>
                @if($form['closes_on'])<p><i class="ri-calendar-line"></i> Applications close on <b>{{ $form['closes_on'] }}</b>.</p>@endif
                @if($form['fee'])<p><i class="ri-bank-card-line"></i> Application fee: <b>₦{{ number_format($form['fee'], 2) }}</b>. You will see how to pay after you send the form.</p>@endif
            @endif
            <p>Already applied? <a href="{{ route('site.admission.track') }}">Check your application</a></p>
        </div>

        @if(!$form['open'])
            <div class="panel center"><i class="ri-door-closed-line" style="font-size:2.6rem;color:var(--primary)"></i><h3>Applications are closed</h3><p style="margin:0">{{ $form['closed_message'] }}</p></div>
        @else
            <form class="panel form adm-form" method="POST" action="{{ route('site.admission.submit') }}" enctype="multipart/form-data" data-steps data-draft="admission-form">@csrf
                <input type="text" name="website" class="hp" tabindex="-1" autocomplete="off" aria-hidden="true">
                <input type="hidden" name="submission_id" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                <ol class="adm-steps" aria-label="Steps" hidden>
                    @foreach($form['sections'] as $i => $sec)<li><span>{{ $i + 1 }}</span>{{ $sec['title'] }}</li>@endforeach
                </ol>
                <div class="adm-alert" role="alert" tabindex="-1" @if(!$errors->any()) hidden @endif>{{ $errors->first() }}</div>

                @foreach($form['sections'] as $sec)
                    <div class="adm-step" role="group" aria-label="{{ $sec['title'] }}">
                        <h3 tabindex="-1">{{ $sec['title'] }}</h3>
                        @if($sec['description'])<p class="muted">{{ $sec['description'] }}</p>@endif
                        <div class="adm-grid">
                            @foreach($sec['fields'] as $q)@include('website.partials.admission-field', ['q' => $q, 'maxMb' => $form['max_mb']])@endforeach
                            @if($loop->last && $form['declaration'])
                                <div class="adm-q full" data-key="declaration">
                                    <input type="hidden" name="has_declaration" value="1">
                                    <label class="adm-declare"><input type="checkbox" name="declaration" value="1" required> <span>{{ $form['declaration'] }} <span class="star">*</span></span></label>
                                    <div class="err" role="alert"></div>
                                </div>
                            @endif
                        </div>
                    </div>
                @endforeach

                <div class="adm-nav">
                    <button type="button" class="btn btn-outline" data-back hidden><i class="ri-arrow-left-line"></i> Back</button>
                    <button type="button" class="btn btn-primary" data-next hidden>Continue <i class="ri-arrow-right-line"></i></button>
                    <button type="submit" class="btn btn-primary" data-send>Submit application <i class="ri-send-plane-line"></i></button>
                </div>
            </form>
            @if($form['lgas'])<script type="application/json" id="adm-lgas">{!! json_encode($form['lgas'], JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>@endif
        @endif
    </div>
</section>
@push('scripts')<script src="{{ asset('website/admissions.js') }}?v={{ @filemtime(public_path('website/admissions.js')) }}" defer></script>@endpush
