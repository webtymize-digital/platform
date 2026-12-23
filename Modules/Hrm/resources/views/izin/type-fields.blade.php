<form method="POST" action="{{ $action }}">
    @csrf
    @if ($method !== 'POST') @method($method) @endif
    @php
        $accrual = old('accrual', $type?->accrual ?? 'unlimited');
        $rows = $tiers;
        while (count($rows) < 3) { $rows[] = ['years' => '', 'days' => '']; }
    @endphp
    <div style="display: flex; gap: 14px; flex-wrap: wrap; align-items: end; margin-bottom: 12px;">
        <label>Ad<br><input type="text" name="name" value="{{ old('name', $type?->name) }}" required maxlength="100" style="width: 240px;"></label>
        <label>Hak türü<br>
            <select name="accrual">
                @foreach (\Modules\Hrm\Models\HrmLeaveType::ACCRUALS as $key => $label)
                    <option value="{{ $key }}" @selected($accrual === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </label>
        <label>Sabit hak (gün/yıl)<br><input type="number" step="0.5" min="0" max="365" name="annual_days" value="{{ old('annual_days', $type?->annual_days) }}" style="width: 110px;"></label>
        <label class="hrm-check" style="padding: 0 0 8px;"><input type="checkbox" name="is_paid" value="1" @checked(old('is_paid', $type?->is_paid ?? true))> <span>Ücretli izin</span></label>
    </div>
    <p class="muted" style="margin: 0 0 6px; font-size: 13px;">“Kıdeme göre hak” seçilirse: hizmet yılı (yıl sonunda tamamlanan) bu değerlere ulaşınca yıllık hak o kadar gün olur.</p>
    <div style="display: flex; gap: 10px; flex-wrap: wrap; margin-bottom: 14px;">
        @foreach ($rows as $i => $row)
            <span style="display: inline-flex; gap: 6px; align-items: center;">
                <input type="number" min="0" max="60" name="tier_years[{{ $i }}]" value="{{ old("tier_years.$i", $row['years']) }}" placeholder="yıl" style="width: 70px;"> yıl →
                <input type="number" step="0.5" min="0" max="365" name="tier_days[{{ $i }}]" value="{{ old("tier_days.$i", $row['days']) }}" placeholder="gün" style="width: 80px;"> gün
            </span>
        @endforeach
    </div>
    <button type="submit" class="btn accent">Kaydet</button>
    @if ($type)<a href="{{ route('hrm.izin.types.index') }}" class="btn ghost">Vazgeç</a>@endif
</form>
