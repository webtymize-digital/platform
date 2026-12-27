@extends('hrm::layout')

@section('title', $data['title'])

@section('hrm')
    @php
        $tones = [
            'blue' => ['#E8F0FE', '#1D4ED8'], 'amber' => ['#FEF3E2', '#B45309'], 'violet' => ['#F0EAFE', '#6D28D9'],
            'green' => ['#E6F6EC', '#15803D'], 'teal' => ['#E2F5F3', '#0F766E'], 'rose' => ['#FDE9EC', '#BE123C'],
        ];
    @endphp
    <style>
        .ov-head { display: flex; justify-content: space-between; align-items: flex-end; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
        .ov-head h1 { margin: 0; }
        .ov-head .intro { color: var(--muted); font-size: 14px; margin-top: 4px; }
        .ov-quick { display: flex; gap: 10px; flex-wrap: wrap; }
        .ov-cards { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 16px; margin-bottom: 20px; }
        .ov-card { border-radius: 16px; padding: 18px 20px; text-decoration: none; color: var(--text); display: block; transition: transform .12s, box-shadow .12s; }
        .ov-card:hover { transform: translateY(-2px); box-shadow: 0 6px 18px rgba(0,0,0,.08); }
        .ov-card .lbl { font-size: 13px; font-weight: 600; opacity: .85; }
        .ov-card .val { font-size: 30px; font-weight: 700; margin: 6px 0 2px; line-height: 1.1; }
        .ov-card .hint { font-size: 12.5px; opacity: .7; }
        .ov-remind { background: #FEF3E2; border: 1px solid #F6D9A8; border-radius: 14px; padding: 14px 18px; margin-bottom: 20px; }
        .ov-remind h2 { margin: 0 0 8px; font-size: 15px; color: #92400E; }
        .ov-remind a { display: block; padding: 4px 0; color: #78350F; text-decoration: none; font-size: 14px; }
        .ov-remind a:hover { text-decoration: underline; }
        .ov-cols { display: grid; grid-template-columns: repeat(auto-fit, minmax(340px, 1fr)); gap: 18px; margin-bottom: 20px; }
        .ov-box { background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 20px 22px; }
        .ov-box h2 { margin: 0 0 12px; font-size: 16px; display: flex; justify-content: space-between; align-items: baseline; gap: 10px; }
        .ov-box h2 a { font-size: 13px; font-weight: 500; text-decoration: none; }
        .ov-row { display: flex; justify-content: space-between; gap: 12px; padding: 10px 0; border-top: 1px solid var(--line); font-size: 14px; }
        .ov-row:first-of-type { border-top: 0; }
        .ov-row a { text-decoration: none; font-weight: 600; color: var(--text); }
        .ov-row .meta { color: var(--muted); font-size: 13px; white-space: nowrap; }
        .ov-empty { color: var(--muted); font-size: 14px; margin: 0; }
        .ov-short-title { margin: 8px 0 12px; font-size: 16px; }
        .ov-short { display: grid; grid-template-columns: repeat(auto-fill, minmax(240px, 1fr)); gap: 14px; }
        .ov-short a { display: block; background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 16px 18px; text-decoration: none; color: var(--text); transition: border-color .12s, box-shadow .12s; }
        .ov-short a:hover { border-color: var(--primary); box-shadow: 0 4px 14px rgba(0,0,0,.06); }
        .ov-short strong { display: block; margin-bottom: 4px; }
        .ov-short span { font-size: 13px; color: var(--muted); line-height: 1.5; }
    </style>

    <div class="ov-head">
        <div>
            <h1>Genel Bakış</h1>
            <div class="intro">{{ $data['intro'] }}</div>
        </div>
        @if (! empty($data['quick']))
            <div class="ov-quick">
                @foreach ($data['quick'] as $q)
                    <a href="{{ $q['url'] }}" class="btn {{ $q['primary'] ? 'accent' : 'ghost' }}">{{ $q['label'] }}</a>
                @endforeach
            </div>
        @endif
    </div>

    @if (! empty($data['cards']))
        <div class="ov-cards">
            @foreach ($data['cards'] as $c)
                <a href="{{ $c['url'] }}" class="ov-card" style="background: {{ $tones[$c['tone']][0] ?? '#eee' }}; color: {{ $tones[$c['tone']][1] ?? '#111' }};">
                    <div class="lbl">{{ $c['label'] }}</div>
                    <div class="val">{{ $c['value'] }}</div>
                    <div class="hint">{{ $c['hint'] }}</div>
                </a>
            @endforeach
        </div>
    @endif

    @if (! empty($data['reminders']))
        <div class="ov-remind">
            <h2>Hatırlatmalar</h2>
            @foreach ($data['reminders'] as [$text, $url])
                <a href="{{ $url }}">• {{ $text }}</a>
            @endforeach
        </div>
    @endif

    @if (! empty($data['sections']))
        <div class="ov-cols">
            @foreach ($data['sections'] as $sec)
                <div class="ov-box">
                    <h2><span>{{ $sec['title'] }}</span>@if ($sec['link'])<a href="{{ $sec['link'][1] }}">{{ $sec['link'][0] }} →</a>@endif</h2>
                    @forelse ($sec['rows'] as [$text, $url, $meta])
                        <div class="ov-row"><a href="{{ $url }}">{{ $text }}</a><span class="meta">{{ $meta }}</span></div>
                    @empty
                        <p class="ov-empty">{{ $sec['empty'] }}</p>
                    @endforelse
                </div>
            @endforeach
        </div>
    @endif

    <h2 class="ov-short-title">Kısayollar</h2>
    <div class="ov-short">
        @foreach ($data['shortcuts'] as [$label, $desc, $url])
            <a href="{{ $url }}"><strong>{{ $label }}</strong><span>{{ $desc }}</span></a>
        @endforeach
    </div>
@endsection
