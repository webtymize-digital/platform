<?php

namespace App\Core\Tenancy;

use App\Core\Organizations\Models\Organization;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adresin alt alan adından firmayı bulur: abc.webtymize.com → "abc".
 * Firma yoksa 404, askıdaysa 403 döner; hiçbir firma verisi okunmaz.
 * Firma bulunursa istek boyunca veritabanı da o firmaya kilitlenir (RLS).
 */
class ResolveOrganization
{
    public function __construct(
        private CurrentOrganization $current,
        private DatabaseContext $database,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $subdomain = $this->subdomainOf($request->getHost());

        $organization = $subdomain === null
            ? null
            : Organization::query()->where('subdomain', $subdomain)->first();

        abort_if($organization === null, 404);
        abort_unless($organization->isActive(), 403, 'Bu çalışma alanı şu anda kullanıma kapalı.');

        $this->current->set($organization);

        // route('login') gibi adresler otomatik olarak bu firmanın alt alan adıyla üretilsin
        URL::defaults(['organization' => $organization->subdomain]);

        // Rota tanımındaki {organization} parametresi controller'lara iletilmesin
        $request->route()?->forgetParameter('organization');

        // Veritabanı oturumunu bu firmaya kilitle (RLS); istek bitince geri al
        $this->database->enter($organization->getKey());

        try {
            return $next($request);
        } finally {
            $this->database->leave();
        }
    }

    private function subdomainOf(string $host): ?string
    {
        $host = strtolower($host);
        $suffix = '.'.strtolower(config('platform.domain'));

        if (! str_ends_with($host, $suffix)) {
            return null;
        }

        $subdomain = substr($host, 0, -strlen($suffix));

        // Yalnızca tek seviye: abc.webtymize.com geçerli, x.abc.webtymize.com değil
        return ($subdomain === '' || str_contains($subdomain, '.')) ? null : $subdomain;
    }
}
