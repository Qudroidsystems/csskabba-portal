{{-- Fields for changing the stage; shared by one application and bulk. $single: the application, or null. --}}
@php $S = \App\Models\Admission\AdmissionApplication::STATUSES; @endphp
<div class="mb-3">
    <label class="form-label" for="st-status">Move to</label>
    <select class="form-select" id="st-status" name="status" required>
        <option value="">Choose a stage…</option>
        @foreach($S as $k => $x)@if(!in_array($k, ['submitted', 'enrolled'], true) && $k !== ($single->status ?? null))<option value="{{ $k }}" @selected(old('status') === $k)>{{ $x[0] }}</option>@endif @endforeach
    </select>
</div>
<div data-for="assessment" class="row g-2 mb-3" hidden>
    <div class="col-6"><label class="form-label" for="st-date">Assessment date</label><input type="date" class="form-control" id="st-date" name="exam_date" value="{{ old('exam_date') }}"></div>
    <div class="col-6"><label class="form-label" for="st-time">Time</label><input class="form-control" id="st-time" name="exam_time" maxlength="40" placeholder="e.g. 9:00am" value="{{ old('exam_time') }}"></div>
    <div class="col-12"><label class="form-label" for="st-venue">Venue</label><input class="form-control" id="st-venue" name="exam_venue" maxlength="200" value="{{ old('exam_venue') }}"></div>
</div>
<div data-for="offered" class="row g-2 mb-3" hidden>
    @if($single)<div class="col-6"><label class="form-label" for="st-class">Class offered</label>
        <select class="form-select" id="st-class" name="offered_class"><option value="">{{ $single->class_sought ?: 'Not chosen' }} (as applied)</option>@foreach($arms->pluck('schoolclass')->unique() as $c)<option>{{ $c }}</option>@endforeach</select></div>@endif
    <div class="col-6"><label class="form-label" for="st-deadline">Accept on or before</label><input type="date" class="form-control" id="st-deadline" name="offer_deadline" min="{{ today()->toDateString() }}" value="{{ old('offer_deadline', today()->addDays((int) \App\Services\Admission\AdmissionForm::get('offer_days', 14))->toDateString()) }}"></div>
</div>
@if($single)
<div data-for="more_info" class="mb-3" hidden>
    <span class="form-label d-block">Which answers or documents must be sent (again)?</span>
    <div class="border rounded p-2" style="max-height:190px;overflow:auto">
        @foreach($fields as $f)<div class="form-check"><input class="form-check-input" type="checkbox" name="request_fields[]" value="{{ $f->key }}" id="rf-{{ $f->key }}"><label class="form-check-label" for="rf-{{ $f->key }}">{{ $f->label }}</label></div>@endforeach
    </div>
</div>
@endif
<div class="mb-3">
    <label class="form-label" for="st-msg">Message to the applicant <span data-for="more_info" class="text-danger" hidden>*</span></label>
    <textarea class="form-control" id="st-msg" name="message" rows="3" maxlength="2000" placeholder="Optional. Goes into the e-mail and the applicant's page.">{{ old('message') }}</textarea>
</div>
<div class="form-check mb-3"><input class="form-check-input" type="checkbox" name="send_email" value="1" id="st-mail" checked><label class="form-check-label" for="st-mail">E-mail the applicant about this</label></div>
<script>
(() => {
    const sel = document.getElementById('st-status'), form = sel.closest('form');
    const sync = () => {
        form.querySelectorAll('[data-for]').forEach(e => { e.hidden = e.dataset.for !== sel.value; });
        document.getElementById('st-date').required = sel.value === 'assessment';
        document.getElementById('st-msg').required = sel.value === 'more_info';
    };
    sel.addEventListener('change', sync); sync();
})();
</script>
