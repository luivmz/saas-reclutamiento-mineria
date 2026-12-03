<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * El Castor, lote funcional (R-15, R-16, R-18, R-19). Solo añade; no transforma datos existentes.
 *
 * - vacancies.filter_criteria / filter_version: criterios mínimos de filtro configurados por RR. HH. para la vacante
 *   (formación, experiencia y documentos obligatorios) y su versión.
 * - application_screenings: resultado del filtro determinista de una postulación (apto, no apto o sin datos
 *   suficientes), separado de la etapa, con la instantánea de los criterios usados y la explicación por criterio.
 * - screening_reviews: revisión manual de RR. HH. sobre un resultado, con el resultado previo, el responsable, la
 *   justificación y la fecha.
 * - application_documents: documentos adjuntos a una postulación (además del CV), guardados en almacenamiento privado
 *   y cifrados por la aplicación.
 *
 * Las dos tablas del filtro son de solo inserción también en la base (disparador): un recálculo o una revisión añaden
 * filas y nunca reescriben las anteriores.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vacancies', function (Blueprint $table) {
            $table->jsonb('filter_criteria')->nullable();
            $table->unsignedInteger('filter_version')->default(0);
        });

        Schema::create('application_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('application_id')->constrained()->restrictOnDelete();
            $table->foreignId('candidate_id')->constrained('users')->restrictOnDelete();
            $table->string('type', 40);
            $table->string('original_name', 255);
            $table->string('stored_path', 255)->unique();
            $table->string('mime_type', 100);
            $table->unsignedInteger('size_bytes');
            $table->char('sha256', 64);
            $table->timestamps();
            $table->index(['organization_id', 'application_id']);
        });

        Schema::create('application_screenings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('application_id')->constrained()->restrictOnDelete();
            $table->string('result', 20);
            $table->unsignedInteger('criteria_version');
            $table->jsonb('criteria');
            $table->jsonb('details');
            $table->string('origin', 20);
            $table->foreignId('computed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['organization_id', 'application_id']);
        });

        Schema::create('screening_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('organization_id')->constrained()->restrictOnDelete();
            $table->foreignId('application_id')->constrained()->restrictOnDelete();
            $table->foreignId('application_screening_id')->constrained()->restrictOnDelete();
            $table->string('previous_result', 20);
            $table->string('result', 20);
            $table->text('justification');
            $table->foreignId('reviewed_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
            $table->index(['organization_id', 'application_id']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE application_documents ADD CONSTRAINT application_documents_type_valid
                CHECK (type IN ('certificado_estudios', 'constancia_trabajo', 'licencia_conducir', 'certificado_capacitacion', 'otro'));
            ALTER TABLE application_screenings ADD CONSTRAINT application_screenings_result_valid
                CHECK (result IN ('apto', 'no_apto', 'sin_datos'));
            ALTER TABLE application_screenings ADD CONSTRAINT application_screenings_origin_valid
                CHECK (origin IN ('postulacion', 'recalculo'));
            ALTER TABLE application_screenings ADD CONSTRAINT application_screenings_recalc_has_author
                CHECK (origin = 'postulacion' OR computed_by IS NOT NULL);
            ALTER TABLE screening_reviews ADD CONSTRAINT screening_reviews_results_valid
                CHECK (previous_result IN ('apto', 'no_apto', 'sin_datos') AND result IN ('apto', 'no_apto'));
            ALTER TABLE screening_reviews ADD CONSTRAINT screening_reviews_justified
                CHECK (char_length(btrim(justification)) >= 10);

            CREATE OR REPLACE FUNCTION castor_screening_append_only() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION '% es de solo inserción: operación % no permitida.', TG_TABLE_NAME, TG_OP
                    USING ERRCODE = 'insufficient_privilege';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER application_screenings_append_only
                BEFORE UPDATE OR DELETE ON application_screenings
                FOR EACH ROW EXECUTE FUNCTION castor_screening_append_only();
            CREATE TRIGGER screening_reviews_append_only
                BEFORE UPDATE OR DELETE ON screening_reviews
                FOR EACH ROW EXECUTE FUNCTION castor_screening_append_only();
        SQL);
    }

    public function down(): void
    {
        if (DB::table('application_screenings')->exists() || DB::table('application_documents')->exists()) {
            throw new RuntimeException('Hay resultados de filtro o documentos registrados: esta migración no se revierte para no perderlos.');
        }

        DB::unprepared(<<<'SQL'
            DROP TRIGGER IF EXISTS screening_reviews_append_only ON screening_reviews;
            DROP TRIGGER IF EXISTS application_screenings_append_only ON application_screenings;
            DROP FUNCTION IF EXISTS castor_screening_append_only();
        SQL);

        Schema::dropIfExists('screening_reviews');
        Schema::dropIfExists('application_screenings');
        Schema::dropIfExists('application_documents');

        Schema::table('vacancies', function (Blueprint $table) {
            $table->dropColumn(['filter_criteria', 'filter_version']);
        });
    }
};
