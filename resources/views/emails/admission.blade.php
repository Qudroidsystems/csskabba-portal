<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $subjectLine }}</title></head>
<body style="margin:0;background:#f1f5f9;font-family:Arial,Helvetica,sans-serif;color:#1e293b">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f1f5f9;padding:24px 12px"><tr><td align="center">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:12px;overflow:hidden">
        <tr><td style="background:{{ $colour }};padding:20px 24px;color:#ffffff">
            <div style="font-size:18px;font-weight:bold">{{ $school->name }}</div>
            <div style="font-size:12px;margin-top:4px">Admissions office</div>
        </td></tr>
        <tr><td style="padding:24px">
            <h2 style="margin:0 0 16px;font-size:18px">{{ $subjectLine }}</h2>
            <div style="font-size:15px;line-height:1.6">{!! nl2br(e($text)) !!}</div>
            @if($trackUrl)
                <p style="margin:26px 0 8px"><a href="{{ $trackUrl }}" style="background:{{ $colour }};color:#ffffff;text-decoration:none;padding:12px 24px;border-radius:8px;font-weight:bold;display:inline-block">Open my application</a></p>
                <p style="font-size:12px;color:#64748b;margin:0">This link is private to you. If the button does not work, copy this address:<br>{{ $trackUrl }}</p>
            @endif
        </td></tr>
        <tr><td style="padding:14px 24px;background:#f8fafc;font-size:12px;color:#64748b">
            @if($trackUrl)You are receiving this because an application for admission was made with this e-mail address.@endif
            {{ $school->address }} @if($school->phones) Tel: {{ implode(', ', $school->phones) }}.@endif
        </td></tr>
    </table>
</td></tr></table>
</body>
</html>
