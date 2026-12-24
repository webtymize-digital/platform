@extends('hrm::layout')

@section('title', 'İçe aktarma')

@section('hrm')
    <div class="head"><h1>İçe aktarma: {{ $import->file_name }}</h1></div>
    @include('hrm::entegrasyon.tabs')

    @if ($import->status === 'done')
        @php $s = $import->summary ?? []; @endphp
        <div class="card">
            <h2 style="margin-top: 0;">Sonuç</h2>
            <p>{{ $s['created'] ?? 0 }} yeni kayıt eklendi, {{ $s['updated'] ?? 0 }} kayıt güncellendi, {{ $s['skipped'] ?? 0 }} satır atlandı, {{ $s['error_count'] ?? 0 }} satır hatalı.</p>
            @if (($s['error_count'] ?? 0) > 0)
                <a href="{{ route('hrm.entegrasyon.errors', ['id' => $import->id]) }}" class="btn ghost">Hatalı kayıt raporunu indir</a>
                <p class="muted" style="font-size: 13px;">Hatalı satırları düzeltip yalnızca onları yeniden yükleyebilirsiniz; işlenmiş satırlar tekrar eklenmez.</p>
            @endif
            <p class="muted" style="font-size: 13px; margin-bottom: 0;">Yüklenen dosyanın içeriği kişisel veri olduğundan uygulandıktan sonra sistemden silindi.</p>
        </div>
    @else
        @php $c = $plan['counts']; @endphp
        <form method="POST" action="{{ route('hrm.entegrasyon.update', ['id' => $import->id]) }}">
            @csrf @method('PUT')
            <div class="card">
                <h2 style="margin-top: 0;">1. Sütunları eşleştirin</h2>
                <p class="muted">Dosyanızdaki {{ count($import->headers) }} sütun için hangi bilginin nereye gideceğini seçin. Eşleşmeyen sütunlar aktarılmaz. Ad ve Soyad zorunludur.</p>
                <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 12px;">
                    @foreach ($fields as $key => $label)
                        <label>{{ $label }}@if (in_array($key, ['first_name', 'last_name'], true)) *@endif<br>
                            <select name="sutun[{{ $key }}]" style="width: 100%;">
                                <option value="">— aktarma —</option>
                                @foreach ($import->headers as $i => $h)
                                    <option value="{{ $i }}" @selected(isset($import->mapping[$key]) && (int) $import->mapping[$key] === $i)>{{ $h !== '' ? $h : 'Sütun '.($i + 1) }}</option>
                                @endforeach
                            </select>
                        </label>
                    @endforeach
                </div>

                <h2>2. Tekrar kontrolü</h2>
                <div style="display: flex; gap: 14px; flex-wrap: wrap;">
                    <label>Kayıtları şuna göre eşleştir<br>
                        <select name="eslesme">@foreach (\Modules\Hrm\Models\HrmImport::MATCH_LABELS as $k => $l)<option value="{{ $k }}" @selected($import->match_by === $k)>{{ $l }}</option>@endforeach</select>
                    </label>
                    <label>Sistemde zaten olan kayıtlar<br>
                        <select name="mod">@foreach (\Modules\Hrm\Models\HrmImport::MODE_LABELS as $k => $l)<option value="{{ $k }}" @selected($import->mode === $k)>{{ $l }}</option>@endforeach</select>
                    </label>
                </div>
                <p style="margin-bottom: 0;"><button type="submit" class="btn">Eşleştirmeyi kaydet ve önizle</button></p>
            </div>
        </form>

        @if ($sample)
            <div class="card" style="padding: 8px 22px; overflow-x: auto;">
                <h2 style="margin-top: 14px;">Dosyadan ilk satırlar</h2>
                <table>
                    <thead><tr>@foreach ($import->headers as $h)<th>{{ $h }}</th>@endforeach</tr></thead>
                    <tbody>@foreach ($sample as $row)<tr>@foreach ($import->headers as $i => $h)<td>{{ $row[$i] ?? '' }}</td>@endforeach</tr>@endforeach</tbody>
                </table>
            </div>
        @endif

        <div class="card" style="padding: 8px 22px;">
            <h2 style="margin-top: 14px;">3. Önizleme</h2>
            @foreach ($plan['notes'] as $n)<div class="alert">{{ $n }}</div>@endforeach
            <p>
                <span class="pill">{{ $c['create'] }} yeni</span>
                <span class="pill">{{ $c['update'] }} güncellenecek</span>
                <span class="pill">{{ $c['skip'] }} atlanacak</span>
                <span class="pill">{{ $c['error'] }} hatalı</span>
            </p>
            <table>
                <thead><tr><th>Satır</th><th>Ad Soyad</th><th>İşlem</th><th>Açıklama</th></tr></thead>
                <tbody>
                    @foreach (array_slice($plan['rows'], 0, 100) as $r)
                        <tr>
                            <td>{{ $r['line'] }}</td>
                            <td>{{ $r['name'] }}</td>
                            <td>{{ ['create' => 'Yeni', 'update' => 'Güncelle', 'skip' => 'Atla', 'error' => 'Hata'][$r['action']] }}</td>
                            <td class="muted">{{ implode(' ', $r['messages']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if (count($plan['rows']) > 100)<p class="muted" style="font-size: 13px;">İlk 100 satır gösteriliyor; uygulama tüm satırları işler.</p>@endif

            <div style="display: flex; gap: 10px; flex-wrap: wrap; margin: 16px 0;">
                @if ($c['create'] + $c['update'] > 0)
                    <form method="POST" action="{{ route('hrm.entegrasyon.apply', ['id' => $import->id]) }}" style="margin: 0;" onsubmit="return confirm('Bu işlem {{ $c['create'] }} yeni kayıt ekler ve {{ $c['update'] }} kaydı günceller. Hatalı satırlar atlanır. Uygulansın mı?');">
                        @csrf
                        <button type="submit" class="btn accent">Uygula</button>
                    </form>
                @else
                    <span class="muted">Uygulanacak kayıt yok. Eşleştirmeyi gözden geçirin.</span>
                @endif
                <form method="POST" action="{{ route('hrm.entegrasyon.destroy', ['id' => $import->id]) }}" style="margin: 0;" onsubmit="return confirm('Yüklenen dosya silinsin mi?');">
                    @csrf @method('DELETE')
                    <button type="submit" class="btn ghost">Vazgeç ve dosyayı sil</button>
                </form>
            </div>
        </div>
    @endif
@endsection
