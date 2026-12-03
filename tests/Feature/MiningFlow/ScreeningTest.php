<?php

namespace Tests\Feature\MiningFlow;

use App\Enums\ApplicationStatus;
use App\Enums\EducationLevel;
use App\Enums\ScreeningResult;
use App\Models\Application;
use App\Models\ApplicationScreening;
use App\Models\CandidateProfile;
use App\Models\Organization;
use App\Models\ScreeningReview;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\BuildsMiningScenario;
use Tests\Concerns\UsesMiningFlow;
use Tests\TestCase;

/**
 * Lote funcional (R-18, R-19): filtro determinista de requisitos mínimos y revisión manual.
 *
 * Criterios de ejemplo de la vacante (no aprobados por El Castor): formación mínima «Técnico», 2 años de experiencia y
 * el certificado de estudios como documento obligatorio.
 */
class ScreeningTest extends TestCase
{
    use BuildsMiningScenario, RefreshDatabase, UsesMiningFlow;

    private Organization $organization;

    private User $hr;

    private Vacancy $vacancy;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->organization = Organization::factory()->create();
        $this->hr = User::factory()->hr($this->organization)->create();
        $this->vacancy = $this->miningVacancy($this->organization, [
            'filter_criteria' => [
                'education_min' => EducationLevel::Technical->value,
                'experience_min_years' => 2,
                'required_documents' => ['certificado_estudios'],
            ],
            'filter_version' => 1,
        ]);
    }

    private function candidate(EducationLevel $education, int $years): User
    {
        return User::factory()->candidate()
            ->has(CandidateProfile::factory()->withCv()->state(['education_level' => $education, 'years_of_experience' => $years]), 'candidateProfile')
            ->create();
    }

    private function applyAs(User $candidate, bool $withCertificate): Application
    {
        $this->actingAs($candidate)
            ->post(route('jobs.apply', $this->vacancy), $withCertificate
                ? ['documentos' => ['certificado_estudios' => UploadedFile::fake()->create('certificado.pdf', 120, 'application/pdf')]]
                : [])
            ->assertSessionHasNoErrors();

        return Application::query()->withoutGlobalScopes()->where('candidate_id', $candidate->id)->sole();
    }

    /**
     * Conjunto de prueba de R-18: cada caso con el resultado esperado.
     *
     * @return array<string, array{EducationLevel, int, bool, ScreeningResult}>
     */
    public static function expectations(): array
    {
        return [
            'cumple todo' => [EducationLevel::Technical, 2, true, ScreeningResult::Apt],
            'supera la formación y la experiencia' => [EducationLevel::Graduate, 8, true, ScreeningResult::Apt],
            'formación inferior' => [EducationLevel::Secondary, 5, true, ScreeningResult::NotApt],
            'experiencia inferior' => [EducationLevel::Bachelor, 1, true, ScreeningResult::NotApt],
            'sin el documento obligatorio' => [EducationLevel::Technical, 3, false, ScreeningResult::InsufficientData],
            'incumple aunque falte el documento' => [EducationLevel::Secondary, 0, false, ScreeningResult::NotApt],
        ];
    }

    #[DataProvider('expectations')]
    public function test_each_case_of_the_test_set_gets_its_expected_result(EducationLevel $education, int $years, bool $certificate, ScreeningResult $expected): void
    {
        $application = $this->applyAs($this->candidate($education, $years), $certificate);

        $screening = ApplicationScreening::query()->withoutGlobalScopes()->where('application_id', $application->id)->sole();
        $this->assertSame($expected, $screening->result);
        $this->assertSame(1, $screening->criteria_version);
        // jsonb normalizes the key order: compare the contents.
        $this->assertEquals($this->vacancy->filter_criteria, $screening->criteria);
        $this->assertCount(3, $screening->details);
        // The result is separate from the stage: nothing moves the application.
        $this->assertSame(ApplicationStatus::Submitted, $application->fresh()->status);
    }

    public function test_the_explanation_says_what_is_met_unmet_or_unknown(): void
    {
        $application = $this->applyAs($this->candidate(EducationLevel::Secondary, 4), false);
        $details = collect(ApplicationScreening::query()->withoutGlobalScopes()->where('application_id', $application->id)->sole()->details)
            ->keyBy('key');

        $this->assertSame('no_cumple', $details['education_min']['outcome']);
        $this->assertSame('Técnico', $details['education_min']['expected']);
        $this->assertSame('Secundaria completa', $details['education_min']['actual']);
        $this->assertSame('cumple', $details['experience_min_years']['outcome']);
        $this->assertSame('sin_informacion', $details['document:certificado_estudios']['outcome']);
    }

    public function test_no_result_blocks_the_initial_evaluation(): void
    {
        $application = $this->applyAs($this->candidate(EducationLevel::Secondary, 0), false);

        $this->actingAs($this->hr)->post(route('applications.initial-evaluation.start', $application))->assertSessionHasNoErrors();

        $this->assertSame(ApplicationStatus::InitialEvaluation, $application->fresh()->status);
    }

    public function test_a_vacancy_without_criteria_gets_no_result(): void
    {
        $vacancy = $this->miningVacancy($this->organization);
        $application = $this->miningApplication($vacancy);
        $this->actingAs($this->candidateReadyToApply())->post(route('jobs.apply', $vacancy))->assertSessionHasNoErrors();

        $this->assertSame(0, ApplicationScreening::query()->withoutGlobalScopes()->count());
        $this->actingAs($this->hr)->post(route('applications.screening.recalculate', $application))
            ->assertSessionHasErrors('workflow');
    }

    public function test_a_recalculation_is_explicit_traceable_and_keeps_the_previous_result(): void
    {
        $candidate = $this->candidate(EducationLevel::Technical, 1);
        $application = $this->applyAs($candidate, true);
        $candidate->candidateProfile->update(['years_of_experience' => 3]);

        // Updating the profile does not reclassify by itself.
        $this->assertSame(1, ApplicationScreening::query()->withoutGlobalScopes()->count());

        $this->actingAs($this->hr)->post(route('applications.screening.recalculate', $application))->assertSessionHasNoErrors();

        $results = ApplicationScreening::query()->withoutGlobalScopes()->where('application_id', $application->id)->orderBy('id')->get();
        $this->assertSame([ScreeningResult::NotApt, ScreeningResult::Apt], $results->pluck('result')->all());
        $this->assertSame(['postulacion', 'recalculo'], $results->map(fn ($r) => $r->origin->value)->all());
        $this->assertSame([null, $this->hr->id], $results->pluck('computed_by')->all());
    }

    public function test_the_manual_review_keeps_the_previous_result_the_reviewer_and_the_justification(): void
    {
        $application = $this->applyAs($this->candidate(EducationLevel::Technical, 3), false);

        $this->actingAs($this->hr)->post(route('applications.screening.review', $application), ['result' => 'apto', 'justification' => 'corto'])
            ->assertSessionHasErrors('justification');
        $this->actingAs($this->hr)->post(route('applications.screening.review', $application), [
            'result' => 'apto',
            'justification' => 'Presentó el certificado de estudios en la entrevista de RR. HH. (ficticio).',
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->hr)->post(route('applications.screening.review', $application), [
            'result' => 'no_apto',
            'justification' => 'El certificado presentado no corresponde a la formación técnica (ficticio).',
        ])->assertSessionHasNoErrors();
        // Same result as the current one: nothing to correct.
        $this->actingAs($this->hr)->post(route('applications.screening.review', $application), [
            'result' => 'no_apto',
            'justification' => 'Repetición de la misma revisión (ficticio).',
        ])->assertSessionHasErrors('result');

        $reviews = ScreeningReview::query()->withoutGlobalScopes()->where('application_id', $application->id)->orderBy('id')->get();
        $this->assertSame([ScreeningResult::InsufficientData, ScreeningResult::Apt], $reviews->pluck('previous_result')->all());
        $this->assertSame([ScreeningResult::Apt, ScreeningResult::NotApt], $reviews->pluck('result')->all());
        $this->assertSame([$this->hr->id, $this->hr->id], $reviews->pluck('reviewed_by')->all());
        $this->assertSame(ApplicationStatus::Submitted, $application->fresh()->status);
    }

    public function test_results_and_reviews_are_append_only_in_the_database(): void
    {
        $application = $this->applyAs($this->candidate(EducationLevel::Technical, 3), true);

        $this->expectException(QueryException::class);
        DB::table('application_screenings')->where('application_id', $application->id)->update(['result' => 'no_apto']);
    }

    public function test_only_rrhh_of_the_organization_recalculates_or_reviews(): void
    {
        $application = $this->applyAs($this->candidate(EducationLevel::Technical, 3), true);
        $review = ['result' => 'no_apto', 'justification' => 'Intento sin permiso (ficticio).'];

        $other = User::factory()->hr(Organization::factory()->create())->create();
        $this->actingAs($other)->post(route('applications.screening.recalculate', $application))->assertNotFound();
        $this->actingAs($other)->post(route('applications.screening.review', $application), $review)->assertNotFound();

        foreach ([User::factory()->administrator($this->organization)->create(), $application->candidate] as $user) {
            $this->actingAs($user)->post(route('applications.screening.recalculate', $application))->assertForbidden();
            $this->actingAs($user)->post(route('applications.screening.review', $application), $review)->assertForbidden();
        }

        $this->assertSame(1, ApplicationScreening::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, ScreeningReview::query()->withoutGlobalScopes()->count());
    }

    public function test_rrhh_sees_the_result_and_its_explanation_in_the_file(): void
    {
        $application = $this->applyAs($this->candidate(EducationLevel::Secondary, 4), true);

        $this->actingAs($this->hr)->get(route('applications.show', $application))
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('screening.current.result.value', 'no_apto')
                ->has('screening.current.details', 3)
                ->where('screening.can.review', true)
                ->where('screening.can.recalculate', true));
    }

    public function test_the_candidate_never_receives_the_internal_classification(): void
    {
        $candidate = $this->candidate(EducationLevel::Secondary, 4);
        $application = $this->applyAs($candidate, true);

        $response = $this->actingAs($candidate)->get(route('candidate.applications.show', $application))->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page->missing('screening'));
        $this->assertStringNotContainsString('no_apto', $response->getContent());
        $this->assertStringNotContainsString('Sin datos suficientes', $response->getContent());

        $this->actingAs($candidate)->get(route('applications.show', $application))->assertForbidden();
    }
}
