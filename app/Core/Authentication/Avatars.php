<?php

namespace App\Core\Authentication;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Profil resimleri: özel diskte saklanır, yalnızca giriş yapmış aynı firma üyelerine sunulur.
 * Yüklenen resim 256×256 kareye kırpılıp JPEG olarak yeniden yazılır (üstveri ve gömülü içerik atılır).
 */
class Avatars
{
    private const DISK = 'local';

    public static function store(User $user, UploadedFile $file): void
    {
        if (! function_exists('imagecreatetruecolor')) {
            throw ValidationException::withMessages(['avatar' => 'Sunucuda resim işleme eklentisi (GD) kurulu değil; yönetici ile iletişime geçin.']);
        }

        $info = @getimagesize($file->getRealPath());
        if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0] < 32 || $info[1] < 32 || $info[0] > 6000 || $info[1] > 6000) {
            throw ValidationException::withMessages(['avatar' => 'Resim JPG, PNG ya da WebP olmalı (en az 32, en fazla 6000 piksel).']);
        }

        $src = match ($info[2]) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($file->getRealPath()),
            IMAGETYPE_PNG => @imagecreatefrompng($file->getRealPath()),
            default => @imagecreatefromwebp($file->getRealPath()),
        };
        if (! $src) {
            throw ValidationException::withMessages(['avatar' => 'Resim okunamadı; başka bir dosya deneyin.']);
        }

        $side = min($info[0], $info[1]);
        $dst = imagecreatetruecolor(256, 256);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, intdiv($info[0] - $side, 2), intdiv($info[1] - $side, 2), 256, 256, $side, $side);

        ob_start();
        imagejpeg($dst, null, 88);
        $bytes = (string) ob_get_clean();

        $path = 'avatars/'.$user->id.'-'.Str::random(16).'.jpg';
        Storage::disk(self::DISK)->put($path, $bytes);
        self::delete($user, false);
        $user->forceFill(['avatar_path' => $path])->save();
    }

    public static function delete(User $user, bool $clear = true): void
    {
        if ($user->avatar_path) {
            Storage::disk(self::DISK)->delete($user->avatar_path);
            if ($clear) {
                $user->forceFill(['avatar_path' => null])->save();
            }
        }
    }

    public static function url(?User $user): ?string
    {
        if (! $user || ! $user->avatar_path) {
            return null;
        }

        return route('avatar.show', ['user' => $user->id, 'v' => substr(md5($user->avatar_path), 0, 8)]);
    }

    public static function contents(User $user): ?string
    {
        $disk = Storage::disk(self::DISK);

        return $user->avatar_path && $disk->exists($user->avatar_path) ? $disk->get($user->avatar_path) : null;
    }
}
