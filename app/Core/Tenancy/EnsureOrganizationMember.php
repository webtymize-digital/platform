<?php

namespace App\Core\Tenancy;

use App\Core\Authentication\Http\LoginController;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Giriş yapmış kullanıcının bu firmanın aktif üyesi olduğunu ve oturumun bu firmada
 * açıldığını doğrular. Başka firmada açılmış bir oturum burada geçersizdir.
 */
class EnsureOrganizationMember
{
    public function __construct(private CurrentOrganization $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        $organization = $this->current->getOrFail();
        $user = Auth::guard('web')->user();

        $sameOrganization = (int) $request->session()->get(LoginController::SESSION_KEY) === $organization->getKey();
        $membership = $user?->activeMembershipIn($organization);

        if (! $user || ! $sameOrganization || ! $membership) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login');
        }

        $this->current->setMembership($membership);

        return $next($request);
    }
}
