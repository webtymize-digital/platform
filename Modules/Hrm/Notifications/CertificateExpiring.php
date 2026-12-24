<?php

namespace Modules\Hrm\Notifications;

use App\Core\Notifications\OrganizationNotification;
use App\Core\Organizations\Models\Organization;

/** Sertifikanın süresi yaklaşırken personele ve kaydı girene gider. */
class CertificateExpiring extends OrganizationNotification
{
    public function __construct(Organization $organization, private string $certificate, private string $date, private bool $mail)
    {
        parent::__construct($organization);
    }

    public function title(): string
    {
        return 'Sertifika yenileme hatırlatması';
    }

    public function body(): string
    {
        return $this->certificate.' – geçerlilik sonu '.$this->date;
    }

    public function path(): string
    {
        return '/ik/egitim/sertifikalar';
    }

    protected function sendsMail(): bool
    {
        return $this->mail;
    }
}
