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

        try {
            Mail::raw($body, function (Message $m) use ($v, $subject, $user, $organization) {
                $m->to($v['to'])->subject($subject)->replyTo($user->email, $user->name)
                    ->from(config('mail.from.address'), $user->name.' · '.$organization->name);
            });
        } catch (\Throwable $e) {
            report($e);

            return redirect($back)->withInput()->with('error', 'E-posta gönderilemedi. Adresi kontrol edip tekrar deneyin; sorun sürerse yöneticiye bildirin.');
        }

        $activity = Activity::create([
            'type' => 'email', 'subject' => $subject, 'body' => $body, 'occurred_at' => now(), 'to_email' => $v['to'],
            'related_type' => $v['related_type'], 'related_id' => $rel->id, 'created_by_membership_id' => $this->access->membershipId(),
        ]);
        $this->audit->tenant('crm.email.sent', "E-posta gönderildi: {$subject}", $activity);

        return redirect($back)->with('status', 'E-posta gönderildi ve kayda işlendi.');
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
