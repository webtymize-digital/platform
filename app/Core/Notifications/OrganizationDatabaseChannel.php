<?php

namespace App\Core\Notifications;

use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;

/** Laravel'in veritabanı kanalı + bildirimin ait olduğu firma (organization_id). */
class OrganizationDatabaseChannel extends DatabaseChannel
{
    protected function buildPayload($notifiable, Notification $notification)
    {
        return parent::buildPayload($notifiable, $notification) + [
            'organization_id' => $notification->organizationId,
        ];
    }
}
