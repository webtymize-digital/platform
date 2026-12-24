<?php

namespace Modules\Hrm\Notifications;

use App\Core\Notifications\OrganizationNotification;
use App\Core\Organizations\Models\Organization;

/** Eğitime atanan personele gider. */
class TrainingAssigned extends OrganizationNotification
{
    public function __construct(Organization $organization, private string $title, private string $date, private bool $mail)
    {
        parent::__construct($organization);
    }

    public function title(): string
    {
        return 'Yeni eğitim ataması';
    }

    public function body(): string
    {
        return $this->title.' – '.$this->date;
    }

    public function path(): string
    {
        return '/ik/egitim/benim';
    }

    protected function sendsMail(): bool
    {
        return $this->mail;
    }
}
