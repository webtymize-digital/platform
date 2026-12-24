<?php

namespace App\Core\Http;

use App\Core\Subscriptions\Entitlements;
use App\Core\Subscriptions\Models\Product;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Firma ana sayfası: firmanın ürünleri ve kullanıcının erişimi olanlar. Ürün adresinde doğrudan ürüne yönlendirir. */
class WorkspaceHomeController
{
    public function __invoke(Request $request, CurrentOrganization $current, Entitlements $entitlements): View|RedirectResponse
    {
        $organization = $current->getOrFail();
        $membership = $current->membership();
        $access = $entitlements->accessOf($membership);

        // Ürün adresinden (hrm.<domain>) gelen, o ürüne erişimi olan kullanıcı ürün seçmeden doğrudan ürüne girer
        $productHost = $request->attributes->get('product_host');
        if ($productHost !== null && isset($access[$productHost], Product::PATHS[$productHost])) {
            return redirect(Product::PATHS[$productHost]);
        }

        return view('core.home', [
            'organization' => $organization,
            'membership' => $membership,
            'products' => $entitlements->activeProducts($organization),
            'access' => $access,
            'paths' => Product::PATHS,
        ]);
    }
}
