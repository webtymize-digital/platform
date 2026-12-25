@extends('core.app')

@section('title', 'Ödeme ve Fatura · '.$organization->name)

@php($type = old('type', $profile->type))
@php($in = 'width: 100%; margin-bottom: 4px;')
@php($lbl = 'display:block;font-weight:600;margin:12px 0 6px;font-size:14px;')

@section('content')
    <div class="head"><h1>Ödeme ve Fatura Bilgileri</h1></div>

    @if ($errors->any())
        <div class="alert error">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
    @endif

    <form method="POST" action="{{ route('billing.update') }}" id="billing">
        @csrf @method('PUT')

        <div class="card">
            <h2>Fatura türü</h2>
            <div style="display: flex; gap: 12px; flex-wrap: wrap;">
                @foreach (\App\Core\Billing\Models\BillingProfile::TYPE_LABELS as $value => $label)
                    <label style="border: 2px solid {{ $type === $value ? 'var(--accent)' : 'var(--line)' }}; border-radius: 10px; padding: 12px 18px; cursor: pointer; display: flex; gap: 8px; align-items: center;">
                        <input type="radio" name="type" value="{{ $value }}" @checked($type === $value)> <strong>{{ $label }}</strong>
                    </label>
                @endforeach
            </div>
        </div>

        <div class="card">
            <h2>Fatura bilgileri</h2>

            <div data-type="individual" style="display: {{ $type === 'individual' ? 'block' : 'none' }};">
                <div class="row" style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div><label style="{{ $lbl }}">Ad</label><input type="text" name="first_name" value="{{ old('first_name', $profile->first_name) }}" maxlength="80" style="{{ $in }}"></div>
                    <div><label style="{{ $lbl }}">Soyad</label><input type="text" name="last_name" value="{{ old('last_name', $profile->last_name) }}" maxlength="80" style="{{ $in }}"></div>
                </div>
            </div>

            <div data-type="corporate" style="display: {{ $type === 'corporate' ? 'block' : 'none' }};">
                <label style="{{ $lbl }}">Ticari unvan</label>
                <input type="text" name="company_title" value="{{ old('company_title', $profile->company_title) }}" maxlength="200" style="{{ $in }}">
                <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                    <div><label style="{{ $lbl }}">Vergi kimlik numarası (VKN)</label><input type="text" name="tax_number" value="{{ old('tax_number', $profile->tax_number) }}" inputmode="numeric" maxlength="10" style="{{ $in }}"></div>
                    <div><label style="{{ $lbl }}">Vergi dairesi</label><input type="text" name="tax_office" value="{{ old('tax_office', $profile->tax_office) }}" maxlength="100" style="{{ $in }}"></div>
                </div>
            </div>

            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div><label style="{{ $lbl }}">İl</label><input type="text" name="city" value="{{ old('city', $profile->city) }}" maxlength="60" required style="{{ $in }}"></div>
                <div><label style="{{ $lbl }}">İlçe</label><input type="text" name="district" value="{{ old('district', $profile->district) }}" maxlength="60" required style="{{ $in }}"></div>
            </div>
            <label style="{{ $lbl }}">Açık adres</label>
            <input type="text" name="address" value="{{ old('address', $profile->address) }}" maxlength="500" required style="{{ $in }}">
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 16px;">
                <div><label style="{{ $lbl }}">Posta kodu</label><input type="text" name="postal_code" value="{{ old('postal_code', $profile->postal_code) }}" maxlength="10" required style="{{ $in }}"></div>
                <div data-type="individual" style="display: {{ $type === 'individual' ? 'block' : 'none' }};"><label style="{{ $lbl }}">Ülke</label><input type="text" name="country" value="{{ old('country', $profile->country ?? 'Türkiye') }}" maxlength="60" style="{{ $in }}"></div>
            </div>
            <label style="{{ $lbl }}"><span data-type="individual" style="display: {{ $type === 'individual' ? 'inline' : 'none' }};">E-posta adresi</span><span data-type="corporate" style="display: {{ $type === 'corporate' ? 'inline' : 'none' }};">Fatura e-posta adresi</span></label>
            <input type="email" name="email" value="{{ old('email', $profile->email) }}" maxlength="254" required style="{{ $in }}">

            <button type="submit" class="btn" style="margin-top: 18px;">Kaydet</button>
        </div>
    </form>

    <div class="card">
        <h2>Ödeme</h2>
        <p class="muted" style="margin: 0;">Çevrim içi ödeme altyapısı hazırlanıyor. Hazır olduğunda aboneliğinizi bu sayfadan ödeyebileceksiniz. Şimdilik ödeme ve süre uzatma için Webtymize ile iletişime geçin: <a href="mailto:info@webtymize.com">info@webtymize.com</a>.</p>
    </div>

    <script>
        // Seçilen fatura türüne göre alanları göster/gizle (asıl kontrol sunucuda yapılır)
        document.querySelectorAll('#billing input[name="type"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                document.querySelectorAll('[data-type]').forEach(function (el) {
                    el.style.display = el.dataset.type === radio.value ? (el.tagName === 'SPAN' ? 'inline' : 'block') : 'none';
                });
                document.querySelectorAll('#billing input[name="type"]').forEach(function (r) {
                    r.closest('label').style.borderColor = r.checked ? 'var(--accent)' : 'var(--line)';
                });
            });
        });
    </script>
@endsection
