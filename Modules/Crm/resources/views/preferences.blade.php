@extends('crm::layout')

@section('title', 'Bildirim Tercihleri')

@section('crm')
    <div class="head"><h1>Bildirim Tercihleri</h1></div>
    <div class="card cr-form" style="max-width: 640px;">
        <p class="muted" style="font-size:14px;margin-top:0;">Bildirimler uygulama içinde zil simgesinde görünür. İsterseniz e-posta da alabilirsiniz.</p>
        <form method="POST" action="{{ route('crm.preferences.update') }}">
            @csrf @method('PUT')
            <label><input type="checkbox" name="notify_task_assigned" value="1" @checked($prefs->notify_task_assigned)> Bana bir görev atandığında</label>
            <label><input type="checkbox" name="notify_task_reminder" value="1" @checked($prefs->notify_task_reminder)> Görev hatırlatma zamanı geldiğinde</label>
            <label><input type="checkbox" name="notify_mail" value="1" @checked($prefs->notify_mail)> Bildirimleri e-posta ile de gönder</label>
            <div class="cr-actions"><button class="btn accent" type="submit">Kaydet</button></div>
        </form>
    </div>
@endsection
