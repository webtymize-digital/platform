@extends('hrm::layout')

@section('title', 'Özel raporlar')

@section('hrm')
    <div class="head"><h1>{{ $saved ? $saved->name : 'Özel raporlar' }}</h1></div>
    @include('hrm::rapor.tabs')

    @if (count($problems))
        <div class="alert error">@foreach ($problems as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    @if ($builder)
        <div class="card no-print">
            <h2 style="margin-top: 0;">Rapor oluştur</h2>
            <form method="GET" action="{{ route('hrm.rapor.custom') }}" id="rb" style="display: flex; gap: 10px; flex-wrap: wrap; align-items: end; margin: 0;">
                <label>Veri kaynağı<br><select name="kaynak" id="rb-src" required>@foreach ($sources as $k => $d)<option value="{{ $k }}" @selected(($config['source'] ?? '') === $k)>{{ $d['label'] }}</option>@endforeach</select></label>
                <label>Ölçü<br><select name="olcu" id="rb-measure" required></select></label>
                <label>Grupla<br><select name="grup" id="rb-group"></select></label>
                <label>Tarih aralığı<br><select name="aralik" id="rb-range">@foreach (\Modules\Hrm\Models\HrmSavedReport::RANGES as $k => $l)<option value="{{ $k }}" @selected(($config['range_key'] ?? 'year') === $k)>{{ $l }}</option>@endforeach</select></label>
                <label class="rb-custom">Başlangıç<br><input type="date" name="baslangic" value="{{ isset($config['from']) ? $config['from']->toDateString() : '' }}" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                <label class="rb-custom">Bitiş<br><input type="date" name="bitis" value="{{ isset($config['to']) ? $config['to']->toDateString() : '' }}" style="padding: 9px 11px; border: 1px solid #d6d6dc; border-radius: 8px;"></label>
                <label>Departman<br><select name="departman"><option value="">Tümü</option>@foreach ($departments as $d)<option value="{{ $d->id }}" @selected(($config['dept'] ?? null) === $d->id)>{{ $d->name }}</option>@endforeach</select></label>
                <label>Pozisyon<br><select name="pozisyon"><option value="">Tümü</option>@foreach ($positions as $p)<option value="{{ $p->id }}" @selected(($config['pos'] ?? null) === $p->id)>{{ $p->name }}</option>@endforeach</select></label>
                <button type="submit" class="btn">Çalıştır</button>
            </form>
        </div>
        @php
            $rbData = collect($sources)->map(fn ($d, $k) => ['measures' => collect($measuresBySource[$k] ?? [])->map(fn ($m) => $m[0])->all(), 'groups' => $d['groups']])->all();
        @endphp
        <script>
            (function () {
                var data = @json($rbData), cur = @json(['olcu' => $config['measure'] ?? null, 'grup' => $config['group'] ?? 'none']);
                var src = document.getElementById('rb-src'), m = document.getElementById('rb-measure'), g = document.getElementById('rb-group'), r = document.getElementById('rb-range');
                function fill(sel, items, pick, extra) {
                    sel.innerHTML = extra ? '<option value="none">Gruplama yok (toplam)</option>' : '';
                    Object.keys(items || {}).forEach(function (k) { var o = document.createElement('option'); o.value = k; o.textContent = items[k]; if (k === pick) o.selected = true; sel.appendChild(o); });
                }
                function sync() { var d = data[src.value] || {}; fill(m, d.measures, cur.olcu, false); fill(g, d.groups, cur.grup, true); }
                function range() { document.querySelectorAll('.rb-custom').forEach(function (e) { e.style.display = r.value === 'custom' ? '' : 'none'; }); }
                src.addEventListener('change', function () { cur = {}; sync(); }); r.addEventListener('change', range); sync(); range();
            })();
        </script>
    @endif

    @if ($result)
        @php
            $srcLabel = \Modules\Hrm\Support\ReportEngine::SOURCES[$config['source']]['label'];
            $qs = ['kaynak' => $config['source'], 'olcu' => $config['measure'], 'grup' => $config['group'], 'aralik' => $config['range_key'], 'baslangic' => $config['from']->toDateString(), 'bitis' => $config['to']->toDateString(), 'departman' => $config['dept'], 'pozisyon' => $config['pos']];
        @endphp
        <p class="muted" style="font-size: 13px;">{{ $srcLabel }} · {{ $config['from']->format('d.m.Y') }} – {{ $config['to']->format('d.m.Y') }}</p>
        @include('hrm::rapor.result', ['title' => $srcLabel.' – '.$result['label'], 'group' => $config['group'], 'result' => $result])

        <div class="no-print" style="display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 14px;">
            <button type="button" class="btn ghost" onclick="window.print()">Yazdır / PDF</button>
            @if ($canExport)<a href="{{ $saved ? route('hrm.rapor.saved.export', ['id' => $saved->id]) : route('hrm.rapor.custom.export', $qs) }}" class="btn ghost">Excel (CSV)</a>@endif
        </div>

        @if ($builder && ! $saved)
            <div class="card no-print">
                <form method="POST" action="{{ route('hrm.rapor.store') }}" style="display: flex; gap: 8px; align-items: end; margin: 0;">
                    @csrf
                    @foreach ($qs as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
                    <label>Raporu kaydet<br><input type="text" name="name" required maxlength="120" placeholder="Rapor adı"></label>
                    <button type="submit" class="btn small">Kaydet</button>
                </form>
            </div>
        @endif
    @endif

    @if ($saved && ($canManageSaved ?? false))
        <div class="card no-print">
            @if ($scheduleOn ?? false)
                <h2 style="margin-top: 0;">Otomatik gönderim</h2>
                <form method="POST" action="{{ route('hrm.rapor.schedule', ['id' => $saved->id]) }}">
                    @csrf @method('PUT')
                    <label>Sıklık<br><select name="schedule">@foreach (\Modules\Hrm\Models\HrmSavedReport::SCHEDULES as $k => $l)<option value="{{ $k }}" @selected($saved->schedule === $k)>{{ $l }}</option>@endforeach</select></label>
                    <div style="margin: 10px 0;">Alıcılar:
                        @foreach ($recipients as $r)<label style="display: inline-flex; gap: 4px; margin-right: 12px;"><input type="checkbox" name="recipients[]" value="{{ $r->user_id }}" @checked(in_array($r->user_id, $saved->recipient_user_ids ?? [], true))> {{ $r->name }}</label>@endforeach
                    </div>
                    <p class="muted" style="font-size: 13px;">Alıcılara “rapor hazır” bildirimi gider; içinde veri olmaz. Rapor, açan kişinin kendi yetkisi ve kapsamıyla hesaplanır.</p>
                    <button type="submit" class="btn small">Kaydet</button>
                </form>
            @endif
            <form method="POST" action="{{ route('hrm.rapor.destroy', ['id' => $saved->id]) }}" onsubmit="return confirm('Kayıtlı rapor silinsin mi?')" style="margin-top: 12px;">@csrf @method('DELETE')<button type="submit" class="btn small danger">Raporu sil</button></form>
        </div>
    @endif

    <div class="card no-print" style="padding: 8px 22px;">
        <h2 style="margin-top: 14px;">Kayıtlı raporlar</h2>
        @forelse ($savedReports as $r)
            <div style="padding: 6px 0; border-bottom: 1px solid #eee;"><a href="{{ route('hrm.rapor.saved', ['id' => $r->id]) }}">{{ $r->name }}</a>
                <span class="muted" style="font-size: 12px;">· {{ \Modules\Hrm\Support\ReportEngine::SOURCES[$r->source]['label'] ?? $r->source }} · {{ \Modules\Hrm\Models\HrmSavedReport::RANGES[$r->range_key] ?? '' }}@if ($r->schedule !== 'none') · {{ \Modules\Hrm\Models\HrmSavedReport::SCHEDULES[$r->schedule] }}@endif</span></div>
        @empty
            <p class="muted">Kayıtlı rapor yok.</p>
        @endforelse
    </div>
@endsection
