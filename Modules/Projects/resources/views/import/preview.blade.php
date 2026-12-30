@extends('projects::layout')

@section('title', 'Kanboard Aktarımı')

@section('projects')
    <div class="head"><h1>{{ $report ? 'Aktarım Tamamlandı' : 'Aktarım Önizlemesi' }}</h1></div>

    @if ($report)
        <div class="card">
            <h2>Rapor</h2>
            <table><tbody>
                <tr><td class="muted" style="width:220px;">Yeni oluşturulan proje</td><td>{{ $report['projects'] }}</td></tr>
                <tr><td class="muted">Aktarılan görev</td><td>{{ $report['tasks'] }}</td></tr>
                <tr><td class="muted">Aktarılan alt görev</td><td>{{ $report['subtasks'] }}</td></tr>
                <tr><td class="muted">Aktarılan yorum</td><td>{{ $report['comments'] }}</td></tr>
                <tr><td class="muted">Zaten var olduğu için atlanan görev</td><td>{{ $report['skipped'] }}</td></tr>
            </tbody></table>
            <p><a class="btn accent" href="{{ route('projects.projects.index') }}">Projelere Git</a></p>
        </div>
    @else
        <div class="card">
            <h2>Aktarılacaklar</h2>
            <table>
                <thead><tr><th></th><th>Dosyada</th><th>Zaten var</th><th>Yeni eklenecek</th></tr></thead>
                <tbody>
                @foreach (['projects' => 'Proje', 'tasks' => 'Görev', 'subtasks' => 'Alt görev', 'comments' => 'Yorum'] as $k => $label)
                    <tr><td>{{ $label }}</td><td>{{ $preview['counts'][$k][0] }}</td><td>{{ $preview['counts'][$k][1] }}</td><td><b>{{ max(0, $preview['counts'][$k][0] - $preview['counts'][$k][1]) }}</b></td></tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <div class="card">
            <h2>Projeler</h2>
            <table>
                <thead><tr><th>Ad</th><th>Sütun</th><th>Görev</th></tr></thead>
                <tbody>@foreach ($preview['projects'] as $p)<tr><td>{{ $p['name'] }}</td><td>{{ $p['columns'] }}</td><td>{{ $p['tasks'] }}</td></tr>@endforeach</tbody>
            </table>
        </div>

        <div class="card">
            <h2>Kişi Eşleşmesi</h2>
            <p class="muted">Kanboard kullanıcıları e-posta adresine göre bu firmadaki kullanıcılarla eşleştirilir. Eşleşmeyenler için görevler atamasız aktarılır ve kişinin adı metin olarak saklanır. Eşleşmeyen birini eşleştirmek için önce Kullanıcılar sayfasından Projects erişimi verip bu sayfayı yeniden yükleyin.</p>
            <table>
                <thead><tr><th>Kanboard kullanıcısı</th><th>E-posta</th><th>Durum</th></tr></thead>
                <tbody>
                @foreach ($preview['users'] as $u)
                    <tr><td>{{ $u['name'] ?: '—' }}</td><td>{{ $u['email'] ?: '—' }}</td><td>@if ($u['membership_id'])<span class="pill active">{{ $u['status'] }}</span>@else<span class="pill disabled">{{ $u['status'] }}</span>@endif</td></tr>
                @endforeach
                </tbody>
            </table>
        </div>

        <div class="card">
            <h2>Dikkat</h2>
            <ul style="line-height:1.8;">
                <li>{{ $preview['files'] }} ek dosya kaydı var; dosyaların içeriği aktarılmaz, yalnızca adları görevde gösterilir.</li>
                <li>{{ $preview['commentsWithoutAuthor'] }} yorumun yazarı eşleşmedi; yorumlar yine aktarılır.</li>
                <li>{{ $preview['tags'] }} etiket görev etiketi olarak aktarılır.</li>
                @if ($preview['excluded'])<li>Hesap bilgisi taşıyabilecekleri için {{ $preview['excluded'] }} görev dosyaya hiç alınmamış.</li>@endif
            </ul>
            <form method="POST" action="{{ route('projects.import.run', $token) }}" onsubmit="return confirm('Aktarım başlasın mı?')">
                @csrf
                <button class="btn accent" type="submit">Aktarımı Başlat</button>
                <a class="btn ghost" href="{{ route('projects.import.index') }}">Vazgeç</a>
            </form>
        </div>
    @endif
@endsection
