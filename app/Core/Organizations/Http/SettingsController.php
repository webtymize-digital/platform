<?php

namespace App\Core\Organizations\Http;

use App\Core\Audit\AuditLogger;
use App\Core\Organizations\Theme;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Firma ayarları ve tema: /ayarlar
 * Sahip ve Yönetici temayı değiştirir; firma adını yalnızca Sahip değiştirir.
 * Logo: PNG, JPG veya WebP (SVG içine betik gömülebildiği için kabul edilmez), en fazla 1 MB.
 */
class SettingsController
{
    private const DISK = 'local';

    public function __construct(private CurrentOrganization $current, private AuditLogger $audit) {}

    public function edit(Request $request): View
    {
        $this->gate($request)->authorize('settings.manage');
        $organization = $this->current->getOrFail();

        return view('core.settings.edit', [
            'organization' => $organization,
            'theme' => $organization->theme ?? [],
            'colors' => $organization->themeColors(),
            'presets' => Theme::PRESETS,
            'canRename' => $this->gate($request)->allows('settings.rename'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $gate = $this->gate($request);
        $gate->authorize('settings.manage');
        $organization = $this->current->getOrFail();

        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:120'],
            'preset' => ['required', Rule::in([...array_keys(Theme::PRESETS), 'custom'])],
            'primary' => ['required_if:preset,custom', 'nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accent' => ['required_if:preset,custom', 'nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'bg' => ['nullable', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'brand_display' => ['sometimes', Rule::in(array_keys(Theme::BRAND_DISPLAYS))],
            'brand_text' => ['sometimes', 'nullable', 'string', 'max:60'],
        ], [
            'primary.regex' => 'Ana renk #RRGGBB biçiminde olmalıdır.',
            'accent.regex' => 'Vurgu rengi #RRGGBB biçiminde olmalıdır.',
            'bg.regex' => 'Arka plan rengi #RRGGBB biçiminde olmalıdır.',
        ], ['name' => 'firma adı', 'preset' => 'tema', 'primary' => 'ana renk', 'accent' => 'vurgu rengi', 'bg' => 'arka plan rengi', 'brand_display' => 'üst çubuk görünümü', 'brand_text' => 'üst çubuk metni']);

        $theme = $organization->theme ?? [];
        $theme['preset'] = $data['preset'];

        if ($data['preset'] === 'custom') {
            // Beyaz yazı okunur kalsın: kontrast yetersizse kaydetme
            $errors = [];
            if (Theme::contrastWithWhite($data['primary']) < Theme::MIN_CONTRAST_PRIMARY) {
                $errors['primary'] = 'Ana renk çok açık: üzerindeki beyaz yazı okunmaz. Daha koyu bir renk seçin.';
            }
            if (Theme::contrastWithWhite($data['accent']) < Theme::MIN_CONTRAST_ACCENT) {
                $errors['accent'] = 'Vurgu rengi çok açık: buton yazıları okunmaz. Daha koyu bir renk seçin.';
            }
            if (! empty($data['bg']) && Theme::contrast($data['bg'], Theme::TEXT) < 7.0) {
                $errors['bg'] = 'Arka plan rengi çok koyu: üzerindeki yazı okunmaz. Daha açık bir renk seçin.';
            }
            if ($errors) {
                throw ValidationException::withMessages($errors);
            }
            $theme['primary'] = strtoupper($data['primary']);
            $theme['accent'] = strtoupper($data['accent']);
            $theme['bg'] = ! empty($data['bg']) ? strtoupper($data['bg']) : Theme::DEFAULT_BG;
        } else {
            unset($theme['primary'], $theme['accent'], $theme['bg']);
        }

        // Üst çubukta logo / metin tercihi (gönderilmediyse mevcut değer korunur)
        if (array_key_exists('brand_display', $data)) {
            $theme['brand_display'] = $data['brand_display'];
        }
        if (array_key_exists('brand_text', $data)) {
            $text = trim((string) $data['brand_text']);
            if ($text === '') {
                unset($theme['brand_text']);
            } else {
                $theme['brand_text'] = $text;
            }
        }

        $changes = [];
        if (array_key_exists('name', $data) && $data['name'] !== $organization->name) {
            $gate->authorize('settings.rename');
            $changes['name'] = [$organization->name, $data['name']];
            $organization->name = $data['name'];
        }

        $organization->theme = $theme;
        $organization->save();

        $this->audit->tenant('settings.updated', 'Ayarları güncelledi (tema: '.($theme['preset'] === 'custom' ? 'özel renkler' : Theme::PRESETS[$theme['preset']]['name']).')', $organization, $changes);

        return back()->with('status', 'Ayarlar kaydedildi.');
    }

    public function uploadLogo(Request $request): RedirectResponse
    {
        $this->gate($request)->authorize('settings.manage');
        $organization = $this->current->getOrFail();

        $request->validate([
            'logo' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:max_width=2000,max_height=2000'],
        ], [], ['logo' => 'logo']);

        $file = $request->file('logo');
        $extension = $file->guessExtension() === 'jpeg' ? 'jpg' : $file->guessExtension();
        $path = $file->storeAs('organizations/'.$organization->id, 'logo.'.$extension, self::DISK);

        $theme = $organization->theme ?? [];
        if (($theme['logo_path'] ?? null) && $theme['logo_path'] !== $path) {
            Storage::disk(self::DISK)->delete($theme['logo_path']);
        }
        $theme['logo_path'] = $path;
        $theme['logo_version'] = substr(sha1($path.microtime()), 0, 8);
        $organization->theme = $theme;
        $organization->save();

        $this->audit->tenant('settings.logo_updated', 'Logoyu güncelledi', $organization);

        return back()->with('status', 'Logo yüklendi.');
    }

    public function removeLogo(Request $request): RedirectResponse
    {
        $this->gate($request)->authorize('settings.manage');
        $organization = $this->current->getOrFail();

        $theme = $organization->theme ?? [];
        if ($theme['logo_path'] ?? null) {
            Storage::disk(self::DISK)->delete($theme['logo_path']);
            unset($theme['logo_path'], $theme['logo_version']);
            $organization->theme = $theme;
            $organization->save();
            $this->audit->tenant('settings.logo_removed', 'Logoyu kaldırdı', $organization);
        }

        return back()->with('status', 'Logo kaldırıldı.');
    }

    /** Logoyu yalnızca kendi firmasının adresinden verir (giriş sayfasında da görünsün diye girişsiz). */
    public function logo(): Response
    {
        $path = $this->current->getOrFail()->logoPath();
        $disk = Storage::disk(self::DISK);

        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, null, [
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'public, max-age=86400',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    private function gate(Request $request)
    {
        return Gate::forUser($request->user('web'));
    }
}
