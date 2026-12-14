<?php

namespace App\Http\Controllers;

use App\Services\CobranzaReporteService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Reportes PDF del dashboard de cobranza (/admin/reportes/...).
 *
 * Los filtros llegan por query string (desde/hasta profesor) y se sanean
 * siempre con el servicio compartido con el widget.
 */
class ReporteController extends Controller
{
    public function mensualidades(Request $request): Response
    {
        [$desde, $hasta] = CobranzaReporteService::clampRango($request->query('desde'), $request->query('hasta'));
        $meses = CobranzaReporteService::mesesEnRango($desde, $hasta);

        $pdf = Pdf::loadView('pdf.reporte-mensualidades', [
            'desde' => $desde,
            'hasta' => $hasta,
            'meses' => $meses,
            'resumen' => CobranzaReporteService::resumenMensual($meses),
            'deudores' => CobranzaReporteService::deudores($meses),
        ]);

        return $pdf->download("reporte-mensualidades-{$desde}_{$hasta}.pdf");
    }

    public function docente(Request $request): Response
    {
        [$desde, $hasta] = CobranzaReporteService::clampRango($request->query('desde'), $request->query('hasta'));
        $meses = CobranzaReporteService::mesesEnRango($desde, $hasta);

        $profesorId = $request->integer('profesor') ?: null;
        $studentIds = CobranzaReporteService::studentIdsOfTeacher($profesorId);

        $docentes = CobranzaReporteService::docentesActivos();
        $nombreDocente = $profesorId !== null
            ? ($docentes[$profesorId] ?? 'Docente')
            : 'Todos los docentes';

        $pdf = Pdf::loadView('pdf.reporte-docente', [
            'desde' => $desde,
            'hasta' => $hasta,
            'meses' => $meses,
            'resumen' => CobranzaReporteService::resumenMensual($meses, $studentIds),
            'deudores' => CobranzaReporteService::deudores($meses, $studentIds),
            'docente' => $nombreDocente,
        ]);

        $sufijo = $profesorId !== null ? "docente_{$profesorId}" : 'docentes';

        return $pdf->download("reporte-docente-{$sufijo}-{$desde}_{$hasta}.pdf");
    }
}
