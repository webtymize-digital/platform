@extends('hrm::layout')

@section('title', 'Entegrasyon ve Veri Yönetimi')

@section('hrm')
    <div class="head"><h1>Entegrasyon ve Veri Yönetimi</h1></div>
    @include('hrm::entegrasyon.tabs')

    @if (! $enabled)
        <div class="card"><p class="muted" style="margin: 0;">Toplu içe aktarma özelliği kapalı. “Modül ayarları”ndan açabilirsiniz.</p></div>
    @elseif (! $canImport)
        <div class="card"><p class="muted" style="margin: 0;">Toplu içe aktarma için personel ekleme ve tüm personeli kapsayan yetki gerekir.</p></div>
    @else
        <div class="card">
            <h2 style="margin-top: 0;">Personel listesi yükle (CSV)</h2>
            <p class="muted">Excel dosyanızı “Farklı kaydet → CSV (UTF-8)” olarak kaydedip yükleyin. İlk satır sütun başlıkları olmalı. Yüklemeden sonra sütunları eşleştirir, sonucu önizler ve onayladığınızda uygularsınız. Önizleme aşamasında hiçbir kayıt oluşmaz.</p>
            <form method="POST" action="{{ route('hrm.entegrasyon.upload') }}" enctype="multipart/form-data" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin: 0;">
                @csrf
                <input type="file" name="dosya" accept=".csv,.txt" required>
                <button type="submit" class="btn">Yükle ve Eşleştir</button>
                <a href="{{ route('hrm.entegrasyon.template') }}" class="btn ghost">Örnek Şablonu İndir</a>
            </form>
            <p class="muted" style="font-size: 13px; margin-bottom: 0;">En fazla 2 MB ve 2000 satır. Departman, pozisyon, unvan ve şube adları sistemde tanımlı olmalıdır; yönetici personel numarasıyla belirtilir.</p>
        </div>

        <div class="card" style="padding: 8px 22px;">
            <h2 style="margin-top: 14px;">Son içe aktarmalar</h2>
            @if ($imports->isEmpty())
                <p class="muted">Henüz içe aktarma yok.</p>
            @else
                <table>
                    <thead><tr><th>Dosya</th><th>Satır</th><th>Durum</th><th>Sonuç</th><th>Tarih</th><th></th></tr></thead>
                    <tbody>
                        @foreach ($imports as $i)
                            <tr>
                                <td>{{ $i->file_name }}</td>
                                <td>{{ $i->row_count }}</td>
                                <td><span class="pill">{{ \Modules\Hrm\Models\HrmImport::STATUS_LABELS[$i->status] ?? $i->status }}</span></td>
                                <td class="muted">@if ($i->status === 'done'){{ $i->summary['created'] ?? 0 }} yeni · {{ $i->summary['updated'] ?? 0 }} güncel · {{ $i->summary['error_count'] ?? 0 }} hata @else — @endif</td>
                                <td class="muted">{{ $i->created_at->format('d.m.Y H:i') }}</td>
                                <td><a href="{{ route('hrm.entegrasyon.show', ['id' => $i->id]) }}" class="btn small ghost">{{ $i->status === 'uploaded' ? 'Devam et' : 'Aç' }}</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @endif
@endsection
