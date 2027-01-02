<?php

namespace Modules\Crm\Support;

use App\Core\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Liste filtrelerine göre CSV / Excel dışa aktarma. Kullanıcı yalnızca görebildiği kayıtları alır
 * (sorgu zaten CrmAccess::scope ile sınırlıdır). Hücreler formül çalıştırmayacak şekilde temizlenir.
 */
class Exporter
{
    public const LIMIT = 20000;

    public const ENTITIES = [
        'companies' => 'Şirketler', 'contacts' => 'Kişiler', 'leads' => 'Potansiyeller', 'opportunities' => 'Fırsatlar',
    ];

    public function __construct(private AuditLogger $audit) {}

    public function header(string $entity): array
    {
        return match ($entity) {
            'companies' => ['Şirket Adı', 'Kategori', 'Sektör', 'Web Sitesi', 'Telefon', 'E-posta', 'Ülke', 'Şehir', 'Adres', 'Sorumlu', 'Etiketler', 'Notlar', 'Oluşturulma'],
            'contacts' => ['Ad', 'Soyad', 'Şirket', 'Unvan', 'E-posta', 'Telefon', 'Alternatif İletişim', 'Ülke', 'Şehir', 'Adres', 'Sorumlu', 'Etiketler', 'Notlar', 'Oluşturulma'],
            'leads' => ['Ad', 'Soyad', 'Şirket', 'E-posta', 'Telefon', 'Kaynak', 'Durum', 'İlgilenilen Ürün/Hizmet', 'Son İletişim', 'Sonraki Takip', 'Sorumlu', 'Etiketler', 'Notlar', 'Oluşturulma'],
            'opportunities' => ['Fırsat Adı', 'Satış Hattı', 'Aşama', 'Tutar', 'Para Birimi', 'Tahmini Kapanış', 'Olasılık', 'Şirket', 'Kişi', 'Kaynak', 'Sorumlu', 'Notlar', 'Oluşturulma'],
        };
    }

    private function with(string $entity): array
    {
        return match ($entity) {
            'companies' => ['category:id,name', 'sector:id,name', 'owner.user:id,name'],
            'contacts' => ['company:id,name', 'owner.user:id,name'],
            'leads' => ['source:id,name', 'status:id,name', 'owner.user:id,name'],
            'opportunities' => ['pipeline:id,name', 'stage:id,name', 'company:id,name', 'contact:id,first_name,last_name', 'source:id,name', 'owner.user:id,name'],
        };
    }

    private function row(string $entity, $r): array
    {
        $date = fn ($d) => $d?->format('d.m.Y');
        $stamp = fn ($d) => $d?->copy()->timezone('Europe/Istanbul')->format('d.m.Y H:i');
        $labels = fn ($l) => is_array($l) ? implode(', ', $l) : '';

        return match ($entity) {
            'companies' => [$r->name, $r->category?->name, $r->sector?->name, $r->website, $r->phone, $r->email, $r->country, $r->city, $r->address, $r->owner?->user?->name, $labels($r->labels), $r->notes, $stamp($r->created_at)],
            'contacts' => [$r->first_name, $r->last_name, $r->company?->name, $r->position, $r->email, $r->phone, $r->alt_contact, $r->country, $r->city, $r->address, $r->owner?->user?->name, $labels($r->labels), $r->notes, $stamp($r->created_at)],
            'leads' => [$r->first_name, $r->last_name, $r->company_name, $r->email, $r->phone, $r->source?->name, $r->status?->name, $r->interest, $date($r->last_contact_on), $date($r->next_follow_up_on), $r->owner?->user?->name, $labels($r->labels), $r->notes, $stamp($r->created_at)],
            'opportunities' => [$r->name, $r->pipeline?->name, $r->stage?->name, $r->amount === null ? '' : number_format((float) $r->amount, 2, '.', ''), $r->currency, $date($r->expected_close_date), $r->probability, $r->company?->name, trim(($r->contact?->first_name ?? '').' '.($r->contact?->last_name ?? '')), $r->source?->name, $r->owner?->user?->name, $r->notes, $stamp($r->created_at)],
        };
    }

    public function download(string $entity, Builder $query, Request $request): Response
    {
        $format = $request->query('bicim') === 'xlsx' ? 'xlsx' : 'csv';
        $label = self::ENTITIES[$entity];
        $rows = (function () use ($entity, $query) {
            foreach ($query->with($this->with($entity))->limit(self::LIMIT)->get() as $r) {
                yield $this->row($entity, $r);
            }
        })();
        $rows = iterator_to_array($rows, false);
        $name = $entity.'-'.now('Europe/Istanbul')->format('Y-m-d');

        $this->audit->tenant('crm.export', "{$label} dışa aktarıldı ({$format}, ".count($rows).' kayıt).', null, ['tur' => $entity, 'adet' => count($rows)]);

        if ($format === 'xlsx') {
            $path = Spreadsheet::xlsx($this->header($entity), $rows);

            return response()->download($path, $name.'.xlsx', ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])->deleteFileAfterSend(true);
        }

        return response(Spreadsheet::csv($this->header($entity), $rows), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="'.$name.'.csv"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
