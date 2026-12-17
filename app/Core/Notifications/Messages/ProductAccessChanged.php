<?php

namespace App\Core\Notifications\Messages;

use App\Core\Notifications\OrganizationNotification;
use App\Core\Organizations\Models\Organization;

class ProductAccessChanged extends OrganizationNotification
{
    /** @param string[] $products erişimi olan ürünlerin adları */
    public function __construct(Organization $organization, private array $products, private string $byName)
    {
        parent::__construct($organization);
    }

    public function title(): string
    {
        return 'Ürün erişiminiz güncellendi';
    }

    public function body(): string
    {
        return $this->products === []
            ? $this->byName.' ürün erişimlerinizi kaldırdı.'
            : $this->byName.' ürün erişimlerinizi güncelledi. Erişiminiz olan ürünler: '.implode(', ', $this->products).'.';
    }
}
