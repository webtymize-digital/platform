<?php

namespace App\Core\Permissions;

use App\Core\Permissions\Models\ProductAccess;
use App\Core\Subscriptions\Entitlements;
use App\Core\Tenancy\CurrentOrganization;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ürün sayfalarını korur. Kullanım: ->middleware(EnsureProductAccess::class.':crm')
 * Firmanın aboneliğinde ürün yoksa / süresi dolduysa ya da kullanıcının erişimi yoksa 403.
 * Kullanıcının ürün rolü isteğe "product_role" olarak eklenir.
 */
class EnsureProductAccess
{
    public function __construct(private CurrentOrganization $current, private Entitlements $entitlements) {}

    public function handle(Request $request, Closure $next, string $product): Response
    {
        $organization = $this->current->getOrFail();
        $membership = $this->current->membership();

        abort_unless($this->entitlements->hasProduct($organization, $product), 403, 'Bu ürün çalışma alanınızın aboneliğinde yok ya da süresi dolmuş.');

        $role = $membership
            ? ProductAccess::where('membership_id', $membership->id)->where('product_key', $product)->value('role')
            : null;

        abort_if($role === null, 403, 'Bu ürüne erişiminiz yok. Çalışma alanı yöneticinizden erişim isteyebilirsiniz.');

        $request->attributes->set('product_role', $role);

        return $next($request);
    }
}
