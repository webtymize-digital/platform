<?php

namespace Modules\Crm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Mail\Message;
use Illuminate\Support\Facades\Mail;
use Modules\Crm\Models\Activity;
use Modules\Crm\Models\EmailTemplate;
use Modules\Crm\Models\UserPreference;
use Modules\Crm\Support\CrmAccess;
use Modules\Crm\Support\Related;

/** Bir kayıttan e-posta gönderir ve gönderileni kaydın zaman çizelgesine yazar. */
class EmailController
{
    public function __construct(private CrmAccess $access, private AuditLogger $audit, private CurrentOrganization $current) {}

    public function send(Request $request): RedirectResponse
    {
        abort_unless($this->access->canWrite(), 403);
        $v = $request->validate([
            'related_type' => ['required', 'string', 'max:20'],
            'related_id' => ['required', 'integer'],
            'to' => ['required', 'email:rfc', 'max:200'],
            'subject' => ['required', 'string', 'max:200'],
            'body' => ['required', 'string', 'max:10000'],
            'template_id' => ['nullable', 'integer'],
        ]);
        $rel = Related::find($v['related_type'], $v['related_id'], $this->access);
        abort_if($rel === null, 404);
        $back = Related::url($v['related_type'], $rel->id);

        $template = null;
        if (! empty($v['template_id'])) {
            $template = EmailTemplate::find((int) $v['template_id']);
            abort_if($template === null, 422, 'Geçersiz şablon.');
        }

        $user = $request->user();
        $organization = $this->current->getOrFail();
        $vars = $this->variables($v['related_type'], $rel, $user->name);
        $subject = $this->fill($v['subject'], $vars);
        $body = $this->fill($v['body'], $vars);

        $prefs = UserPreference::forMembership((int) $this->access->membershipId());
        $fromAddress = config('mail.from.address');
        $mailer = Mail::mailer();
        if ($prefs->hasSmtp()) {
            // Kullanıcının kendi SMTP hesabı: yalnızca bu gönderim için kurulan geçici bir gönderici
            config(['mail.mailers.crm_user' => [
                'transport' => 'smtp', 'host' => $prefs->smtp_host, 'port' => $prefs->smtp_port ?: 587,
                'encryption' => $prefs->smtp_encryption === 'ssl' ? 'ssl' : ($prefs->smtp_encryption === 'tls' ? 'tls' : null),
                'username' => $prefs->smtp_username, 'password' => $prefs->smtp_password, 'timeout' => 15,
            ]]);
            Mail::purge('crm_user');
            $mailer = Mail::mailer('crm_user');
            $fromAddress = $prefs->smtp_from ?: ($prefs->smtp_username ?: $fromAddress);
        }

        try {
            $mailer->raw($body, function (Message $m) use ($v, $subject, $user, $organization, $fromAddress) {
                $m->to($v['to'])->subject($subject)->replyTo($user->email, $user->name)
                    ->from($fromAddress, $user->name.' · '.$organization->name);
            });
            $status = 'sent';
        } catch (\Throwable $e) {
            report($e);
            $status = 'failed';
        }

        $activity = Activity::create([
            'type' => 'email', 'subject' => $subject, 'body' => $body, 'occurred_at' => now(), 'to_email' => $v['to'], 'status' => $status,
            'related_type' => $v['related_type'], 'related_id' => $rel->id, 'created_by_membership_id' => $this->access->membershipId(),
        ]);
        $this->audit->tenant($status === 'sent' ? 'crm.email.sent' : 'crm.email.failed', ($status === 'sent' ? 'E-posta gönderildi: ' : 'E-posta gönderilemedi: ').$subject, $activity);

        return $status === 'sent'
            ? redirect($back)->with('status', 'E-posta gönderildi ve kayda işlendi.')
            : redirect($back)->with('error', 'E-posta gönderilemedi. Adresi ve e-posta hesabı ayarlarınızı kontrol edin; başarısız deneme kayda işlendi.');
    }

    /** Şablonlardaki yer tutucular. */
    private function variables(string $type, $record, string $sender): array
    {
        [$first, $last, $company] = match ($type) {
            'company' => ['', '', $record->name],
            'contact' => [$record->first_name, (string) $record->last_name, (string) $record->company?->name],
            'lead' => [$record->first_name, (string) $record->last_name, (string) $record->company_name],
            'opportunity' => [(string) $record->contact?->first_name, (string) $record->contact?->last_name, (string) $record->company?->name],
        };

        return ['{ad}' => $first, '{soyad}' => $last, '{sirket}' => $company, '{gonderen}' => $sender];
    }

    private function fill(string $text, array $vars): string
    {
        return strtr($text, $vars);
    }
}
