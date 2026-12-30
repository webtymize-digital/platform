@extends('hrm::layout')

@section('title', 'Benim Sayfam')

@section('hrm')
    <div class="head">
        <h1>Benim Sayfam</h1>
        <div>
            @if ($isManager)<a href="{{ route('hrm.self_servis.team') }}" class="btn ghost">Ekibim</a>@endif
            @if ($canEdit)<a href="{{ route('hrm.self_servis.edit') }}" class="btn accent">Bilgilerimi Güncelle</a>@endif
        </div>
    </div>
    @if (session('status'))<div class="alert">{{ session('status') }}</div>@endif

    <div class="card" style="display: flex; gap: 18px; align-items: flex-start; flex-wrap: wrap;">
        @if ($photoOn)<img src="{{ route('hrm.self_servis.photo', ['v' => auth('web')->id().'-'.$e->photo_file_id]) }}" alt="" style="width: 96px; height: 96px; object-fit: cover; border-radius: 50%;">@endif
        <div>
            <h2 style="margin-bottom: 6px;">{{ $e->fullName() }}</h2>
            <p class="muted" style="margin: 0;">{{ $e->employee_number }} · {{ $e->jobTitle?->name ?? $e->position?->name ?? '—' }}</p>
            <p style="margin: 8px 0 0;">
                Departman: {{ $e->department?->name ?? '—' }}<br>
                Şube: {{ $e->branch?->name ?? '—' }}<br>
                Yönetici: {{ $e->manager?->fullName() ?? '—' }}<br>
                İşe giriş: {{ $e->hire_date?->format('d.m.Y') ?? '—' }}
            </p>
        </div>
        <div style="margin-left: auto;">
            <p class="muted" style="margin: 0 0 4px; font-size: 13px;">İletişim bilgilerim</p>
            <p style="margin: 0;">Telefon: {{ $e->phone ?: '—' }}<br>Adres: {{ $e->address ?: '—' }}<br>Acil durum: {{ $e->emergency_name ?: '—' }} {{ $e->emergency_phone }}</p>
        </div>
    </div>

    @if ($leave)
        <div class="card" style="padding: 8px 22px;">
            <h2 style="margin-top: 14px;">İzin bakiyem ({{ now()->year }})</h2>
            <table>
                <thead><tr><th>İzin türü</th><th>Hak</th><th>Kullanılan</th><th>Bekleyen</th><th>Kalan</th></tr></thead>
                <tbody>
                    @foreach ($leave['types'] as $t)
                        @php $row = $leave['summary'][$t->id] ?? null; @endphp
                        <tr>
                            <td>{{ $t->name }}</td>
                            <td>{{ $row && $row['entitled'] !== null ? \Modules\Hrm\Support\LeaveCalculator::fmt($row['entitled']) : 'Sınırsız' }}</td>
                            <td>{{ $row ? \Modules\Hrm\Support\LeaveCalculator::fmt($row['used']) : '0' }}</td>
                            <td>{{ $row ? \Modules\Hrm\Support\LeaveCalculator::fmt($row['pending']) : '0' }}</td>
                            <td>{{ $row && $row['remaining'] !== null ? \Modules\Hrm\Support\LeaveCalculator::fmt($row['remaining']) : '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
            @if ($leave['canRequest'])<p><a href="{{ route('hrm.izin.create') }}" class="btn small accent">İzin Talebi Oluştur</a></p>@endif
        </div>

        <div class="card" style="padding: 8px 22px;">
            <h2 style="margin-top: 14px;">İzin Geçmişim</h2>
            @if ($leave['recent']->isEmpty())
                <p class="muted">Henüz izin talebiniz yok.</p>
            @else
                <table>
                    <tbody>
                        @foreach ($leave['recent'] as $r)
                            <tr>
                                <td>{{ $r->type->name }}</td>
                                <td>{{ $r->start_date->format('d.m.Y') }}@if (! $r->end_date->equalTo($r->start_date)) – {{ $r->end_date->format('d.m.Y') }}@endif</td>
                                <td>{{ \Modules\Hrm\Support\LeaveCalculator::fmt($r->days) }} gün</td>
                                <td><span class="pill {{ $r->status === 'approved' ? 'active' : ($r->status === 'pending' ? 'role' : 'disabled') }}">{{ \Modules\Hrm\Models\HrmLeaveRequest::STATUS_LABELS[$r->status] }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    @endif

    @if ($documents->isNotEmpty())
        <div class="card" style="padding: 8px 22px;">
            <h2 style="margin-top: 14px;">Belgelerim</h2>
            <table>
                <tbody>
                    @foreach ($documents as $d)
                        <tr>
                            <td>{{ $d->title }}<br><span class="muted" style="font-size: 12px;">{{ $d->category->name }}</span></td>
                            <td>{{ $d->expires_at ? 'Geçerlilik: '.$d->expires_at->format('d.m.Y') : '' }}</td>
                            <td><a href="{{ route('hrm.self_servis.download', ['id' => $d->id]) }}" class="btn small ghost">İndir</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif

    @if ($announcements->isNotEmpty())
        <div class="card" style="padding: 8px 22px;">
            <h2 style="margin-top: 14px;">Duyurular</h2>
            <table>
                <tbody>
                    @foreach ($announcements as $a)
                        <tr><td><a href="{{ route('hrm.bildirim.show', ['id' => $a->id]) }}">{{ $a->title }}</a></td><td class="muted">{{ $a->publish_at->format('d.m.Y') }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
@endsection
