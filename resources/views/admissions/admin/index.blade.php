@extends('layouts.master')

@php $S = \App\Models\Admission\AdmissionApplication::STATUSES; $manage = auth()->user()->can('Manage admissions'); @endphp

@section('content')
<div class="main-content"><div class="page-content"><div class="container-fluid">
    <x-cb.hero title="Admissions" icon="ri-user-add-line" subtitle="Applications from the school website, from first form to registered student.">
        <x-slot:pills><span class="cb-meta-pill"><span class="status-pill {{ \App\Services\Admission\AdmissionForm::isOpen() ? 'st-success' : 'st-danger' }}">{{ \App\Services\Admission\AdmissionForm::isOpen() ? 'Applications are open' : 'Applications are closed' }}</span></span></x-slot:pills>
    </x-cb.hero>
    @include('admissions.admin._nav')

    <div class="row g-3 mb-3">
        @foreach([['New', $counts['submitted'] ?? 0, 'ri-inbox-line', 'rose', 'submitted'], ['Invited for assessment', $counts['assessment'] ?? 0, 'ri-calendar-check-line', 'sky', 'assessment'], ['Offers to answer', $counts['offered'] ?? 0, 'ri-award-line', 'amber', 'offered'], ['Accepted, to enrol', $counts['accepted'] ?? 0, 'ri-graduation-cap-line', 'teal', 'accepted']] as [$l, $n, $i, $c, $st])
            <div class="col-6 col-md-3"><a href="{{ route('admissions.admin.index', ['status' => $st]) }}" class="text-reset d-block"><x-cb.stat :label="$l" :value="$n" :icon="$i" :accent="$c" /></a></div>
        @endforeach
    </div>

    <x-cb.card title="Applications" icon="ri-inbox-line" :count="$rows->total()" :flush="true">
        <x-slot:tools><a class="btn btn-sm btn-outline-success" href="{{ route('admissions.admin.export', request()->query()) }}"><i class="ri-file-excel-2-line me-1"></i>Export to Excel (CSV)</a></x-slot:tools>
        <form method="GET" class="p-3 border-bottom"><div class="row g-2">
            <div class="col-md-4"><input class="form-control" name="q" value="{{ request('q') }}" placeholder="Name, number, e-mail or phone" aria-label="Search"></div>
            <div class="col-6 col-md-2"><select class="form-select" name="status" aria-label="Stage"><option value="">All stages</option>@foreach($S as $k => $x)<option value="{{ $k }}" @selected(request('status') === $k)>{{ $x[0] }} ({{ $counts[$k] ?? 0 }})</option>@endforeach</select></div>
            <div class="col-6 col-md-2"><select class="form-select" name="class" aria-label="Class"><option value="">All classes</option>@foreach($classes as $c)<option @selected(request('class') === $c)>{{ $c }}</option>@endforeach</select></div>
            <div class="col-6 col-md-2"><select class="form-select" name="session" aria-label="Session"><option value="">All sessions</option>@foreach($sessions as $id => $n)<option value="{{ $id }}" @selected((string) request('session') === (string) $id)>{{ $n }}</option>@endforeach</select></div>
            <div class="col-6 col-md-2 d-flex gap-2"><button class="btn btn-primary flex-grow-1">Filter</button>@if(request()->query())<a class="btn btn-light" href="{{ route('admissions.admin.index') }}" title="Clear filters" aria-label="Clear filters"><i class="ri-close-line"></i></a>@endif</div>
        </div></form>
        <div class="table-responsive"><table class="table align-middle mb-0">
            <thead><tr>@if($manage)<th style="width:40px"><input type="checkbox" class="form-check-input" id="all" aria-label="Select all"></th>@endif<th>Applicant</th><th>Class</th><th>Stage</th><th>Contact</th><th>Fee</th><th>Sent</th><th></th></tr></thead>
            <tbody>
            @forelse($rows as $a)
                <tr @if(!$a->seen_at) class="table-active" @endif>
                    @if($manage)<td><input type="checkbox" class="form-check-input pick" value="{{ $a->id }}" aria-label="Select {{ $a->displayName() }}" @disabled($a->status === 'enrolled')></td>@endif
                    <td><a href="{{ route('admissions.admin.show', $a->id) }}" class="{{ $a->seen_at ? 'fw-semibold' : 'fw-bold' }}">{{ $a->displayName() }}</a>@if(!$a->seen_at)<span class="badge bg-danger ms-1">New</span>@endif<div class="small text-muted">{{ $a->number }}</div></td>
                    <td>{{ $a->offered_class ?: $a->class_sought }}<div class="small text-muted">{{ $a->session?->session }}</div></td>
                    <td><span class="badge bg-{{ $a->colour() }}">{{ $a->label() }}</span>@if($a->exam_score !== null)<div class="small text-muted">Score {{ $a->exam_score + 0 }}</div>@endif</td>
                    <td class="small">{{ $a->phone }}<div class="text-muted text-break">{{ $a->email }}</div></td>
                    <td class="small">{{ ['none' => '', 'unpaid' => 'Not paid', 'submitted' => 'To confirm', 'paid' => 'Paid'][$a->payment_status] ?? '' }}</td>
                    <td class="small text-nowrap">{{ $a->created_at->format('d M Y') }}</td>
                    <td><a class="btn btn-sm btn-light" href="{{ route('admissions.admin.show', $a->id) }}">Open</a></td>
                </tr>
            @empty
                <tr><td colspan="8" class="text-center text-muted py-5">{{ request()->query() ? 'No applications match these filters.' : 'No applications yet. They appear here as soon as someone sends the form on the website.' }}</td></tr>
            @endforelse
            </tbody>
        </table></div>
        @if($rows->hasPages())<div class="p-3">{{ $rows->links() }}</div>@endif
    </x-cb.card>

    @if($manage)
        <div id="bulkbar" class="position-sticky bg-body border rounded-3 shadow p-3 d-flex align-items-center gap-3" style="bottom:12px;z-index:5" hidden>
            <b><span id="n">0</span> selected</b><button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#bulk">Change stage</button>
        </div>
        <div class="modal fade" id="bulk" tabindex="-1" aria-labelledby="bulkT" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" method="POST" action="{{ route('admissions.admin.bulk') }}">@csrf
            <div class="modal-header"><h5 class="modal-title" id="bulkT">Change stage of selected applications</h5><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body"><div id="ids"></div>@include('admissions.admin._stage', ['single' => null])</div>
            <div class="modal-footer"><button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button><button class="btn btn-primary">Change stage</button></div>
        </form></div></div>
        <script>
        (() => {
            const picks = [...document.querySelectorAll('.pick:not(:disabled)')], bar = document.getElementById('bulkbar');
            const sync = () => {
                const on = picks.filter(p => p.checked);
                bar.hidden = !on.length; bar.classList.toggle('d-flex', !!on.length);
                document.getElementById('n').textContent = on.length;
                document.getElementById('ids').replaceChildren(...on.map(p => Object.assign(document.createElement('input'), { type: 'hidden', name: 'ids[]', value: p.value })));
            };
            picks.forEach(p => p.addEventListener('change', sync));
            document.getElementById('all').addEventListener('change', e => { picks.forEach(p => { p.checked = e.target.checked; }); sync(); });
            sync();
        })();
        </script>
    @endif
</div></div></div>
@endsection
