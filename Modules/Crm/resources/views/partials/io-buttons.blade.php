@php $q = request()->query(); @endphp
@if ($canWrite ?? false)<a class="btn ghost small" href="{{ route('crm.import.index', ['tur' => $entity]) }}">İçe Aktar</a>@endif
<a class="btn ghost small" href="{{ route('crm.'.$entity.'.export', array_merge($q, ['bicim' => 'csv'])) }}" title="Listedeki filtrelere göre">Dışa Aktar (CSV)</a>
<a class="btn ghost small" href="{{ route('crm.'.$entity.'.export', array_merge($q, ['bicim' => 'xlsx'])) }}" title="Listedeki filtrelere göre">Excel</a>
