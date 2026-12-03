<?php

namespace Tests\Feature\MiningFlow;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vacancy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\BuildsMiningScenario;
use Tests\Concerns\UsesMiningFlow;
use Tests\TestCase;

/**
 * Lote funcional (R-15, R-16): documentos adjuntos a la postulación, además del CV. Formatos y tamaño de
 * config('castor.documents') (PDF, JPG o PNG hasta 5 MB: supuesto del equipo, el informe no los fija).
 */
class ApplicationDocumentsTest extends TestCase
{
    use BuildsMiningScenario, RefreshDatabase, UsesMiningFlow;

    private const PDF = "%PDF-1.4\n% documento ficticio de prueba\n%%EOF\n";

    private Organization $organization;

    private User $hr;

    private Vacancy $vacancy;

    private User $candidate;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->organization = Organization::factory()->create();
        $this->hr = User::factory()->hr($this->organization)->create();
        $this->vacancy = $this->miningVacancy($this->organization);
        $this->candidate = $this->candidateReadyToApply();
    }

    private function pdf(string $name = 'certificado.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::PDF);
    }

    private function applyWith(array $documents): Application
    {
        $this->actingAs($this->candidate)->post(route('jobs.apply', $this->vacancy), ['documentos' => $documents])->assertSessionHasNoErrors();

        return Application::query()->withoutGlobalScopes()->where('candidate_id', $this->candidate->id)->sole();
    }

    public function test_documents_sent_with_the_application_belong_to_it_and_are_encrypted_at_rest(): void
    {
        $application = $this->applyWith(['certificado_estudios' => $this->pdf(), 'licencia_conducir' => $this->pdf('licencia.pdf')]);

        $documents = ApplicationDocument::query()->withoutGlobalScopes()->where('application_id', $application->id)->orderBy('id')->get();
        $this->assertSame(['certificado_estudios', 'licencia_conducir'], $documents->map(fn ($d) => $d->type->value)->all());
        $this->assertSame([$application->organization_id], $documents->pluck('organization_id')->unique()->values()->all());

        $stored = Storage::disk('local')->get($documents[0]->stored_path);
        $this->assertStringNotContainsString('documento ficticio', $stored);
        $this->assertSame(hash('sha256', self::PDF), $documents[0]->sha256);
    }

    public function test_the_owner_and_rrhh_of_the_organization_download_the_whole_file(): void
    {
        $document = ApplicationDocument::query()->withoutGlobalScopes()
            ->where('application_id', $this->applyWith(['certificado_estudios' => $this->pdf()])->id)->sole();

        foreach ([$this->candidate, $this->hr] as $user) {
            $response = $this->actingAs($user)->get(route('application-documents.download', $document))->assertOk();
            $this->assertSame(self::PDF, $response->streamedContent());
            $this->assertSame(hash('sha256', self::PDF), hash('sha256', $response->streamedContent()));
        }
    }

    public function test_other_candidates_other_organizations_and_the_administrator_are_refused(): void
    {
        $document = ApplicationDocument::query()->withoutGlobalScopes()
            ->where('application_id', $this->applyWith(['certificado_estudios' => $this->pdf()])->id)->sole();

        $this->actingAs($this->candidateReadyToApply())->get(route('application-documents.download', $document))->assertForbidden();
        $this->actingAs(User::factory()->administrator($this->organization)->create())->get(route('application-documents.download', $document))->assertForbidden();
        $this->actingAs(User::factory()->hr(Organization::factory()->create())->create())->get(route('application-documents.download', $document))->assertNotFound();
        $this->app['auth']->guard('web')->logout();
        $this->get(route('application-documents.download', $document))->assertRedirect(route('login'));
    }

    public function test_invalid_files_are_refused_with_a_clear_message(): void
    {
        $this->actingAs($this->candidate)->post(route('jobs.apply', $this->vacancy), [
            'documentos' => ['certificado_estudios' => UploadedFile::fake()->create('programa.exe', 10, 'application/x-msdownload')],
        ])->assertSessionHasErrors(['documentos.certificado_estudios' => 'El documento debe ser PDF, JPG o PNG.']);

        $this->actingAs($this->candidate)->post(route('jobs.apply', $this->vacancy), [
            'documentos' => ['certificado_estudios' => UploadedFile::fake()->create('grande.pdf', 6000, 'application/pdf')],
        ])->assertSessionHasErrors(['documentos.certificado_estudios' => 'El documento no debe superar 5 MB.']);

        $this->actingAs($this->candidate)->post(route('jobs.apply', $this->vacancy), [
            'documentos' => ['historia_clinica' => $this->pdf()],
        ])->assertSessionHasErrors('documentos');

        $this->assertSame(0, Application::query()->withoutGlobalScopes()->count());
        $this->assertSame(0, ApplicationDocument::query()->withoutGlobalScopes()->count());
    }

    public function test_the_candidate_adds_documents_later_only_to_an_own_submitted_application(): void
    {
        $application = $this->applyWith([]);
        $other = $this->miningApplication($this->vacancy);

        $this->actingAs($this->candidate)->post(route('candidate.applications.documents.store', $application), [
            'tipo' => 'constancia_trabajo', 'archivo' => $this->pdf('constancia.pdf'),
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->candidate)->post(route('candidate.applications.documents.store', $other), [
            'tipo' => 'constancia_trabajo', 'archivo' => $this->pdf(),
        ])->assertForbidden();
        $this->actingAs($this->candidate)->post(route('candidate.applications.documents.store', $application), [
            'tipo' => 'constancia_trabajo',
        ])->assertSessionHasErrors(['archivo' => 'Seleccione el archivo del documento.']);

        // Once RR. HH. starts the initial evaluation, the file is closed for new documents.
        $this->actingAs($this->hr)->post(route('applications.initial-evaluation.start', $application))->assertSessionHasNoErrors();
        $this->assertSame(ApplicationStatus::InitialEvaluation, $application->fresh()->status);
        $this->actingAs($this->candidate)->post(route('candidate.applications.documents.store', $application), [
            'tipo' => 'otro', 'archivo' => $this->pdf(),
        ])->assertForbidden();

        $this->assertSame(1, ApplicationDocument::query()->withoutGlobalScopes()->where('application_id', $application->id)->count());
    }

    public function test_an_application_accepts_a_limited_number_of_documents(): void
    {
        config(['castor.documents.max_per_application' => 1]);
        $application = $this->applyWith(['certificado_estudios' => $this->pdf()]);

        $this->actingAs($this->candidate)->post(route('candidate.applications.documents.store', $application), [
            'tipo' => 'otro', 'archivo' => $this->pdf(),
        ])->assertSessionHasErrors('documento');
    }

    public function test_rrhh_and_the_owner_see_the_documents_in_their_views(): void
    {
        $application = $this->applyWith(['certificado_estudios' => $this->pdf()]);

        $this->actingAs($this->hr)->get(route('applications.show', $application))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('documents', 1)->where('documents.0.type.value', 'certificado_estudios'));
        $this->actingAs($this->candidate)->get(route('candidate.applications.show', $application))
            ->assertInertia(fn (AssertableInertia $page) => $page->has('documents', 1)->has('documentUpload'));
    }
}
