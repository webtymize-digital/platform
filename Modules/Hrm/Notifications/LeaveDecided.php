<?php

namespace Modules\Hrm\Notifications;

use App\Core\Notifications\OrganizationNotification;
use App\Core\Organizations\Models\Organization;

/** İzin talebi sonuçlandığında talebi açan kullanıcıya gider. */
class LeaveDecided extends OrganizationNotification
{
    public function __construct(Organization $organization, private bool $approved, private string $typeName, private string $range, private bool $mail)
    {
        parent::__construct($organization);
    }

    public function title(): string
    {
        return $this->approved ? 'İzin talebiniz onaylandı' : 'İzin talebiniz reddedildi';
    }

    public function body(): string
    {
        return "{$this->typeName} talebiniz ({$this->range}) ".($this->approved ? 'onaylandı.' : 'reddedildi.');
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
