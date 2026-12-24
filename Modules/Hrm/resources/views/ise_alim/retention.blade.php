@extends('hrm::layout')

@section('title', 'Aday verisi saklama')

@section('hrm')
    <div class="head"><h1>Aday verisi saklama</h1></div>
    @include('hrm::ise_alim.tabs')

    <div class="card">
        <p style="margin-top: 0;">Aday bilgileri kişisel veridir. Saklama süresi dolan ve süreci devam etmeyen adayları buradan anonimleştirebilirsiniz; ad, iletişim, notlar ve dosyalar silinir, başvuru istatistikleri kalır.</p>
        <form method="POST" action="{{ route('hrm.ise_alim.retention.set') }}" style="display: flex; gap: 10px; align-items: end; margin: 0;">
            @csrf @method('PUT')
            <label>Yeni adaylar için saklama süresi (ay)<br><input type="number" name="months" value="{{ $months }}" min="1" max="120" style="width: 100px;"></label>
            <button type="submit" class="btn small">Kaydet</button>
        </form>
        <p class="muted" style="font-size: 13px; margin-bottom: 0;">Anonimleştirilmiş aday sayısı: {{ $anonymized }}</p>
    </div>

    <div class="card" style="padding: 8px 22px;">
        <h2 style="margin-top: 14px;">Süresi dolanlar ({{ $due->count() }})</h2>
        @if ($due->isEmpty())
            <p class="muted">Süresi dolan aday yok.</p>
        @else
            <form method="POST" action="{{ route('hrm.ise_alim.retention.anonymize') }}" onsubmit="return confirm('Listedeki tüm adayların kişisel verisi kalıcı olarak silinecek. Devam edilsin mi?')">@csrf<button type="submit" class="btn small danger">Hepsini anonimleştir</button></form>
            <table>
                <thead><tr><th>Aday</th><th>Süre sonu</th><th></th></tr></thead>
                <tbody>
                    @foreach ($due as $c)
                        <tr>
                            <td><a href="{{ route('hrm.ise_alim.candidates.show', ['id' => $c->id]) }}">{{ $c->fullName() }}</a></td>
                            <td>{{ $c->retention_until->format('d.m.Y') }}</td>
                            <td><form method="POST" action="{{ route('hrm.ise_alim.candidates.extend', ['id' => $c->id]) }}" class="inline">@csrf<button type="submit" class="btn small ghost">12 ay uzat</button></form></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>
@endsection
