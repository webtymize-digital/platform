@extends('projects::layout')

@section('title', 'Bildirim Tercihleri')

@section('projects')
    <div class="head"><h1>Bildirim Tercihleri</h1></div>

    @if (session('status'))<div class="alert">{{ session('status') }}</div>@endif
    @if ($errors->any())
        <div class="alert" style="background:#fbe7e5;color:var(--danger);">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="card" style="max-width: 680px;">
        <p class="muted" style="margin-top:0;">Bu tercihler yalnızca sizin içindir. Bildirimler uygulamadaki zil simgesinde görünür; isterseniz e-posta da alabilirsiniz.</p>
        <form method="POST" action="{{ route('projects.preferences.update') }}">
            @csrf @method('PUT')
            <label style="display:block;margin:10px 0;"><input type="checkbox" name="notify_assigned" value="1" @checked($prefs->notify_assigned)> Bana bir görev atandığında</label>
            <label style="display:block;margin:10px 0;"><input type="checkbox" name="notify_commented" value="1" @checked($prefs->notify_commented)> İlgili olduğum bir göreve yorum yazıldığında</label>
            <label style="display:block;margin:10px 0;"><input type="checkbox" name="notify_added" value="1" @checked($prefs->notify_added)> Bir projeye eklendiğimde</label>
            <label style="display:block;margin:10px 0;"><input type="checkbox" name="notify_due" value="1" @checked($prefs->notify_due)> Görevlerimin teslimi yaklaştığında ya da geçtiğinde (günde en fazla bir özet)</label>
            <label style="display:block;margin:10px 0 18px;">Teslime kaç gün kala hatırlatılsın?
                <input type="number" name="due_days" min="0" max="14" value="{{ old('due_days', $prefs->due_days) }}" style="width:80px;"> gün
            </label>
            <label style="display:block;margin:10px 0;"><input type="checkbox" name="notify_mail" value="1" @checked($prefs->notify_mail)> Bildirimleri e-posta ile de gönder</label>
            <button type="submit" class="btn accent">Kaydet</button>
        </form>
    </div>
@endsection
