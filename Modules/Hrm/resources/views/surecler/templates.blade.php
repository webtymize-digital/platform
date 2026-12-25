@extends('hrm::layout')

@section('title', 'Görev Şablonları')

@section('hrm')
    <div class="head"><h1>Görev Şablonları</h1></div>
    @include('hrm::surecler.tabs')

    <div class="card">
        <h2>Şablon Ekle</h2>
        <form method="POST" action="{{ route('hrm.surecler.templates.store') }}">
            @csrf
            <div style="display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 10px;">
                <label>Ad<br><input type="text" name="name" required maxlength="120" style="width: 260px;"></label>
                <label>Tür<br>
                    <select name="kind"><option value="onboarding">İşe başlama</option><option value="offboarding">İşten ayrılma</option></select>
                </label>
            </div>
            <label style="display: block; margin-bottom: 10px;">Görevler (her satıra bir görev: <em>Başlık | Sorumlu | Vade günü</em>)<br>
                <textarea name="items" rows="5" required style="width: 560px; max-width: 100%;" placeholder="Bilgisayarını hazırla | Bilgi İşlem | 0"></textarea>
            </label>
            <button type="submit" class="btn accent">Ekle</button>
        </form>
        <p class="muted" style="font-size: 13px;">Vade günü, süreç tarihine göre kaç gün sonrası olduğunu gösterir (ayrılışta eksi değer: ayrılıştan önce). Şablonu değiştirmek başlamış süreçleri etkilemez.</p>
    </div>

    @foreach ($templates as $t)
        <div class="card">
            <h2>{{ $t->name }} <span class="pill {{ $t->is_active ? 'active' : 'disabled' }}">{{ $t->is_active ? 'Aktif' : 'Pasif' }}</span> <span class="muted" style="font-size: 13px;">{{ \Modules\Hrm\Models\HrmProcess::KINDS[$t->kind] }}</span></h2>
            <form method="POST" action="{{ route('hrm.surecler.templates.update', ['id' => $t->id]) }}">
                @csrf @method('PUT')
                <label style="display: block; margin-bottom: 10px;">Ad<br><input type="text" name="name" value="{{ $t->name }}" required maxlength="120" style="width: 260px;"></label>
                <label style="display: block; margin-bottom: 10px;">Görevler<br>
                    <textarea name="items" rows="6" required style="width: 560px; max-width: 100%;">{{ $t->items->map(fn ($i) => $i->title.' | '.($i->responsible ?? '').' | '.$i->due_days)->implode("\n") }}</textarea>
                </label>
                <button type="submit" class="btn small">Kaydet</button>
            </form>
            <div style="margin-top: 8px; display: flex; gap: 8px;">
                <form method="POST" action="{{ route('hrm.surecler.templates.toggle', ['id' => $t->id]) }}" class="inline">@csrf @method('PUT')<button type="submit" class="btn small ghost">{{ $t->is_active ? 'Pasif yap' : 'Aktif yap' }}</button></form>
                @if ($canDelete)
                    <form method="POST" action="{{ route('hrm.surecler.templates.destroy', ['id' => $t->id]) }}" class="inline" onsubmit="return confirm('Şablon silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>
                @endif
            </div>
        </div>
    @endforeach
@endsection
