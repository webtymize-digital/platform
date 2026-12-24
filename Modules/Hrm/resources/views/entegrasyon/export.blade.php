@extends('hrm::layout')

@section('title', 'Veri dışa aktarma')

@section('hrm')
    <div class="head"><h1>Veri dışa aktarma</h1></div>
    @include('hrm::entegrasyon.tabs')

    <div class="card">
        <p class="muted" style="margin-top: 0;">Liste, görme yetkiniz ve kapsamınız kadar kayıt içerir. CSV dosyaları Excel’de doğrudan açılır. Kimlik numarası ve ücret bilgileri dışa aktarılmaz. Her indirme denetim kaydına yazılır.</p>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 14px;">
            @foreach ($sets as $key => $label)
                <div class="card" style="margin: 0;">
                    <h3 style="margin-top: 0;">{{ $label }}</h3>
                    @if ($key === 'personel')
                        <a href="{{ route('hrm.entegrasyon.export.download', ['tur' => 'personel', 'durum' => 'hepsi']) }}" class="btn small">Tümü</a>
                        <a href="{{ route('hrm.entegrasyon.export.download', ['tur' => 'personel', 'durum' => 'aktif']) }}" class="btn small ghost">Yalnız aktif</a>
                        <a href="{{ route('hrm.entegrasyon.export.download', ['tur' => 'personel', 'durum' => 'ayrildi']) }}" class="btn small ghost">Yalnız ayrılan</a>
                    @elseif ($key === 'izin')
                        <form method="GET" action="{{ route('hrm.entegrasyon.export.download', ['tur' => 'izin']) }}" style="display: flex; gap: 8px; align-items: center; margin: 0;">
                            <label>Yıl <input type="number" name="yil" value="{{ $year }}" min="2000" max="2100" style="width: 90px;"></label>
                            <button type="submit" class="btn small">İndir</button>
                        </form>
                    @else
                        <a href="{{ route('hrm.entegrasyon.export.download', ['tur' => $key]) }}" class="btn small">İndir (CSV)</a>
                    @endif
                </div>
            @endforeach
        </div>
        <p class="muted" style="font-size: 13px; margin-bottom: 0;">Devam ve diğer analiz raporları ile PDF çıktısı için Raporlama bölümündeki “Excel (CSV)” ve “Yazdır / PDF” düğmelerini kullanın.</p>
    </div>
@endsection
