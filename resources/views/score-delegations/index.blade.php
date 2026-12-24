{{-- Admin: requests to share score entry, and who has it now --}}
@extends('layouts.master')

@section('content')
@php
    $canApprove = auth()->user()->can('Approve score-delegations');
    $canCreate  = auth()->user()->can('Create score-delegations');
    $canRemove  = auth()->user()->can('Delete score-delegations');
    $tabs = ['waiting' => 'Waiting for approval', 'active' => 'Active', 'ended' => 'Ended or declined'];
    $filters = request()->only(['q', 'session', 'term']);
@endphp

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="mb-1">Shared Score Entry</h4>
            <p class="text-muted mb-0">Staff who enter scores for another subject teacher. Teachers' requests work only after approval.</p>
        </div>
        @if($canCreate)
            <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#delegateModal">
                <i class="ri-user-shared-line me-1"></i>Share for a teacher
            </button>
        @endif
    </div>

    @foreach(['success' => 'success', 'error' => 'danger'] as $key => $style)
        @if(session($key))
            <div class="alert alert-{{ $style }}">{{ session($key) }}</div>
        @endif
    @endforeach
    @if($errors->any())
        <div class="alert alert-danger">{{ $errors->first() }}</div>
    @endif

    <div class="card">
        <div class="card-header">
            <ul class="nav nav-pills mb-3">
                @foreach($tabs as $key => $label)
                    <li class="nav-item">
                        <a class="nav-link {{ $tab === $key ? 'active' : '' }}" href="{{ route('score-delegations.index', ['tab' => $key] + $filters) }}">
                            {{ $label }} <span class="badge {{ $tab === $key ? 'bg-light text-dark' : 'bg-secondary' }} ms-1">{{ $counts[$key] }}</span>
                        </a>
                    </li>
                @endforeach
            </ul>
            <form method="GET" action="{{ route('score-delegations.index') }}" class="row g-2">
                <input type="hidden" name="tab" value="{{ $tab }}">
                <div class="col-12 col-md-5">
                    <input type="search" name="q" value="{{ request('q') }}" class="form-control" placeholder="Teacher, staff member, subject or class…" aria-label="Search">
                </div>
                <div class="col-6 col-md-3">
                    <select name="session" class="form-select" aria-label="Session" onchange="this.form.submit()">
                        <option value="">All sessions</option>
                        @foreach($sessions as $s)
                            <option value="{{ $s->id }}" @selected(request('session') == $s->id)>{{ $s->session }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <select name="term" class="form-select" aria-label="Term" onchange="this.form.submit()">
                        <option value="">All terms</option>
                        @foreach($terms as $t)
                            <option value="{{ $t->id }}" @selected(request('term') == $t->id)>{{ $t->term }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-2"><button class="btn btn-light w-100">Search</button></div>
            </form>
        </div>

        <div class="card-body p-0">
            @if($tab === 'waiting' && $canApprove && $rows->isNotEmpty())
                <form method="POST" id="decideForm" action="{{ route('score-delegations.approve') }}" class="d-flex flex-wrap gap-2 align-items-center p-3 border-bottom">
                    @csrf
                    <label class="form-check mb-0 me-2"><input type="checkbox" class="form-check-input" id="tickAll"> <span class="form-check-label">Tick all</span></label>
                    <button class="btn btn-success btn-sm">Approve ticked</button>
                    <button type="button" class="btn btn-outline-danger btn-sm" id="declineOpen">Decline ticked</button>
                </form>
            @endif

            <div class="table-responsive">
                <table class="table align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            @if($tab === 'waiting' && $canApprove)<th style="width:40px"></th>@endif
                            <th>Subject and class</th>
                            <th>Subject teacher</th>
                            <th>Will enter scores</th>
                            <th>Last day</th>
                            <th>{{ $tab === 'waiting' ? 'Requested' : 'Details' }}</th>
                            @if($canRemove && $tab !== 'ended')<th></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $row)
                            <tr>
                                @if($tab === 'waiting' && $canApprove)
                                    <td><input type="checkbox" class="form-check-input tick" name="ids[]" value="{{ $row->id }}" form="decideForm"
                                               aria-label="Tick {{ $row->subject }}, {{ $row->person_name }}"></td>
                                @endif
                                <td>
                                    <span class="fw-semibold">{{ $row->subject ?? 'Deleted subject' }}</span>, {{ trim($row->schoolclass . ' ' . $row->arm) }}
                                    <div class="text-muted small">{{ $row->term }}, {{ $row->session }}</div>
                                </td>
                                <td>{{ $row->owner_name ?? 'Former staff member' }}</td>
                                <td class="fw-semibold">{{ $row->person_name ?? 'Former staff member' }}</td>
                                <td>{{ $row->expires_on?->format('j M Y') ?? 'Until removed' }}</td>
                                <td class="small">
                                    @if($tab === 'waiting')
                                        {{ $row->created_at?->format('j M Y, g:i A') }}
                                    @elseif($row->status === 'declined')
                                        Declined by {{ $row->decider_name }}, {{ $row->decided_at?->format('j M Y') }}
                                        @if($row->decline_reason)<div class="text-muted">{{ $row->decline_reason }}</div>@endif
                                    @elseif($row->revoked_at)
                                        Removed by {{ $row->remover_name }}, {{ $row->revoked_at->format('j M Y') }}
                                    @elseif($tab === 'ended')
                                        {{ $row->status === 'approved' ? 'Last day passed' : 'Never approved, last day passed' }}
                                    @else
                                        Approved by {{ $row->decider_name }}, {{ $row->decided_at?->format('j M Y') }}
                                    @endif
                                </td>
                                @if($canRemove && $tab !== 'ended')
                                    <td class="text-end">
                                        <form method="POST" action="{{ route('score-delegations.destroy', $row->id) }}">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger">Remove</button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-5">
                                {{ array_filter($filters) ? 'Nothing matches your search.' : ($tab === 'waiting' ? 'No requests are waiting.' : 'Nothing here yet.') }}
                            </td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($rows->hasPages())<div class="card-footer">{{ $rows->links() }}</div>@endif
    </div>

</div>
</div>
</div>

@if($canApprove)
<div class="modal fade" id="declineModal" tabindex="-1" aria-labelledby="declineTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('score-delegations.decline') }}" class="modal-content" id="declineForm">
            @csrf
            <div class="modal-header">
                <h5 class="modal-title" id="declineTitle">Decline request</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <label class="form-label" for="declineReason">Reason (optional, the teacher will see it)</label>
                <textarea name="reason" id="declineReason" class="form-control" rows="3" maxlength="500"></textarea>
                <div id="declineIds"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button class="btn btn-danger">Decline</button>
            </div>
        </form>
    </div>
</div>
@endif

@if($canCreate)
<div class="modal fade" id="delegateModal" tabindex="-1" aria-labelledby="delegateTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="delegateTitle">Share for a teacher</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="delegateForm" autocomplete="off">
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label class="form-label" for="dSession">Session</label>
                            <select id="dSession" class="form-select">
                                @foreach($sessions as $s)<option value="{{ $s->id }}" @selected($s->status === 'Current')>{{ $s->session }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-6">
                            <label class="form-label" for="dTerm">Term</label>
                            <select id="dTerm" class="form-select">
                                @foreach($terms as $t)<option value="{{ $t->id }}" @selected($t->status === 'Current')>{{ $t->term }}</option>@endforeach
                            </select>
                        </div>
                    </div>
                    <label class="form-label" for="dTeacher">Subject teacher</label>
                    <input type="search" id="dTeacher" class="form-control" placeholder="Type a name…">
                    <div class="list-group mt-1 mb-3" id="dTeacherList" style="max-height:160px;overflow-y:auto;"></div>

                    <label class="form-label">Subjects</label>
                    <div id="dSubjects" class="border rounded p-2 mb-3 text-muted" style="max-height:170px;overflow-y:auto;">Choose the teacher first.</div>

                    <label class="form-label" for="dPerson">Who will enter the scores</label>
                    <input type="search" id="dPerson" class="form-control" placeholder="Type a name…">
                    <div class="list-group mt-1 mb-3" id="dPersonList" style="max-height:160px;overflow-y:auto;"></div>

                    <label class="form-label" for="dExpires">Last day (optional)</label>
                    <input type="date" id="dExpires" class="form-control" min="{{ now()->toDateString() }}">
                    <div class="form-text">Leave empty to allow it until it is removed. It covers the chosen term only.</div>
                    <div class="alert alert-danger d-none mt-3 mb-0" id="dError"></div>
                </form>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                <button type="submit" form="delegateForm" class="btn btn-primary" id="dSubmit">{{ $canApprove ? 'Give permission' : 'Send for approval' }}</button>
            </div>
        </div>
    </div>
</div>
@endif

<script>
$(document).ready(function () {
    // ── Approve and decline ──
    $('#tickAll').on('change', function () { $('.tick').prop('checked', this.checked); });
    $('#decideForm').on('submit', function (e) {
        if (!$('.tick:checked').length) { e.preventDefault(); alertTick(); }
    });
    $('#declineOpen').on('click', function () {
        const $ticked = $('.tick:checked');
        if (!$ticked.length) return alertTick();
        $('#declineIds').empty();
        $ticked.each((i, el) => $('<input type="hidden" name="ids[]">').val(el.value).appendTo('#declineIds'));
        bootstrap.Modal.getOrCreateInstance(document.getElementById('declineModal')).show();
    });
    function alertTick() {
        if (!$('#tickHint').length) $('#decideForm').append('<span class="text-danger small" id="tickHint">Tick at least one request first.</span>');
    }

    // ── Share for a teacher ──
    if (!document.getElementById('delegateForm')) return;
    const picked = { teacher: null, person: null };
    const when   = () => ({ term: $('#dTerm').val(), session: $('#dSession').val() });
    const error  = message => $('#dError').toggleClass('d-none', !message).text(message || '');
    const failed = xhr => {
        const data = xhr.responseJSON || {};
        error(data.errors ? Object.values(data.errors).flat().join(' ') : (data.message || 'Something went wrong. Please try again.'));
    };

    // A search box with a list of people under it.
    function picker(key, input, list, extra, onPick) {
        let timer = null, turn = 0;
        function load() {
            const mine = ++turn;
            $.getJSON('{{ route("score-delegations.people") }}', { q: picked[key] ? '' : $(input).val(), ...extra() }).done(res => {
                if (mine !== turn) return;
                $(list).empty();
                if (!res.people.length) $('<div class="list-group-item text-muted py-2">Nobody found.</div>').appendTo(list);
                res.people.forEach(p => $('<button type="button" class="list-group-item list-group-item-action py-2"></button>')
                    .attr('data-id', p.id).text(p.name).appendTo(list));
            }).fail(failed);
        }
        $(input).on('input', function () { picked[key] = null; onPick(); clearTimeout(timer); timer = setTimeout(load, 250); });
        $(list).on('click', 'button', function () {
            clearTimeout(timer); ++turn;
            picked[key] = Number(this.dataset.id);
            $(input).val(this.textContent);
            $(list).children().removeClass('active'); $(this).addClass('active');
            error(''); onPick();
        });
        return { load, clear() { picked[key] = null; $(input).val(''); onPick(); load(); } };
    }

    function loadSubjects() {
        const teacher = picked.teacher;
        const $box = $('#dSubjects').addClass('text-muted').text(teacher ? 'Loading…' : 'Choose the teacher first.');
        if (!teacher) return;
        $.getJSON('{{ route("score-delegations.subjects") }}', { teacher, ...when() }).done(res => {
            if (picked.teacher !== teacher) return;
            $box.empty().toggleClass('text-muted', !res.subjects.length);
            if (!res.subjects.length) return $box.text('No subjects with a class in this term.');
            res.subjects.forEach(s => {
                const $row = $('<label class="form-check"><input type="checkbox" class="form-check-input"> <span class="form-check-label"></span></label>');
                $row.find('input').val(s.id); $row.find('span').text(s.label); $box.append($row);
            });
        }).fail(failed);
    }

    const teacher = picker('teacher', '#dTeacher', '#dTeacherList', () => ({ teachers: 1, ...when() }), loadSubjects);
    const person  = picker('person', '#dPerson', '#dPersonList', () => ({}), () => {});
    $('#dSession, #dTerm').on('change', teacher.clear);
    $('#delegateModal').on('show.bs.modal', () => { teacher.clear(); person.clear(); error(''); });

    $('#delegateForm').on('submit', function (e) {
        e.preventDefault();
        const ids = $('#dSubjects input:checked').map((i, el) => Number(el.value)).get();
        if (!picked.teacher) return error('Please choose the subject teacher from the list.');
        if (!ids.length)     return error('Please tick at least one subject.');
        if (!picked.person)  return error('Please choose who will enter the scores from the list.');
        error('');
        const $btn = $('#dSubmit').prop('disabled', true);
        $.ajax({
            url: '{{ route("score-delegations.store") }}', type: 'POST', dataType: 'json', headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
            data: { owner_id: picked.teacher, delegate_id: picked.person, subjectclass_ids: ids, expires_on: $('#dExpires').val() },
        }).done(res => { window.location = '{{ route("score-delegations.index") }}?tab=' + res.tab; })
          .fail(xhr => { $btn.prop('disabled', false); failed(xhr); });
    });
});
</script>
@endsection
