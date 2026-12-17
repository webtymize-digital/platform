<?php

namespace App\Core\Notifications;

use App\Core\Organizations\Models\Organization;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Firma bildirimlerinin ortak tabanı: her bildirim bir firmaya aittir ve
 * uygulama içinde (o firmanın bildirimlerinde) görünür; istenirse e-posta da gider.
 */
abstract class OrganizationNotification extends Notification
{
    public int $organizationId;

    public function __construct(protected Organization $organization)
    {
        $this->organizationId = $organization->id;
    }

    abstract public function title(): string;

    abstract public function body(): string;

    /** Bildirime tıklayınca gidilecek firma içi yol, ör. /kullanicilar */
    public function path(): string
    {
        return '/';
    }

    /** E-posta da gönderilsin mi? */
    protected function sendsMail(): bool
    {
        return false;
    }

    public function via(object $notifiable): array
    {
        return $this->sendsMail() ? [OrganizationDatabaseChannel::class, 'mail'] : [OrganizationDatabaseChannel::class];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['title' => $this->title(), 'body' => $this->body(), 'url' => $this->path()];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->organization->name.': '.$this->title())
            ->greeting('Merhaba '.$notifiable->name.',')
            ->line($this->body())
            ->action('Çalışma alanını aç', $this->organization->url($this->path()))
            ->salutation('Webtymize');
    }
}
