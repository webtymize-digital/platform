@extends('hrm::layout')

@section('title', $training->title)

@section('hrm')
    <div class="head">
        <h1>{{ $training->title }}</h1>
        @if ($manage)<a href="{{ route('hrm.egitim.edit', ['id' => $training->id]) }}" class="btn ghost">Düzenle</a>@endif
    </div>
    @include('hrm::egitim.tabs')

    <div class="card">
        <p>
            <span class="pill {{ $training->status === 'cancelled' ? 'disabled' : ($training->status === 'completed' ? 'active' : 'role') }}">{{ \Modules\Hrm\Models\HrmTraining::STATUS_LABELS[$training->status] }}</span>
            @if ($training->is_mandatory)<span class="pill role">Zorunlu</span>@endif
            @if ($training->category) · {{ $training->category->name }}@endif
        </p>
        <p>{{ $training->start_date->format('d.m.Y') }}@if ($training->start_time) {{ $training->start_time }}@endif @if ($training->duration_hours !== null) · {{ $training->hours() }} saat @endif @if ($training->location) · {{ $training->location }}@endif</p>
        @if ($training->trainer_name || $training->trainer_info)
            <p><strong>Eğitmen:</strong> {{ $training->trainer_name }} ({{ $training->trainer_type === 'external' ? 'kurum dışı' : 'kurum içi' }})@if ($training->trainer_info)<br><span style="white-space: pre-line;">{{ $training->trainer_info }}</span>@endif</p>
        @endif
        @if ($training->description)<p style="white-space: pre-line;">{{ $training->description }}</p>@endif

        @if ($manage)
            <form method="POST" action="{{ route('hrm.egitim.status', ['id' => $training->id]) }}" class="inline" style="display: inline-flex; gap: 6px;">
                @csrf @method('PUT')
                <select name="status">@foreach (\Modules\Hrm\Models\HrmTraining::STATUS_LABELS as $k => $l)<option value="{{ $k }}" @selected($training->status === $k)>{{ $l }}</option>@endforeach</select>
                <button type="submit" class="btn small ghost">Durumu Değiştir</button>
            </form>
            <form method="POST" action="{{ route('hrm.egitim.destroy', ['id' => $training->id]) }}" class="inline" onsubmit="return confirm('Eğitim silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>
        @endif
    </div>

    @if ($surveyOn && $myParticipation && $myParticipation->attendance === 'attended')
        <div class="card">
            <h2>Eğitim Değerlendirme Anketi</h2>
            @if ($mySurvey)
                <p class="muted" style="margin: 0;">Anketi doldurdunuz, teşekkürler.</p>
            @else
                <form method="POST" action="{{ route('hrm.egitim.survey', ['id' => $training->id]) }}" style="display: flex; gap: 12px; flex-wrap: wrap; align-items: end; margin: 0;">
                    @csrf
                    <label>İçerik (1–5)<br><select name="content_score" required>@foreach ([5, 4, 3, 2, 1] as $n)<option value="{{ $n }}">{{ $n }}</option>@endforeach</select></label>
                    <label>Eğitmen (1–5)<br><select name="trainer_score" required>@foreach ([5, 4, 3, 2, 1] as $n)<option value="{{ $n }}">{{ $n }}</option>@endforeach</select></label>
                    <label>Yorum<br><input type="text" name="comment" maxlength="1000" style="width: 320px;"></label>
                    <button type="submit" class="btn small">Gönder</button>
                </form>
                <p class="muted" style="font-size: 13px; margin-bottom: 0;">Yanıtınız yönetime isimsiz gösterilir.</p>
            @endif
        </div>
    @endif

    <div class="card" style="padding: 8px 22px;">
        <h2 style="margin-top: 14px;">Katılımcılar ({{ $participants->count() }})</h2>
        <table>
            <thead><tr><th>Personel</th><th>Departman</th><th>Katılım</th><th>Tamamlama</th><th></th></tr></thead>
            <tbody>
                @forelse ($participants as $p)
                    <tr>
                        <td><a href="{{ route('hrm.egitim.history', ['employeeId' => $p->employee_id]) }}">{{ $p->employee->fullName() }}</a></td>
                        <td>{{ $p->employee->department?->name }}</td>
                        @if ($canMark)
                            <td colspan="2">
                                <form method="POST" action="{{ route('hrm.egitim.participants.update', ['id' => $training->id, 'participantId' => $p->id]) }}" style="display: flex; gap: 8px; align-items: center; margin: 0;">
                                    @csrf @method('PUT')
                                    <select name="attendance">@foreach (\Modules\Hrm\Models\HrmTrainingParticipant::ATTENDANCE_LABELS as $k => $l)<option value="{{ $k }}" @selected($p->attendance === $k)>{{ $l }}</option>@endforeach</select>
                                    <label style="display: flex; gap: 4px;"><input type="checkbox" name="completed" value="1" @checked($p->completed)> Tamamladı</label>
                                    <button type="submit" class="btn small">Kaydet</button>
                                </form>
                            </td>
                        @else
                            <td>{{ \Modules\Hrm\Models\HrmTrainingParticipant::ATTENDANCE_LABELS[$p->attendance] }}</td>
                            <td>{{ $p->completed ? 'Tamamladı' : '—' }}</td>
                        @endif
                        <td>@if ($canRemove && $p->attendance === 'pending' && ! $p->completed)<form method="POST" action="{{ route('hrm.egitim.participants.destroy', ['id' => $training->id, 'participantId' => $p->id]) }}" class="inline" onsubmit="return confirm('Katılımcı çıkarılsın mı?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Çıkar</button></form>@endif</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="muted">Katılımcı yok.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if ($canAssign)
        <div class="card">
            <h2>Personel Ata</h2>
            <form method="POST" action="{{ route('hrm.egitim.assign', ['id' => $training->id]) }}">
                @csrf
                <div style="display: flex; gap: 14px; flex-wrap: wrap; align-items: start;">
                    <label>Personel<br><select name="employee_ids[]" multiple size="8" style="min-width: 260px;">@foreach ($employees as $e)<option value="{{ $e->id }}">{{ $e->fullName() }}</option>@endforeach</select></label>
                    @if ($departments->isNotEmpty())
                        <label>Ya da departmanın tamamı<br><select name="department_id"><option value="">—</option>@foreach ($departments as $d)<option value="{{ $d->id }}">{{ $d->name }}</option>@endforeach</select></label>
                    @endif
                </div>
                <p class="muted" style="font-size: 13px;">Birden fazla seçmek için Ctrl tuşuna basılı tutun. Atanan personele bildirim gider.</p>
                <button type="submit" class="btn accent">Ata</button>
            </form>
        </div>
    @endif

    <div class="card">
        <h2>Eğitim Belgeleri</h2>
        @forelse ($files as $f)
            <div style="margin-bottom: 4px;"><a href="{{ route('hrm.egitim.files.download', ['id' => $training->id, 'fileId' => $f->id]) }}">{{ $f->title }}</a>
                @if ($manage)<form method="POST" action="{{ route('hrm.egitim.files.destroy', ['id' => $training->id, 'fileId' => $f->id]) }}" class="inline" onsubmit="return confirm('Belge silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>@endif</div>
        @empty
            <p class="muted">Belge yok.</p>
        @endforelse
        @if ($manage)
            <form method="POST" action="{{ route('hrm.egitim.files.store', ['id' => $training->id]) }}" enctype="multipart/form-data" style="display: flex; gap: 8px; flex-wrap: wrap; align-items: end; margin: 10px 0 0;">
                @csrf
                <input type="file" name="file" required><input type="text" name="title" maxlength="150" placeholder="Başlık (isteğe bağlı)"><button type="submit" class="btn small">Yükle</button>
            </form>
        @endif
    </div>

    @if ($survey)
        <div class="card">
            <h2>Anket Sonuçları</h2>
            @if ($survey['count'] === 0)
                <p class="muted" style="margin: 0;">Henüz yanıt yok.</p>
            @else
                <p>{{ $survey['count'] }} yanıt · İçerik ortalaması: <strong>{{ $survey['content'] }}</strong> · Eğitmen ortalaması: <strong>{{ $survey['trainer'] }}</strong></p>
                @foreach ($survey['comments'] as $c)<div style="border-top: 1px solid #eee; padding: 6px 0;">{{ $c }}</div>@endforeach
            @endif
        </div>
    @endif
@endsection
