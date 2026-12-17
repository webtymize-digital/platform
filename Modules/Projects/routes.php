<?php

use App\Core\Subscriptions\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * Proje Yönetimi rotaları. Buradaki her rota otomatik olarak korunur:
 * yalnızca bu ürünün aboneliği olan firmalarda, ürün erişimi olan kullanıcılar görebilir.
 * Rota adları "projects." ile başlar, adresler "/projeler" ile.
 */

Route::get('/', fn (Request $request) => view('core.modules.placeholder', [
    'product' => Product::where('key', 'projects')->firstOrFail(),
    'role' => $request->attributes->get('product_role'),
]))->name('home');
