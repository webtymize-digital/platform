<?php

namespace App\Core\Audit;

use App\Core\Audit\Models\AuditLog;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * İşlem kaydı yazar.
 *   tenant(): firma içindeki işlemler (aktif firma ve giriş yapan kullanıcıyla)
 *   panel():  yönetim paneli işlemleri (organization_id boş; firmalara görünmez)
 */
class AuditLogger
{
    public function __construct(private CurrentOrganization $current) {}

    public function tenant(string $action, string $description, ?Model $subject = null, array $details = [], ?object $actor = null): AuditLog
    {
        $actor ??= Auth::guard('web')->user();

        return $this->write([
            'organization_id' => $this->current->getOrFail()->id,
            'actor_type' => $actor ? 'user' : 'system',
            'actor_id' => $actor?->id,
            'actor_name' => $actor?->name,
        ], $action, $description, $subject, $details);
    }

    public function panel(string $action, string $description, ?Model $subject = null, array $details = []): AuditLog
    {
        $admin = Auth::guard('admin')->user();

        return $this->write([
            'organization_id' => null,
            'actor_type' => $admin ? 'admin' : 'system',
            'actor_id' => $admin?->id,
            'actor_name' => $admin?->name,
        ], $action, $description, $subject, $details);
    }

    private function write(array $who, string $action, string $description, ?Model $subject, array $details): AuditLog
    {
        return AuditLog::create($who + [
            'action' => $action,
            'description' => mb_substr($description, 0, 500),
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'ip' => request()?->ip(),
            'details' => $details ?: null,
        ]);
    }
}
