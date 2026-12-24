{{-- $title, $group ('none' ise tek değer), $result: ReportEngine::run çıktısı --}}
<div class="card" style="break-inside: avoid;">
    <h2 style="margin-top: 0;">{{ $title }}</h2>
    @if ($group === 'none')
        <div style="font-size: 28px; font-weight: 600;">{{ $result['total'] === null ? '—' : $result['total'] }} <span class="muted" style="font-size: 14px; font-weight: 400;">{{ $result['unit'] }}</span></div>
    @elseif (empty($result['rows']))
        <p class="muted" style="margin: 0;">Bu aralıkta kayıt yok.</p>
    @else
        <div class="muted" style="font-size: 13px; margin-bottom: 6px;">Toplam: {{ $result['total'] === null ? '—' : $result['total'] }} {{ $result['unit'] }}</div>
        @foreach ($result['rows'] as $row)
            <div style="display: flex; gap: 10px; align-items: center; margin-bottom: 4px;">
                <div style="width: 190px; font-size: 13px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="{{ $row['label'] }}">{{ $row['label'] }}</div>
                <div style="flex: 1; background: #eee; border-radius: 4px; height: 12px;"><div style="background: var(--accent, #d97757); width: {{ $row['pct'] }}%; height: 12px; border-radius: 4px;"></div></div>
                <div style="width: 70px; text-align: right; font-size: 13px;">{{ $row['value'] }}</div>
            </div>
        @endforeach
        @if ($result['truncated'])<p class="muted" style="font-size: 12px; margin-bottom: 0;">İlk {{ \Modules\Hrm\Support\ReportEngine::MAX_ROWS }} satır gösteriliyor.</p>@endif
    @endif
</div>
