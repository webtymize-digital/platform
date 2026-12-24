@extends('hrm::layout')

@section('title', 'Eğitimler')

@section('hrm')
    <div class="head">
        <h1>Eğitim ve gelişim</h1>
        @if ($manage)<a href="{{ route('hrm.egitim.create') }}" class="btn accent">Eğitim ekle</a>@endif
    </div>
    @include('hrm::egitim.tabs')

    <div class="card">
        <form method="GET" action="{{ route('hrm.egitim.index') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
            <label>Ara<br><input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Eğitim veya eğitmen"></label>
            <label>Durum<br><select name="durum"><option value="all">Tümü</option>@foreach (\Modules\Hrm\Models\HrmTraining::STATUS_LABELS as $k => $l)<option value="{{ $k }}" @selected($filters['status'] === $k)>{{ $l }}</option>@endforeach</select></label>
            <label>Kategori<br><select name="kategori"><option value="0">Tümü</option>@foreach ($categories as $c)<option value="{{ $c->id }}" @selected($filters['category'] === $c->id)>{{ $c->name }}</option>@endforeach</select></label>
            <button type="submit" class="btn">Filtrele</button>
        </form>
    </div>

    <div class="card" style="padding: 8px 22px;">
        <table>
            <thead><tr><th>Eğitim</th><th>Kategori</th><th>Tarih</th><th>Süre</th><th>Eğitmen</th><th>Katılımcı</th><th>Durum</th></tr></thead>
            <tbody>
                @forelse ($trainings as $t)
                    <tr>
                        <td><a href="{{ route('hrm.egitim.show', ['id' => $t->id]) }}"><strong>{{ $t->title }}</strong></a>@if ($t->is_mandatory) <span class="pill role">Zorunlu</span>@endif</td>
                        <td>{{ $t->category?->name }}</td>
                        <td>{{ $t->start_date->format('d.m.Y') }}@if ($t->start_time) {{ $t->start_time }}@endif</td>
                        <td>@if ($t->duration_hours !== null){{ $t->hours() }} saat @endif</td>
                        <td>{{ $t->trainer_name }}</td>
                        <td>{{ $t->participants_count }}</td>
                        <td><span class="pill {{ $t->status === 'cancelled' ? 'disabled' : ($t->status === 'completed' ? 'active' : 'role') }}">{{ \Modules\Hrm\Models\HrmTraining::STATUS_LABELS[$t->status] }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="muted">Eğitim yok.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div style="padding: 10px 0;">{{ $trainings->links() }}</div>
    </div>

    @if ($canCategory)
        <div class="card">
            <h2>Kategoriler</h2>
            <div style="display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 10px;">
                @forelse ($categories as $c)
                    <form method="POST" action="{{ route('hrm.egitim.categories.destroy', ['id' => $c->id]) }}" class="inline" onsubmit="return confirm('Kategori silinsin mi? Eğitimler silinmez.')">@csrf @method('DELETE')<span class="pill role">{{ $c->name }} <button type="submit" style="border: 0; background: none; cursor: pointer;" title="Sil">×</button></span></form>
                @empty
                    <span class="muted">Kategori yok.</span>
                @endforelse
            </div>
            <form method="POST" action="{{ route('hrm.egitim.categories.store') }}" style="display: flex; gap: 8px; margin: 0;">@csrf<input type="text" name="name" required maxlength="100" placeholder="Yeni kategori"><button type="submit" class="btn small">Ekle</button></form>
        </div>
    @endif
@endsection
