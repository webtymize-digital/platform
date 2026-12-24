<?php

namespace Modules\Hrm\Http\Controllers;

use App\Core\Audit\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Modules\Hrm\Http\Controllers\Concerns\AuthorizesHrm;
use Modules\Hrm\Models\HrmTraining;
use Modules\Hrm\Models\HrmTrainingParticipant;
use Modules\Hrm\Models\HrmTrainingSurvey;
use Modules\Hrm\Support\EmployeeAccess;
use Modules\Hrm\Support\HrmSettings;

/**
 * Modül 9: eğitim değerlendirme anketi (özellik: anket). Yalnızca eğitime katılan personel, yalnızca kendisi, bir kez doldurur.
 * Sonuçlar eğitim sayfasında yönetime ortalama ve isimsiz yorum olarak gösterilir.
 */
class TrainingSurveyController
{
    use AuthorizesHrm;

    public function __construct(private EmployeeAccess $scope, private HrmSettings $settings, private AuditLogger $audit) {}

    public function submit(Request $request, int $id): RedirectResponse
    {
        abort_unless($this->settings->featureEnabled('egitim', 'anket'), 404);
        $this->allow($request, 'egitim.view');

        $own = $this->scope->own();
        abort_unless($own, 404);
        $training = HrmTraining::findOrFail($id);
        $participant = HrmTrainingParticipant::where('training_id', $training->id)->where('employee_id', $own->id)->first();
        abort_unless($participant, 404);

        if ($participant->attendance !== 'attended') {
            throw ValidationException::withMessages(['survey' => 'Anket yalnızca eğitime katılanlar tarafından doldurulur.']);
        }
        if (HrmTrainingSurvey::where('training_id', $training->id)->where('employee_id', $own->id)->exists()) {
            throw ValidationException::withMessages(['survey' => 'Bu eğitimin anketini zaten doldurdunuz.']);
        }

        $data = $request->validate(['content_score' => ['required', 'integer', 'between:1,5'], 'trainer_score' => ['required', 'integer', 'between:1,5'], 'comment' => ['nullable', 'string', 'max:1000']],
            ['content_score.required' => 'İçeriği puanlayın.', 'trainer_score.required' => 'Eğitmeni puanlayın.', 'content_score.between' => 'Puan 1 ile 5 arasında olmalı.', 'trainer_score.between' => 'Puan 1 ile 5 arasında olmalı.']);

        HrmTrainingSurvey::create(['training_id' => $training->id, 'employee_id' => $own->id, 'content_score' => $data['content_score'], 'trainer_score' => $data['trainer_score'], 'comment' => trim((string) ($data['comment'] ?? '')) ?: null]);
        $this->audit->tenant('hrm.employee_changed', "“{$training->title}” eğitimi için anket dolduruldu.", $training, ['tur' => 'egitim_anketi']);

        return back()->with('status', 'Anket gönderildi, teşekkürler.');
    }
}
