<?php

namespace App\Core\Files;

use App\Core\Files\Models\StoredFile;
use App\Core\Subscriptions\Entitlements;
use App\Core\Subscriptions\Models\Plan;
use App\Core\Tenancy\CurrentOrganization;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Ortak dosya servisi. Ürün modülleri dosya yüklerken ve indirirken bunu kullanır.
 *
 *  - Dosyalar herkese açık klasöre değil, özel diske yazılır: organizations/<firma>/files/<yıl>/<ay>/<rastgele>.<uzantı>
 *  - İzinli türler sınırlıdır; HTML, SVG, betik ve çalıştırılabilir dosyalar kabul edilmez.
 *  - İndirme her zaman "attachment" olarak verilir (tarayıcıda çalıştırılmaz) ve yetki kontrolünden geçer.
 */
class FileStorage
{
    public const DISK = 'local';
    public const MAX_KB = 10240; // 10 MB
    public const ALLOWED = ['pdf', 'png', 'jpg', 'jpeg', 'webp', 'gif', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'csv', 'zip'];

    /** @var array<string, Closure(\App\Models\User, StoredFile): bool> modüllerin kendi kayıtları için indirme kuralları */
    private static array $ownerRules = [];

    public function __construct(private CurrentOrganization $current, private Entitlements $entitlements) {}

    /** Bir modül, kendi kaydına bağlı dosyalar için ek yetki kuralı tanımlar (ör. görevi görebilen indirebilir). */
    public static function authorizeOwnerUsing(string $ownerType, Closure $rule): void
    {
        self::$ownerRules[$ownerType] = $rule;
    }

    public static function ownerRule(?string $ownerType): ?Closure
    {
        return $ownerType ? (self::$ownerRules[$ownerType] ?? null) : null;
    }

    public function store(UploadedFile $file, ?Model $owner = null): StoredFile
    {
        Validator::make(
            ['dosya' => $file],
            ['dosya' => ['required', 'file', 'max:'.self::MAX_KB, 'mimes:'.implode(',', self::ALLOWED)]],
            ['dosya.mimes' => 'Bu dosya türü yüklenemez. İzinli türler: '.implode(', ', self::ALLOWED).'.'],
        )->validate();

        $organization = $this->current->getOrFail();

        // Depolama alanı işletme genelinde ortaktır (paketteki GB); dolarsa yükleme yapılamaz
        if ($this->entitlements->usedStorageBytes($organization) + $file->getSize() > $this->entitlements->storageLimitBytes($organization)) {
            throw ValidationException::withMessages([
                'dosya' => 'Depolama alanınız dolu ('.Plan::formatStorage($organization->storage_mb).'). Yer açmak için dosya silin ya da daha büyük bir pakete geçin.',
            ]);
        }

        $extension = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension());
        $directory = 'organizations/'.$organization->id.'/files/'.now()->format('Y/m');
        $path = $file->storeAs($directory, Str::uuid().'.'.$extension, self::DISK);

        return StoredFile::create([
            'owner_type' => $owner?->getMorphClass(),
            'owner_id' => $owner?->getKey(),
            'disk' => self::DISK,
            'path' => $path,
            'original_name' => $this->cleanName($file->getClientOriginalName(), $extension),
            'size' => $file->getSize(),
            'mime' => $file->getMimeType() ?: 'application/octet-stream',
            'uploaded_by_user_id' => Auth::guard('web')->id(),
        ]);
    }

    public function download(StoredFile $file): StreamedResponse
    {
        return Storage::disk($file->disk)->download($file->path, $file->original_name, [
            'Content-Type' => $file->mime,
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    public function delete(StoredFile $file): void
    {
        Storage::disk($file->disk)->delete($file->path);
        $file->delete();
    }

    /** Görünen adı temizler: yol ve kontrol karakterleri atılır, uzunluk sınırlanır. */
    private function cleanName(string $name, string $extension): string
    {
        $base = pathinfo(str_replace(['\\', '/'], '_', $name), PATHINFO_FILENAME);
        $base = trim(preg_replace('/[\x00-\x1F\x7F"]+/u', '', $base) ?? '');

        return Str::limit($base !== '' ? $base : 'dosya', 150, '').'.'.$extension;
    }
}
