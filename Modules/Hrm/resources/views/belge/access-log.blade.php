@extends('hrm::layout')

@section('title', 'Belge Erişim Geçmişi')

@section('hrm')
    <div class="head"><h1>Belge Erişim Geçmişi</h1></div>
    @include('hrm::belge.tabs')

    <div class="card" style="padding: 8px 22px;">
        @if ($rows->isEmpty())
            <p class="muted" style="margin: 14px 0;">Kayıt bulunamadı.</p>
        @else
            <table>
                <thead><tr><th>Tarih</th><th>Kullanıcı</th><th>İşlem</th><th>Belge</th><th>Personel</th></tr></thead>
                <tbody>
                    @foreach ($rows as $r)
                        <tr>
                            <td>{{ $r->created_at->format('d.m.Y H:i') }}</td>
                            <td>{{ $users[$r->user_id] ?? '—' }}</td>
                            <td>{{ \Modules\Hrm\Models\HrmDocumentAccess::ACTIONS[$r->action] ?? $r->action }}</td>
                            <td>{{ $r->document_title }}</td>
                            <td>{{ $r->employee_name ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            {{ $rows->links() }}
        @endif
    </div>
@endsection
