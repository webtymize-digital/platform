<?php

namespace App\Core\Notifications\Messages;

use App\Core\Notifications\OrganizationNotification;
use App\Core\Organizations\Models\Organization;

class RoleChanged extends OrganizationNotification
{
    public function __construct(Organization $organization, private string $roleLabel, private string $byName)
    {
        parent::__construct($organization);
    }

    public function title(): string
    {
        return 'Rolünüz değişti';
    }

    public function body(): string
    {
        return $this->organization->name.' çalışma alanındaki rolünüz '.$this->byName.' tarafından "'.$this->roleLabel.'" olarak değiştirildi.';
    }

    protected function sendsMail(): bool
    {
        return true;
    }
}
