<?php

namespace App\Http\Resources;

use App\Enums\ApplicationDocumentType;
use App\Models\EvaluationCriterion;
use App\Models\Vacancy;
use App\Services\Screening\FilterCriteria;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Vacancy
 */
class VacancyResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    /**
     * @return array<string, mixed>
     */
    private function filterSummary(): array
    {
        $criteria = FilterCriteria::fromArray($this->filter_criteria);

        return [
            'criteria' => $criteria->isEmpty() ? null : $criteria->toArray(),
            'description' => $criteria->describe(),
            'required_documents' => array_map(fn (ApplicationDocumentType $type) => $type->present(), $criteria->requiredDocuments),
            'version' => (int) $this->filter_version,
        ];
    }

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'code' => $this->code,
            'title' => $this->title,
            // Fase 2B (R-05, R-07): area of the vacancy (for inherited vacancies, the one of their job request).
            'area' => $this->area,
            'is_direct' => $this->isDirect(),
            'summary' => $this->summary,
            'location' => $this->location,
            'contract_type' => $this->contract_type->present(),
            'positions' => $this->positions,
            'opens_at' => $this->opens_at?->toDateString(),
            'closes_at' => $this->closes_at?->toDateString(),
            // GAP-01: plazo objetivo de cierre del proceso.
            'target_completion_at' => $this->target_completion_at?->toIso8601String(),
            'status' => $this->status->present(),
            'published_at' => $this->published_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'reception_closed_at' => $this->reception_closed_at?->toIso8601String(),
            // Lote funcional (R-18): minimum filter criteria of the call. They are requirements of the call, public like
            // its profile; the result of each application is internal to RR. HH. and never goes here.
            'filter' => $this->filterSummary(),
            'closure_type' => $this->closure_type?->present(),
            'closure_notes' => $this->closure_notes,
            'accepts_applications' => $this->acceptsApplications(),
            'application_deadline_passed' => $this->applicationDeadlinePassed(),
            'organization' => $this->whenLoaded('organization', fn () => ['id' => $this->organization->id, 'name' => $this->organization->name]),
            'job_request' => $this->whenLoaded('jobRequest', fn () => [
                'id' => $this->jobRequest->id,
                'code' => $this->jobRequest->code,
                'area' => $this->jobRequest->area,
                'headcount' => $this->jobRequest->headcount,
            ]),
            'profile' => $this->whenLoaded('profile', fn () => $this->profile?->only(['education', 'experience', 'functions', 'competencies'])),
            'criteria' => $this->whenLoaded('criteria', fn () => $this->criteria->map(fn (EvaluationCriterion $criterion) => [
                'id' => $criterion->id,
                'name' => $criterion->name,
                'stage' => $criterion->stage->present(),
                'weight' => $criterion->weight,
                'min_score' => $criterion->min_score,
                'max_score' => $criterion->max_score,
            ])->all()),
            'applications_count' => $this->whenCounted('applications'),
        ];
    }
}
