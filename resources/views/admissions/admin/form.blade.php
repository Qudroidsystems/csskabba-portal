@extends('layouts.master')

@php $T = \App\Models\Admission\AdmissionField::TYPES; @endphp

@section('content')
<div class="main-content"><div class="page-content"><div class="container-fluid">
    <x-cb.hero title="Application form" icon="ri-survey-line" subtitle="Choose what applicants must tell you. Switch a question off to hide it, and mark the ones that are compulsory. Changes show on the website within a minute.">
        <x-slot:actions><button class="cb-hero-btn border-0" data-bs-toggle="modal" data-bs-target="#sec" data-sec='{}'><i class="ri-folder-add-line me-1"></i>Add section</button></x-slot:actions>
    </x-cb.hero>
    @include('admissions.admin._nav')
    <div id="warn">@foreach($warnings as $w)<div class="cb-banner warning"><i class="ri-error-warning-line"></i><div>{{ $w }}</div></div>@endforeach</div>

    <div id="sections">
    @foreach($sections as $s)
        <div class="cb-card mb-3" data-id="{{ $s->id }}">
            <div class="cb-card-header flex-wrap gap-2">
                <h5>{{ $s->title }}@if($s->description)<span class="small text-muted fw-normal d-block">{{ $s->description }}</span>@endif</h5>
                <div class="d-flex gap-2 flex-wrap">
                    <button class="btn btn-sm btn-light" data-move="-1" aria-label="Move section {{ $s->title }} up"><i class="ri-arrow-up-line"></i></button>
                    <button class="btn btn-sm btn-light" data-move="1" aria-label="Move section {{ $s->title }} down"><i class="ri-arrow-down-line"></i></button>
                    <button class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#sec" data-sec="{{ json_encode($s->only('id', 'title', 'description')) }}">Edit</button>
                    @if($s->fields->isEmpty())<form method="POST" action="{{ route('admissions.admin.sections.delete', $s->id) }}">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger">Delete</button></form>@endif
                    <button class="btn btn-sm btn-primary" data-bs-toggle="modal" data-bs-target="#fld" data-fld="{{ json_encode(['section_id' => $s->id]) }}"><i class="ri-add-line me-1"></i>Add question</button>
                </div>
            </div>
            <div class="table-responsive"><table class="table align-middle mb-0">
                <thead><tr><th>Question</th><th style="width:210px">Kind of answer</th><th style="width:90px">Show</th><th style="width:120px">Compulsory</th><th style="width:190px"></th></tr></thead>
                <tbody>
                @foreach($s->fields as $f)
                    <tr data-id="{{ $f->id }}" class="{{ $f->enabled ? '' : 'opacity-50' }}">
                        <td><span class="fw-semibold">{{ $f->label }}</span> <span class="text-danger star" @if(!$f->required) hidden @endif>*</span>@if($f->help)<div class="small text-muted">{{ $f->help }}</div>@endif</td>
                        <td class="small">{{ $T[$f->type] ?? $f->type }}@if($f->options)<div class="text-muted text-truncate" style="max-width:200px" title="{{ implode(', ', $f->options) }}">{{ implode(', ', $f->options) }}</div>@endif</td>
                        <td><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" data-what="enabled" @checked($f->enabled) aria-label="Show {{ $f->label }}"></div></td>
                        <td><div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" data-what="required" @checked($f->required) aria-label="{{ $f->label }} is compulsory"></div></td>
                        <td class="text-end text-nowrap">
                            <button class="btn btn-sm btn-light" data-move="-1" aria-label="Move {{ $f->label }} up"><i class="ri-arrow-up-line"></i></button>
                            <button class="btn btn-sm btn-light" data-move="1" aria-label="Move {{ $f->label }} down"><i class="ri-arrow-down-line"></i></button>
                            <button class="btn btn-sm btn-light" data-bs-toggle="modal" data-bs-target="#fld" data-fld="{{ json_encode($f->only('id', 'section_id', 'label', 'type', 'options', 'help', 'width', 'required', 'is_system')) }}">Edit</button>
                            @if(!$f->is_system)<form class="d-inline" method="POST" action="{{ route('admissions.admin.fields.delete', $f->id) }}" onsubmit="return confirm('Delete this question?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger" aria-label="Delete {{ $f->label }}"><i class="ri-delete-bin-line"></i></button></form>@endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table></div>
        </div>
    @endforeach
    </div>

    <div class="modal fade" id="sec" tabindex="-1" aria-labelledby="secT" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" method="POST">@csrf
        <div class="modal-header"><h5 class="modal-title" id="secT">Section</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body"><label class="form-label" for="s1">Title</label><input id="s1" class="form-control mb-3" name="title" required maxlength="150"><label class="form-label" for="s2">Short description (optional)</label><input id="s2" class="form-control" name="description" maxlength="500"></div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save section</button></div>
    </form></div></div>

    <div class="modal fade" id="fld" tabindex="-1" aria-labelledby="fldT" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" method="POST">@csrf
        <div class="modal-header"><h5 class="modal-title" id="fldT">Question</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
        <div class="modal-body">
            <div class="mb-3"><label class="form-label" for="f1">Question</label><input id="f1" class="form-control" name="label" required maxlength="200" placeholder="e.g. Favourite subject"></div>
            <div class="mb-3"><label class="form-label" for="f2">Kind of answer</label><select id="f2" class="form-select" name="type">@foreach($T as $k => $l)<option value="{{ $k }}">{{ $l }}</option>@endforeach</select><div class="form-text" id="sys" hidden>This answer is copied to the student record, so its kind can't change.</div></div>
            <div class="mb-3" id="optbox"><label class="form-label" for="f3">Choices, one per line</label><textarea id="f3" class="form-control" name="options" rows="4"></textarea></div>
            <div class="mb-3"><label class="form-label" for="f4">Hint under the question (optional)</label><input id="f4" class="form-control" name="help" maxlength="300"></div>
            <div class="row g-3 mb-3"><div class="col-6"><label class="form-label" for="f5">Section</label><select id="f5" class="form-select" name="section_id">@foreach($sections as $s)<option value="{{ $s->id }}">{{ $s->title }}</option>@endforeach</select></div>
                <div class="col-6"><label class="form-label" for="f6">Width</label><select id="f6" class="form-select" name="width"><option value="half">Half of the row</option><option value="full">Whole row</option></select></div></div>
            <div class="form-check"><input class="form-check-input" type="checkbox" name="required" value="1" id="f7"><label class="form-check-label" for="f7">Compulsory</label></div>
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Save question</button></div>
    </form></div></div>
</div></div></div>
<script>
(() => {
    const base = @json(url('admin/admissions/form'));
    const post = async (url, data) => {
        const r = await fetch(url, { method: 'POST', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': @json(csrf_token()) }, body: JSON.stringify(data) });
        if (!r.ok) throw new Error('Not saved');
        return r.json();
    };
    const lost = () => alert('That change was not saved. Refresh the page and try again.');

    // Show / Compulsory switches save at once
    document.querySelectorAll('[data-what]').forEach(sw => sw.addEventListener('change', async () => {
        const row = sw.closest('tr');
        try {
            const r = await post(`${base}/fields/${row.dataset.id}/toggle`, { what: sw.dataset.what, on: sw.checked });
            if (sw.dataset.what === 'enabled') row.classList.toggle('opacity-50', !sw.checked);
            else row.querySelector('.star').hidden = !sw.checked;
            document.getElementById('warn').replaceChildren(...r.warnings.map(w => {
                const d = document.createElement('div'); d.className = 'cb-banner warning';
                d.innerHTML = '<i class="ri-error-warning-line"></i><div></div>'; d.lastChild.textContent = w; return d;
            }));
        } catch (e) { sw.checked = !sw.checked; lost(); }
    }));

    // Up / down
    document.querySelectorAll('[data-move]').forEach(b => b.addEventListener('click', async () => {
        const item = b.closest('tr') || b.closest('[data-id]'), up = b.dataset.move === '-1';
        const other = up ? item.previousElementSibling : item.nextElementSibling;
        if (!other) return;
        up ? other.before(item) : other.after(item);
        b.focus();
        const ids = [...item.parentElement.children].map(x => x.dataset.id);
        try { await post(`${base}/order`, { what: item.tagName === 'TR' ? 'fields' : 'sections', ids }); }
        catch (e) { up ? other.after(item) : other.before(item); lost(); }
    }));

    document.getElementById('sec').addEventListener('show.bs.modal', e => {
        const d = JSON.parse(e.relatedTarget.dataset.sec), f = e.target.querySelector('form');
        f.action = `${base}/sections${d.id ? '/' + d.id : ''}`;
        document.getElementById('secT').textContent = d.id ? 'Edit section' : 'Add section';
        f.elements.title.value = d.title || ''; f.elements.description.value = d.description || '';
    });

    const type = document.getElementById('f2');
    const opts = () => { const on = @json(\App\Models\Admission\AdmissionField::WITH_OPTIONS).includes(type.value); document.getElementById('optbox').hidden = !on; document.getElementById('f3').required = on; };
    type.addEventListener('change', opts);
    document.getElementById('fld').addEventListener('show.bs.modal', e => {
        const d = JSON.parse(e.relatedTarget.dataset.fld), f = e.target.querySelector('form').elements;
        e.target.querySelector('form').action = `${base}/fields${d.id ? '/' + d.id : ''}`;
        document.getElementById('fldT').textContent = d.id ? 'Edit question' : 'Add question';
        f.label.value = d.label || ''; type.value = d.type || 'text'; type.disabled = !!d.is_system; document.getElementById('sys').hidden = !d.is_system;
        f.options.value = (d.options || []).join('\n'); f.help.value = d.help || ''; f.section_id.value = d.section_id; f.width.value = d.width || 'half'; f.required.checked = !!d.required;
        opts();
    });
})();
</script>
@endsection
