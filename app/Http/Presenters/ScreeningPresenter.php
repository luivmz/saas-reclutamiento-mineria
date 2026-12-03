<?php

namespace App\Http\Presenters;

use App\Enums\ScreeningResult;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\ApplicationScreening;
use App\Models\ScreeningReview;
use App\Models\User;
use App\Models\Vacancy;
use App\Services\Screening\FilterCriteria;
use Illuminate\Support\Facades\Gate;

/**
 * Lote funcional. Lo que ve RR. HH. en el expediente:
 * - el filtro de requisitos mínimos (R-18, R-19): resultado vigente, explicación por criterio, revisiones e historial;
 * - los documentos adjuntos (R-15, R-16), con su enlace de descarga autorizada.
 * Nunca se entrega al postulante.
 */
class ScreeningPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function for(Application $application, User $user): array
    {
        $vacancy = Vacancy::query()->withoutGlobalScopes()->findOrFail($application->vacancy_id);
        $screenings = ApplicationScreening::query()->withoutGlobalScopes()
            ->with('computedBy:id,name')
            ->where('application_id', $application->id)
            ->orderBy('id')
            ->get();
        $reviews = ScreeningReview::query()->withoutGlobalScopes()
            ->with('reviewer:id,name')
            ->where('application_id', $application->id)
            ->orderBy('id')
            ->get();
        $latest = $screenings->last();
        $latestReview = $latest === null ? null : $reviews->where('application_screening_id', $latest->id)->last();
        $canScreen = Gate::forUser($user)->allows('screen', $application);
        $criteria = FilterCriteria::fromArray($vacancy->filter_criteria);

        return [
            'criteria' => $criteria->describe(),
            'current' => $latest === null ? null : [
                'id' => $latest->id,
                'result' => ($latestReview?->result ?? $latest->result)->present(),
                'computed' => $latest->result->present(),
                'reviewed' => $latestReview !== null,
                'details' => $latest->details,
                'criteria_version' => $latest->criteria_version,
                'origin' => $latest->origin->label(),
                'computed_by' => $latest->computedBy?->name,
                'created_at' => $latest->created_at->toIso8601String(),
            ],
            'history' => $screenings->map(fn (ApplicationScreening $screening) => [
                'kind' => 'resultado',
                'id' => 's'.$screening->id,
                'result' => $screening->result->present(),
                'detail' => $screening->origin->label().' · criterios v'.$screening->criteria_version,
                'by' => $screening->computedBy?->name,
                'created_at' => $screening->created_at->toIso8601String(),
            ])->concat($reviews->map(fn (ScreeningReview $review) => [
                'kind' => 'revision',
                'id' => 'r'.$review->id,
                'result' => $review->result->present(),
                'previous' => $review->previous_result->present(),
                'detail' => $review->justification,
                'by' => $review->reviewer?->name,
                'created_at' => $review->created_at->toIso8601String(),
            ]))->sortBy('created_at')->values()->all(),
            'reviewOptions' => array_map(fn (ScreeningResult $result) => $result->present(), ScreeningResult::reviewable()),
            'can' => [
                'recalculate' => $canScreen && ! $criteria->isEmpty(),
                'review' => $canScreen && $latest !== null,
            ],
        ];
    }

    /**
     * Documents of the application, for whoever may see them (RR. HH. of the organization or the candidate owner).
     *
     * @return list<array<string, mixed>>
     */
    public function documents(Application $application): array
    {
        return ApplicationDocument::query()->withoutGlobalScopes()
            ->where('application_id', $application->id)
            ->orderBy('id')
            ->get()
            ->map(fn (ApplicationDocument $document) => [
                'id' => $document->id,
                'type' => $document->type->present(),
                'name' => $document->original_name,
                'size_kb' => (int) ceil($document->size_bytes / 1024),
                'created_at' => $document->created_at->toIso8601String(),
                'download_url' => route('application-documents.download', $document),
            ])
            ->values()
            ->all();
    }
}
