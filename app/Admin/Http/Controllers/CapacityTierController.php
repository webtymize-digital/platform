<?php

namespace App\Admin\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Subscriptions\Models\CapacityTier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** Panel: kapasite paketleri ve fiyatları (/kapasite-paketleri). */
class CapacityTierController
{
    public function __construct(private AuditLogger $audit) {}

    public function index(): View
    {
        return view('admin.capacity.index', ['tiers' => CapacityTier::orderBy('min_users')->get()]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request);
        $tier = CapacityTier::create($data + ['is_active' => true]);
        $this->audit->panel('capacity_tier.created', 'Kapasite paketi ekledi: '.$tier->label(), $tier, $data);

        return back()->with('status', 'Paket eklendi: '.$tier->label());
    }

    public function update(Request $request, CapacityTier $tier): RedirectResponse
    {
        $data = $this->validated($request, $tier);
        $tier->update($data);
        $this->audit->panel('capacity_tier.updated', 'Kapasite paketini güncelledi: '.$tier->label(), $tier, $data);

        return back()->with('status', 'Paket güncellendi: '.$tier->label());
    }

    public function toggle(CapacityTier $tier): RedirectResponse
    {
        if (! $tier->is_active) {
            $this->assertNoOverlap($tier->min_users, $tier->max_users, $tier->id);
        }

        $tier->update(['is_active' => ! $tier->is_active]);
        $this->audit->panel('capacity_tier.updated', 'Kapasite paketini '.($tier->is_active ? 'açtı' : 'kapattı').': '.$tier->label(), $tier);

        return back()->with('status', $tier->label().' '.($tier->is_active ? 'satışa açıldı.' : 'satıştan kaldırıldı; mevcut abonelikler etkilenmez.'));
    }

    private function validated(Request $request, ?CapacityTier $tier = null): array
    {
        $data = $request->validate([
            'min_users' => ['required', 'integer', 'min:1', 'max:100000'],
            'max_users' => ['required', 'integer', 'gte:min_users', 'max:100000'],
            'monthly_price' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'yearly_price' => ['required', 'numeric', 'min:0', 'max:100000000'],
        ], [
            'max_users.gte' => 'Üst sınır alt sınırdan küçük olamaz.',
        ], ['min_users' => 'alt sınır', 'max_users' => 'üst sınır', 'monthly_price' => 'aylık fiyat', 'yearly_price' => 'yıllık fiyat']);

        if (! $tier || $tier->is_active) {
            $this->assertNoOverlap((int) $data['min_users'], (int) $data['max_users'], $tier?->id);
        }

        return $data;
    }

    /** Satıştaki paketlerin aralıkları çakışamaz (ör. 1–5 ve 4–10 birlikte olamaz). */
    private function assertNoOverlap(int $min, int $max, ?int $ignoreId): void
    {
        $overlap = CapacityTier::where('is_active', true)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->where('min_users', '<=', $max)
            ->where('max_users', '>=', $min)
            ->first();

        if ($overlap) {
            throw ValidationException::withMessages(['min_users' => 'Bu aralık satıştaki '.$overlap->label().' paketiyle çakışıyor.']);
        }
    }
}
