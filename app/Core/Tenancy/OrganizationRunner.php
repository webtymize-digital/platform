<?php

namespace App\Core\Tenancy;

use App\Core\Organizations\Models\Organization;
use Closure;
use Throwable;

/**
 * Zamanlanmış görevler ve komutlar için: bir işi firma firma, her birinin kendi bağlamında çalıştırır.
 *
 *   app(OrganizationRunner::class)->forEachActive(function (Organization $org) {
 *       // burada yalnızca $org'un verisi görünür (global scope + RLS)
 *   });
 *
 * Bir firmada hata olursa raporlanır ve diğer firmalarla devam edilir.
 */
class OrganizationRunner
{
    public function __construct(private CurrentOrganization $current, private DatabaseContext $database) {}

    /** @return array<int, Throwable> firma id'sine göre oluşan hatalar */
    public function forEachActive(Closure $callback): array
    {
        $errors = [];

        Organization::where('status', Organization::STATUS_ACTIVE)->chunkById(100, function ($organizations) use ($callback, &$errors) {
            foreach ($organizations as $organization) {
                try {
                    $this->run($organization, $callback);
                } catch (Throwable $e) {
                    report($e);
                    $errors[$organization->id] = $e;
                }
            }
        });

        return $errors;
    }

    /**
     * Tek firma için çalıştırır. Önceden bir firma bağlamı varsa (ör. web isteği içinde senkron çalışan iş)
     * iş bitince o bağlam aynen geri kurulur.
     */
    public function run(Organization $organization, Closure $callback): mixed
    {
        $previous = $this->current->get();
        $previousMembership = $this->current->membership();

        $this->current->set($organization);
        $this->database->enter($organization->id);

        try {
            return $callback($organization);
        } finally {
            $this->database->leave();
            $this->current->clear();

            if ($previous) {
                $this->current->set($previous);
                if ($previousMembership) {
                    $this->current->setMembership($previousMembership);
                }
                $this->database->enter($previous->id);
            }
        }
    }
}
