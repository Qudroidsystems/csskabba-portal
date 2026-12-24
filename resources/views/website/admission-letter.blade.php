@php $logo = \App\Services\Website\WebsiteContent::school()->logo; $sc = $letter['school']; @endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
    <title>Admission letter {{ $letter['number'] }}</title>
    <style>
        body { margin: 0; background: #eceff3; font: 16px/1.65 Georgia, 'Times New Roman', serif; color: #1a1a1a; }
        .sheet { background: #fff; max-width: 780px; margin: 24px auto; padding: 56px 64px; box-sizing: border-box; }
        header { text-align: center; border-bottom: 2px solid {{ \App\Services\Website\WebsiteContent::get('primary_color', '#AE152D') }}; padding-bottom: 18px; margin-bottom: 26px; }
        header img { height: 84px; margin-bottom: 8px; }
        header h1 { font-size: 26px; margin: 0; line-height: 1.2; }
        header p { margin: 4px 0 0; font-size: 14px; }
        .meta { display: flex; justify-content: space-between; gap: 20px; margin-bottom: 22px; flex-wrap: wrap; }
        .sign { margin-top: 70px; width: 260px; border-top: 1px solid #333; padding-top: 6px; }
        .bar { text-align: center; padding: 18px 0 0; }
        .bar button { font: 600 15px sans-serif; padding: 12px 26px; border: 0; border-radius: 8px; background: #1a1a1a; color: #fff; cursor: pointer; }
        @media (max-width: 640px) { .sheet { padding: 28px 22px; margin: 12px 0; } }
        @media print { body { background: #fff; } .bar { display: none; } .sheet { margin: 0; padding: 0; max-width: none; } @page { margin: 20mm; } }
    </style>
</head>
<body>
    <div class="bar"><button type="button" onclick="window.print()">Print or save as PDF</button></div>
    <div class="sheet">
        <header>
            @if($logo)<img src="{{ $logo }}" alt="">@endif
            <h1>{{ $sc['name'] }}</h1>
            @if($sc['motto'])<p><i>{{ $sc['motto'] }}</i></p>@endif
            <p>{{ implode(' · ', array_filter([$sc['address'], implode(', ', (array) $sc['phones']), $sc['email']])) }}</p>
        </header>
        <div class="meta"><span>Application no: <b>{{ $letter['number'] }}</b></span><span>{{ $letter['date'] }}</span></div>
        <div>{!! nl2br(e($letter['body'])) !!}</div>
        <div class="sign">@if($letter['signatory']){{ $letter['signatory'] }}<br>@endif{{ $letter['signatory_title'] }}</div>
    </div>
</body>
</html>
