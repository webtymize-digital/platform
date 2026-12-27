@extends('hrm::layout')

@section('title', 'İnsan Kaynakları')

@section('hrm')
    @php
        $me = auth('web')->user();
        $tones = [
            'blue' => ['#E8F0FE', '#1D4ED8'], 'amber' => ['#FEF3E2', '#B45309'], 'violet' => ['#F0EAFE', '#6D28D9'],
            'green' => ['#E6F6EC', '#15803D'], 'teal' => ['#E2F5F3', '#0F766E'], 'rose' => ['#FDE9EC', '#BE123C'],
        ];
    @endphp
    <style>
        .dash-hello { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
        .dash-hello h1 { margin: 0; }
        .dash-hello .date { color: var(--muted); font-size: 14px; margin-top: 4px; }
        .dash-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 16px; margin-bottom: 20px; }
        .dash-card { border-radius: 16px; padding: 18px 20px; text-decoration: none; color: var(--text); display: block; transition: transform .12s, box-shadow .12s; }
        .dash-card:hover { transform: translateY(-2px); box-shadow: 0 6px 18px rgba(0,0,0,.08); }
        .dash-card .lbl { font-size: 13px; font-weight: 600; opacity: .85; }
        .dash-card .val { font-size: 32px; font-weight: 700; margin: 6px 0 2px; line-height: 1.1; }
        .dash-card .hint { font-size: 12.5px; opacity: .7; }
        .dash-cols { display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 18px; }
        .dash-box { background: #fff; border-radius: 16px; padding: 20px 22px; box-shadow: 0 1px 2px rgba(0,0,0,.06); }
        .dash-box h2 { margin: 0 0 12px; font-size: 16px; display: flex; justify-content: space-between; align-items: baseline; }
        .dash-box h2 a { font-size: 13px; font-weight: 500; text-decoration: none; }
        .dash-row { display: flex; justify-content: space-between; gap: 12px; padding: 10px 0; border-top: 1px solid var(--line); font-size: 14px; }
        .dash-row:first-of-type { border-top: 0; }
        .dash-row a { text-decoration: none; font-weight: 600; color: var(--text); }
        .dash-row .meta { color: var(--muted); font-size: 13px; white-space: nowrap; }
        .dash-empty { color: var(--muted); font-size: 14px; margin: 0; }
        .dash-quick { display: flex; gap: 10px; flex-wrap: wrap; }
    </style>

    <div class="dash-hello">
        <div>
            <h1>Hoş Geldiniz, {{ $me->name }}</h1>
            <div class="date">{{ now()->locale('tr')->translatedFormat('d F Y, l') }}</div>
        </div>
        @if (! empty($board['quick']) || count($board['cards']))
            <div class="dash-quick">
                <button type="button" class="btn ghost" id="dashCustomize">Özelleştir</button>
                @foreach (($board['quick'] ?? []) as $q)
                    <a href="{{ $q['url'] }}" class="btn {{ $q['primary'] ? 'accent' : 'ghost' }}">{{ $q['label'] }}</a>
                @endforeach
            </div>
        @endif
    </div>

    <div class="dash-box" id="dashPanel" style="display: none; margin-bottom: 18px;">
        <h2>Ana sayfada gösterilecek kartlar</h2>
        <p class="dash-empty" style="margin-bottom: 10px;">Kapattığınız kartlar yalnızca sizin ekranınızda gizlenir. Tercihiniz bu tarayıcıda saklanır.</p>
        <div id="dashPanelList" style="display: flex; flex-wrap: wrap; gap: 8px 22px;"></div>
    </div>

    @if ($modules->isEmpty())
        <div class="card">
            <p class="muted" style="margin: 0;">Şu anda erişebileceğiniz açık bir İK modülü yok.
                @if (app(\Modules\Hrm\Support\HrmAccess::class)->can('ayarlar.manage'))
                    <a href="{{ route('hrm.settings.edit') }}">Modül ayarlarından</a> kullanacağınız modülleri açabilirsiniz.
                @else
                    Yöneticinizden yetki isteyebilirsiniz.
                @endif
            </p>
        </div>
    @else
        @if (count($board['cards']))
            <div class="dash-cards">
                @foreach ($board['cards'] as $c)
                    @php([$bg, $fg] = $tones[$c['tone']] ?? $tones['blue'])
                    <a href="{{ $c['url'] }}" class="dash-card" data-widget="{{ \Illuminate\Support\Str::slug($c['label']) }}" data-title="{{ $c['label'] }}" style="background: {{ $bg }};">
                        <div class="lbl" style="color: {{ $fg }};">{{ $c['label'] }}</div>
                        <div class="val" style="color: {{ $fg }};">{{ $c['value'] }}</div>
                        <div class="hint">{{ $c['hint'] }}</div>
                    </a>
                @endforeach
            </div>
        @endif

        @if (! $board['own'] && ! app(\Modules\Hrm\Support\HrmAccess::class)->isAdmin())
            <div class="card"><p class="muted" style="margin: 0;">Hesabınız henüz bir personel kaydına bağlı değil. Kişisel bilgilerinizin ve izin haklarınızın görünmesi için İK birimiyle iletişime geçin.</p></div>
        @endif

        <div class="dash-cols">
            @if ($board['pending']->isNotEmpty())
                <div class="dash-box" data-widget="box-onay-bekleyenler" data-title="Onayınızı Bekleyenler">
                    <h2>Onayınızı Bekleyenler <a href="{{ route('hrm.izin.index', ['durum' => 'pending']) }}">Tümü</a></h2>
                    @foreach ($board['pending'] as $r)
                        <div class="dash-row">
                            <span><a href="{{ route('hrm.izin.index', ['durum' => 'pending']) }}">{{ $r->employee?->fullName() }}</a></span>
                            <span class="meta">{{ $r->start_date->format('d.m.Y') }}@if (! $r->start_date->isSameDay($r->end_date)) – {{ $r->end_date->format('d.m.Y') }}@endif</span>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($board['onLeave']->isNotEmpty())
                <div class="dash-box" data-widget="box-bugun-izinli" data-title="Bugün İzinli Olanlar">
                    <h2>Bugün İzinli Olanlar <a href="{{ route('hrm.izin.calendar') }}">Takvim</a></h2>
                    @foreach ($board['onLeave'] as $r)
                        <div class="dash-row">
                            <span>{{ $r->employee?->fullName() }}</span>
                            <span class="meta">{{ $r->end_date->format('d.m.Y') }} tarihine kadar</span>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($board['announcements']->isNotEmpty())
                <div class="dash-box" data-widget="box-son-duyurular" data-title="Son Duyurular">
                    <h2>Son Duyurular <a href="{{ route('hrm.bildirim.index') }}">Tümü</a></h2>
                    @foreach ($board['announcements'] as $a)
                        <div class="dash-row">
                            <span><a href="{{ route('hrm.bildirim.show', ['id' => $a->id]) }}">{{ $a->title }}</a></span>
                            <span class="meta">{{ $a->publish_at->format('d.m.Y') }}</span>
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($board['trainings']->isNotEmpty())
                <div class="dash-box" data-widget="box-yaklasan-egitimler" data-title="Yaklaşan Eğitimlerim">
                    <h2>Yaklaşan Eğitimlerim <a href="{{ route('hrm.egitim.mine') }}">Tümü</a></h2>
                    @foreach ($board['trainings'] as $t)
                        <div class="dash-row">
                            <span><a href="{{ route('hrm.egitim.show', ['id' => $t->id]) }}">{{ $t->title }}</a></span>
                            <span class="meta">{{ $t->start_date->format('d.m.Y') }}</span>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        @if ($board['pending']->isEmpty() && $board['onLeave']->isEmpty() && $board['announcements']->isEmpty() && $board['trainings']->isEmpty())
            <div class="dash-box"><p class="dash-empty">Şu anda gösterilecek bir bekleyen iş ya da duyuru yok. Soldaki menüden modüllere ulaşabilirsiniz.</p></div>
        @endif
    @endif
    <script>
        (function () {
            var btn = document.getElementById('dashCustomize'); if (!btn) return;
            var key = 'hrmDash:{{ auth('web')->id() }}', hidden = [];
            try { hidden = JSON.parse(localStorage.getItem(key) || '[]') || []; } catch (e) {}
            var items = Array.prototype.slice.call(document.querySelectorAll('[data-widget]'));
            function apply() { items.forEach(function (el) { el.style.display = hidden.indexOf(el.dataset.widget) !== -1 ? 'none' : ''; }); }
            apply();
            var panel = document.getElementById('dashPanel'), list = document.getElementById('dashPanelList');
            items.forEach(function (el) {
                var l = document.createElement('label'); l.style.cssText = 'display:flex;gap:8px;align-items:center;margin:0;font-weight:500;font-size:14px;cursor:pointer';
                var c = document.createElement('input'); c.type = 'checkbox'; c.checked = hidden.indexOf(el.dataset.widget) === -1;
                c.addEventListener('change', function () {
                    hidden = hidden.filter(function (h) { return h !== el.dataset.widget; });
                    if (!c.checked) hidden.push(el.dataset.widget);
                    try { localStorage.setItem(key, JSON.stringify(hidden)); } catch (e) {}
                    apply();
                });
                l.appendChild(c); l.appendChild(document.createTextNode(el.dataset.title)); list.appendChild(l);
            });
            btn.addEventListener('click', function () { panel.style.display = panel.style.display === 'none' ? '' : 'none'; });
        })();
    </script>
@endsection
