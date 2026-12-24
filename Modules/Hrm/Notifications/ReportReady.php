<?php

namespace Modules\Hrm\Notifications;

use App\Core\Notifications\OrganizationNotification;
use App\Core\Organizations\Models\Organization;

/** Zamanlanmış rapor hatırlatması. İçinde veri yok, yalnızca bağlantı: rapor, açan kişinin yetkisiyle hesaplanır. */
class ReportReady extends OrganizationNotification
{
    public function __construct(Organization $organization, private string $name, private int $reportId, private bool $mail)
    {
        parent::__construct($organization);
    }

    public function title(): string
    {
        return 'Rapor hazır';
    }

    public function body(): string
    {
        return $this->name;
    }

    public function path(): string
    {
        return '/ik/rapor/kayitli/'.$this->reportId;
    }

    protected function sendsMail(): bool
    {
        return $this->mail;
    }
}
