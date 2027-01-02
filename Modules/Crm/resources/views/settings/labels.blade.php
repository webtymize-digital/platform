@extends('crm::layout')

@section('title', 'Etiketler')

@section('crm')
    <div class="head"><h1>Ayarlar</h1></div>
    @include('crm::settings._nav')
    <div class="card" style="max-width: 760px;">
        <h2>Etiketler</h2>
        <p class="muted" style="font-size:13px;margin-top:0;">Etiketler şirket, kişi ve potansiyel formlarında yazılarak eklenir. Burada kullanılanları görebilir, yeniden adlandırabilir ya da tüm kayıtlardan kaldırabilirsiniz.</p>
        @forelse ($counts as $name => $n)
            <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap;padding:6px 0;border-bottom:1px solid #f0f0f5;">
                <form method="POST" action="{{ route('crm.labels.update') }}" style="display:flex;gap:8px;flex:1 1 260px;">
                    @csrf @method('PUT')
                    <input type="hidden" name="old" value="{{ $name }}">
                    <input type="text" name="name" value="{{ $name }}" maxlength="40" required style="flex:1;">
                    <button class="btn small" type="submit">Adlandır</button>
                </form>
                <span class="muted" style="font-size:13px;">{{ $n }} kayıt</span>
                <form method="POST" action="{{ route('crm.labels.destroy') }}" onsubmit="return confirm('Etiket tüm kayıtlardan kaldırılsın mı?')">@csrf @method('DELETE')<input type="hidden" name="old" value="{{ $name }}"><button class="btn small" type="submit" style="color:var(--danger);">Kaldır</button></form>
            </div>
        @empty
            <div class="cr-empty">Henüz etiket kullanılmıyor.</div>
        @endforelse
    </div>
@endsection
