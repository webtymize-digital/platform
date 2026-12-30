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
                <label>Ad<br><input type="text" name="name" required maxlength="120" placeholder="2027 Yıllık Değerlendirme" value="{{ old('name') }}"></label>
                <label>Başlangıç<br><input type="date" name="start_date" required value="{{ old('start_date') }}"></label>
                <label>Bitiş<br><input type="date" name="end_date" required value="{{ old('end_date') }}"></label>
                <label>Departman<br><select name="form_id" required><option value="">Seçin</option>@foreach ($forms as $f)<option value="{{ $f->id }}" @selected((int) old('form_id') === $f->id)>{{ $f->displayName() }} ({{ $f->items_count }} gösterge)</option>@endforeach</select></label>
                <label>Tür<br><select name="type" required><option value="self" @selected(old('type') === 'self')>Öz Değerlendirme</option><option value="manager" @selected(old('type') === 'manager')>Performans Değerlendirmesi</option></select></label>
                <button type="submit" class="btn">Oluştur</button>
            </form>
            @if ($forms->isEmpty())<p class="muted" style="margin-bottom: 0;">Önce “Performans Göstergeleri” sekmesinden bir departman için gösterge oluşturun.</p>@endif
        </div>
    @endif

    <div class="card" style="padding: 8px 22px;">
        <table>
            <thead><tr><th>Dönem</th><th>Tarih</th><th>Departman</th><th>Tür</th><th>Tamamlanan</th><th>Durum</th>@if ($manage)<th></th>@endif</tr></thead>
            <tbody>
                @forelse ($cycles as $c)
                    @php($dept = $c->department?->name ?? $c->form?->displayName() ?? '—')
                    <tr>
                        <td>@if ($manage)<a href="{{ route('hrm.performans.cycles.show', ['id' => $c->id]) }}"><strong>{{ $c->name }}</strong></a>@else<strong>{{ $c->name }}</strong>@endif</td>
                        <td>{{ $c->start_date->format('d.m.Y') }} – {{ $c->end_date->format('d.m.Y') }}</td>
                        <td>{{ $dept }}</td>
                        <td>{{ \Modules\Hrm\Models\HrmReviewCycle::TYPE_LABELS[$c->type] ?? '—' }}</td>
                        <td>{{ $c->done_count }} / {{ $c->total_count }}</td>
                        <td><span class="pill {{ $c->status === 'open' ? 'active' : 'role' }}">{{ \Modules\Hrm\Models\HrmReviewCycle::STATUS_LABELS[$c->status] }}</span></td>
                        @if ($manage)
                            <td>
                                <div style="display: flex; gap: 6px; flex-wrap: nowrap; align-items: center; justify-content: flex-end;">
                                    @if ($c->status !== 'open')
                                        <form method="POST" action="{{ route('hrm.performans.cycles.open', ['id' => $c->id]) }}" style="margin: 0;" onsubmit="return confirm({{ \Illuminate\Support\Js::from('Dönem aktifleştirilince '.$dept.' departmanındaki personele '.mb_strtolower(\Modules\Hrm\Models\HrmReviewCycle::TYPE_LABELS[$c->type] ?? 'değerlendirme').' atanır. Devam edilsin mi?') }})">@csrf<button type="submit" class="btn small" style="white-space: nowrap;">Dönemi Aktifleştir</button></form>
                                    @else
                                        <form method="POST" action="{{ route('hrm.performans.cycles.close', ['id' => $c->id]) }}" style="margin: 0;" onsubmit="return confirm('Dönem pasifleştirilsin mi? Bekleyen değerlendirmeler gönderilemez.')">@csrf<button type="submit" class="btn small ghost" style="white-space: nowrap;">Dönemi Pasifleştir</button></form>
                                    @endif
                                    <form method="POST" action="{{ route('hrm.performans.cycles.destroy', ['id' => $c->id]) }}" style="margin: 0;" onsubmit="return confirm('Dönem, atanan değerlendirmeler ve puanlar silinecek. Bu işlem geri alınamaz. Devam edilsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>
                                </div>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $manage ? 7 : 6 }}" class="muted">Dönem yok.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div style="padding: 10px 0;">{{ $cycles->links() }}</div>
    </div>
@endsection
