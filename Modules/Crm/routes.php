<?php

use App\Core\Subscriptions\Models\Product;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
 * CRM rotaları. Buradaki her rota otomatik olarak korunur:
 * yalnızca bu ürünün aboneliği olan firmalarda, ürün erişimi olan kullanıcılar görebilir.
 * Rota adları "crm." ile başlar, adresler "/crm" ile.
 */

Route::get('/', fn (Request $request) => view('core.modules.placeholder', [
    'product' => Product::where('key', 'crm')->firstOrFail(),
    'role' => $request->attributes->get('product_role'),
]))->name('home');
