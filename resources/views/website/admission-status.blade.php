@extends('website.layout', ['pageTitle' => 'Application ' . $app['number']])

@push('head')
    <meta name="robots" content="noindex,nofollow"><meta name="referrer" content="no-referrer">
    <link href="{{ asset('website/admissions.css') }}?v={{ @filemtime(public_path('website/admissions.css')) }}" rel="stylesheet">
@endpush
@push('scripts')<script src="{{ asset('website/admissions.js') }}?v={{ @filemtime(public_path('website/admissions.js')) }}" defer></script>@endpush

@php
    $post = route('site.admission.respond', $app['token']);
    $tone = ['offered' => 'good', 'accepted' => 'good', 'enrolled' => 'good', 'more_info' => 'warn', 'waitlisted' => 'warn', 'rejected' => 'off', 'declined' => 'off', 'withdrawn' => 'off'][$app['status']] ?? '';
@endphp

@section('content')
<section class="section adm-page" style="padding-top:48px">
    <div class="container" style="max-width:900px">
        <div class="adm-head">
            <div><span class="eyebrow">Application {{ $app['number'] }}</span><h1>{{ $app['name'] }}</h1>
                <p>{{ implode(' · ', array_filter([$app['class'], $app['session'], 'Sent ' . $app['submitted_on']])) }}</p></div>
            <button type="button" class="btn btn-outline btn-sm no-print" data-print><i class="ri-printer-line"></i> Print slip</button>
        </div>

        <div class="panel adm-now {{ $tone }}">
            <b class="adm-status">{{ $app['status_label'] }}</b>
            <p>{{ $app['status_text'] }}</p>
            @if($app['exam'])
                <dl class="adm-facts"><div><dt>Date</dt><dd>{{ $app['exam']['date'] ?? 'To be announced' }}</dd></div><div><dt>Time</dt><dd>{{ $app['exam']['time'] ?: 'To be announced' }}</dd></div><div><dt>Venue</dt><dd>{{ $app['exam']['venue'] ?: 'The school' }}</dd></div></dl>
            @endif
            @if($app['admission_no'])<p>Admission number: <b>{{ $app['admission_no'] }}</b></p>@endif
            @if($app['note'])<blockquote>{!! nl2br(e($app['note'])) !!}</blockquote>@endif

            @if($app['status'] === 'offered')
                @if($app['offer_expired'])<p><b>The date for accepting this offer ({{ $app['offer_deadline'] }}) has passed.</b> Please contact the school.</p>
                @else
                    <p>Please answer on or before <b>{{ $app['offer_deadline'] }}</b>.</p>
                    <div class="adm-actions no-print">
                        <form method="POST" action="{{ $post }}">@csrf<input type="hidden" name="action" value="accept"><button class="btn btn-primary"><i class="ri-check-line"></i> Accept the offer</button></form>
                        <details><summary class="btn btn-outline">Decline</summary><form method="POST" action="{{ $post }}" class="adm-confirm">@csrf<input type="hidden" name="action" value="decline"><p>Decline this offer? The place may be given to another child.</p><button class="btn btn-outline btn-sm">Yes, decline the offer</button></form></details>
                    </div>
                @endif
            @endif
            @if($app['has_letter'])<p class="no-print" style="margin:16px 0 0"><a class="link-arrow" href="{{ route('site.admission.letter', $app['token']) }}" target="_blank"><i class="ri-file-text-line"></i> Open the admission letter</a></p>@endif
        </div>

        @if($app['status'] === 'more_info')
            <form class="panel form adm-form no-print" method="POST" action="{{ $post }}" enctype="multipart/form-data">@csrf
                <input type="hidden" name="action" value="update">
                <h3 style="margin:0">Send what the school asked for</h3>
                <div class="adm-alert" role="alert" tabindex="-1" @if(!$errors->any()) hidden @endif>{{ $errors->first() }}</div>
                <div class="adm-grid">
                    @foreach($app['requested'] as $q)@include('website.partials.admission-field', ['q' => $q, 'maxMb' => $app['max_mb']])@endforeach
                    <div class="adm-q full"><label for="reply">{{ $app['requested'] ? 'Message to the school (optional)' : 'Your reply' }}</label><textarea id="reply" name="_reply" rows="4" maxlength="2000" @if(!$app['requested']) required @endif>{{ old('_reply') }}</textarea></div>
                </div>
                <div class="adm-nav"><button class="btn btn-primary" data-send>Send <i class="ri-send-plane-line"></i></button></div>
            </form>
            @if($app['lgas'])<script type="application/json" id="adm-lgas">{!! json_encode($app['lgas'], JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>@endif
        @endif

        @if($app['fee'])
            <div class="panel">
                <h3>Application fee: ₦{{ number_format($app['fee']['amount'], 2) }}</h3>
                @if($app['fee']['status'] === 'paid')<p style="margin:0"><i class="ri-checkbox-circle-fill" style="color:var(--accent)"></i> Payment confirmed. Thank you.</p>
                @else
                    @if($app['fee']['status'] === 'submitted')<p><b>The school is checking your payment{{ $app['fee']['reference'] ? ' (' . $app['fee']['reference'] . ')' : '' }}.</b> You can send the details again if something was wrong.</p>@endif
                    @if($app['fee']['instructions'])<p>{!! nl2br(e($app['fee']['instructions'])) !!}</p>@endif
                    @if(!$app['closed'])
                    <form class="form adm-form no-print" method="POST" action="{{ $post }}" enctype="multipart/form-data">@csrf
                        <input type="hidden" name="action" value="payment">
                        <div class="adm-alert" role="alert" tabindex="-1" hidden></div>
                        <div class="row2">
                            <div><label for="reference">Payment reference or depositor's name</label><input id="reference" name="reference" maxlength="120" value="{{ old('reference') }}"></div>
                            <div><label for="proof">Receipt (photo or PDF)</label><input type="file" id="proof" name="proof" class="adm-file" data-max="{{ $app['max_mb'] }}" accept="application/pdf,image/jpeg,image/png,image/webp"></div>
                        </div>
                        <div><button class="btn btn-primary btn-sm" data-send>I have paid</button></div>
                    </form>
                    @endif
                @endif
            </div>
        @endif

        <div class="panel"><h3>Progress</h3>
            <ol class="adm-history">@foreach($app['history'] as $h)<li><b>{{ $h['title'] }}</b><time>{{ $h['at'] }}</time>@if($h['body'])<div>{!! nl2br(e($h['body'])) !!}</div>@endif</li>@endforeach</ol>
        </div>

        <div class="panel"><h3>What you sent</h3>
            @foreach(collect($app['answers'])->groupBy('section') as $title => $rows)
                <h4>{{ $title }}</h4>
                <dl class="adm-answers">@foreach($rows as $r)<div><dt>{{ $r['label'] }}</dt><dd>{!! nl2br(e($r['value'])) !!}</dd></div>@endforeach</dl>
            @endforeach
            @if($app['files'])<h4>Documents</h4><ul class="checks" style="margin:0">@foreach($app['files'] as $f)<li><span>{{ $f['label'] }} <small class="muted">({{ $f['name'] }})</small></span></li>@endforeach</ul>@endif
        </div>

        @if(!$app['closed'])
            <details class="adm-withdraw no-print"><summary>Withdraw this application</summary>
                <form method="POST" action="{{ $post }}">@csrf<input type="hidden" name="action" value="withdraw"><p>The school will stop working on this application.</p><button class="btn btn-outline btn-sm">Yes, withdraw it</button></form>
            </details>
        @endif
    </div>
</section>
@endsection
