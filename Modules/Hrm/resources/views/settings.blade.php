@extends('hrm::layout')

@section('title', 'İK modül ayarları')

@section('hrm')
    <div class="head"><h1>Modül ayarları</h1></div>

    @if ($errors->any())
        <div class="alert error">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <p class="muted" style="margin: 0 0 16px;">Kullanmadığınız modülleri kapatın; menüde yer kaplamazlar. Bir modülü kapatmak kayıtlarını silmez, yeniden açtığınızda tüm geçmiş kayıtlar yerinde durur. Kapalı modülde yeni işlem yapılamaz.</p>

    <form method="POST" action="{{ route('hrm.settings.update') }}">
        @csrf @method('PUT')

        @foreach ($modules as $key => $module)
            @php $on = old('modules') !== null ? in_array($key, old('modules', []), true) : $settings->moduleEnabled($key); @endphp
            <div class="card">
                <label class="hrm-check" style="padding-top: 0;">
                    <input type="checkbox" name="modules[]" value="{{ $key }}" @checked($on)>
                    <span>
                        <strong style="font-size: 16px;">{{ $module['no'] }}. {{ $module['name'] }}</strong><br>
                        <span class="muted" style="font-size: 14px;">{{ $module['desc'] }}</span>
                        @if ($module['depends'])
                            <br><span class="muted" style="font-size: 13px;">Gerektirir: {{ collect($module['depends'])->map(fn ($d) => $modules[$d]['name'])->join(', ') }}</span>
                        @endif
                    </span>
                </label>

                @if ($module['features'])
                    <div style="margin: 6px 0 0 28px; padding-left: 12px; border-left: 2px solid var(--line);">
                        @foreach ($module['features'] as $fKey => $fName)
                            @php $fOn = old('features') !== null ? in_array("$key.$fKey", old('features', []), true) : ($settings->row()->features["$key.$fKey"] ?? true) !== false; @endphp
                            <label class="hrm-check" style="padding: 4px 0;">
                                <input type="checkbox" name="features[]" value="{{ $key }}.{{ $fKey }}" @checked($fOn)>
                                <span style="font-size: 14px;">{{ $fName }}</span>
                            </label>
                        @endforeach
                    </div>
                @endif

                @if ($key === 'personel')
                    <div style="margin: 10px 0 0 28px;">
                        <label style="font-size: 14px;">Personel numarası:
                            <select name="personnel_number_mode">
                                <option value="auto" @selected(old('personnel_number_mode', $settings->personnelNumberMode()) === 'auto')>Otomatik üretilsin</option>
                                <option value="manual" @selected(old('personnel_number_mode', $settings->personnelNumberMode()) === 'manual')>Elle girilsin</option>
                            </select>
                        </label>
                    </div>
                @endif
            </div>
        @endforeach

        @unless (array_key_exists('personel', $modules))
            <input type="hidden" name="personnel_number_mode" value="{{ $settings->personnelNumberMode() }}">
        @endunless

        <p class="muted" style="font-size: 13px;">“Yetkilendirme ve Güvenlik” (roller, yetkiler, işlem geçmişi) her zaman açıktır.</p>
        <button type="submit" class="btn accent">Kaydet</button>
    </form>
@endsection
