<?php

namespace App\Admin\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Subscriptions\Models\Product;
use App\Core\Subscriptions\Models\SubscriptionItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Panel: ürün kataloğu (/urunler). Ürün anahtarı (projects, crm, hrm) koda bağlı olduğu için değişmez;
 * ad ve satış durumu düzenlenir. Kapatılan ürün tüm firmalarda erişime kapanır, veri silinmez.
 */
class ProductController
{
    public function __construct(private AuditLogger $audit) {}

    public function index(): View
    {
        $counts = SubscriptionItem::withoutGlobalScopes()
            ->where('status', SubscriptionItem::STATUS_ACTIVE)
            ->selectRaw('product_key, count(*) as total')
            ->groupBy('product_key')
            ->pluck('total', 'product_key');

        return view('admin.products.index', ['products' => Product::orderBy('id')->get(), 'counts' => $counts]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'is_active' => ['required', 'boolean'],
        ], [], ['name' => 'ürün adı', 'is_active' => 'durum']);

        $product->update($data);
        $this->audit->panel('product.updated', 'Ürünü güncelledi: '.$product->name.($product->is_active ? '' : ' (kapalı)'), $product, $data);

        return back()->with('status', $product->name.' kaydedildi.');
    }
}
