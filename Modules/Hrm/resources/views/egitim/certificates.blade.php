@extends('hrm::layout')

@section('title', 'Sertifikalar')

@section('hrm')
    <div class="head"><h1>Sertifikalar</h1></div>
    @include('hrm::egitim.tabs')

    <div class="card">
        <form method="GET" action="{{ route('hrm.egitim.certificates') }}" style="display: flex; gap: 10px; align-items: end; margin: 0;">
            <label>Göster<br><select name="durum" onchange="this.form.submit()">
                <option value="active" @selected($state === 'active')>Geçerli kayıtlar</option>
                <option value="expiring" @selected($state === 'expiring')>Süresi yaklaşanlar ({{ $days }} gün)</option>
                <option value="expired" @selected($state === 'expired')>Süresi dolanlar</option>
                <option value="all" @selected($state === 'all')>Tümü (yenilenenler dahil)</option>
            </select></label>
        </form>
        @if ($canSetting)
            <form method="POST" action="{{ route('hrm.egitim.certificates.setting') }}" style="display: flex; gap: 8px; align-items: end; margin: 12px 0 0;">
                @csrf @method('PUT')
                <label>Hatırlatma (gün önce)<br><input type="number" name="days" min="1" max="365" value="{{ $days }}" style="width: 100px;"></label>
                <button type="submit" class="btn small ghost">Kaydet</button>
            </form>
        @endif
    </div>

    <div class="card" style="padding: 8px 22px;">
        <table>
            <thead><tr><th>Personel</th><th>Sertifika</th><th>Veren</th><th>Veriliş</th><th>Geçerlilik sonu</th><th>Durum</th><th></th></tr></thead>
            <tbody>
                @forelse ($certificates as $c)
                    @php($st = $c->state($days))
                    <tr>
                        <td>{{ $c->employee->fullName() }}</td>
                        <td>{{ $c->title }}@if ($c->training)<br><span class="muted" style="font-size: 12px;">{{ $c->training->title }}</span>@endif</td>
                        <td>{{ $c->issuer }}</td>
                        <td>{{ $c->issued_on?->format('d.m.Y') }}</td>
                        <td>{{ $c->valid_until?->format('d.m.Y') ?? 'Süresiz' }}</td>
                        <td><span class="pill {{ in_array($st, ['expired'], true) ? 'disabled' : ($st === 'expiring' ? 'role' : 'active') }}">{{ \Modules\Hrm\Models\HrmCertificate::STATE_LABELS[$st] }}</span></td>
                        <td style="white-space: nowrap;">
                            @if ($c->file_id)<a href="{{ route('hrm.egitim.certificates.download', ['id' => $c->id]) }}" class="btn small ghost">Dosya</a>@endif
                            @if ($canCreate && ! $c->superseded_at)<a href="{{ route('hrm.egitim.certificates', ['yenile' => $c->id]) }}" class="btn small ghost">Yenile</a>@endif
                            @if ($canDelete)<form method="POST" action="{{ route('hrm.egitim.certificates.destroy', ['id' => $c->id]) }}" class="inline" onsubmit="return confirm('Sertifika kaydı silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>@endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="muted">Kayıt yok.</td></tr>
                @endforelse
            </tbody>
        </table>
        <div style="padding: 10px 0;">{{ $certificates->links() }}</div>
    </div>

    @if ($canCreate)
        <div class="card">
            <h2>{{ $renew ? 'Sertifika yenile: '.$renew->title : 'Sertifika ekle' }}</h2>
            <form method="POST" action="{{ route('hrm.egitim.certificates.store') }}" enctype="multipart/form-data">
                @csrf
                @if ($renew)<input type="hidden" name="renews_id" value="{{ $renew->id }}">@endif
                <div style="display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 12px;">
                    <label>Personel<br><select name="employee_id" required>@foreach ($employees as $e)<option value="{{ $e->id }}" @selected($renew && $renew->employee_id === $e->id)>{{ $e->fullName() }}</option>@endforeach</select></label>
                    <label>Sertifika adı<br><input type="text" name="title" value="{{ old('title', $renew?->title) }}" required maxlength="160"></label>
                    <label>Veren kurum<br><input type="text" name="issuer" value="{{ old('issuer', $renew?->issuer) }}" maxlength="160"></label>
                    <label>Eğitim (isteğe bağlı)<br><select name="training_id"><option value="">—</option>@foreach ($trainings as $t)<option value="{{ $t->id }}">{{ $t->title }} ({{ $t->start_date->format('d.m.Y') }})</option>@endforeach</select></label>
                </div>
                <div style="display: flex; gap: 14px; flex-wrap: wrap; margin-bottom: 12px;">
                    <label>Veriliş tarihi<br><input type="date" name="issued_on" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                    <label>Geçerlilik sonu<br><input type="date" name="valid_until" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                    <label>Dosya<br><input type="file" name="file"></label>
                    <label>Not<br><input type="text" name="notes" maxlength="500"></label>
                </div>
                <button type="submit" class="btn accent">Kaydet</button>
                @if ($renew)<a href="{{ route('hrm.egitim.certificates') }}" class="btn ghost">Vazgeç</a>@endif
            </form>
        </div>
    @endif
@endsection
