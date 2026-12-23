<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmHoliday;

/** Resmi tatiller: izin günü hesabında sayılmaz. Görmek izin görüntüleme, eklemek düzenleme, silmek silme yetkisi ister. */
class HolidayController
{
    use AuthorizesHrm;

    /** Her yıl aynı tarihe düşen resmi tatiller (dini bayramlar her yıl elle girilir). */
    private const FIXED = [
        '01-01' => 'Yılbaşı',
        '04-23' => 'Ulusal Egemenlik ve Çocuk Bayramı',
        '05-01' => 'Emek ve Dayanışma Günü',
        '05-19' => 'Atatürk’ü Anma, Gençlik ve Spor Bayramı',
        '07-15' => 'Demokrasi ve Millî Birlik Günü',
        '08-30' => 'Zafer Bayramı',
        '10-29' => 'Cumhuriyet Bayramı',
    ];

    public function __construct(private CurrentOrganization $current, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $year = (int) $request->query('yil', now()->year);
        $year = ($year >= 2000 && $year <= 2100) ? $year : (int) now()->year;

        return view('hrm::izin.holidays', [
            'year' => $year,
            'holidays' => HrmHoliday::whereBetween('date', ["{$year}-01-01", "{$year}-12-31"])->orderBy('date')->get(),
            'canEdit' => app(\Modules\Hrm\Support\HrmAccess::class)->can('izin.update'),
            'canDelete' => app(\Modules\Hrm\Support\HrmAccess::class)->can('izin.delete'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->allow($request, 'izin.update');

        $data = $request->validate([
            'date' => ['required', 'date', Rule::unique('hrm_holidays', 'date')->where('organization_id', $this->current->id())],
            'name' => ['required', 'string', 'max:100'],
        ], ['date.unique' => 'Bu tarih zaten tatil olarak kayıtlı.', 'date.required' => 'Tarih gerekli.', 'name.required' => 'Tatil adı gerekli.']);

        $holiday = HrmHoliday::create(['date' => $data['date'], 'name' => trim($data['name'])]);
        $this->log("{$holiday->date->format('d.m.Y')} tarihi “{$holiday->name}” resmi tatil olarak eklendi.", $holiday);

        return redirect()->route('hrm.izin.holidays.index', ['yil' => $holiday->date->year])->with('status', 'Tatil eklendi.');
    }

    public function fixed(Request $request): RedirectResponse
    {
        $this->allow($request, 'izin.update');

        $year = (int) $request->validate(['year' => ['required', 'integer', 'min:2000', 'max:2100']])['year'];
        $added = 0;

        foreach (self::FIXED as $monthDay => $name) {
            $date = "{$year}-{$monthDay}";
            if (! HrmHoliday::whereDate('date', $date)->exists()) {
                HrmHoliday::create(['date' => $date, 'name' => $name]);
                $added++;
            }
        }

        $this->log("{$year} yılı için sabit tarihli resmi tatiller eklendi ({$added} kayıt).", null);

        return redirect()->route('hrm.izin.holidays.index', ['yil' => $year])->with('status', "{$added} sabit tarihli tatil eklendi. Dini bayramları elle ekleyin.");
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'izin.delete');

        $holiday = HrmHoliday::findOrFail($id);
        $year = $holiday->date->year;
        $this->log("{$holiday->date->format('d.m.Y')} “{$holiday->name}” resmi tatili silindi.", null);
        $holiday->delete();

        return redirect()->route('hrm.izin.holidays.index', ['yil' => $year])->with('status', 'Tatil silindi.');
    }

    private function log(string $description, ?HrmHoliday $subject): void
    {
        $this->audit->tenant('hrm.leave_changed', $description, $subject, ['tur' => 'resmi tatil']);
    }
}
