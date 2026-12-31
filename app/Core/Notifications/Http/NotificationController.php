<?php

namespace App\Core\Notifications\Http;

use App\Core\Notifications\Models\WorkspaceNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Bildirimler: /bildirimler — kullanıcı yalnızca kendi bildirimlerini, yalnızca bu firmada görür. */
class NotificationController
{
    public function index(Request $request): View
    {
        $notifications = WorkspaceNotification::forUser($request->user('web'))->forProductHost($request->attributes->get('product_host'))
            ->latest()
            ->paginate(30);

        return view('core.notifications.index', ['notifications' => $notifications]);
    }

    public function open(Request $request, string $notification): RedirectResponse
    {
        $item = WorkspaceNotification::forUser($request->user('web'))->forProductHost($request->attributes->get('product_host'))->findOrFail($notification);
        $item->markAsRead();

        return redirect($item->safePath());
    }

    public function markAllRead(Request $request): RedirectResponse
    {
        WorkspaceNotification::forUser($request->user('web'))->forProductHost($request->attributes->get('product_host'))->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('status', 'Tüm bildirimler okundu olarak işaretlendi.');
    }
}
