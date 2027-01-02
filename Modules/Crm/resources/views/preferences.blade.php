@extends('crm::layout')

@section('title', 'Bildirim Tercihleri')

@section('crm')
    <div class="head"><h1>Bildirim Tercihleri</h1></div>
    @if ($errors->any())<div class="alert" style="background:#fbe7e5;color:var(--danger);">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
    <div class="card cr-form" style="max-width: 640px;">
        <p class="muted" style="font-size:14px;margin-top:0;">Bildirimler uygulama içinde zil simgesinde görünür. İsterseniz e-posta da alabilirsiniz.</p>
        <form method="POST" action="{{ route('crm.preferences.update') }}">
            @csrf @method('PUT')
            <label><input type="checkbox" name="notify_task_assigned" value="1" @checked($prefs->notify_task_assigned)> Bana bir görev atandığında</label>
            <label><input type="checkbox" name="notify_task_reminder" value="1" @checked($prefs->notify_task_reminder)> Görev hatırlatma zamanı geldiğinde</label>
            <label><input type="checkbox" name="notify_task_overdue" value="1" @checked($prefs->notify_task_overdue)> Görevimin süresi geçtiğinde</label>
            <label><input type="checkbox" name="notify_record_assigned" value="1" @checked($prefs->notify_record_assigned)> Bana bir kayıt atandığında</label>
            <label><input type="checkbox" name="notify_record_change" value="1" @checked($prefs->notify_record_change)> Sorumlu olduğum kayıtta önemli değişiklik olduğunda (ör. fırsat aşaması)</label>
            <label><input type="checkbox" name="notify_mail" value="1" @checked($prefs->notify_mail)> Bildirimleri e-posta ile de gönder</label>
            <div class="cr-actions"><button class="btn accent" type="submit">Kaydet</button></div>
        </form>
    </div>

    @if ($canWrite)
        <div class="card cr-form" style="max-width: 640px;">
            <h2>E-posta hesabım</h2>
            <p class="muted" style="font-size:14px;margin-top:0;">CRM'den e-posta gönderirken kendi SMTP hesabınız kullanılsın isterseniz girin. Boş bırakırsanız platformun ortak hesabı kullanılır. Şifre şifreli saklanır ve bir daha gösterilmez.</p>
            @if ($prefs->hasSmtp())<div class="alert">Kayıtlı hesap: {{ $prefs->smtp_username }} @ {{ $prefs->smtp_host }}:{{ $prefs->smtp_port }}</div>@endif
            <form method="POST" action="{{ route('crm.preferences.smtp') }}">
                @csrf @method('PUT')
                <div class="cr-grid2">
                    <label>SMTP sunucusu<input type="text" name="smtp_host" value="{{ old('smtp_host', $prefs->smtp_host) }}" required maxlength="200" placeholder="smtp.firma.com"></label>
                    <label>Port<select name="smtp_port">@foreach ([587, 465, 25, 2525] as $p)<option value="{{ $p }}" @selected((int) old('smtp_port', $prefs->smtp_port ?: 587) === $p)>{{ $p }}</option>@endforeach</select></label>
                    <label>Şifreleme<select name="smtp_encryption">@foreach (['tls' => 'TLS (STARTTLS)', 'ssl' => 'SSL', 'none' => 'Yok'] as $k => $l)<option value="{{ $k }}" @selected(old('smtp_encryption', $prefs->smtp_encryption ?: ($prefs->hasSmtp() ? 'none' : 'tls')) === $k)>{{ $l }}</option>@endforeach</select></label>
                    <label>Kullanıcı adı<input type="text" name="smtp_username" value="{{ old('smtp_username', $prefs->smtp_username) }}" required maxlength="200" autocomplete="off"></label>
                    <label>Şifre<input type="password" name="smtp_password" maxlength="200" autocomplete="new-password" placeholder="{{ $prefs->hasSmtp() ? 'Değiştirmek için yazın' : '' }}"></label>
                    <label>Gönderen adresi<input type="email" name="smtp_from" value="{{ old('smtp_from', $prefs->smtp_from) }}" maxlength="200" placeholder="Boşsa kullanıcı adı"></label>
                </div>
                <div class="cr-actions"><button class="btn accent" type="submit">Hesabı Kaydet</button></div>
            </form>
            @if ($prefs->hasSmtp())
                <form method="POST" action="{{ route('crm.preferences.smtp.remove') }}" style="margin-top:10px;" onsubmit="return confirm('E-posta hesabı kaldırılsın mı?')">@csrf @method('DELETE')<button class="btn small" type="submit" style="color:var(--danger);">Hesabı Kaldır</button></form>
            @endif
        </div>
    @endif
@endsection
