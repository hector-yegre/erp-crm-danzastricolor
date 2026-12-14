<?php

namespace App\Services;

use App\Enums\PaymentStatus;
use App\Models\CourseClass;
use App\Models\Payment;
use App\Models\PaymentChannel;
use App\Models\Student;
use Illuminate\Support\Facades\DB;

/**
 * Genera y cancela los pagos por "costo adicional" de una clase eventual.
 *
 * Regla: solo aplica a clases temporales marcadas con costo adicional. Al
 * inscribir un estudiante NO exonerado se genera automáticamente un Payment en
 * estado pending (se enlaza a la inscripción vía course_class_students.payment_id);
 * el representante/estudiante lo ve en el portal, sube su comprobante y el
 * personal lo aprueba o rechaza como cualquier pago.
 *
 * Si la clase no tiene costo, el estudiante queda exonerado o la inscripción
 * se retira, el pago pendiente se descarta (nunca se cobra).
 */
class CourseClassPaymentService
{
    public static function sync(Student $student, CourseClass $class): void
    {
        $chargeable = $class->has_extra_cost
            && $class->type === 'temporary'
            && (float) ($class->extra_cost_amount ?? 0) > 0;

        if (! $chargeable) {
            self::cancelPendingForStudent($student, $class);

            return;
        }

        $enrollment = self::latestEnrollment($class, $student);

        if (! $enrollment || ! $enrollment->is_active || (bool) $enrollment->exonerated) {
            self::cancelPendingForStudent($student, $class);

            return;
        }

        $existing = $enrollment->payment_id ? Payment::find($enrollment->payment_id) : null;

        // Idempotencia: si ya existe un pago pendiente o aprobado, nunca duplicar.
        if ($existing && in_array($existing->status, [PaymentStatus::Pending->value, PaymentStatus::Approved->value], true)) {
            return;
        }

        $payment = Payment::create([
            'student_id' => $student->id,
            'student_fee_id' => null,
            'payment_method' => self::defaultPaymentMethod(),
            'amount' => (float) $class->extra_cost_amount,
            'currency' => 'USD',
            'exchange_rate' => 1,
            'amount_in_usd' => (float) $class->extra_cost_amount,
            'concept' => self::conceptFor($class),
            'status' => PaymentStatus::Pending->value,
        ]);

        DB::table('course_class_students')
            ->where('id', $enrollment->id)
            ->update(['payment_id' => $payment->id]);

        $student->notifyUser('class_cost', [
            'class_name' => $class->name,
            'amount' => (float) $class->extra_cost_amount,
        ]);
    }

    /**
     * Descarta los pagos pendientes por costo adicional de cualquier
     * inscripción del estudiante en la clase (pago sin comprobante).
     */
    public static function cancelPendingForStudent(Student $student, CourseClass $class): void
    {
        $enrollmentIds = DB::table('course_class_students')
            ->where('course_class_id', $class->id)
            ->where('student_id', $student->id)
            ->pluck('id');

        foreach ($enrollmentIds as $id) {
            self::cancelPendingForEnrollment((int) $id);
        }
    }

    /**
     * Cancela el pago pendiente de una inscripción concreta (se conservan los
     * pagos ya aprobados como historial).
     */
    public static function cancelPendingForEnrollment(int $enrollmentId): void
    {
        $enrollment = DB::table('course_class_students')->where('id', $enrollmentId)->first();

        if (! $enrollment || ! $enrollment->payment_id) {
            return;
        }

        $payment = Payment::find($enrollment->payment_id);

        // Si el pago ya fue aprobado, se conserva intacto el vínculo histórico en el pivote.
        if ($payment && $payment->status === PaymentStatus::Approved->value) {
            return;
        }

        DB::table('course_class_students')
            ->where('id', $enrollmentId)
            ->update(['payment_id' => null]);

        if ($payment && $payment->status === PaymentStatus::Pending->value) {
            $payment->delete();
        }
    }

    public static function conceptFor(CourseClass $class): string
    {
        $concept = "Costo adicional: {$class->name}";

        return filled($class->extra_cost_label) ? "{$concept} ({$class->extra_cost_label})" : $concept;
    }

    protected static function defaultPaymentMethod(): string
    {
        $channel = PaymentChannel::query()
            ->where('is_active', true)
            ->orderBy('category')
            ->orderBy('name')
            ->value('name');

        return $channel ?? 'transferencia_bs';
    }

    protected static function latestEnrollment(CourseClass $class, Student $student): ?object
    {
        return DB::table('course_class_students')
            ->where('course_class_id', $class->id)
            ->where('student_id', $student->id)
            ->orderByDesc('id')
            ->first();
    }
}