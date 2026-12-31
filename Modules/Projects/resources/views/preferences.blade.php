@extends('projects::layout')

@section('title', 'Bildirim Tercihleri')

@section('projects')
    <div class="head"><h1>Bildirim Tercihleri</h1></div>

    @if (session('status'))<div class="alert">{{ session('status') }}</div>@endif
    @if ($errors->any())
        <div class="alert" style="background:#fbe7e5;color:var(--danger);">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="card" style="max-width: 680px;">
        <p class="muted" style="margin-top:0;">Bu tercihler yalnızca sizin içindir. Bildirimler uygulamadaki zil simgesinde görünür.</p>
        <form method="POST" action="{{ route('projects.preferences.update') }}">
            @csrf @method('PUT')
            <label style="display:block;margin:10px 0;"><input type="checkbox" name="notify_assigned" value="1" @checked($prefs->notify_assigned)> Bana bir görev atandığında</label>
            <label style="display:block;margin:10px 0;"><input type="checkbox" name="notify_commented" value="1" @checked($prefs->notify_commented)> İlgili olduğum bir göreve yorum yazıldığında</label>
            <label style="display:block;margin:10px 0;"><input type="checkbox" name="notify_added" value="1" @checked($prefs->notify_added)> Bir projeye eklendiğimde</label>
            <label style="display:block;margin:10px 0;"><input type="checkbox" name="notify_due" value="1" @checked($prefs->notify_due)> Görevlerimin teslimi yaklaştığında ya da geçtiğinde (günde en fazla bir özet)</label>
            <label style="display:block;margin:10px 0 18px;">Teslime kaç gün kala hatırlatılsın?
                <input type="number" name="due_days" min="0" max="14" value="{{ old('due_days', $prefs->due_days) }}" style="width:80px;"> gün
            </label>
            @if ($isOwner)
                <input type="hidden" name="mail_toggle" value="1">
                <label style="display:block;margin:10px 0;"><input type="checkbox" name="org_mail" value="1" @checked($mailEnabled)> Bildirimleri herkes için e-posta ile de gönder</label>
                <p class="muted" style="font-size:13px;margin:0 0 14px;">Bu seçenek tüm kullanıcıları etkiler; kapatırsanız kimseye e-posta gitmez, bildirimler yalnızca zil simgesinde görünür.</p>
            @endif
            <button type="submit" class="btn accent">Kaydet</button>
        </form>
    </div>
@endsection
