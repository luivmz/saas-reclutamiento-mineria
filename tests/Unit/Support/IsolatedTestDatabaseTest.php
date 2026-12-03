<?php

namespace Tests\Unit\Support;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\IsolatedTestDatabase;

/**
 * Salvaguarda de la base de pruebas aislada (L-01): casos positivos y negativos sin abrir ninguna conexión.
 */
class IsolatedTestDatabaseTest extends TestCase
{
    private const E2E = 'castor_reclutamiento_e2e';

    public function test_accepts_only_the_authorized_database_in_the_testing_environment(): void
    {
        $this->assertSame([], IsolatedTestDatabase::configurationProblems('testing', IsolatedTestDatabase::NAME, IsolatedTestDatabase::NAME, self::E2E));
    }

    public function test_the_authorized_database_is_never_in_the_forbidden_list(): void
    {
        $this->assertNotContains(IsolatedTestDatabase::NAME, IsolatedTestDatabase::FORBIDDEN);
        $this->assertNotSame(self::E2E, IsolatedTestDatabase::NAME);
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function nonTestingEnvironments(): array
    {
        return ['local' => ['local'], 'e2e' => ['e2e'], 'production' => ['production'], 'vacío' => [''], 'ausente' => [null]];
    }

    #[DataProvider('nonTestingEnvironments')]
    public function test_rejects_any_environment_other_than_testing(?string $environment): void
    {
        $problems = IsolatedTestDatabase::configurationProblems($environment, IsolatedTestDatabase::NAME, IsolatedTestDatabase::NAME, self::E2E);

        $this->assertNotSame([], $problems);
        $this->assertStringContainsString('el entorno es', $problems[0]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function forbiddenDatabases(): array
    {
        return [
            'aplicación El Castor' => ['castor_reclutamiento'],
            'E2E El Castor' => ['castor_reclutamiento_e2e'],
            'aplicación Andino' => ['reclutamiento'],
            'PHPUnit Andino' => ['reclutamiento_testing'],
            'E2E Andino' => ['reclutamiento_e2e'],
        ];
    }

    #[DataProvider('forbiddenDatabases')]
    public function test_rejects_the_application_e2e_and_andino_databases(string $database): void
    {
        $problems = IsolatedTestDatabase::configurationProblems('testing', $database, $database, self::E2E);

        $this->assertContains(sprintf('la base «%s» está prohibida (aplicación, E2E o Andino)', $database), $problems);
        $this->assertContains(sprintf('la base configurada «%s» no es la autorizada «%s»', $database, IsolatedTestDatabase::NAME), $problems);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function otherTestingDatabases(): array
    {
        return ['otro proyecto' => ['otro_testing'], 'prefijo parecido' => ['castor_testing'], 'sufijo añadido' => ['castor_reclutamiento_testing_2']];
    }

    #[DataProvider('otherTestingDatabases')]
    public function test_does_not_accept_a_database_just_because_it_ends_in_testing(string $database): void
    {
        $this->assertContains(
            sprintf('la base configurada «%s» no es la autorizada «%s»', $database, IsolatedTestDatabase::NAME),
            IsolatedTestDatabase::configurationProblems('testing', $database, $database, self::E2E),
        );
    }

    public function test_rejects_the_configured_e2e_database_even_if_it_is_not_in_the_list(): void
    {
        $this->assertContains(
            'la base «base_e2e_personalizada» es la configurada para E2E',
            IsolatedTestDatabase::configurationProblems('testing', 'base_e2e_personalizada', 'base_e2e_personalizada', 'base_e2e_personalizada'),
        );
    }

    public function test_aborts_when_the_configuration_is_missing(): void
    {
        $problems = IsolatedTestDatabase::configurationProblems('testing', null, null, null);

        $this->assertContains('falta la base de la conexión configurada', $problems);
        $this->assertContains('falta DB_DATABASE en el entorno del proceso', $problems);
    }

    public function test_aborts_when_the_declared_and_resolved_databases_disagree(): void
    {
        // E.g. a DB_URL that resolves the connection to another database than DB_DATABASE.
        $problems = IsolatedTestDatabase::configurationProblems('testing', 'castor_reclutamiento', IsolatedTestDatabase::NAME, self::E2E);

        $this->assertContains(sprintf('DB_DATABASE «%s» no coincide con la conexión resuelta «castor_reclutamiento»', IsolatedTestDatabase::NAME), $problems);
        $this->assertContains('la base «castor_reclutamiento» está prohibida (aplicación, E2E o Andino)', $problems);
    }

    public function test_the_main_process_only_needs_the_effective_database_and_a_server(): void
    {
        $this->assertSame([], IsolatedTestDatabase::connectionProblems(IsolatedTestDatabase::NAME, '172.18.0.2:5432|1764460000.1', null, isWorker: false));
        $this->assertContains(
            sprintf('la base efectiva del servidor es «castor_reclutamiento», no «%s»', IsolatedTestDatabase::NAME),
            IsolatedTestDatabase::connectionProblems('castor_reclutamiento', '172.18.0.2:5432|1764460000.1', null, isWorker: false),
        );
        $this->assertContains('no se pudo identificar el servidor de la conexión', IsolatedTestDatabase::connectionProblems(IsolatedTestDatabase::NAME, '', null, isWorker: false));
    }

    public function test_a_worker_must_find_the_server_validated_by_the_main_process(): void
    {
        $validated = IsolatedTestDatabase::fingerprint('172.18.0.2:5432', '1764460000.1');

        $this->assertSame([], IsolatedTestDatabase::connectionProblems(IsolatedTestDatabase::NAME, $validated, $validated, isWorker: true));
        $this->assertContains(
            sprintf('el servidor «172.21.0.3:5432|1764460000.1» no es el validado por el proceso principal «%s»', $validated),
            IsolatedTestDatabase::connectionProblems(IsolatedTestDatabase::NAME, '172.21.0.3:5432|1764460000.1', $validated, isWorker: true),
        );
        $this->assertContains(
            sprintf('falta %s: el worker no recibió el servidor validado por el proceso principal', IsolatedTestDatabase::SERVER_ENV),
            IsolatedTestDatabase::connectionProblems(IsolatedTestDatabase::NAME, $validated, null, isWorker: true),
        );
    }
}
