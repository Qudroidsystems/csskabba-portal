{{-- One question. $q: key, label, type, required, help, width, options, value (optional). $maxMb. --}}
@php
    $id = 'q-' . $q['key'];
    $name = 'f[' . $q['key'] . ']';
    $val = old('f.' . $q['key'], $q['value'] ?? null);
    $err = $errors->first('f.' . $q['key']);
    $req = $q['required'] ? 'required' : '';
    $group = in_array($q['type'], ['radio', 'checkbox'], true);
    $desc = trim(($q['help'] ? $id . '-help ' : '') . $id . '-err');
@endphp
<div class="adm-q {{ $q['width'] === 'full' || in_array($q['type'], ['textarea', 'checkbox', 'photo', 'file'], true) ? 'full' : '' }} {{ $err ? 'bad' : '' }}" data-key="{{ $q['key'] }}">
    @if($group)<fieldset aria-describedby="{{ $desc }}"><legend>{{ $q['label'] }}@if($q['required']) <span class="star" title="Compulsory">*</span>@endif</legend>
    @else<label for="{{ $id }}">{{ $q['label'] }}@if($q['required']) <span class="star" title="Compulsory">*</span>@endif</label>@endif

    @switch($q['type'])
        @case('textarea')
            <textarea id="{{ $id }}" name="{{ $name }}" rows="4" maxlength="3000" aria-describedby="{{ $desc }}" {{ $req }}>{{ $val }}</textarea>
            @break
        @case('select') @case('state')
            <select id="{{ $id }}" name="{{ $name }}" aria-describedby="{{ $desc }}" {{ $req }} @if($q['type'] === 'state') data-state @endif>
                <option value="">Choose…</option>
                @foreach($q['options'] as $o)<option value="{{ $o }}" @selected($val === $o)>{{ $o }}</option>@endforeach
            </select>
            @break
        @case('class')
            @if($q['options'])
                <select id="{{ $id }}" name="{{ $name }}" aria-describedby="{{ $desc }}" {{ $req }}>
                    <option value="">Choose…</option>
                    @foreach($q['options'] as $o)<option value="{{ $o }}" @selected($val === $o)>{{ $o }}</option>@endforeach
                </select>
            @else<input id="{{ $id }}" name="{{ $name }}" value="{{ $val }}" maxlength="150" aria-describedby="{{ $desc }}" {{ $req }}>@endif
            @break
        @case('lga')
            <input id="{{ $id }}" name="{{ $name }}" value="{{ $val }}" maxlength="100" aria-describedby="{{ $desc }}" {{ $req }} data-lga>
            @break
        @case('radio') @case('checkbox')
            <div class="adm-options">
                @foreach($q['options'] as $o)
                    <label><input type="{{ $q['type'] }}" name="{{ $name }}{{ $q['type'] === 'checkbox' ? '[]' : '' }}" value="{{ $o }}" @checked(in_array($o, (array) $val, true)) @if($q['type'] === 'radio') {{ $req }} @endif @if($q['type'] === 'checkbox' && $q['required']) data-one @endif> <span>{{ $o }}</span></label>
                @endforeach
            </div>
            @break
        @case('photo') @case('file')
            <input type="file" id="{{ $id }}" name="{{ $name }}" class="adm-file" data-max="{{ $maxMb }}" accept="{{ $q['type'] === 'photo' ? 'image/jpeg,image/png,image/webp' : 'application/pdf,image/jpeg,image/png,image/webp' }}" aria-describedby="{{ $desc }}" {{ $req }}>
            <img class="adm-preview" alt="" hidden>
            @break
        @default
            <input id="{{ $id }}" name="{{ $name }}" value="{{ $val }}" maxlength="255" aria-describedby="{{ $desc }}" {{ $req }}
                type="{{ ['email' => 'email', 'phone' => 'tel', 'number' => 'number', 'date' => 'date'][$q['type']] ?? 'text' }}"
                @if($q['type'] === 'number') step="any" @endif @if($q['key'] === 'dateofbirth') max="{{ now()->subDay()->toDateString() }}" @endif>
    @endswitch

    @if($q['help'] || in_array($q['type'], ['photo', 'file'], true))
        <div class="adm-help" id="{{ $id }}-help">{{ $q['help'] }} @if(in_array($q['type'], ['photo', 'file'], true)){{ $q['type'] === 'photo' ? 'JPG, PNG or WebP' : 'PDF, JPG, PNG or WebP' }}, up to {{ $maxMb }} MB.@endif</div>
    @endif
    <div class="err" id="{{ $id }}-err" role="alert">{{ $err }}</div>
    @if($group)</fieldset>@endif
</div>
