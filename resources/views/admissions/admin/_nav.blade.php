<div class="d-flex flex-wrap gap-2 mb-3">
    @foreach([['index', 'ri-inbox-line', 'Applications'], ['form', 'ri-survey-line', 'Application form'], ['emails', 'ri-mail-send-line', 'E-mails'], ['settings', 'ri-settings-4-line', 'Settings']] as [$r, $icon, $label])
        @if($r === 'index' || auth()->user()->can('Manage admissions'))
            <a href="{{ route('admissions.admin.' . $r) }}" class="btn btn-sm {{ request()->routeIs('admissions.admin.' . $r) ? 'btn-primary' : 'btn-light' }}"><i class="{{ $icon }} me-1"></i>{{ $label }}</a>
        @endif
    @endforeach
    <a href="{{ \App\Services\Website\WebsiteContent::websiteUrl('/admissions') }}#apply" target="_blank" rel="noopener" class="btn btn-sm btn-outline-success ms-auto"><i class="ri-external-link-line me-1"></i>View form on the website</a>
</div>
@if(session('success'))<div class="cb-banner info"><i class="ri-checkbox-circle-line"></i><div>{{ session('success') }}</div></div>@endif
@if(session('error'))<div class="cb-banner warning"><i class="ri-error-warning-line"></i><div>{{ session('error') }}</div></div>@endif
@if($errors->any())<div class="cb-banner warning"><i class="ri-error-warning-line"></i><div>{{ $errors->first() }}</div></div>@endif
