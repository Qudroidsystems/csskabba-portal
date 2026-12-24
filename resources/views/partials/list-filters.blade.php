{{--
    Search and filter bar for a server-side DataTable.

    @include('partials.list-filters', [
        'table'       => 'subjectTeacherTable',             // id of the <table>
        'placeholder' => 'Teacher, subject, term…',
        'filters'     => [
            ['key' => 'term', 'label' => 'Term', 'all' => 'All terms', 'options' => [1 => 'First Term'], 'selected' => null],
        ],
    ])

    A filter may also carry its own 'id' for the <select>, for page scripts that read it.

    Include it above the table and before the script that starts DataTables.
    Values reach the data() method as f_search and f_<key>; App\Support\ListFilter
    applies them. It replaces DataTables' own search box.
    A link may open the page already searched: ?search=words.

    A page that lists its rows itself (no DataTable) uses the same bar with 'form':

        'form' => ['action' => route('things.index'), 'search' => 'q', 'hidden' => ['tab' => $tab]],

    The values then go in the address as ?q= and ?<key>=, and every element with a
    data-lf-region="name" is refreshed in place. Bind row events by delegation there.
--}}
@php($form = $form ?? null)
@once
<style>
.lf-bar { background:#f8fafc; border:1px solid #e2e8f0; border-radius:10px; padding:12px 14px; }
.lf-bar .lf-icon { position:absolute; left:14px; top:50%; transform:translateY(-50%); color:#6b7280; pointer-events:none; }
.lf-bar .lf-search { padding-left:38px; }
.lf-bar .lf-select { text-overflow:ellipsis; padding-right:32px; }
.lf-chip { display:inline-flex; align-items:center; gap:4px; background:#e0e7ff; color:#3730a3; border-radius:20px; padding:2px 10px; font-size:11px; font-weight:600; max-width:100%; }
.lf-chip button { border:none; background:none; color:inherit; padding:0 2px; line-height:1; cursor:pointer; }
</style>
@endonce
@unless ($form)<style>#{{ $table }}_filter { display:none; }</style>@endunless

@if ($form)
<form method="GET" action="{{ $form['action'] }}" class="lf-bar mb-3" id="lf-{{ $table }}" role="search">
    @foreach ($form['hidden'] ?? [] as $name => $value)<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endforeach
@else
<div class="lf-bar mb-3" id="lf-{{ $table }}">
@endif
    <div class="row g-2 align-items-end">
        <div class="col-12 {{ empty($filters) ? 'col-lg-5' : 'col-lg-3' }}">
            <label class="form-label small mb-1" for="lf-{{ $table }}-search">Search</label>
            <div class="position-relative">
                <i class="ri-search-line lf-icon"></i>
                <input type="text" id="lf-{{ $table }}-search" class="form-control lf-search" autocomplete="off"
                       @if ($form) name="{{ $form['search'] ?? 'q' }}" maxlength="100" @endif
                       value="{{ is_string($term = request($form ? ($form['search'] ?? 'q') : 'search')) ? $term : '' }}"
                       placeholder="{{ $placeholder ?? 'Search…' }}">
            </div>
        </div>
        @foreach ($filters ?? [] as $filter)
            @php($selectId = $filter['id'] ?? 'lf-' . $table . '-' . $filter['key'])
            <div class="col-6 col-md-4 col-lg">
                <label class="form-label small mb-1" for="{{ $selectId }}">{{ $filter['label'] }}</label>
                <select id="{{ $selectId }}" class="form-select lf-select" autocomplete="off" @if ($form) name="{{ $filter['key'] }}" @endif
                        data-key="{{ $filter['key'] }}" data-label="{{ $filter['label'] }}">
                    <option value="">{{ $filter['all'] ?? 'All' }}</option>
                    @foreach ($filter['options'] as $value => $text)
                        <option value="{{ $value }}" @selected(isset($filter['selected']) && (string) $filter['selected'] === (string) $value)>{{ $text }}</option>
                    @endforeach
                </select>
            </div>
        @endforeach
    </div>
    <div class="d-flex flex-wrap align-items-center gap-2 mt-2 lf-active d-none">
        <div class="d-flex flex-wrap gap-1 lf-chips"></div>
        <button type="button" class="btn btn-sm btn-link text-danger p-0 ms-auto lf-clear">
            <i class="ri-close-circle-line me-1"></i>Clear filters
        </button>
    </div>
@if ($form)
    <noscript><button class="btn btn-primary btn-sm mt-2">Search</button></noscript>
</form>
@else
</div>
@endif

<script>
(function ($) {
    const tableId = @json($table);
    const $bar    = $('#lf-' + tableId);
    const $search = $bar.find('.lf-search');
    const isForm  = $bar.is('form');
    let timer     = null;
    let turn      = 0;

    // Send the current values with every request the table makes.
    $(document).on('preXhr.dt', '#' + tableId, function (e, settings, data) {
        data.f_search = $search.val().trim();
        $bar.find('.lf-select').each(function () { data['f_' + this.dataset.key] = this.value; });
    });

    // The rows are replaced on each draw, so an old selection must not linger.
    $(document).on('draw.dt', '#' + tableId, function () {
        $('#selectAll').prop('checked', false).trigger('change');
    });

    function chip(text, clear) {
        return $('<span class="lf-chip"></span>').text(text).append(
            $('<button type="button" aria-label="Remove filter">&times;</button>').on('click', function () { clear(); apply(); })
        );
    }

    function renderChips() {
        const $chips = $bar.find('.lf-chips').empty();
        const term   = $search.val().trim();
        if (term) $chips.append(chip('Search: ' + term, function () { $search.val(''); }));
        $bar.find('.lf-select').each(function () {
            const el = this;
            if (el.value === '') return;
            $chips.append(chip(el.dataset.label + ': ' + el.options[el.selectedIndex].text.trim(), function () { el.value = ''; }));
        });
        $bar.find('.lf-active').toggleClass('d-none', !$chips.children().length);
    }

    // Form mode: fetch the filtered page and swap in its regions.
    function refresh() {
        const mine = ++turn;
        const url  = new URL($bar.attr('action'), location.href);
        new FormData($bar[0]).forEach(function (value, key) { if (value.trim()) url.searchParams.set(key, value.trim()); });

        fetch(url, { credentials: 'same-origin', headers: { Accept: 'text/html' } }).then(function (res) {
            if (!res.ok || res.redirected) throw new Error('reload');
            return res.text();
        }).then(function (html) {
            if (mine !== turn) return;
            const page  = new DOMParser().parseFromString(html, 'text/html');
            const areas = [...document.querySelectorAll('[data-lf-region]')];
            const fresh = areas.map(function (el) { return page.querySelector('[data-lf-region="' + el.dataset.lfRegion + '"]'); });
            if (fresh.includes(null)) throw new Error('reload');
            areas.forEach(function (el, i) { el.replaceWith(document.adoptNode(fresh[i])); });
            // Dropdown labels may carry counts.
            $bar.find('.lf-select option').each(function () {
                const now = page.querySelector('#' + CSS.escape(this.parentNode.id) + ' option[value="' + CSS.escape(this.value) + '"]');
                if (now) this.textContent = now.textContent;
            });
            renderChips();
            history.replaceState(null, '', url);
            $bar.trigger('listfilter:loaded');
        }).catch(function () { if (mine === turn) location.assign(url); });
    }

    function apply() {
        clearTimeout(timer);
        renderChips();
        $bar.trigger('listfilter:change');
        if (isForm) return refresh();
        if ($.fn.DataTable && $.fn.DataTable.isDataTable('#' + tableId)) {
            $('#' + tableId).DataTable().ajax.reload();
        }
    }

    $bar.on('change', '.lf-select', apply);
    $bar.on('submit', function (e) { e.preventDefault(); apply(); });
    $search.on('input', function () { clearTimeout(timer); timer = setTimeout(apply, 350); });
    $search.on('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); apply(); } });
    $bar.on('click', '.lf-clear', function () {
        $search.val('');
        $bar.find('.lf-select').val('');
        apply();
    });

    renderChips();
})(jQuery);
</script>
