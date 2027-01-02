<?php

namespace Modules\Crm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\Crm\Models\Opportunity;
use Modules\Crm\Models\Pipeline;
use Modules\Crm\Models\Stage;
use Modules\Crm\Support\CrmAccess;
use Modules\Crm\Support\CrmDefaults;

/** Ayarlar > Satış hatları ve aşamalar (yalnızca yönetici). */
class PipelineController
{
    public function __construct(private CrmAccess $access, private AuditLogger $audit) {}

    public function index(): View
    {
        abort_unless($this->access->isAdmin(), 403);
        CrmDefaults::ensure();

        return view('crm::settings.pipelines', [
            'pipelines' => Pipeline::with('stages')->withCount('opportunities')->orderBy('position')->orderBy('id')->get(),
            'kinds' => Stage::KINDS,
            'stageCounts' => Opportunity::selectRaw('stage_id, count(*) as c')->groupBy('stage_id')->pluck('c', 'stage_id'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        abort_unless($this->access->isAdmin(), 403);
        CrmDefaults::ensure();
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $pipeline = Pipeline::create(['name' => $data['name'], 'position' => (int) Pipeline::max('position') + 1, 'is_default' => ! Pipeline::exists()]);
        $this->audit->tenant('crm.pipeline.created', "Satış hattı eklendi: {$pipeline->name}", $pipeline);

        return redirect()->route('crm.pipelines.index')->with('status', 'Satış hattı eklendi.');
    }

    public function update(Request $request, int $pipeline): RedirectResponse
    {
        abort_unless($this->access->isAdmin(), 403);
        $pipeline = Pipeline::findOrFail($pipeline);
        $data = $request->validate(['name' => ['required', 'string', 'max:120']]);
        $pipeline->update(['name' => $data['name']]);
        if ($request->boolean('is_default') && ! $pipeline->is_default) {
            Pipeline::where('id', '!=', $pipeline->id)->update(['is_default' => false]);
            $pipeline->update(['is_default' => true]);
        }
        $this->audit->tenant('crm.pipeline.updated', "Satış hattı güncellendi: {$pipeline->name}", $pipeline);

        return redirect()->route('crm.pipelines.index')->with('status', 'Kaydedildi.');
    }

    public function destroy(int $pipeline): RedirectResponse
    {
        abort_unless($this->access->isAdmin(), 403);
        $pipeline = Pipeline::findOrFail($pipeline);
        if (Pipeline::count() <= 1) {
            return back()->with('error', 'Son satış hattı silinemez.');
        }
        if ($pipeline->opportunities()->exists()) {
            return back()->with('error', 'Bu hatta bağlı fırsatlar var. Önce fırsatları başka hatta taşıyın ya da silin.');
        }
        $name = $pipeline->name;
        $wasDefault = $pipeline->is_default;
        $pipeline->delete();
        if ($wasDefault) {
            Pipeline::orderBy('position')->first()?->update(['is_default' => true]);
        }
        $this->audit->tenant('crm.pipeline.deleted', "Satış hattı silindi: {$name}");

        return redirect()->route('crm.pipelines.index')->with('status', 'Satış hattı silindi.');
    }

    public function storeStage(Request $request, int $pipeline): RedirectResponse
    {
        abort_unless($this->access->isAdmin(), 403);
        $pipeline = Pipeline::findOrFail($pipeline);
        $data = $request->validate(['name' => ['required', 'string', 'max:120'], 'kind' => ['required', 'in:'.implode(',', array_keys(Stage::KINDS))]]);
        $stage = Stage::create($data + ['pipeline_id' => $pipeline->id, 'position' => (int) $pipeline->stages()->max('position') + 1]);
        $this->audit->tenant('crm.stage.created', "Aşama eklendi: {$pipeline->name} / {$stage->name}", $stage);

        return redirect()->route('crm.pipelines.index')->with('status', 'Aşama eklendi.');
    }

    public function updateStage(Request $request, int $stage): RedirectResponse
    {
        abort_unless($this->access->isAdmin(), 403);
        $stage = Stage::findOrFail($stage);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'kind' => ['required', 'in:'.implode(',', array_keys(Stage::KINDS))],
            'position' => ['required', 'integer', 'min:1', 'max:999'],
        ]);
        $stage->update($data);
        // Aşama türü değişince o aşamadaki fırsatların kapanış zamanı da tutarlı kalır
        $stage->isClosed()
            ? Opportunity::where('stage_id', $stage->id)->whereNull('closed_at')->update(['closed_at' => now()])
            : Opportunity::where('stage_id', $stage->id)->update(['closed_at' => null]);
        $this->audit->tenant('crm.stage.updated', "Aşama güncellendi: {$stage->name}", $stage);

        return redirect()->route('crm.pipelines.index')->with('status', 'Kaydedildi.');
    }

    public function destroyStage(int $stage): RedirectResponse
    {
        abort_unless($this->access->isAdmin(), 403);
        $stage = Stage::findOrFail($stage);
        if (Stage::where('pipeline_id', $stage->pipeline_id)->count() <= 1) {
            return back()->with('error', 'Bir hattın en az bir aşaması olmalı.');
        }
        if ($stage->opportunities()->exists()) {
            return back()->with('error', 'Bu aşamada fırsat var. Önce fırsatları başka aşamaya taşıyın.');
        }
        $name = $stage->name;
        $stage->delete();
        $this->audit->tenant('crm.stage.deleted', "Aşama silindi: {$name}");

        return redirect()->route('crm.pipelines.index')->with('status', 'Aşama silindi.');
    }
}
