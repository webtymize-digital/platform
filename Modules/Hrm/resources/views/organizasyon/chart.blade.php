@extends('hrm::layout')

@section('title', 'Organizasyon Şeması')

@section('hrm')
    <div class="head"><h1>Organizasyon</h1></div>
    @include('hrm::organizasyon.tabs')

    <style>
        .org-tree, .org-tree ul { list-style: none; margin: 0; padding-left: 26px; position: relative; }
        .org-tree { padding-left: 0; }
        .org-tree ul::before { content: ""; position: absolute; left: 10px; top: 0; bottom: 14px; border-left: 2px solid var(--line); }
        .org-tree li { position: relative; padding: 5px 0; }
        .org-tree ul li::before { content: ""; position: absolute; left: -16px; top: 22px; width: 14px; border-top: 2px solid var(--line); }
        .org-node { display: inline-block; background: #fff; border: 1px solid var(--line); border-left: 4px solid var(--primary); border-radius: 8px; padding: 8px 14px; font-weight: 600; }
        .org-node.off { opacity: .5; border-left-color: var(--muted); }
    </style>

    <div class="card">
        @if ($tree->isEmpty())
            <p class="muted" style="margin: 0;">Şemada gösterilecek departman yok. Önce Departmanlar sekmesinden departman ekleyin.</p>
        @else
            @php
                $byParent = $tree->groupBy(fn ($d) => $d->parent_id ?? 0);
                $render = function (int $parent) use (&$render, $byParent) {
                    $html = '<ul class="'.($parent === 0 ? 'org-tree' : '').'">';
                    foreach ($byParent->get($parent, []) as $d) {
                        $html .= '<li><span class="org-node'.($d->is_active ? '' : ' off').'" title="'.e($d->description).'">'.e($d->name).($d->is_active ? '' : ' (pasif)').'</span>';
                        if ($byParent->has($d->id)) {
                            $html .= $render($d->id);
                        }
                        $html .= '</li>';
                    }

                    return $html.'</ul>';
                };
            @endphp
            {!! $render(0) !!}
        @endif
    </div>
@endsection
