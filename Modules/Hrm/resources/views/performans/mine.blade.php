@extends('hrm::layout')

@section('title', 'Değerlendirmelerim')

@section('hrm')
    <div class="head"><h1>Değerlendirmelerim</h1></div>
    @include('hrm::performans.tabs')

    @if (! $own)
        <div class="card"><p class="muted" style="margin: 0;">Hesabınız bir personel kaydına bağlı değil.</p></div>
    @else
        <div class="card" style="padding: 8px 22px;">
            <table>
                <thead><tr><th>Dönem</th><th>Değerlendirilen</th><th>Tür</th><th>Tarih</th><th>Durum</th><th></th></tr></thead>
                <tbody>
                    @forelse ($reviews as $r)
                        <tr>
                            <td>{{ $r->cycle->name }}</td>
                            <td>{{ $r->type === 'self' ? 'Kendiniz' : $r->employee->fullName() }}</td>
                            <td>{{ \Modules\Hrm\Models\HrmReview::TYPES[$r->type] }}</td>
                            <td>{{ $r->created_at->timezone('Europe/Istanbul')->format('d.m.Y') }}</td>
                            <td>{{ $r->status === 'submitted' ? 'Gönderildi' : ($r->cycle->status === 'open' ? 'Bekliyor' : 'Dönem pasif') }}</td>
                            <td>@if ($r->status === 'pending' && $r->cycle->status === 'open')<a href="{{ route('hrm.performans.fill', ['id' => $r->id]) }}" class="btn small">Değerlendir</a>@endif</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="muted">Size atanmış değerlendirme yok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
@endsection
