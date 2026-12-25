@extends('hrm::layout')

@section('title', 'Değerlendirme Dönemleri')

@section('hrm')
    <div class="head"><h1>Değerlendirme Dönemleri</h1></div>
    @include('hrm::performans.tabs')

    @if ($manage)
        <div class="card">
            <h2>Dönem Oluştur</h2>
            <form method="POST" action="{{ route('hrm.performans.cycles.store') }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
                @csrf
                <label>Ad<br><input type="text" name="name" required maxlength="120" placeholder="2027 Yıllık Değerlendirme"></label>
                <label>Başlangıç<br><input type="date" name="start_date" required style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                <label>Bitiş<br><input type="date" name="end_date" required style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                <label>Form<br><select name="form_id" required><option value="">Seçin</option>@foreach ($forms as $f)<option value="{{ $f->id }}">{{ $f->name }} ({{ $f->items_count }} madde)</option>@endforeach</select></label>
                <button type="submit" class="btn">Oluştur</button>
            </form>
            @if ($forms->isEmpty())<p class="muted" style="margin-bottom: 0;">Önce “Formlar” sekmesinden bir değerlendirme formu oluşturun.</p>@endif
        </div>

        <div class="card">
            <h2>Sonuçları Kimler Görsün?</h2>
            <form method="POST" action="{{ route('hrm.performans.visibility') }}" style="display: flex; gap: 10px; align-items: end; margin: 0;">
                @csrf @method('PUT')
                <select name="visibility">
                    <option value="hr" @selected($visibility === 'hr')>Yalnızca yönetim (İK)</option>
                    <option value="manager" @selected($visibility === 'manager')>Yönetim ve kapsamındaki yöneticiler</option>
                    <option value="employee" @selected($visibility === 'employee')>Yöneticiler + çalışan kendi sonucunu (dönem kapanınca)</option>
                </select>
                <button type="submit" class="btn small">Kaydet</button>
            </form>
        </div>
    @endif

    <div class="card" style="padding: 8px 22px;">
        <table>
            <thead><tr><th>Dönem</th><th>Tarih</th><th>Form</th><th>Tamamlanan</th><th>Durum</th><th></th></tr></thead>
            <tbody>
                @forelse ($cycles as $c)
                    <tr>
                        <td>@if ($manage)<a href="{{ route('hrm.performans.cycles.show', ['id' => $c->id]) }}"><strong>{{ $c->name }}</strong></a>@else<strong>{{ $c->name }}</strong>@endif</td>
                        <td>{{ $c->start_date->format('d.m.Y') }} – {{ $c->end_date->format('d.m.Y') }}</td>
                        <td>{{ $c->form?->name }}</td>
                        <td>{{ $c->done_count }} / {{ $c->total_count }}</td>
                        <td><span class="pill {{ $c->status === 'open' ? 'active' : 'role' }}">{{ \Modules\Hrm\Models\HrmReviewCycle::STATUS_LABELS[$c->status] }}</span></td>
                        <td style="white-space: nowrap;">
                            @if ($manage && $c->status === 'draft')<form method="POST" action="{{ route('hrm.performans.cycles.open', ['id' => $c->id]) }}" class="inline" onsubmit="return confirm('Dönem açılınca tüm aktif personele değerlendirme atanır. Devam edilsin mi?')">@csrf<button type="submit" class="btn small">Dönemi Aç</button></form>@endif
                            @if ($manage && $c->status === 'open')<form method="POST" action="{{ route('hrm.performans.cycles.close', ['id' => $c->id]) }}" class="inline" onsubmit="return confirm('Dönem kapatılsın mı? Bekleyen değerlendirmeler gönderilemez.')">@csrf<button type="submit" class="btn small ghost">Kapat</button></form>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="muted">Dönem yok.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div style="padding: 10px 0;">{{ $cycles->links() }}</div>
    </div>
@endsection
