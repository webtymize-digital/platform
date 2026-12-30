@extends('hrm::layout')

@section('title', 'Performans Göstergeleri')

@section('hrm')
    <style>
        .kpi-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(280px, 1fr)); gap: 18px; }
        .kpi-grid label { display: flex; flex-direction: column; gap: 6px; }
        .kpi-grid textarea, .kpi-field input, .kpi-field select { width: 100%; box-sizing: border-box; }
        .kpi-field { display: flex; flex-direction: column; gap: 6px; margin-bottom: 18px; max-width: 560px; }
        .kpi-hint { font-size: 12px; color: #6b6b7b; }
        .kpi-lists { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 18px; margin: 12px 0 18px; }
        .kpi-lists h3 { margin: 0 0 6px; font-size: 14px; }
        .kpi-lists ol { margin: 0; padding-left: 20px; }
        .kpi-lists li { margin-bottom: 3px; }
        .kpi-actions { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; padding-top: 14px; border-top: 1px solid #eee; }
        .kpi-actions form { margin: 0; }
    </style>
    <div class="head"><h1>Performans Göstergeleri</h1></div>
    @include('hrm::performans.tabs')

    <div class="card">
        <h2>Performans Göstergeleri Oluştur</h2>
        @if ($departments->isEmpty())
            <p class="muted" style="margin: 0;">Göstergesi olmayan departman kalmadı. Yeni bir departman eklemek için Organizasyon modülünü kullanın; mevcut göstergeleri aşağıdan düzenleyebilirsiniz.</p>
        @else
            <form method="POST" action="{{ route('hrm.performans.indicators.store') }}">
                @csrf
                <div class="kpi-field">
                    <label for="kpi-dep">Departman</label>
                    <select name="department_id" id="kpi-dep" required>
                        <option value="">Departman seçin</option>
                        @foreach ($departments as $d)<option value="{{ $d->id }}" @selected((int) old('department_id') === $d->id)>{{ $d->name }}</option>@endforeach
                    </select>
                </div>
                <div class="kpi-field">
                    <label for="kpi-desc">Açıklama</label>
                    <input type="text" name="description" id="kpi-desc" maxlength="500" value="{{ old('description') }}">
                </div>
                <h3 style="margin: 4px 0 10px; font-size: 15px;">Anahtar Performans Göstergeleri</h3>
                <div class="kpi-grid" style="margin-bottom: 18px;">
                    <label>Öz değerlendirme<textarea name="self_items" rows="7" maxlength="5000" placeholder="İş kalitesi&#10;Takım çalışması&#10;İletişim">{{ old('self_items') }}</textarea><span class="kpi-hint">Her satıra bir gösterge yazın.</span></label>
                    <label>Yönetici değerlendirmesi<textarea name="manager_items" rows="7" maxlength="5000" placeholder="İş kalitesi&#10;Sorumluluk alma&#10;Gelişime açıklık">{{ old('manager_items') }}</textarea><span class="kpi-hint">Her satıra bir gösterge yazın.</span></label>
                </div>
                <button type="submit" class="btn accent">Oluştur</button>
            </form>
        @endif
    </div>

    @foreach ($forms as $f)
        @php
            $selfItems = $f->itemsFor('self');
            $managerItems = $f->itemsFor('manager');
        @endphp
        <div class="card">
            <h2 style="margin-bottom: 4px;">{{ $f->displayName() }} @unless ($f->is_active)<span class="pill disabled">Pasif</span>@endunless</h2>
            @if ($f->description)<p class="muted" style="margin: 0 0 4px;">{{ $f->description }}</p>@endif
            <div class="kpi-lists">
                <div>
                    <h3>Öz değerlendirme</h3>
                    @if ($selfItems->isEmpty())<span class="muted">Gösterge yok.</span>@else<ol>@foreach ($selfItems as $i)<li>{{ $i->title }}</li>@endforeach</ol>@endif
                </div>
                <div>
                    <h3>Yönetici değerlendirmesi</h3>
                    @if ($managerItems->isEmpty())<span class="muted">Gösterge yok.</span>@else<ol>@foreach ($managerItems as $i)<li>{{ $i->title }}</li>@endforeach</ol>@endif
                </div>
            </div>
            <div class="kpi-actions">
                <a href="{{ route('hrm.performans.indicators.edit', ['id' => $f->id]) }}" class="btn small">Düzenle</a>
                <form method="POST" action="{{ route('hrm.performans.indicators.toggle', ['id' => $f->id]) }}">@csrf @method('PUT')<button type="submit" class="btn small ghost">{{ $f->is_active ? 'Pasif Yap' : 'Aktif Yap' }}</button></form>
                <form method="POST" action="{{ route('hrm.performans.indicators.destroy', ['id' => $f->id]) }}" onsubmit="return confirm('Bu performans göstergeleri silinsin mi?')">@csrf @method('DELETE')<button type="submit" class="btn small danger">Sil</button></form>
            </div>
        </div>
    @endforeach
@endsection
