<?php

namespace Modules\Hrm\Notifications;

use App\Core\Notifications\OrganizationNotification;
use App\Core\Organizations\Models\Organization;

/** Yeni duyuru yayınlandığında hedef kullanıcılara gider. */
class Announced extends OrganizationNotification
{
    public function __construct(Organization $organization, private string $announcementTitle, private bool $mail)
    {
        parent::__construct($organization);
    }

    public function title(): string
    {
        return 'Yeni duyuru';
    }

    public function body(): string
    {
        return $this->announcementTitle;
    }

    public function path(): string
    {
        return '/ik/bildirim';
    }

    protected function sendsMail(): bool
    {
        return $this->mail;
    }
}
