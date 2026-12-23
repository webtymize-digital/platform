@extends('hrm::layout')

@section('title', $doc->title)

@section('hrm')
    <div class="head">
        <h1>{{ $doc->title }}</h1>
        <div>
            <a href="{{ route('hrm.belge.download', ['id' => $doc->id]) }}" class="btn accent">İndir</a>
            @if ($canUpdate)<a href="{{ route('hrm.belge.edit', ['id' => $doc->id]) }}" class="btn ghost">Düzenle</a>@endif
        </div>
    </div>
    @include('hrm::belge.tabs')

    <div class="card">
        <table>
            <tr><th style="width: 180px;">Personel</th><td>{{ $doc->employee->fullName() }} ({{ $doc->employee->employee_number }})</td></tr>
            <tr><th>Kategori</th><td>{{ $doc->category->name }}@if ($doc->category->is_sensitive) <span class="pill disabled">Hassas</span>@endif</td></tr>
            @if ($doc->description)<tr><th>Açıklama</th><td>{{ $doc->description }}</td></tr>@endif
            <tr><th>Dosya</th><td>{{ $doc->file?->original_name ?? '—' }}</td></tr>
            @if ($validityOn)
                <tr><th>Veriliş tarihi</th><td>{{ $doc->issued_at?->format('d.m.Y') ?? '—' }}</td></tr>
                <tr><th>Geçerlilik bitişi</th><td>{{ $doc->expires_at?->format('d.m.Y') ?? '—' }}</td></tr>
                <tr><th>Yenileme tarihi</th><td>{{ $doc->renew_at?->format('d.m.Y') ?? '—' }}</td></tr>
            @endif
            <tr><th>Sürüm</th><td>{{ $doc->is_current ? 'Güncel' : 'Eski sürüm' }}</td></tr>
        </table>
    </div>

    @if ($canUpdate && $doc->is_current)
        <div class="card">
            <h2>Yeni sürüm yükle</h2>
            <form method="POST" action="{{ route('hrm.belge.version', ['id' => $doc->id]) }}" enctype="multipart/form-data">
                @csrf
                @if ($validityOn)
                    <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                        <label>Veriliş tarihi<br><input type="date" name="issued_at"></label>
                        <label>Geçerlilik bitişi<br><input type="date" name="expires_at"></label>
                        <label>Yenileme tarihi<br><input type="date" name="renew_at"></label>
                    </div>
                @endif
                <label>Dosya<br><input type="file" name="file" required></label>
                <button type="submit" class="btn">Yeni sürümü yükle</button>
            </form>
        </div>
    @endif

    @if ($versions->count() > 1)
        <div class="card" style="padding: 8px 22px;">
            <h2>Sürüm geçmişi</h2>
            <table>
                <thead><tr><th>Dosya</th><th>Geçerlilik bitişi</th><th></th></tr></thead>
                <tbody>
                    @foreach ($versions as $v)
                        <tr>
                            <td>{{ $v->file?->original_name ?? '—' }} @if ($v->is_current)<span class="pill active">Güncel</span>@endif</td>
                            <td>{{ $v->expires_at?->format('d.m.Y') ?? '—' }}</td>
                            <td><a href="{{ route('hrm.belge.show', ['id' => $v->id]) }}" class="btn small ghost">Aç</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($accesses->isNotEmpty())
        <div class="card" style="padding: 8px 22px;">
            <h2>Erişim geçmişi</h2>
            <table>
                <thead><tr><th>Tarih</th><th>Kullanıcı</th><th>İşlem</th></tr></thead>
                <tbody>
                    @foreach ($accesses as $a)
                        <tr><td>{{ $a->created_at->format('d.m.Y H:i') }}</td><td>{{ $users[$a->user_id] ?? '—' }}</td><td>{{ \Modules\Hrm\Models\HrmDocumentAccess::ACTIONS[$a->action] ?? $a->action }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($canDelete)
        <form method="POST" action="{{ route('hrm.belge.destroy', ['id' => $doc->id]) }}" onsubmit="return confirm('Belge ve dosyası kalıcı olarak silinsin mi?')">
            @csrf @method('DELETE')
            <button type="submit" class="btn small danger">Belgeyi sil</button>
        </form>
    @endif
@endsection
