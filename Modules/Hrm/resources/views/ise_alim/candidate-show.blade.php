@extends('hrm::layout')

@section('title', $candidate->fullName())

@section('hrm')
    @php($stages = \Modules\Hrm\Models\HrmApplication::STAGES)
    <div class="head">
        <h1>{{ $candidate->fullName() }} @if ($candidate->isAnonymized())<span class="pill disabled">Anonimleştirildi</span>@endif @if ($candidate->employee_id)<span class="pill active">Personel oldu</span>@endif</h1>
        @if ($canUpdate && ! $candidate->isAnonymized())<a href="{{ route('hrm.ise_alim.candidates.edit', ['id' => $candidate->id]) }}" class="btn ghost">Düzenle</a>@endif
    </div>
    @include('hrm::ise_alim.tabs')

    <div class="card">
        <table>
            <tr><th style="width: 160px;">E-posta</th><td>{{ $candidate->email }}</td></tr>
            <tr><th>Telefon</th><td>{{ $candidate->phone }}</td></tr>
            <tr><th>Kaynak</th><td>{{ $candidate->source }}</td></tr>
            <tr><th>Değerlendirme</th><td>{{ $candidate->rating ? $candidate->rating.' / 5' : '' }}</td></tr>
            <tr><th>Deneyim</th><td style="white-space: pre-line;">{{ $candidate->experience }}</td></tr>
            <tr><th>Eğitim</th><td style="white-space: pre-line;">{{ $candidate->education }}</td></tr>
            <tr><th>Yetkinlikler</th><td style="white-space: pre-line;">{{ $candidate->skills }}</td></tr>
            @if ($poolOn)<tr><th>Etiketler</th><td>@foreach ($candidate->tagList() as $t)<span class="pill role">{{ $t }}</span> @endforeach</td></tr>@endif
            <tr><th>Notlar</th><td style="white-space: pre-line;">{{ $candidate->notes }}</td></tr>
            @if ($candidate->retention_until)<tr><th>Saklama süresi</th><td>{{ $candidate->retention_until->format('d.m.Y') }}'e kadar</td></tr>@endif
            @if ($candidate->employee)<tr><th>Personel kaydı</th><td><a href="{{ route('hrm.personel.show', ['employee' => $candidate->employee_id]) }}">{{ $candidate->employee->fullName() }} ({{ $candidate->employee->employee_number }})</a></td></tr>@endif
        </table>
    </div>

    <div class="card">
        <h2>Dosyalar</h2>
        @forelse ($candidate->files as $f)
            <div style="display: flex; gap: 10px; align-items: center; margin-bottom: 6px;">
                <a href="{{ route('hrm.ise_alim.candidates.download', ['id' => $candidate->id, 'fileId' => $f->id]) }}">{{ $f->title }}</a>@if ($f->is_resume)<span class="pill role">Özgeçmiş</span>@endif
                @if ($canUpdate)<form method="POST" action="{{ route('hrm.ise_alim.candidates.file-delete', ['id' => $candidate->id, 'fileId' => $f->id]) }}" class="inline" onsubmit="return confirm('Dosya silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>@endif
            </div>
        @empty
            <p class="muted">Dosya yok.</p>
        @endforelse
        @if ($canUpdate && ! $candidate->isAnonymized())
            <form method="POST" enctype="multipart/form-data" action="{{ route('hrm.ise_alim.candidates.upload', ['id' => $candidate->id]) }}" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 10px 0 0;">
                @csrf
                <label>Dosya<br><input type="file" name="file" required></label>
                <label>Başlık<br><input type="text" name="title" maxlength="150"></label>
                <label style="display: flex; gap: 6px; align-items: center;"><input type="checkbox" name="is_resume" value="1"> Özgeçmiş</label>
                <button type="submit" class="btn small">Ekle</button>
            </form>
        @endif
    </div>

    <h2 style="margin: 18px 0 8px;">Başvurular</h2>
    @forelse ($applications as $a)
        <div class="card">
            <div style="display: flex; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
                <h3 style="margin: 0;">{{ $a->posting?->title ?? 'Aday havuzu (ilansız)' }}</h3>
                <span class="pill {{ $a->outcome === 'hired' ? 'active' : ($a->outcome === 'open' ? 'role' : 'disabled') }}">{{ $a->outcome === 'open' ? $stages[$a->stage] : \Modules\Hrm\Models\HrmApplication::OUTCOME_LABELS[$a->outcome] }}</span>
            </div>
            <p class="muted" style="font-size: 13px;">Başvuru: {{ $a->applied_at->format('d.m.Y') }}@if ($a->closed_at) · Kapanış: {{ $a->closed_at->format('d.m.Y') }}@endif @if ($a->reject_reason) · Neden: {{ $a->reject_reason }}@endif</p>

            @if ($a->isOpen() && $canUpdate && ! $candidate->isAnonymized())
                <form method="POST" action="{{ route('hrm.ise_alim.applications.move', ['id' => $a->id]) }}" style="display: flex; gap: 8px; flex-wrap: wrap; align-items: end; margin: 0 0 10px;">
                    @csrf
                    <label>Aşama<br><select name="stage">@foreach (collect($stages)->except('ise_alim') as $k => $l)<option value="{{ $k }}" @selected($a->stage === $k)>{{ $l }}</option>@endforeach</select></label>
                    <label>Not<br><input type="text" name="note" maxlength="255"></label>
                    <button type="submit" class="btn small">Aşamayı Değiştir</button>
                </form>
            @endif

            @if ($interviewOn)
                @foreach ($a->interviews as $i)
                    <div style="border: 1px solid #e6e6ec; border-radius: 8px; padding: 8px 10px; margin-bottom: 8px;">
                        <strong>{{ $i->scheduled_at->format('d.m.Y H:i') }}</strong> · {{ $i->interviewer?->fullName() ?? 'Görüşmeci yok' }} @if ($i->location) · {{ $i->location }}@endif
                        <span class="pill {{ $i->result === 'positive' ? 'active' : ($i->result === 'negative' ? 'disabled' : 'role') }}">{{ \Modules\Hrm\Models\HrmInterview::RESULT_LABELS[$i->result] }}</span>
                        @if ($i->notes)<div style="white-space: pre-line; font-size: 13px;">{{ $i->notes }}</div>@endif
                        @if ($canUpdate && ! $candidate->isAnonymized())
                            <form method="POST" action="{{ route('hrm.ise_alim.interviews.update', ['id' => $i->id]) }}" style="display: flex; gap: 8px; flex-wrap: wrap; align-items: end; margin: 8px 0 0;">
                                @csrf @method('PUT')
                                <input type="datetime-local" name="scheduled_at" value="{{ $i->scheduled_at->format('Y-m-d\TH:i') }}" required>
                                <select name="interviewer_id"><option value="">Görüşmeci yok</option>@foreach ($interviewers as $e)<option value="{{ $e->id }}" @selected($i->interviewer_id === $e->id)>{{ $e->fullName() }}</option>@endforeach</select>
                                <input type="text" name="location" value="{{ $i->location }}" placeholder="Yer / bağlantı" maxlength="150">
                                <select name="result">@foreach (\Modules\Hrm\Models\HrmInterview::RESULT_LABELS as $k => $l)<option value="{{ $k }}" @selected($i->result === $k)>{{ $l }}</option>@endforeach</select>
                                <input type="text" name="notes" value="{{ $i->notes }}" placeholder="Görüşme notları" maxlength="5000" style="width: 220px;">
                                <button type="submit" class="btn small">Kaydet</button>
                            </form>
                            <form method="POST" action="{{ route('hrm.ise_alim.interviews.destroy', ['id' => $i->id]) }}" class="inline" onsubmit="return confirm('Görüşme silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>
                        @endif
                    </div>
                @endforeach
                @if ($a->isOpen() && $canCreate && ! $candidate->isAnonymized())
                    <form method="POST" action="{{ route('hrm.ise_alim.interviews.store', ['id' => $a->id]) }}" style="display: flex; gap: 8px; flex-wrap: wrap; align-items: end; margin: 0 0 10px;">
                        @csrf
                        <label>Görüşme<br><input type="datetime-local" name="scheduled_at" required></label>
                        <label>Görüşmeci<br><select name="interviewer_id"><option value="">—</option>@foreach ($interviewers as $e)<option value="{{ $e->id }}">{{ $e->fullName() }}</option>@endforeach</select></label>
                        <label>Yer<br><input type="text" name="location" maxlength="150"></label>
                        <button type="submit" class="btn small">Görüşme Planla</button>
                    </form>
                @endif
            @endif

            @if (in_array($a->stage, ['teklif', 'ise_alim'], true) || $a->offer_date)
                <div style="margin-bottom: 10px;">
                    <strong>Teklif</strong>
                    @if ($canUpdate && $a->isOpen())
                        <form method="POST" action="{{ route('hrm.ise_alim.applications.offer', ['id' => $a->id]) }}" style="display: flex; gap: 8px; flex-wrap: wrap; align-items: end; margin: 6px 0 0;">
                            @csrf @method('PUT')
                            @if ($canMoney)<label>Tutar<br><input type="text" name="offer_amount" value="{{ $a->offer_amount }}" maxlength="60" style="width: 130px;"></label>@endif
                            <label>Tarih<br><input type="date" name="offer_date" value="{{ $a->offer_date?->toDateString() }}"></label>
                            <label>Yanıt<br><select name="offer_status"><option value="">—</option>@foreach (\Modules\Hrm\Models\HrmApplication::OFFER_STATUS_LABELS as $k => $l)<option value="{{ $k }}" @selected($a->offer_status === $k)>{{ $l }}</option>@endforeach</select></label>
                            <label>Not<br><input type="text" name="offer_note" value="{{ $a->offer_note }}" maxlength="255"></label>
                            <button type="submit" class="btn small">Kaydet</button>
                        </form>
                    @else
                        <div style="font-size: 13px;">
                            @if ($canMoney && $a->offer_amount){{ $a->offer_amount }} · @endif
                            {{ $a->offer_date?->format('d.m.Y') }} {{ $a->offer_status ? '· '.\Modules\Hrm\Models\HrmApplication::OFFER_STATUS_LABELS[$a->offer_status] : '' }} {{ $a->offer_note }}
                        </div>
                    @endif
                </div>
            @endif

            @if ($a->isOpen() && $canUpdate && ! $candidate->isAnonymized())
                <div style="display: flex; gap: 14px; flex-wrap: wrap; align-items: start;">
                    <form method="POST" action="{{ route('hrm.ise_alim.applications.hire', ['id' => $a->id]) }}" style="display: flex; gap: 8px; flex-wrap: wrap; align-items: end; margin: 0;">
                        @csrf
                        @if ($canHire && ! $candidate->employee_id)
                            <label style="display: flex; gap: 6px; align-items: center;"><input type="checkbox" name="create_employee" value="1" checked> Personel kaydı oluştur</label>
                            <label>İşe giriş tarihi<br><input type="date" name="hire_date" value="{{ now()->toDateString() }}"></label>
                            @if ($manualNumber)<label>Personel no<br><input type="text" name="employee_number" maxlength="30" style="width: 110px;"></label>@endif
                        @endif
                        <button type="submit" class="btn small accent">İşe Al</button>
                    </form>
                    <form method="POST" action="{{ route('hrm.ise_alim.applications.reject', ['id' => $a->id]) }}" style="display: flex; gap: 6px; margin: 0;">
                        @csrf<input type="text" name="reason" placeholder="Ret nedeni" required maxlength="255"><button type="submit" class="btn small danger">Olumsuz</button>
                    </form>
                    <form method="POST" action="{{ route('hrm.ise_alim.applications.withdraw', ['id' => $a->id]) }}" style="display: flex; gap: 6px; margin: 0;">
                        @csrf<input type="text" name="reason" placeholder="Vazgeçme nedeni" required maxlength="255"><button type="submit" class="btn small ghost">Adaydan Vazgeçti</button>
                    </form>
                </div>
            @elseif (in_array($a->outcome, ['rejected', 'withdrawn'], true) && $canUpdate && ! $candidate->isAnonymized())
                <form method="POST" action="{{ route('hrm.ise_alim.applications.reopen', ['id' => $a->id]) }}" class="inline">@csrf<button type="submit" class="btn small ghost">Yeniden Aç</button></form>
            @endif

            <details style="margin-top: 10px;"><summary class="muted" style="cursor: pointer;">Aşama geçmişi</summary>
                @foreach ($a->events as $ev)
                    <div style="font-size: 13px;">{{ $ev->created_at->format('d.m.Y H:i') }} · {{ $ev->from_stage ? $stages[$ev->from_stage].' → ' : '' }}{{ $stages[$ev->to_stage] ?? $ev->to_stage }} @if ($ev->note)· {{ $ev->note }}@endif</div>
                @endforeach
            </details>
        </div>
    @empty
        <p class="muted">Başvuru yok.</p>
    @endforelse

    @if ($canCreate && ! $candidate->isAnonymized())
        <div class="card">
            <h3 style="margin-top: 0;">{{ $poolOn ? 'Başka bir ilana yönlendir' : 'Yeni ilana başvurt' }}</h3>
            <form method="POST" action="{{ $poolOn ? route('hrm.ise_alim.candidates.redirect', ['id' => $candidate->id]) : route('hrm.ise_alim.applications.store', ['id' => $candidate->id]) }}" style="display: flex; gap: 8px; align-items: end; margin: 0;">
                @csrf
                <select name="posting_id" required><option value="">İlan seçin</option>@foreach ($postings as $p)<option value="{{ $p->id }}">{{ $p->title }}</option>@endforeach</select>
                <button type="submit" class="btn small">Ekle</button>
            </form>
            <p class="muted" style="font-size: 13px; margin-bottom: 0;">Her başvuru ayrı takip edilir.</p>
        </div>
    @endif

    @if ($canDelete)
        <div class="card">
            <h3 style="margin-top: 0;">Saklama ve silme</h3>
            @if (! $candidate->isAnonymized())
                <form method="POST" action="{{ route('hrm.ise_alim.candidates.extend', ['id' => $candidate->id]) }}" class="inline">@csrf<button type="submit" class="btn small ghost">Saklama Süresini 12 Ay Uzat</button></form>
                <form method="POST" action="{{ route('hrm.ise_alim.candidates.anonymize', ['id' => $candidate->id]) }}" class="inline" onsubmit="return confirm('Kişisel veriler ve dosyalar kalıcı olarak silinecek. Devam edilsin mi?')">@csrf<button type="submit" class="btn small ghost">Anonimleştir</button></form>
            @endif
            <form method="POST" action="{{ route('hrm.ise_alim.candidates.destroy', ['id' => $candidate->id]) }}" class="inline" onsubmit="return confirm('Aday ve tüm başvuruları kalıcı olarak silinecek. Devam edilsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Adayı Sil</button></form>
        </div>
    @endif
@endsection
