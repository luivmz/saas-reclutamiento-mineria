<?php

namespace App\Http\Controllers\Reports;

use App\Enums\AuditAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Reports\RecruitmentReportRequest;
use App\Models\Organization;
use App\Services\Audit\AuditLogger;
use App\Services\Reports\RecruitmentReportService;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lote funcional (R-22): exportación del reporte con los mismos filtros, permisos y datos que el listado. CSV UTF-8
 * (con BOM, para que las hojas de cálculo lean los acentos), una fila por postulación. Las celdas que empiezan por un
 * carácter de fórmula se neutralizan con un apóstrofo (inyección de fórmulas, CWE-1236).
 */
class RecruitmentReportExportController extends Controller
{
    public function __invoke(RecruitmentReportRequest $request, RecruitmentReportService $reports, AuditLogger $audit): StreamedResponse
    {
        $organizationId = (int) $request->user()->organization_id;
        [$from, $to] = $request->period();
        $rows = $reports->exportRows($organizationId, $from, $to, $request->vacancyId(), $request->status(), $request->candidateId());

        $audit->record(AuditAction::ReportExported, Organization::query()->findOrFail($organizationId), [
            'rows' => count($rows),
            'filters' => array_filter([
                'desde' => $from->toDateString(),
                'hasta' => $to->toDateString(),
                'vacante' => $request->vacancyId(),
                'estado' => $request->status()?->value,
                'postulante' => $request->candidateId(),
            ], fn ($value) => $value !== null),
        ], $request->user());

        $headers = self::HEADERS;

        return response()->streamDownload(function () use ($headers, $rows): void {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers, ',', '"', '');

            foreach ($rows as $row) {
                fputcsv($out, array_map(self::safe(...), array_values($row)), ',', '"', '');
            }

            fclose($out);
        }, sprintf('reporte-reclutamiento-%s-a-%s.csv', $from->toDateString(), $to->toDateString()), [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private const HEADERS = [
        'Código de postulación', 'Código de vacante', 'Cargo', 'Área', 'Postulante', 'Etapa actual',
        'Fecha de postulación', 'Último cambio de etapa',
    ];

    public static function safe(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }
}
