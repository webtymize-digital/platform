<?php

namespace App\Core\Authentication\Http;

use App\Core\Authentication\Avatars;
use App\Core\Memberships\Models\Membership;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Profil resmi: yalnızca bu firmanın üyeleri, bu firmadaki başka üyelerin resmini görebilir. */
class AvatarController
{
    public function show(Request $request, int $user): Response
    {
        // Membership global scope + RLS: yalnızca bu firmanın üyeleri bulunur
        abort_unless(Membership::where('user_id', $user)->exists(), 404);

        $target = User::find($user);
        $bytes = $target ? Avatars::contents($target) : null;
        abort_if($bytes === null, 404);

        return response($bytes, 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
