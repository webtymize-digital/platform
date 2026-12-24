<?php

namespace Modules\Hrm\Notifications;

use App\Core\Notifications\OrganizationNotification;
use App\Core\Organizations\Models\Organization;

/**
 * Yeni izin talebi açıldığında onaylama yetkisi olanlara gider.
 * İzin türü yazılmaz (ör. hastalık gibi türler e-postada görünmesin); ayrıntı için ekrana yönlendirir.
 */
class LeaveRequested extends OrganizationNotification
{
    public function __construct(Organization $organization, private string $employeeName, private string $range, private bool $mail)
    {
        parent::__construct($organization);
    }

    public function title(): string
    {
        return 'Onay bekleyen izin talebi';
    }

    public function body(): string
    {
        return "{$this->employeeName} için yeni bir izin talebi açıldı ({$this->range}). Onayınız bekleniyor.";
    }

    public function path(): string
    {
        return '/ik/izin';
    }

    protected function sendsMail(): bool
    {
        return $this->mail;
    }
}
