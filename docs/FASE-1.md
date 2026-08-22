# Fase 1 — Fundamentos de dominio (enums, precio por nivel, acceso y eventos)

Fecha: 2026-08-22 · Rama: `feat-dev`

## Objetivo

Sentar las bases del dominio antes de automatizar cobros: catálogo con precios,
lenguaje común (enums), control de acceso seguro por defecto y eventos de
dominio para pagos y promociones.

## Alcance entregado

### 1. Mensualidad de referencia en niveles académicos

| Pieza | Detalle |
|---|---|
| Migration | `2026_08_22_000002_add_price_to_academic_levels_table.php` — `price decimal(10,2) nullable` |
| Modelo | `AcademicLevel` fillable + cast `decimal:2` |
| UI | TextInput `$` en formulario, columna money en tabla e infolist |

Decisiones:
- **Nulo permitido**: un nivel sin tarifa propia no bloquea nada; el generador
  mensual (Fase 2) usará este valor como tarifa base del período.
- Se eliminó la columna fantasma `capacity` del listado (no existe en esa
  tabla; pertenece a `course_classes`).

Commit: `c242b90`

### 2. Enums de dominio (`app/Enums/`)

| Enum | Valores | Contratos |
|---|---|---|
| `FeeStatus` | pending, partially_paid, paid, overdue | HasLabel, HasColor + `owingValues()` |
| `PaymentStatus` | pending, approved, rejected | HasLabel, HasColor |
| `PaymentMethod` | pago_movil, transferencia_bs, efectivo_bs, efectivo_usd, zelle, binance, punto_de_venta | HasLabel |
| `EnrollmentStatus` | active, transferred, finished, dropped | HasLabel, HasColor |
| `LevelHistoryStatus` | active, promoted, completed, dropped | HasLabel, HasColor |

Adopción dirigida (sin cambios visibles para el usuario):
- Selects con class-string de enum: `RegisterStudent`, `PaymentForm`,
  `StudentFeeForm`, ambos RelationManagers.
- Columnas/filtros vía `tryFrom()` con fallback al estado crudo.
- `Roles`: se agregaron los casos `ROOT` y `LEGACY_STAFF` que el seeder crea
  pero el enum omitía; helpers `staffRoleValues()` / `externalRoleValues()`.
- `User::isStaff()` combina **Spatie + columna `users.role`** — necesario
  porque se detectó un admin sin asignación Spatie.

Commits: `cc2715c`

### 3. Acceso al panel con default seguro

- Middleware `App\Http\Middleware\RestrictPanelAccess` registrado en
  `authMiddleware` del panel (después de `Authenticate`).
- Roles externos (`student`, `representative`) pueden autenticarse pero
  reciben **403** con mensaje claro y sesión cerrada, hasta implementar sus
  vistas restringidas (Fase 3).
- Backfill ejecutado una vez en dev: usuarios con `users.role` sin rol Spatie
  quedaron sincronizados (user #1 admin, user #3 student).

Commit: `1ab2bc1`

### 4. Eventos de dominio

**StudentPromoted**
- Origen: pivote `academic_student`. Nueva clase pivot
  `App\Models\Pivots\AcademicStudentPivot`; las relaciones
  `Student::academicLevels()`, `Student::currentAcademicLevel()` y
  `AcademicLevel::students()` la usan con `->using()`.
- Dispara cuando se **crea una fila `active`** (attach desde cualquier flujo,
  no solo la UI). Cerrar el nivel previo (`promoted`) NO notifica.
- Listener `SendPromotionNotification`: en cola, `afterCommit=true`,
  3 reintentos con backoff [60s, 300s]. Destinatario:
  `student->representative->user ?? student->user`.

**PaymentApproved**
- Origen: hook `saved` de `Payment`. Dispara cuando el pago **entra a**
  `approved` (creación o transición) o **sale de** `approved`
  (rechazo/reapertura revierte el efecto en la cuota).
- Listener `ReconcileStudentFeePayment` (síncrono, idempotente):
  - suma aprobados ≥ monto → `paid`
  - suma > 0 → `partially_paid`
  - sin aprobados → `pending` (u `overdue` si venció)
- Relaciones nuevas: `Payment::studentFee()`, `StudentFee::payments()`.
- Registro explícito en `AppServiceProvider::boot` con `Event::listen()`.

Commits: `a3b0280`

## Verificación

Script transaccional (rollback incluido) con **11 aserciones OK**:

```
[OK] Listener StudentPromoted registrado
[OK] Listener PaymentApproved registrado
[OK] Datos base presentes
[OK] Pago 40/100 => cuota partially_paid
[OK] Pagos 100/100 => cuota paid
[OK] Rechazo de pago => cuota vuelve a partially_paid
[OK] Rollback limpio (sin datos residuales)
[OK] Attach activo dispara StudentPromoted
[OK] Payload del evento correcto
[OK] Pago completo => paid
[OK] Rechazo total => cuota vuelve a pending
```

Más: `php -l` en 28 archivos tocados, `artisan schedule:list` y
`route:list` boot OK.

## Notas operativas y pendientes

1. El correo de promoción requiere **queue worker activo**
   (`php artisan queue:work`). Con `afterCommit`, si la transacción se
   revierte nunca se encola (sin correos fantasma).
2. La conciliación es idempotente: la inscripción ya marca la primera cuota
   como `paid`; re-ejecutar el listener sobre ella no cambia nada.
3. `approvePayment` (acción manual en StudentFeesTable) aún fuerza
   `status=paid` directamente sin pasar por pagos — se revisará al construir
   el flujo de comprobantes (Fase 2).
4. Los roles `staff`/`root` legacy siguen válidos; la definición fina de
   permisos por vista queda en backlog (Fase 3).
5. Recordatorio de seguridad: rotar credenciales SMTP expuestas en el
   `.env` compartido durante la auditoría.

## Siguiente fase (Fase 2)

Generador mensual idempotente de cuotas usando `academic_levels.price`
(comando programado), flujo de comprobante de pago del estudiante y PDF de
recibo.
