@php $navRoute = request()->route()?->getName(); @endphp
<div class="cr-toolbar">
    @foreach (\Modules\Crm\Models\CrmOption::TYPES as $k => $l)<a class="btn {{ $navRoute === 'crm.settings.index' && ($type ?? request('tur', array_key_first(\Modules\Crm\Models\CrmOption::TYPES))) === $k ? 'accent' : 'ghost' }}" href="{{ route('crm.settings.index', ['tur' => $k]) }}">{{ $l }}</a>@endforeach
    <a class="btn {{ str_starts_with((string) $navRoute, 'crm.pipelines') ? 'accent' : 'ghost' }}" href="{{ route('crm.pipelines.index') }}">Satış hatları</a>
    <a class="btn {{ str_starts_with((string) $navRoute, 'crm.fields') ? 'accent' : 'ghost' }}" href="{{ route('crm.fields.index') }}">Alanlar</a>
    <a class="btn {{ str_starts_with((string) $navRoute, 'crm.templates') ? 'accent' : 'ghost' }}" href="{{ route('crm.templates.index') }}">E-posta şablonları</a>
    <a class="btn {{ str_starts_with((string) $navRoute, 'crm.labels') ? 'accent' : 'ghost' }}" href="{{ route('crm.labels.index') }}">Etiketler</a>
    <a class="btn {{ str_starts_with((string) $navRoute, 'crm.import') ? 'accent' : 'ghost' }}" href="{{ route('crm.import.index') }}">İçe aktarma</a>
</div>
