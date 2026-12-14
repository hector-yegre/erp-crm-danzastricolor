<?php

namespace App\Http\Controllers;

use App\Models\Student;
use App\Services\AcademicRecordService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

/**
 * Descarga del PDF del Récord Académico consolidado de un estudiante.
 * Disponible para el personal administrativo (/admin) y para la familia (/portal)
 * validando estrictamente la propiedad del estudiante (`ownsStudent`).
 */
class AcademicRecordController extends Controller
{
    public function adminDownload(Student $student): Response
    {
        return $this->renderPdf($student);
    }

    public function portalDownload(Request $request, Student $student): Response
    {
        $user = $request->user();

        abort_unless($user && $user->ownsStudent((int) $student->id), 403, 'No tienes permiso para consultar el récord académico de este estudiante.');

        return $this->renderPdf($student);
    }

    private function renderPdf(Student $student): Response
    {
        $record = AcademicRecordService::build($student);
        $slug = Str::slug($student->full_name ?: "estudiante-{$student->id}");
        $filename = "record-academico-{$slug}.pdf";

        return Pdf::loadView('pdf.record-academico', $record)
            ->setPaper('letter', 'portrait')
            ->stream($filename);
    }
}
