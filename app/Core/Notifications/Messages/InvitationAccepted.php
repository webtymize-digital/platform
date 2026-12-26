<?php

namespace App\Core\Notifications\Messages;

use App\Core\Notifications\OrganizationNotification;
use App\Core\Organizations\Models\Organization;

class InvitationAccepted extends OrganizationNotification
{
    public function __construct(Organization $organization, private string $name, private string $email)
    {
        parent::__construct($organization);
    }

    public function title(): string
    {
        return 'Davetiniz kabul edildi';
    }

    public function body(): string
    {
        // Şirketin kendi ürün adresinde (hrm.<alan adı>) çalışma alanı kavramı yoktur
        if (request()->attributes->get('product_host') === 'hrm') {
            return $this->name.' ('.$this->email.') davetinizi kabul etti ve Webtymize HRM\'e katıldı. Yetkisini Kullanıcılar sayfasından verebilirsiniz.';
        }

        return $this->name.' ('.$this->email.') davetinizi kabul etti ve çalışma alanına katıldı. Ürün erişimlerini Kullanıcılar sayfasından verebilirsiniz.';
    }

    public function path(): string
    {
        return '/kullanicilar';
    }
}
