<?php

namespace App\Core\Http;

use App\Core\Subscriptions\Entitlements;
use App\Core\Subscriptions\Models\Product;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\View\View;

/** Firma ana sayfası: firmanın ürünleri ve kullanıcının erişimi olanlar. */
class WorkspaceHomeController
{
    public function __invoke(CurrentOrganization $current, Entitlements $entitlements): View
    {
        $organization = $current->getOrFail();
        $membership = $current->membership();

        return view('core.home', [
            'organization' => $organization,
            'membership' => $membership,
            'products' => $entitlements->activeProducts($organization),
            'access' => $entitlements->accessOf($membership),
            'paths' => Product::PATHS,
        ]);
    }
}
