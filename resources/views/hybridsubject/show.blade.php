{{-- resources/views/hybridsubject/show.blade.php --}}
@extends('layouts.master')

@section('content')
@php
    use App\Services\HybridSubjects;
    $sources = $hybrid->sources;
    $incomplete = $students->filter(fn ($s) => $sources->contains(fn ($x) => !$s->scores->has($x->id)));
@endphp
<div class="main-content">
<div class="page-content">
<div class="container-fluid">
    <x-cb.hero :title="$hybrid->subject->subject" icon="ri-git-merge-line"
               :subtitle="'(' . $sources->pluck('subject')->implode(' + ') . ') ÷ ' . HybridSubjects::plain($hybrid->divisor) . ' · ' . ($session->session ?? '')"
               :back="route('hybridsubject.index', ['session_id' => $hybrid->session_id])" back-label="Hybrid subjects" />

    @if(session('success'))<div class="cb-banner info"><i class="ri-checkbox-circle-line"></i><div>{{ session('success') }}</div></div>@endif
    @if($incomplete->isNotEmpty())
        <div class="cb-banner warning"><i class="ri-error-warning-line"></i>
            <div>{{ $incomplete->count() }} student(s) are not registered for every combined subject. Their total is still divided by {{ HybridSubjects::plain($hybrid->divisor) }}, so check their subject registration.</div></div>
    @endif

    <x-cb.card title="Student scores" icon="ri-table-line" :count="$students->count()" :flush="true">
        <x-slot:tools>
            <form method="GET" class="d-flex gap-2">
                <select name="class_id" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Class">
                    @foreach($classes as $c)<option value="{{ $c->id }}" @selected($c->id == $classId)>{{ $c->name }}</option>@endforeach
                </select>
                <select name="term_id" class="form-select form-select-sm" onchange="this.form.submit()" aria-label="Term">
                    @foreach($terms as $t)<option value="{{ $t->id }}" @selected($t->id == $termId)>{{ $t->term }}</option>@endforeach
                </select>
            </form>
            @can('Update subject-class')
                <form method="POST" action="{{ route('hybridsubject.recalculate', $hybrid->id) }}">@csrf
                    <button class="action-btn btn-open"><i class="ri-refresh-line"></i>Recalculate</button>
                </form>
            @endcan
        </x-slot:tools>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead><tr>
                    <th>#</th><th>Student</th><th>Admission no.</th>
                    @foreach($sources as $s)<th class="text-end">{{ $s->subject }}</th>@endforeach
                    <th class="text-end">{{ $hybrid->subject->subject }}</th><th>Grade</th><th class="text-end">Position</th>
                </tr></thead>
                <tbody>
                @forelse($students as $i => $s)
                    @php $r = $s->scores[$hybrid->subject_id] ?? null; @endphp
                    <tr>
                        <td>{{ $i + 1 }}</td><td class="fw-semibold">{{ $s->name }}</td><td>{{ $s->number }}</td>
                        @foreach($sources as $x)
                            <td class="text-end">@if($s->scores->has($x->id)){{ HybridSubjects::plain($s->scores[$x->id]->total) }}@else<span class="text-danger small">Not registered</span>@endif</td>
                        @endforeach
                        <td class="text-end fw-bold">{{ $r ? HybridSubjects::plain($r->total) : '—' }}</td>
                        <td>{{ $r->grade ?? '—' }}</td>
                        <td class="text-end">{{ \App\Services\Results\ResultDisplay::ordinal($r->position ?? null) ?? '—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="{{ 6 + $sources->count() }}" class="text-center text-muted py-4">No student is registered for these subjects in this class and term yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-cb.card>
</div>
</div>
</div>
@endsection
