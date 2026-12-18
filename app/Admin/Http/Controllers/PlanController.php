<?php

namespace App\Admin\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Organizations\Models\Organization;
use App\Core\Subscriptions\Models\BundlePrice;
use App\Core\Subscriptions\Models\Plan;
use App\Core\Subscriptions\Models\Product;
use App\Core\Subscriptions\Models\ProductPrice;
use App\Core\Subscriptions\Models\Subscription;
use App\Core\Tenancy\OrganizationScope;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Panel: paketler ve fiyatlar (/paketler)
 *  - Paketler: ad, kullanıcı ve depolama limiti, satış durumu
 *  - Ürün fiyatları: ürün × paket, aylık ve yıllık (KDV dahil)
 *  - Birlikte alım fiyatları: ürün kombinasyonu × paket, aylık ve yıllık (KDV dahil)
 */
class PlanController
{
    public function __construct(private AuditLogger $audit) {}

    public function index(): View
    {
        $plans = Plan::orderBy('sort')->get();
        $products = Product::orderBy('id')->get();

        $prices = ProductPrice::all()->keyBy(fn ($p) => $p->plan_id.'|'.$p->product_key);
        $bundles = BundlePrice::all()->groupBy('product_keys')
            ->map(fn ($rows) => $rows->keyBy('plan_id'))
            ->sortBy(fn ($rows, $keys) => substr_count($keys, ',').$keys);

        return view('admin.plans.index', compact('plans', 'products', 'prices', 'bundles'));
    }

    public function updatePlan(Request $request, Plan $plan): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'max_users' => ['required', 'integer', 'min:1', 'max:100000'],
            'storage_gb' => ['required', 'numeric', 'min:0.1', 'max:10000'],
            'is_active' => ['required', 'boolean'],
        ], [], ['name' => 'paket adı', 'max_users' => 'kullanıcı limiti', 'storage_gb' => 'depolama', 'is_active' => 'durum']);

        DB::transaction(function () use ($plan, $data) {
            $plan->update([
                'name' => $data['name'],
                'max_users' => $data['max_users'],
                'storage_mb' => (int) round($data['storage_gb'] * 1024),
                'is_active' => $data['is_active'],
            ]);

            // Bu pakette olan firmaların limitleri de güncellenir
            $organizationIds = Subscription::withoutGlobalScope(OrganizationScope::class)->where('plan_id', $plan->id)->pluck('organization_id');
            Organization::whereIn('id', $organizationIds)->update(['user_capacity' => $plan->max_users, 'storage_mb' => $plan->storage_mb]);
        });

        $this->audit->panel('plan.updated', 'Paketi güncelledi: '.$plan->summary(), $plan, $data);

        return back()->with('status', $plan->name.' kaydedildi. Bu paketteki firmaların limitleri de güncellendi.');
    }

    public function updatePrices(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'prices' => ['array'],
            'prices.*.*.monthly' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'prices.*.*.yearly' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
        ]);

        $planIds = Plan::pluck('id')->all();
        $productKeys = Product::pluck('key')->all();

        DB::transaction(function () use ($data, $planIds, $productKeys) {
            foreach ($data['prices'] ?? [] as $planId => $byProduct) {
                foreach ($byProduct as $key => $values) {
                    if (! in_array((int) $planId, $planIds, true) || ! in_array($key, $productKeys, true)) {
                        continue;
                    }
                    ProductPrice::updateOrCreate(
                        ['plan_id' => (int) $planId, 'product_key' => $key],
                        ['monthly_price' => $this->amount($values['monthly'] ?? null), 'yearly_price' => $this->amount($values['yearly'] ?? null)],
                    );
                }
            }
        });

        $this->audit->panel('pricing.updated', 'Ürün fiyatlarını güncelledi');

        return back()->with('status', 'Ürün fiyatları kaydedildi.');
    }

    public function storeBundle(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'products' => ['required', 'array', 'min:2'],
            'products.*' => ['string', 'exists:products,key'],
        ], ['products.min' => 'Birlikte alım için en az iki ürün seçin.', 'products.required' => 'Birlikte alım için en az iki ürün seçin.']);

        $keys = BundlePrice::normalizeKeys($data['products']);
        if (count(explode(',', $keys)) < 2) {
            throw ValidationException::withMessages(['products' => 'Birlikte alım için en az iki farklı ürün seçin.']);
        }
        if (BundlePrice::where('product_keys', $keys)->exists()) {
            throw ValidationException::withMessages(['products' => 'Bu ürün kombinasyonu zaten var.']);
        }

        foreach (Plan::pluck('id') as $planId) {
            BundlePrice::create(['plan_id' => $planId, 'product_keys' => $keys]);
        }
        $this->audit->panel('pricing.updated', 'Birlikte alım kombinasyonu ekledi: '.$keys);

        return back()->with('status', 'Kombinasyon eklendi; aşağıdan paket fiyatlarını girin.');
    }

    public function updateBundles(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'bundles' => ['array'],
            'bundles.*.*.monthly' => ['nullable', 'numeric', 'min:0', 'max:10000000'],
            'bundles.*.*.yearly' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
        ]);

        DB::transaction(function () use ($data) {
            foreach ($data['bundles'] ?? [] as $keys => $byPlan) {
                foreach ($byPlan as $planId => $values) {
                    BundlePrice::where('product_keys', $keys)->where('plan_id', (int) $planId)->update([
                        'monthly_price' => $this->amount($values['monthly'] ?? null),
                        'yearly_price' => $this->amount($values['yearly'] ?? null),
                    ]);
                }
            }
        });

        $this->audit->panel('pricing.updated', 'Birlikte alım fiyatlarını güncelledi');

        return back()->with('status', 'Birlikte alım fiyatları kaydedildi.');
    }

    public function destroyBundle(Request $request): RedirectResponse
    {
        $keys = (string) $request->validate(['product_keys' => ['required', 'string', 'max:200']])['product_keys'];
        BundlePrice::where('product_keys', $keys)->delete();
        $this->audit->panel('pricing.updated', 'Birlikte alım kombinasyonunu sildi: '.$keys);

        return back()->with('status', 'Kombinasyon silindi.');
    }

    private function amount(mixed $value): ?float
    {
        return $value === null || $value === '' ? null : round((float) $value, 2);
    }
}
