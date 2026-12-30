@extends('projects::layout')

@section('title', 'Otomasyon · '.$project->name)

@section('projects')
    <div class="head">
        <h1>Otomasyon · {{ $project->name }}</h1>
        <a class="btn ghost" href="{{ route('projects.projects.show', $project->id) }}">Projeye Dön</a>
    </div>

    @if (session('status'))<div class="alert">{{ session('status') }}</div>@endif
    @if ($errors->any())
        <div class="alert" style="background:#fbe7e5;color:var(--danger);">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <div class="card" style="padding: 8px 22px;">
        <h2 style="padding-top:14px;">Kurallar</h2>
        <table>
            <thead><tr><th>Ad</th><th>Olay</th><th>Eylem</th><th>Durum</th><th></th></tr></thead>
            <tbody>
            @forelse ($rules as $r)
                @php
                    $tv = match ($r->trigger) { 'moved' => ' → '.($columns->firstWhere('id', (int) $r->trigger_value)?->name ?? '?'), 'priority' => ' → '.($priorities[$r->trigger_value] ?? ''), default => '' };
                    $av = match ($r->action) {
                        'notify_member', 'assign' => ' → '.($members->firstWhere('membership_id', (int) $r->action_value)?->membership?->user?->name ?? '?'),
                        'set_priority' => ' → '.($priorities[$r->action_value] ?? ''), 'add_label' => ' → '.$r->action_value, default => '' };
                @endphp
                <tr>
                    <td><b>{{ $r->name }}</b></td>
                    <td>{{ $triggers[$r->trigger] ?? $r->trigger }}{{ $tv }}</td>
                    <td>{{ $actions[$r->action] ?? $r->action }}{{ $av }}</td>
                    <td><span class="pj-pill {{ $r->is_active ? '' : 'late' }}">{{ $r->is_active ? 'Açık' : 'Kapalı' }}</span></td>
                    <td style="white-space:nowrap;">
                        <form method="POST" action="{{ route('projects.automations.toggle', [$project->id, $r->id]) }}" style="display:inline;">@csrf<button class="btn ghost small" type="submit">{{ $r->is_active ? 'Kapat' : 'Aç' }}</button></form>
                        <form method="POST" action="{{ route('projects.automations.destroy', [$project->id, $r->id]) }}" style="display:inline;" onsubmit="return confirm('Kural silinsin mi?')">@csrf @method('DELETE')<button class="btn danger small" type="submit">Sil</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5">Henüz kural yok.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>

    <div class="card" style="max-width:760px;">
        <h2>Yeni kural</h2>
        <form method="POST" action="{{ route('projects.automations.store', $project->id) }}">
            @csrf
            <label>Kural adı<br><input type="text" name="name" value="{{ old('name') }}" required maxlength="120" placeholder="Örn. Tamamlanınca yöneticiye haber ver"></label>
            <label>Olay<br><select name="trigger">@foreach ($triggers as $k => $l)<option value="{{ $k }}" @selected(old('trigger') === $k)>{{ $l }}</option>@endforeach</select></label>
            <label>Olay ayrıntısı: sütun (“bir sütuna taşınınca” için)<br>
                <select name="trigger_column"><option value="">—</option>@foreach ($columns as $c)<option value="{{ $c->id }}" @selected((int) old('trigger_column') === $c->id)>{{ $c->name }}</option>@endforeach</select></label>
            <label>Olay ayrıntısı: öncelik (“öncelik değişince” için)<br>
                <select name="trigger_priority"><option value="">—</option>@foreach ($priorities as $k => $l)<option value="{{ $k }}" @selected(old('trigger_priority') === $k)>{{ $l }}</option>@endforeach</select></label>
            <label>Eylem<br><select name="action">@foreach ($actions as $k => $l)<option value="{{ $k }}" @selected(old('action') === $k)>{{ $l }}</option>@endforeach</select></label>
            <label>Eylem ayrıntısı: üye (“seçilen üyeye bildirim” ya da “ata” için)<br>
                <select name="action_member"><option value="">—</option>@foreach ($members as $m)<option value="{{ $m->membership_id }}" @selected((int) old('action_member') === $m->membership_id)>{{ $m->membership->user->name }}</option>@endforeach</select></label>
            <label>Eylem ayrıntısı: öncelik (“önceliği değiştir” için)<br>
                <select name="action_priority"><option value="">—</option>@foreach ($priorities as $k => $l)<option value="{{ $k }}" @selected(old('action_priority') === $k)>{{ $l }}</option>@endforeach</select></label>
            <label>Eylem ayrıntısı: etiket (“etiket ekle” için)<br><input type="text" name="action_label" value="{{ old('action_label') }}" maxlength="40"></label>
            <button type="submit" class="btn accent">Kuralı Ekle</button>
        </form>
        <p class="muted" style="font-size:13px;">Bir kuralın eylemi başka bir kuralı tetiklemez. Kurallar her çalıştığında görevin geçmişine yazılır.</p>
    </div>
@endsection
