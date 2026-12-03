<?php

namespace App\Http\Requests\Applications;

use App\Enums\CriterionStage;
use App\Models\EvaluationCriterion;
use App\Services\Assessments\ScoreSheetValidator;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Fase 2B (R-20): scores of the initial evaluation, one per criterion of the «evaluación» stage of the vacancy, with
 * the same range rules as the inherited score sheets (ScoreSheetValidator).
 */
class InitialEvaluationScoresRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('evaluateInitially', $this->route('application'));
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'scores' => ['required', 'array'],
            'scores.*' => ['array'],
            'scores.*.score' => ['required', 'numeric'],
            'scores.*.comment' => ['nullable', 'string', 'max:500'],
            'observations' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $scores = $this->input('scores');

                if (! is_array($scores)) {
                    return;
                }

                $definitions = EvaluationCriterion::definitionsFor($this->route('application')->vacancy_id, CriterionStage::Evaluation);
                $values = array_map(fn ($entry) => is_array($entry) ? ($entry['score'] ?? null) : null, $scores);

                foreach (app(ScoreSheetValidator::class)->validate($definitions, $values) as $criterionId => $message) {
                    $key = "scores.{$criterionId}.score";

                    if (! $validator->errors()->has($key)) {
                        $validator->errors()->add($key, $message);
                    }
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'scores' => 'puntajes',
            'scores.*.score' => 'puntaje',
            'scores.*.comment' => 'comentario',
            'observations' => 'observaciones',
        ];
    }
}
