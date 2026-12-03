<?php

namespace Tests\Support;

/**
 * Salvaguarda de la base de pruebas aislada para las pruebas que usan procesos reales y operaciones destructivas
 * (migrate:fresh, datos confirmados, terminación de backends): las de concurrencia y sus workers.
 *
 * Única fuente de verdad del nombre autorizado y de las bases prohibidas. Las comprobaciones son puras: reciben los
 * valores y devuelven la lista de problemas (vacía = válido), sin abrir conexiones. Así se usan antes de conectar y
 * pueden probarse con casos negativos sin tocar ninguna base.
 *
 * El nombre autorizado es una lista blanca explícita, independiente de phpunit.xml: la configuración efectiva
 * (variable de entorno y conexión resuelta) debe coincidir con ella, no consigo misma.
 */
final class IsolatedTestDatabase
{
    /** Única base autorizada para estas pruebas. Debe coincidir con DB_DATABASE de phpunit.xml. */
    public const NAME = 'castor_reclutamiento_testing';

    public const ENVIRONMENT = 'testing';

    /** Bases que nunca se aceptan: aplicación y E2E de El Castor, y las del proyecto Andino. */
    public const FORBIDDEN = [
        'castor_reclutamiento',
        'castor_reclutamiento_e2e',
        'reclutamiento',
        'reclutamiento_testing',
        'reclutamiento_e2e',
    ];

    /** Variable con la que el proceso principal entrega a sus workers la identidad del servidor que ya validó. */
    public const SERVER_ENV = 'ISOLATED_TEST_DATABASE_SERVER';

    /**
     * Comprobación previa a cualquier conexión.
     *
     * @param  string|null  $environment  entorno efectivo de Laravel
     * @param  string|null  $configuredDatabase  base de la conexión resuelta (config)
     * @param  string|null  $declaredDatabase  DB_DATABASE del entorno del proceso (phpunit.xml o el proceso principal)
     * @param  string|null  $e2eDatabase  base E2E configurada (config e2e.database)
     * @return list<string>
     */
    public static function configurationProblems(?string $environment, ?string $configuredDatabase, ?string $declaredDatabase, ?string $e2eDatabase): array
    {
        $problems = [];

        if ($environment !== self::ENVIRONMENT) {
            $problems[] = sprintf('el entorno es «%s», no «%s»', $environment ?? '(vacío)', self::ENVIRONMENT);
        }

        if (self::blank($configuredDatabase)) {
            $problems[] = 'falta la base de la conexión configurada';
        } elseif ($configuredDatabase !== self::NAME) {
            $problems[] = sprintf('la base configurada «%s» no es la autorizada «%s»', $configuredDatabase, self::NAME);
        }

        if (self::blank($declaredDatabase)) {
            $problems[] = 'falta DB_DATABASE en el entorno del proceso';
        } elseif ($declaredDatabase !== $configuredDatabase) {
            $problems[] = sprintf('DB_DATABASE «%s» no coincide con la conexión resuelta «%s»', $declaredDatabase, $configuredDatabase ?? '(vacía)');
        }

        foreach (array_unique(array_filter([$configuredDatabase, $declaredDatabase], fn (?string $name) => ! self::blank($name))) as $name) {
            if (in_array($name, self::FORBIDDEN, true)) {
                $problems[] = sprintf('la base «%s» está prohibida (aplicación, E2E o Andino)', $name);
            }

            if (! self::blank($e2eDatabase) && $name === $e2eDatabase) {
                $problems[] = sprintf('la base «%s» es la configurada para E2E', $name);
            }
        }

        return $problems;
    }

    /**
     * Comprobación tras conectar: la base efectiva del servidor y, para un worker, la identidad del servidor que
     * validó el proceso principal.
     *
     * @param  string|null  $expectedServer  huella entregada por el proceso principal; null solo en el proceso principal
     * @return list<string>
     */
    public static function connectionProblems(?string $currentDatabase, ?string $server, ?string $expectedServer, bool $isWorker): array
    {
        $problems = [];

        if ($currentDatabase !== self::NAME) {
            $problems[] = sprintf('la base efectiva del servidor es «%s», no «%s»', $currentDatabase ?? '(vacía)', self::NAME);
        }

        if (self::blank($server)) {
            $problems[] = 'no se pudo identificar el servidor de la conexión';
        }

        if ($isWorker) {
            if (self::blank($expectedServer)) {
                $problems[] = sprintf('falta %s: el worker no recibió el servidor validado por el proceso principal', self::SERVER_ENV);
            } elseif ($server !== $expectedServer) {
                $problems[] = sprintf('el servidor «%s» no es el validado por el proceso principal «%s»', $server ?? '(vacío)', $expectedServer);
            }
        }

        return $problems;
    }

    /** Huella del servidor: dirección y momento de arranque del postmaster. */
    public static function fingerprint(string $address, string $startedAt): string
    {
        return $address.'|'.$startedAt;
    }

    private static function blank(?string $value): bool
    {
        return $value === null || trim($value) === '';
    }
}
