<?php

namespace Modules\Hrm\Notifications;

use App\Core\Notifications\OrganizationNotification;
use App\Core\Organizations\Models\Organization;

/** Yaklaşan görüşme hatırlatması: görüşmeciye ve planlayana gider. Aday adı içermez, yalnızca ilan ve saat. */
class InterviewReminder extends OrganizationNotification
{
    public function __construct(Organization $organization, private string $when, private string $posting, private bool $mail)
    {
        parent::__construct($organization);
    }

    public function title(): string
    {
        return 'Yaklaşan görüşme';
    }

    public function body(): string
    {
        return $this->when.' – '.$this->posting;
    }

    public function path(): string
    {
        return '/ik/ise-alim/gorusmeler';
    }

    protected function sendsMail(): bool
    {
        return $this->mail;
    }
}
