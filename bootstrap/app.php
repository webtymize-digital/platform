<?php

use App\Core\Tenancy\ResolveOrganization;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Canlıda istekler Cloudflare → Coolify (Traefik) üzerinden gelir: https ve gerçek IP bu başlıklardan okunur
        $middleware->trustProxies(at: '*');

        // Firma çözümleme, giriş kontrolünden ÖNCE çalışsın
        // (Laravel "auth" ara katmanını öne alıyor; bu satır sırayı düzeltir)
        $middleware->prependToPriorityList(Authenticate::class, ResolveOrganization::class);

        // Giriş yapmamış kullanıcı, bulunduğu firmanın kendi /giris sayfasına gitsin
        $middleware->redirectGuestsTo(fn (Request $request) => $request->getSchemeAndHttpHost().'/giris');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
