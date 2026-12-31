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
        .org-row { display: flex; align-items: flex-start; gap: 10px; flex-wrap: nowrap; }
        .org-row .org-node { flex: 0 0 auto; }
        .org-arrow { flex: 0 0 auto; color: var(--muted); font-size: 22px; line-height: 38px; }
        .org-people { display: flex; flex-wrap: wrap; gap: 6px 8px; align-items: center; min-height: 38px; }
        .org-person { display: inline-block; background: #f3f3fa; border: 1px solid var(--line); border-radius: 99px; padding: 6px 12px; font-size: 14px; text-decoration: none; color: var(--primary); }
        a.org-person:hover { background: #fff; border-color: var(--primary); }
        .org-none { font-size: 13px; color: var(--muted); line-height: 38px; }
        @media (max-width: 700px) { .org-row { flex-wrap: wrap; } .org-arrow { display: none; } }
    </style>

    <div class="card">
        @if ($tree->isEmpty())
            <p class="muted" style="margin: 0;">Şemada gösterilecek departman yok. Önce Departmanlar sekmesinden departman ekleyin.</p>
        @else
            @php
                $byParent = $tree->groupBy(fn ($d) => $d->parent_id ?? 0);
                $render = function (int $parent) use (&$render, $byParent, $people, $canSee) {
                    $html = '<ul class="'.($parent === 0 ? 'org-tree' : '').'">';
                    foreach ($byParent->get($parent, []) as $d) {
                        $html .= '<li><div class="org-row"><span class="org-node'.($d->is_active ? '' : ' off').'" title="'.e($d->description).'">'.e($d->name).($d->is_active ? '' : ' (pasif)').'</span>';
                        if ($canSee) {
                            $html .= '<span class="org-arrow" aria-hidden="true">→</span><span class="org-people">';
                            $members = $people->get($d->id, collect());
                            foreach ($members as $e) {
                                $html .= '<a class="org-person" href="'.e(route('hrm.personel.show', ['employee' => $e->id])).'">'.e($e->fullName()).'</a>';
                            }
                            if ($members->isEmpty()) {
                                $html .= '<span class="org-none">Aktif personel yok</span>';
                            }
                            $html .= '</span>';
                        }
                        $html .= '</div>';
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
