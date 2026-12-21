<?php

namespace App\Admin\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Subscriptions\Models\Product;
use App\Core\Subscriptions\Models\SubscriptionItem;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Panel: ürün kataloğu (/urunler). Yeni ürün eklenebilir; ürün anahtarı (projects, crm, hrm, ...) bir kez
 * belirlenir ve değişmez, ad ve satış durumu düzenlenir. Kapatılan ürün tüm firmalarda erişime kapanır, veri silinmez.
 * Yeni ürünün fiyatları /paketler sayfasından girilir; ürünün uygulaması (modülü) hazır olana kadar
 * müşteri alanında "Yakında" görünür.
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

    public function store(Request $request): RedirectResponse
    {
        $request->merge(['key' => strtolower(trim((string) $request->input('key')))]);

        $data = $request->validate([
            'key' => ['required', 'string', 'regex:/^[a-z][a-z0-9-]{1,29}$/', 'unique:products,key'],
            'name' => ['required', 'string', 'max:80'],
            'is_active' => ['required', 'boolean'],
        ], [
            'key.regex' => 'Ürün anahtarı küçük harf ile başlamalı, 2-30 karakter olmalı; yalnızca a-z, rakam ve tire içerebilir.',
            'key.unique' => 'Bu ürün anahtarı zaten kullanılıyor.',
        ], ['key' => 'ürün anahtarı', 'name' => 'ürün adı', 'is_active' => 'durum']);

        $product = Product::create($data);
        $this->audit->panel('product.created', 'Ürün ekledi: '.$product->name.' ('.$product->key.')', $product, $data);

        return redirect()->route('panel.products.index')
            ->with('status', $product->name.' eklendi. Fiyatlarını Paketler sayfasından girebilirsiniz.');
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
