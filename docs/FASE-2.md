# Fase 2 — Cobros recurrentes y flujo de pagos

Fecha: 2026-08-22 · Rama: `feat-dev`

## Decisiones de negocio cerradas con el cliente

| Regla | Decisión |
|---|---|
| Día de vencimiento de cuotas | **Día 10** de cada mes |
| Nivel sin `price` definido | **Omitir la generación** y avisar en el reporte |
| Recibo PDF | Incluido en esta fase |
| Quién aprueba/rechaza pagos | **root, admin, secretary** |
| Acceso externo (rep./estudiante) | **Panel dedicado `/portal`** (Fase 3), login compartido |

## Alcance entregado

### 1. Generador mensual de cuotas (`fees:generate-monthly`)

Commit: `c370ec5`

- Para cada estudiante `active` con nivel académico activo crea
  `StudentFee` del período con `firstOrCreate([student_id, period], ...)`.
- Idempotente por diseño: el índice único `(student_id, period)` +
  `firstOrCreate` garantizan que re-ejecutar no duplica ni pisa cuotas
  existentes (incluida la primera cuota de la inscripción).
- Monto desde `academic_levels.price`; vencimiento día 10; estado `pending`.
- Opciones: `--period=YYYY-MM` y `--dry-run`.
- Nivel sin precio: se omite y aparece en la tabla final del reporte.
- Programado el día 1 a las 00:05 (`monthlyOn`) + `withoutOverlapping()`.

### 2. Flujo de pago con comprobante y aprobación

Commit: `4dc55be`

- `PaymentForm`: nuevo campo dependiente `student_fee_id` — lista solo las
  cuotas NO pagadas del estudiante seleccionado (`periodo · monto · estado`),
  nullable para pagos sueltos.
- `PaymentsTable`:
  - **Aprobar**: `approved` + `approved_by` + `approved_at`. El listener
    `ReconcileStudentFeePayment` (Fase 1) actualiza la cuota automáticamente
    (`partially_paid` / `paid`).
  - **Rechazar**: motivo obligatorio → `rejected` + `rejection_reason`.

### 3. Recibo PDF

Commit: `53b6e8a`

- Acción "Recibo PDF" en pagos `approved` (PaymentsTable).
- Vista `resources/views/pdf/payment-receipt.blade.php`: logo, N° recibo,
  fecha de aprobación, alumno/CI, cuota vinculada, método (enum), montos,
  tasa BCV, equivalente USD, referencia y sello APROBADO.

## Verificación (15 aserciones OK)

```
[OK] Primera corrida crea la cuota            [OK] Dry-run no escribió filas
[OK] Monto tomado del nivel ($50)             [OK] Nivel sin precio se omite y avisa
[OK] Vencimiento día 10                       [OK] No se creó cuota del período omitido
[OK] Estado inicial pending                   [OK] Rollback limpio
[OK] Vinculada al nivel correcto              [OK] PDF generado (%PDF header)
[OK] Segunda corrida NO duplica               [OK] PDF contenido razonable (~430 KB)
[OK] Solo existe una cuota del período        [OK] Período inválido rechazado
[OK] Dry-run reporta 1 a crear
```

Más lint OK, `schedule:list` muestra ambas tareas y boot correcto.

## Notas técnicas importantes

1. **Bug detectado y documentado**: dentro de `whereHas()` el closure recibe
   un builder normal del modelo relacionado, NO un `BelongsToMany`; usar
   `wherePivot()` ahí genera una columna fantasma `"pivot" = ?` silenciosa.
   En el comando se usa `where('academic_student.status', 'active')`.
2. La aprobación manual de cuotas (`approvePayment` en StudentFeesTable,
   root/admin) sigue forzando `status=paid` directamente; se revisará cuando
   exista el flujo completo de comprobantes del portal.
3. El generador respeta cuotas creadas manualmente para el mismo período
   (no sobrescribe monto ni estado).
4. Recordatorio operativo: el cron del sistema debe ejecutar
   `schedule:run` cada minuto y el queue worker debe estar activo para los
   correos.

## Fase 3 (acordada)

Portal `/portal` (panel Filament dedicado) para roles `student` y
`representative`: Mis Clases, Mis Pagos (subida de comprobante al mismo
estado `pending` que staff aprueba), Notificaciones in-app (database channel
ya se llena hoy) y Mi Perfil. Login compartido; aislamiento por construcción.
