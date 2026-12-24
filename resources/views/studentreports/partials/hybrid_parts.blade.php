{{--
    The "Hybrid" mark and the combined subjects under a hybrid subject's name.
    What shows is chosen per hybrid under Subject > Hybrid Subjects.
--}}
@if(!empty($score->hybrid))
    @if($score->hybrid->tag) <span style="font-weight:normal;">(Hybrid)</span>@endif
    @if($score->hybrid->display !== 'none' && $score->hybrid->parts->isNotEmpty())
        <div style="font-size:82%;font-weight:normal;line-height:1.15;">{{ $score->hybrid->display === 'scores'
            ? $score->hybrid->formula
            : $score->hybrid->parts->pluck('subject')->implode(' + ') }}</div>
    @endif
@endif
