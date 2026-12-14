<?php
namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StudentFee extends Model
{
    use HasFactory;

    protected $fillable = [
        'student_id',
        'academic_level_id',
        'period',
        'amount',
        'due_date',
        'status',
        'exonerated',
        'exoneration_reason',
        'grace_days',
        'late_fee_percent',
        'last_reminder_sent_at',
    ];

    protected $casts = [
        'due_date' => 'date',
        'amount' => 'decimal:2',
        'exonerated' => 'boolean',
        'grace_days' => 'integer',
        'late_fee_percent' => 'float',
        'last_reminder_sent_at' => 'datetime',
    ];

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function academicLevel(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'student_fee_id');
    }

    /**
     * ¿La cuota ya superó su vencimiento efectivo (día de vencimiento + días
     * de gracia vigentes al momento de crearla)?
     *
     * @param  Carbon|null  $reference  Fecha de referencia (por defecto hoy).
     */
    public function isEffectivelyOverdue(?Carbon $reference = null): bool
    {
        $due = $this->due_date;

        if (! $due) {
            return false;
        }

        $reference ??= now();

        $effective = $due->copy()->addDays((int) ($this->grace_days ?? 0));

        return $effective->startOfDay()->lt($reference->copy()->startOfDay());
    }

    /**
     * Recargo fijo (%) por pago fuera de los días de gracia, calculado sobre
     * el monto de la cuota. Solo aplica a cuotas aún adeudadas.
     */
    public function surchargeAmount(): float
    {
        if ($this->exonerated) {
            return 0.0;
        }

        if (! in_array($this->status, ['pending', 'partially_paid', 'overdue'], true)) {
            return 0.0;
        }

        if (! $this->isEffectivelyOverdue()) {
            return 0.0;
        }

        return round(((float) $this->amount) * ((float) $this->late_fee_percent) / 100, 2);
    }

    /**
     * Total a pagar de la cuota (monto + recargo si está vencida).
     */
    public function totalDue(): float
    {
        return round((float) $this->amount + $this->surchargeAmount(), 2);
    }

    /**
     * Total ya abonado en pagos aprobados vinculados a esta cuota (USD).
     */
    public function paidAmount(): float
    {
        if ($this->relationLoaded('payments')) {
            return round((float) $this->payments
                ->where('status', 'approved')
                ->sum('amount_in_usd'), 2);
        }

        return round((float) $this->payments()
            ->where('status', 'approved')
            ->sum('amount_in_usd'), 2);
    }

    /**
     * Saldo pendiente real de la cuota (total exigible menos lo ya abonado).
     */
    public function remainingBalance(): float
    {
        if ($this->exonerated || $this->status === 'paid') {
            return 0.0;
        }

        return round(max($this->totalDue() - $this->paidAmount(), 0.0), 2);
    }
}