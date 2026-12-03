<?php

namespace Tests\Feature\MiningFlow;

use App\Models\Application;
use App\Models\Organization;
use App\Models\User;
use App\Models\Vacancy;
use App\Notifications\ApplicationReceivedNotification;
use App\Notifications\NewApplicationForHumanResourcesNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;
use Tests\Concerns\BuildsMiningScenario;
use Tests\Concerns\UsesMiningFlow;
use Tests\TestCase;

/**
 * Lote funcional. R-22: corte por postulante y exportación CSV con los mismos filtros, permisos y datos del listado.
 * R-17: aviso interno a RR. HH. de la organización al recibir una postulación, sin duplicados ni correo externo.
 */
class MiningReportExportAndNoticesTest extends TestCase
{
    use BuildsMiningScenario, RefreshDatabase, UsesMiningFlow;

    private Organization $organization;

    private User $hr;

    private Vacancy $vacancy;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organization = Organization::factory()->create();
        $this->hr = User::factory()->hr($this->organization)->create();
        $this->vacancy = $this->miningVacancy($this->organization, ['title' => '=HYPERLINK("http://ejemplo.test") Operador (ficticio)']);
    }

    /**
     * @return list<list<string>>
     */
    private function csv(string $content): array
    {
        $this->assertStringStartsWith("\xEF\xBB\xBF", $content);
        $lines = array_values(array_filter(explode("\n", substr($content, 3))));

        return array_map(fn (string $line) => str_getcsv($line, ',', '"', ''), $lines);
    }

    public function test_the_report_is_cut_by_candidate(): void
    {
        $first = $this->miningApplication($this->vacancy);
        $this->miningApplication($this->vacancy);

        $this->actingAs($this->hr)->get(route('reports.index', ['postulante' => $first->candidate_id]))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('indicators.applications', 1)
                ->where('filters.postulante', (string) $first->candidate_id)
                ->has('candidates', 2));
    }

    public function test_a_candidate_of_another_organization_is_not_a_valid_cut(): void
    {
        $foreign = $this->miningApplication($this->miningVacancy(Organization::factory()->create()));

        $this->actingAs($this->hr)->get(route('reports.index', ['postulante' => $foreign->candidate_id]))
            ->assertRedirect(route('reports.index'))
            ->assertSessionHasErrors('postulante');
        $this->actingAs($this->hr)->get(route('reports.export', ['postulante' => $foreign->candidate_id]))
            ->assertSessionHasErrors('postulante');
    }

    public function test_the_export_matches_the_filtered_listing_and_neutralizes_formulas(): void
    {
        $first = $this->miningApplication($this->vacancy);
        $this->miningApplication($this->vacancy);
        $this->miningApplication($this->miningVacancy(Organization::factory()->create()));

        $all = $this->csv($this->actingAs($this->hr)->get(route('reports.export'))->assertOk()->streamedContent());
        $this->assertSame(['Código de postulación', 'Código de vacante', 'Cargo', 'Área', 'Postulante', 'Etapa actual', 'Fecha de postulación', 'Último cambio de etapa'], $all[0]);
        $this->assertCount(3, $all);
        $this->assertStringStartsWith("'=HYPERLINK", $all[1][2]);

        $cut = $this->csv($this->actingAs($this->hr)->get(route('reports.export', ['postulante' => $first->candidate_id]))->streamedContent());
        $this->assertCount(2, $cut);
        $this->assertSame($first->trackingCode(), $cut[1][0]);
        $this->assertSame('Postulación registrada', $cut[1][5]);

        $content = $this->actingAs($this->hr)->get(route('reports.export'))->streamedContent();
        $this->assertStringNotContainsString($first->candidate->email, $content);
    }

    public function test_only_rrhh_exports_the_report(): void
    {
        foreach ([$this->candidateReadyToApply(), User::factory()->administrator($this->organization)->create(), User::factory()->approver($this->organization)->create()] as $user) {
            $this->actingAs($user)->get(route('reports.export'))->assertForbidden();
        }
    }

    public function test_rrhh_of_the_organization_gets_one_internal_notice_per_application(): void
    {
        Notification::fake();
        $second = User::factory()->hr($this->organization)->create();
        $inactive = User::factory()->hr($this->organization)->create(['deactivated_at' => now()]);
        $foreign = User::factory()->hr(Organization::factory()->create())->create();
        $candidate = $this->candidateReadyToApply();

        $this->actingAs($candidate)->post(route('jobs.apply', $this->vacancy))->assertSessionHasNoErrors();
        $this->actingAs($candidate)->post(route('jobs.apply', $this->vacancy))->assertSessionHasErrors('workflow');

        $application = Application::query()->withoutGlobalScopes()->sole();
        foreach ([$this->hr, $second] as $hr) {
            Notification::assertSentToTimes($hr, NewApplicationForHumanResourcesNotification::class, 1);
            Notification::assertSentTo($hr, NewApplicationForHumanResourcesNotification::class, function ($notice, array $channels) use ($application) {
                return $channels === ['database'] && $notice->application->is($application)
                    && ! str_contains($notice->message(), $application->candidate->email);
            });
        }
        Notification::assertNotSentTo([$inactive, $foreign, $candidate], NewApplicationForHumanResourcesNotification::class);
        Notification::assertSentTo($candidate, ApplicationReceivedNotification::class, fn ($notice, array $channels) => $channels === ['database']);
    }

    public function test_the_notice_is_stored_once_through_the_queue(): void
    {
        $candidate = $this->candidateReadyToApply();

        $this->actingAs($candidate)->post(route('jobs.apply', $this->vacancy))->assertSessionHasNoErrors();

        $this->assertSame(1, $this->hr->notifications()->where('data->kind', 'postulacion_recibida')->count());
    }
}
