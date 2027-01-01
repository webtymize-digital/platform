@extends('hrm::layout')

@section('title', $e->fullName())

@section('hrm')
    <div class="head">
        <h1>{{ $e->fullName() }} <span class="muted" style="font-size: 15px; font-weight: 400;">{{ $e->employee_number }}</span></h1>
        <div style="display: flex; gap: 8px;">
            <a href="{{ route('hrm.personel.index') }}" class="btn ghost">Listeye Dön</a>
            @if ($canEdit)<a href="{{ route('hrm.personel.edit', ['employee' => $e->id]) }}" class="btn accent">Düzenle</a>@endif
        </div>
    </div>

    @if ($errors->any())
        <div class="alert error">@foreach ($errors->all() as $err)<div>{{ $err }}</div>@endforeach</div>
    @endif

    @php
        $row = fn ($label, $value) => '<tr><td class="muted" style="width: 220px;">'.e($label).'</td><td>'.($value === null || $value === '' ? '<span class="muted">—</span>' : e($value)).'</td></tr>';
        $date = fn ($d) => $d?->format('d.m.Y');
    @endphp

    <div class="card">
        <div style="display: flex; gap: 20px; align-items: center;">
            @if ($e->photo_file_id && app(\Modules\Hrm\Support\HrmSettings::class)->featureEnabled('personel', 'fotograf'))
                <img src="{{ route('hrm.personel.photo', ['employee' => $e->id, 'v' => $e->photo_file_id]) }}" alt="" style="width: 96px; height: 96px; border-radius: 50%; object-fit: cover;">
            @endif
            <div>
                <span class="pill {{ $e->isActive() ? 'active' : 'disabled' }}">{{ $e->isActive() ? 'Aktif' : 'Ayrıldı' }}</span>
                @if ($e->isArchived())<span class="pill role">Arşiv</span>@endif
                <p class="muted" style="margin: 8px 0 0;">{{ collect([$e->jobTitle?->name, $e->position?->name, $e->department?->name])->filter()->join(' · ') }}</p>
            </div>
        </div>
    </div>

    <div class="card">
        <h2>Genel Bilgiler</h2>
        <table><tbody>
            {!! $row('Doğum tarihi', $date($e->birth_date)) !!}
            {!! $row('Cinsiyet', \Modules\Hrm\Models\HrmEmployee::GENDERS[$e->gender] ?? null) !!}
            {!! $row('Uyruk', $e->nationality) !!}
            {!! $row('Medeni durum', \Modules\Hrm\Models\HrmEmployee::MARITAL[$e->marital_status] ?? null) !!}
            @if ($canId)
                @php($idMask = $e->maskedNationalId())
                @if ($idMask)
                    {{-- Noktalar yazı tipine bağlı olmasın (yamuk/eşit olmayan görünmesin): CSS ile eşit aralıklı daireler --}}
                    <tr><td class="muted" style="width: 220px;">Kimlik no</td><td><span aria-label="Gizli" style="display: inline-block; width: {{ max(0, mb_strlen($idMask) - 4) * 10 }}px; height: 10px; vertical-align: baseline; margin-right: 2px; background: radial-gradient(circle at 5px 5px, currentColor 2.5px, transparent 3px) 0 0 / 10px 10px repeat-x;"></span>{{ mb_substr($idMask, -4) }}</td></tr>
                @else
                    {!! $row('Kimlik no', null) !!}
                @endif
            @endif
        </tbody></table>
    </div>

    @if ($canContact)
        <div class="card">
            <h2>İletişim</h2>
            <table><tbody>
                {!! $row('Telefon', $e->phone) !!}
                {!! $row('E-posta', $e->email) !!}
                {!! $row('Adres', $e->address) !!}
                {!! $row('Acil durum kişisi', $e->emergency_name) !!}
                {!! $row('Acil durum telefonu', $e->emergency_phone) !!}
            </tbody></table>
        </div>
    @endif

    <div class="card">
        <h2>İş Bilgileri</h2>
        <table><tbody>
            {!! $row('İşe giriş tarihi', $date($e->hire_date)) !!}
            @if ($orgEnabled)
                {!! $row('Departman', $e->department?->name) !!}
                {!! $row('Pozisyon', $e->position?->name) !!}
                {!! $row('İş unvanı', $e->jobTitle?->name) !!}
                {!! $row('Şube', $e->branch?->name) !!}
            @endif
            {!! $row('Yönetici', $e->manager?->fullName()) !!}
            {!! $row('Çalışma türü', \Modules\Hrm\Models\HrmEmployee::EMPLOYMENT_TYPES[$e->employment_type] ?? null) !!}
            {!! $row('Deneme süresi bitişi', $date($e->probation_end_date)) !!}
            {!! $row('Sözleşme bitişi', $date($e->contract_end_date)) !!}
            {!! $row('Kullanıcı hesabı', $e->membership ? $e->membership->user->name.' ('.$e->membership->user->email.')' : null) !!}
            @unless ($e->isActive())
                {!! $row('Ayrılış tarihi', $date($e->left_at)) !!}
                {!! $row('Ayrılış nedeni', $e->leave_reason) !!}
            @endunless
        </tbody></table>
    </div>

    @if ($documents->isNotEmpty())
        <div class="card">
            <h2>Belgeler</h2>
            <table>
                <thead><tr><th>İsim</th><th>Kategori</th><th style="text-align: right;">İşlemler</th></tr></thead>
                <tbody>
                    @foreach ($documents as $d)
                        <tr>
                            <td><strong>{{ $d->title }}</strong></td>
                            <td>{{ $d->category?->name }}</td>
                            <td style="text-align: right; white-space: nowrap;"><a href="{{ route($docDownload, ['id' => $d->id]) }}" class="btn small ghost">İndir</a>
                                @if ($canDocDelete)
                                    <form method="POST" action="{{ route('hrm.personel.belge.destroy', ['employee' => $e->id, 'document' => $d->id]) }}" class="inline" onsubmit="return confirm('Bu belge silinsin mi?');">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($canManageJob)
        <div class="card">
            <h2>Çalışma Durumu</h2>
            @if ($e->isActive())
                <details>
                    <summary class="btn small danger" style="display: inline-block;">İşten ayrıldı olarak işaretle</summary>
                    <form method="POST" action="{{ route('hrm.personel.leave', ['employee' => $e->id]) }}" style="margin-top: 12px; display: flex; gap: 10px; flex-wrap: wrap; align-items: end;">
                        @csrf
                        <label>Ayrılış tarihi *<br><input type="date" name="left_at" value="{{ now()->format('Y-m-d') }}" required></label>
                        <label>Neden<br><input type="text" name="leave_reason" maxlength="255" style="width: 280px;"></label>
                        <button type="submit" class="btn danger">Kaydet</button>
                    </form>
                    <p class="muted" style="font-size: 13px; margin: 8px 0 0;">Kayıt silinmez; geçmişiyle birlikte korunur. Kullanıcı hesabı bağlıysa girişini Kullanıcılar sayfasından ayrıca kapatın.</p>
                </details>
            @else
                <form method="POST" action="{{ route('hrm.personel.rehire', ['employee' => $e->id]) }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin-bottom: 10px;">
                    @csrf
                    <label>Yeniden işe giriş tarihi *<br><input type="date" name="hire_date" value="{{ now()->format('Y-m-d') }}" required></label>
                    <button type="submit" class="btn accent">Yeniden İşe Al</button>
                </form>
                @if ($e->isArchived())
                    <form method="POST" action="{{ route('hrm.personel.unarchive', ['employee' => $e->id]) }}" class="inline">@csrf<button type="submit" class="btn small ghost">Arşivden Çıkar</button></form>
                @else
                    <form method="POST" action="{{ route('hrm.personel.archive', ['employee' => $e->id]) }}" class="inline">@csrf<button type="submit" class="btn small ghost">Arşive Al</button></form>
                @endif
            @endif
        </div>
    @endif

    <div class="card">
        <h2>Geçmiş</h2>
        @if ($history->isEmpty())
            <p class="muted" style="margin: 0;">Geçmiş kaydı yok.</p>
        @else
            <table>
                <thead><tr><th>Tarih</th><th>Alan</th><th>Önceki</th><th>Yeni</th><th>Not</th></tr></thead>
                <tbody>
                    @foreach ($history as $h)
                        <tr>
                            <td class="muted" style="white-space: nowrap;">{{ $h->effective_date->format('d.m.Y') }}</td>
                            <td>{{ \Modules\Hrm\Models\HrmEmployeeHistory::FIELD_LABELS[$h->field] ?? $h->field }}</td>
                            <td class="muted">{{ $h->from_label ?? '—' }}</td>
                            <td><strong>{{ $h->to_label ?? '—' }}</strong></td>
                            <td class="muted">{{ $h->note }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
