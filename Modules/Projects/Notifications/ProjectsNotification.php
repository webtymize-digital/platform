<?php

namespace Modules\Projects\Notifications;

use App\Core\Notifications\OrganizationNotification;
use App\Core\Organizations\Models\Organization;

/** Projects bildirimlerinin ortak tabanı: başlık, metin, yol ve (tercihe göre) e-posta. */
class ProjectsNotification extends OrganizationNotification
{
    public function __construct(Organization $organization, private string $title, private string $body, private string $path, private bool $mail = false)
    {
        parent::__construct($organization);
    }

    public function title(): string
    {
        return $this->title;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function path(): string
    {
        return $this->path;
    }

    protected function sendsMail(): bool
    {
        return $this->mail;
    }
}
