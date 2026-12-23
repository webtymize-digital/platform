<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use App\Core\Tenancy\CurrentOrganization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmDocument;
use Modules\Hrm\Models\HrmDocumentCategory;
use Modules\Hrm\Support\HrmAccess;

/**
 * Belge kategorileri. Yönetmek için belge düzenleme yetkisi gerekir.
 * Kategoriyi "hassas" yapmak ya da hassaslıktan çıkarmak için ayrıca "hassas belge" yetkisi gerekir
 * (yetkisiz biri hassas belgeleri sıradan kategoriye taşıyıp açığa çıkaramasın).
 */
class DocumentCategoryController
{
    use AuthorizesHrm;

    public function __construct(private CurrentOrganization $current, private HrmAccess $access, private AuditLogger $audit) {}

    public function index(Request $request): View
    {
        $this->allow($request, 'belge.update');

        return view('hrm::belge.categories', [
            'categories' => HrmDocumentCategory::orderByDesc('is_active')->orderBy('name')->get(),
            'canSensitive' => $this->access->can('alan.hassas_belge'),
            'canDelete' => $this->access->can('belge.delete'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->allow($request, 'belge.update');
        $data = $this->validated($request, null);

        if ($data['is_sensitive'] && ! $this->access->can('alan.hassas_belge')) {
            throw ValidationException::withMessages(['is_sensitive' => 'Hassas kategori oluşturmak için hassas belge yetkisi gerekir.']);
        }

        $category = HrmDocumentCategory::create($data + ['is_active' => true]);
        $this->log("“{$category->name}” belge kategorisi eklendi.", $category);

        return redirect()->route('hrm.belge.categories.index')->with('status', 'Kategori eklendi.');
    }

    public function update(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'belge.update');
        $category = HrmDocumentCategory::findOrFail($id);
        $data = $this->validated($request, $category);

        if ($data['is_sensitive'] !== $category->is_sensitive && ! $this->access->can('alan.hassas_belge')) {
            throw ValidationException::withMessages(['is_sensitive' => 'Hassaslık ayarını değiştirmek için hassas belge yetkisi gerekir.']);
        }

        $category->update($data);
        $this->log("“{$category->name}” belge kategorisi güncellendi.", $category);

        return redirect()->route('hrm.belge.categories.index')->with('status', 'Kategori güncellendi.');
    }

    public function toggle(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'belge.update');
        $category = HrmDocumentCategory::findOrFail($id);
        $category->update(['is_active' => ! $category->is_active]);
        $this->log("“{$category->name}” belge kategorisi ".($category->is_active ? 'aktif' : 'pasif').' yapıldı.', $category);

        return redirect()->route('hrm.belge.categories.index')->with('status', 'Durum güncellendi.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $this->allow($request, 'belge.delete');
        $category = HrmDocumentCategory::findOrFail($id);

        if (HrmDocument::where('category_id', $category->id)->exists()) {
            throw ValidationException::withMessages(['name' => 'Bu kategoride belge olduğu için silinemez. Silmek yerine pasif yapabilirsiniz.']);
        }

        $name = $category->name;
        $category->delete();
        $this->log("“{$name}” belge kategorisi silindi.", null);

        return redirect()->route('hrm.belge.categories.index')->with('status', 'Kategori silindi.');
    }

    private function validated(Request $request, ?HrmDocumentCategory $category): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('hrm_document_categories', 'name')->where('organization_id', $this->current->id())->ignore($category?->id)],
        ], ['name.unique' => 'Bu adla bir kategori zaten var.', 'name.required' => 'Kategori adı gerekli.']);

        return ['name' => trim($data['name']), 'is_sensitive' => $request->boolean('is_sensitive')];
    }

    private function log(string $description, ?HrmDocumentCategory $subject): void
    {
        $this->audit->tenant('hrm.document_changed', $description, $subject, ['tur' => 'belge kategorisi']);
    }
}
