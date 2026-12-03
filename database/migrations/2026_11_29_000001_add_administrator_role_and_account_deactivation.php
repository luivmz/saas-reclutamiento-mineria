<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 2A (R-09): rol `administrador` y desactivación de cuentas.
 *
 * Aditiva: amplía el CHECK de roles y añade `deactivated_at`. La regla `users_role_organization` ya exige
 * organización a todo rol distinto de postulante, así que el administrador siempre pertenece a una.
 * La reversión se niega mientras haya administradores o cuentas desactivadas: deshacerla en silencio dejaría filas
 * fuera del CHECK o reactivaría cuentas que alguien desactivó.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_valid');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_valid CHECK (role IN ('administrador', 'solicitante', 'rrhh', 'aprobador', 'evaluador', 'postulante'))");

        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('deactivated_at')->nullable();
        });
    }

    public function down(): void
    {
        $blocking = DB::table('users')
            ->where('role', 'administrador')
            ->orWhereNotNull('deactivated_at')
            ->count();

        if ($blocking > 0) {
            throw new RuntimeException(sprintf(
                'No se revierte: %d cuenta(s) son administrador o están desactivadas. Revertir las dejaría fuera del CHECK '
                .'o las reactivaría. Resuélvalas antes de forma explícita.',
                $blocking,
            ));
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('deactivated_at');
        });

        DB::statement('ALTER TABLE users DROP CONSTRAINT users_role_valid');
        DB::statement("ALTER TABLE users ADD CONSTRAINT users_role_valid CHECK (role IN ('solicitante', 'rrhh', 'aprobador', 'evaluador', 'postulante'))");
    }
};
