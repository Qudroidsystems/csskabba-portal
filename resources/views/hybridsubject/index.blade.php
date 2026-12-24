{{-- resources/views/hybridsubject/index.blade.php --}}
@extends('layouts.master')

@section('content')
@php
    use App\Models\HybridSubject;
    use App\Services\HybridSubjects;

    $classNames = $classes->pluck('name', 'id');
    $canSave = auth()->user()->can($editing ? 'Update subject-class' : 'Create subject-class');
    $picked = fn ($key, $default) => collect(old($key, $default))->map(fn ($v) => (int) $v)->all();
    $pickedSources = $picked('sources', $editing ? $editing->sources->pluck('id')->all() : []);
    $pickedClasses = $picked('classes', $editing ? $editing->classes->pluck('id')->all() : []);
    $fresh = !$editing && !$errors->any();
    $display = old('report_display', $editing->report_display ?? 'scores');
    $showTag = $fresh ? true : ($errors->any() ? (bool) old('show_tag') : $editing->show_tag);
    $isActive = $fresh ? true : ($errors->any() ? (bool) old('is_active') : $editing->is_active);
@endphp
<style>
    .hy-list { max-height: 260px; overflow-y: auto; border: 1px solid var(--vz-border-color, #e2e8f0); border-radius: 10px; padding: 6px; }
    .hy-item { display: flex; gap: 8px; align-items: center; padding: 6px 8px; border-radius: 6px; cursor: pointer; margin: 0; }
    .hy-item:hover { background: rgba(64, 81, 137, .07); }
    .hy-item .form-check-input { margin: 0; flex: none; }
    .hy-level { font-size: .75rem; font-weight: 600; padding: 8px 8px 2px; display: flex; justify-content: space-between; }
    .hy-level button { border: 0; background: none; color: #405189; font-weight: 600; padding: 0; }
    .hy-example { border: 1px dashed #94a3b8; border-radius: 10px; padding: 10px 12px; }
    .hy-tag { display: inline-block; font-size: .7rem; font-weight: 600; border: 1px solid #405189; color: #405189; border-radius: 4px; padding: 0 5px; }
</style>
<div class="main-content">
<div class="page-content">
<div class="container-fluid">
    <x-cb.hero title="Hybrid subjects" icon="ri-git-merge-line"
               subtitle="Combine two or more subjects into one on the report card, such as Home Economics and Agricultural Science into Prevocational Studies." />

    @if(session('success'))<div class="cb-banner info"><i class="ri-checkbox-circle-line"></i><div>{{ session('success') }}</div></div>@endif
    @if($errors->any())<div class="cb-banner warning"><i class="ri-error-warning-line"></i><div>@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div></div>@endif

    @if(!$ready)
        <div class="cb-banner warning"><i class="ri-error-warning-line"></i><div>This page needs a database update. Run <code>php artisan migrate</code> on the server, then reload.</div></div>
    @else
    <div class="row g-3">
        <div class="col-xl-6">
            <x-cb.card title="Set up so far" icon="ri-list-check-2" :count="$hybrids->count()">
                <x-slot:tools>
                    <form method="GET">
                        <select name="session_id" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Session">
                            @foreach($sessions as $s)<option value="{{ $s->id }}" @selected($s->id == $sessionId)>{{ $s->session }}</option>@endforeach
                        </select>
                    </form>
                </x-slot:tools>

                @forelse($hybrids as $h)
                    <div class="border rounded-3 p-3 mb-3">
                        <div class="d-flex justify-content-between gap-2 flex-wrap">
                            <h6 class="mb-1">{{ $h->subject->subject }} <span class="hy-tag">Hybrid</span>
                                @unless($h->is_active)<span class="badge bg-secondary">Switched off</span>@endunless</h6>
                            <span class="small text-muted">{{ $h->term_id ? $terms->firstWhere('id', $h->term_id)?->term : 'All terms' }}</span>
                        </div>
                        <div class="mb-1">({{ $h->sources->pluck('subject')->implode(' + ') }}) ÷ {{ HybridSubjects::plain($h->divisor) }}</div>
                        <div class="small text-muted mb-1">{{ $h->classes->map(fn ($c) => $classNames[$c->id] ?? '')->sort(SORT_NATURAL)->implode(', ') }}</div>
                        <div class="small text-muted mb-2">{{ (int) ($counts[$h->id] ?? 0) }} student(s) with results. Report card: {{ lcfirst(HybridSubject::DISPLAYS[$h->report_display] ?? '') }}.</div>
                        <div class="d-flex gap-2 flex-wrap">
                            @if($h->is_active)<a class="action-btn btn-open" href="{{ route('hybridsubject.show', $h->id) }}"><i class="ri-table-line"></i>View scores</a>@endif
                            @can('Update subject-class')
                                <a class="action-btn btn-open" href="{{ route('hybridsubject.index', ['session_id' => $sessionId, 'edit' => $h->id]) }}#hy-form"><i class="ri-pencil-line"></i>Edit</a>
                            @endcan
                            @can('Create subject-class')
                                @if($sessions->count() > 1)
                                <form method="POST" action="{{ route('hybridsubject.copy', $h->id) }}" class="d-flex gap-1">@csrf
                                    <select name="session_id" class="form-select form-select-sm" style="width:auto" aria-label="Copy to session">
                                        @foreach($sessions->where('id', '<>', $h->session_id) as $s)<option value="{{ $s->id }}">{{ $s->session }}</option>@endforeach
                                    </select>
                                    <button class="action-btn btn-open"><i class="ri-file-copy-line"></i>Copy</button>
                                </form>
                                @endif
                            @endcan
                            @can('Delete subject-class')
                                <form method="POST" action="{{ route('hybridsubject.destroy', $h->id) }}"
                                      onsubmit="return confirm('Remove this hybrid subject? The combined subjects will show separately again. Teachers\' scores are kept.')">@csrf @method('DELETE')
                                    <button class="action-btn btn-open text-danger"><i class="ri-delete-bin-line"></i>Remove</button>
                                </form>
                            @endcan
                        </div>
                    </div>
                @empty
                    <p class="text-muted mb-0">No hybrid subject has been set up for this session.</p>
                @endforelse
            </x-cb.card>
        </div>

        <div class="col-xl-6" id="hy-form">
            @if($canSave)
            <x-cb.card :title="$editing ? 'Edit ' . $editing->subject->subject : 'New hybrid subject'" icon="ri-add-circle-line">
                <form method="POST" action="{{ $editing ? route('hybridsubject.update', $editing->id) : route('hybridsubject.store') }}">
                    @csrf @if($editing) @method('PUT') @endif
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label fw-semibold" for="hy-name">Name on the report card</label>
                            <input id="hy-name" name="name" class="form-control" list="hy-subjects" maxlength="190" required
                                   value="{{ old('name', $editing->subject->subject ?? '') }}" placeholder="Prevocational Studies" autocomplete="off">
                            <datalist id="hy-subjects">@foreach($subjects as $s)<option value="{{ $s->subject }}">@endforeach</datalist>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold" for="hy-code">Subject code</label>
                            <input id="hy-code" name="subject_code" class="form-control" maxlength="50" value="{{ old('subject_code', $editing->subject->subject_code ?? '') }}" placeholder="PVS">
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="hy-session">Session</label>
                            <select id="hy-session" name="session_id" class="form-select">
                                @foreach($sessions as $s)<option value="{{ $s->id }}" @selected($s->id == old('session_id', $editing->session_id ?? $sessionId))>{{ $s->session }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label fw-semibold" for="hy-term">Term</label>
                            <select id="hy-term" name="term_id" class="form-select">
                                <option value="">All terms</option>
                                @foreach($terms as $t)<option value="{{ $t->id }}" @selected($t->id == old('term_id', $editing->term_id ?? null))>{{ $t->term }}</option>@endforeach
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="hy-find-subject">Subjects to combine (<span id="hy-n-sources">0</span>)</label>
                            <input id="hy-find-subject" type="search" class="form-control form-control-sm mb-2" placeholder="Search subjects" data-filter="#hy-sources">
                            <div class="hy-list" id="hy-sources">
                                @foreach($subjects as $s)
                                    <label class="hy-item" data-text="{{ Str::lower($s->subject . ' ' . $s->subject_code) }}">
                                        <input class="form-check-input" type="checkbox" name="sources[]" value="{{ $s->id }}" data-name="{{ $s->subject }}" @checked(in_array($s->id, $pickedSources, true))>
                                        <span>{{ $s->subject }} <span class="small text-muted">{{ $s->subject_code }}</span></span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" for="hy-find-class">Classes (<span id="hy-n-classes">0</span>)</label>
                            <input id="hy-find-class" type="search" class="form-control form-control-sm mb-2" placeholder="Search classes" data-filter="#hy-classes">
                            <div class="hy-list" id="hy-classes">
                                @foreach($classes->groupBy('level') as $level => $arms)
                                    <div class="hy-group">
                                        <div class="hy-level"><span>{{ $level }}</span><button type="button" class="hy-all">Select all</button></div>
                                        @foreach($arms as $c)
                                            <label class="hy-item" data-text="{{ Str::lower($c->name) }}">
                                                <input class="form-check-input" type="checkbox" name="classes[]" value="{{ $c->id }}" @checked(in_array((int) $c->id, $pickedClasses, true))>
                                                <span>{{ $c->name }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label fw-semibold" for="hy-divisor">Divide total by</label>
                            <input id="hy-divisor" name="divisor" type="number" min="1" max="100" step="any" class="form-control" required
                                   value="{{ old('divisor', $editing ? HybridSubjects::plain($editing->divisor) : 2) }}">
                        </div>
                        <div class="col-md-8 d-flex align-items-end">
                            <div class="hy-example w-100 small">
                                <div id="hy-example"></div>
                                <div id="hy-warn" class="text-danger" hidden></div>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="fw-semibold mb-2">On the report card</div>
                            <div class="form-check form-switch mb-2">
                                <input class="form-check-input" type="checkbox" role="switch" id="hy-tag" name="show_tag" value="1" @checked($showTag)>
                                <label class="form-check-label" for="hy-tag">Mark the subject as “Hybrid”</label>
                            </div>
                            @foreach(HybridSubject::DISPLAYS as $key => $label)
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="report_display" id="hy-d-{{ $key }}" value="{{ $key }}" @checked($display === $key)>
                                    <label class="form-check-label" for="hy-d-{{ $key }}">{{ $label }}</label>
                                </div>
                            @endforeach
                            <div class="form-text">Students and parents always see the hybrid and its combined subjects in their portals.</div>
                        </div>
                        <div class="col-12">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" role="switch" id="hy-active" name="is_active" value="1" @checked($isActive)>
                                <label class="form-check-label" for="hy-active">In use</label>
                            </div>
                        </div>
                        <div class="col-12 d-flex gap-2">
                            <button class="action-btn btn-go"><i class="ri-save-3-line"></i>{{ $editing ? 'Save changes' : 'Create hybrid subject' }}</button>
                            @if($editing)<a class="action-btn btn-open" href="{{ route('hybridsubject.index', ['session_id' => $sessionId]) }}">Cancel</a>@endif
                        </div>
                    </div>
                </form>
            </x-cb.card>
            @endif
        </div>
    </div>
    @endif
</div>
</div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var form = document.querySelector('#hy-form form');
    if (!form) return;
    var divisor = document.getElementById('hy-divisor');
    var divisorTouched = {{ $fresh ? 'false' : 'true' }};
    var samples = [60, 40, 70, 50, 80];

    function checked(id) { return Array.from(form.querySelectorAll(id + ' input:checked')); }

    function refresh() {
        var sources = checked('#hy-sources');
        document.getElementById('hy-n-sources').textContent = sources.length;
        document.getElementById('hy-n-classes').textContent = checked('#hy-classes').length;
        if (!divisorTouched && sources.length > 1) divisor.value = sources.length;

        var names = sources.length > 1 ? sources.map(function (i) { return i.dataset.name; }) : ['Subject 1', 'Subject 2'];
        var sum = 0;
        var parts = names.map(function (n, i) { var s = samples[i % samples.length]; sum += s; return n + ' ' + s; });
        var by = parseFloat(divisor.value) || 0;
        document.getElementById('hy-example').textContent = by >= 1
            ? 'Example: (' + parts.join(' + ') + ') ÷ ' + by + ' = ' + Math.min(100, Math.round(sum / by * 10) / 10)
            : 'Enter 1 or more.';
        var warn = document.getElementById('hy-warn');
        warn.hidden = !(sources.length > 1 && by && by !== sources.length);
        warn.textContent = by < sources.length
            ? 'With ' + sources.length + ' subjects, dividing by ' + by + ' can go above 100. Scores stop at 100.'
            : 'With ' + sources.length + ' subjects, dividing by ' + by + ' means nobody can reach 100.';
    }

    divisor.addEventListener('input', function () { divisorTouched = true; refresh(); });
    form.addEventListener('change', refresh);

    form.querySelectorAll('[data-filter]').forEach(function (box) {
        box.addEventListener('input', function () {
            var words = box.value.toLowerCase().split(/\s+/).filter(Boolean);
            var list = form.querySelector(box.dataset.filter);
            list.querySelectorAll('.hy-item').forEach(function (item) {
                item.style.display = words.every(function (w) { return item.dataset.text.indexOf(w) !== -1; }) ? '' : 'none';
            });
            list.querySelectorAll('.hy-group').forEach(function (g) {
                g.style.display = Array.from(g.querySelectorAll('.hy-item')).some(function (i) { return i.style.display !== 'none'; }) ? '' : 'none';
            });
        });
        box.addEventListener('keydown', function (e) { if (e.key === 'Enter') e.preventDefault(); });
    });

    form.querySelectorAll('.hy-all').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var boxes = Array.from(btn.closest('.hy-group').querySelectorAll('input'));
            var on = boxes.some(function (b) { return !b.checked; });
            boxes.forEach(function (b) { b.checked = on; });
            refresh();
        });
    });
    refresh();
});
</script>
@endsection
