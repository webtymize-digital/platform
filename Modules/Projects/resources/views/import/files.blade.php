@extends('projects::layout')

@section('title', 'Kanboard Ekleri')

@section('projects')
    <div class="head"><h1>{{ $report ? 'Ek Aktarımı Tamamlandı' : 'Kanboard Ek Dosyaları' }}</h1><a class="btn ghost" href="{{ route('projects.import.index') }}">Aktarım Sayfasına Dön</a></div>

    @if ($errors->any())
        <div class="alert" style="background:#fbe7e5;color:var(--danger);">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    @if ($report)
        <div class="card">
            <h2>Rapor</h2>
            <table><tbody>
                <tr><td class="muted" style="width:260px;">Aktarılan dosya</td><td><b>{{ $report['stored'] }}</b></td></tr>
                <tr><td class="muted">Daha önce aktarılmış (atlandı)</td><td>{{ $report['existing'] }}</td></tr>
                <tr><td class="muted">Bu zip'te bulunamayan</td><td>{{ $report['notInZip'] }}</td></tr>
                <tr><td class="muted">Görevi aktarılmamış (atlandı)</td><td>{{ $report['skippedTask'] }}</td></tr>
                <tr><td class="muted">Aktarılamayan</td><td>{{ count($report['problems']) }}</td></tr>
            </tbody></table>
            @if ($report['storageFull'])<p style="color:var(--danger);">Depolama alanı doldu. Yer açın ya da paketi büyütün, sonra aynı zip'i yeniden yükleyin; yalnızca eksikler eklenir.</p>@endif
            @if ($report['notInZip'])<p class="muted">“Bu zip'te bulunamayan” dosyalar için başka zip parçalarını yükleyin.</p>@endif
            @if ($report['problems'])
                <h3>Aktarılamayan dosyalar</h3>
                <ul style="font-size:14px;line-height:1.7;">@foreach ($report['problems'] as $p)<li>{{ $p }}</li>@endforeach</ul>
            @endif
            <a class="btn accent" href="{{ route('projects.import.files') }}">Başka zip yükle</a>
        </div>
    @else
        <div class="card" style="max-width: 720px;">
            <h2>Ek dosyaları yükleyin</h2>
            <ul class="muted" style="font-size:14px;line-height:1.7;">
                <li>Aktarım dosyası: güncel <code>kanboard-aktarim.json</code> (dosya yollarını içerir).</li>
                <li>Zip: Kanboard'daki <code>data/files</code> klasöründen hazırlanmış parçalar. Büyükse betikle parçalara bölün ve her parçayı sırayla yükleyin.</li>
                <li>Her dosya tür ve boyut kurallarından geçer (en fazla 10 MB; pdf, resim, ofis dosyaları, txt, csv, zip). Uymayanlar raporda listelenir.</li>
                <li>Aynı zip'i tekrar yüklemek güvenlidir: aktarılmış dosyalar atlanır.</li>
            </ul>
            <form method="POST" action="{{ route('projects.import.files.run') }}" enctype="multipart/form-data">
                @csrf
                <label>Aktarım dosyası (.json)<br><input type="file" name="json" accept=".json,application/json" required></label>
                <label>Ek dosyalar (.zip)<br><input type="file" name="zip" accept=".zip,application/zip" required></label>
                <button class="btn accent" type="submit">Aktar</button>
            </form>
        </div>
    @endif
@endsection
