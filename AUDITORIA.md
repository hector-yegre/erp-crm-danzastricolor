# Auditoría Técnica y Funcional — Danzas Tricolor

> **Proyecto:** sistema de gestión académica y cobranza de la escuela de danza "Danzas Tricolor"
> **Ruta:** `/home/hector/danzas-tricolor`
> **Fecha de la auditoría:** 2026-09-21
> **Tipo:** auditoría descriptiva + hallazgos (solo lectura, sin modificación de código)

---

## 1. Resumen ejecutivo

Danzas Tricolor es un **ERP/CRM académico** construido sobre **Laravel 13 + Filament 5** cuyo objetivo es digitalizar la operación de una academia de danza: inscripción de alumnos (menores por medio de su representante, o adultos), control de niveles académicos y clases, generación y cobro de **mensualidades**, gestión de **pagos multimoneda con comprobantes**, notificaciones al personal y a las familias, y un **portal familiar** de autoservicio.

El sistema consta de **dos paneles aislados por construcción**:

| Panel | Ruta | Audiencia | Regla de acceso |
|---|---|---|---|
| Administrativo | `/admin` | staff (`root`, `admin`, `secretary`, `teacher`, `staff` legacy) | `RestrictPanelAccess` — solo personal |
| Portal familiar | `/portal` | `student` y `representative` | `EnsurePortalRole` — solo externos |

La cobranza es **semi-automática**: el cron genera cuotas mensuales (día 1) y verifica vencimientos/recordatorios (diario), pero el cobro real se cierra con un **flujo de aprobación humana**: la familia sube un comprobante desde el portal y el personal lo aprueba o rechaza en `/admin`.

---

## 2. Stack tecnológico

| Componente | Detalle |
|---|---|
| Framework | Laravel `^13.17` (PHP `^8.3`) |
| Panel de administración | Filament `^5.0` (2 paneles: admin y portal) |
| Base de datos | SQLite (`database/database.sqlite`), colas `database`, caché `database`, sesiones `database` |
| PDFs | `barryvdh/laravel-dompdf` |
| Roles y permisos | `spatie/laravel-permission` (coexiste con columna `users.role`) |
| Pruebas | Pest (stubs de ejemplo; sin suite real todavía) |
| Notificaciones | Correo SMTP (Gmail) + campana in-app (`database` channel con formato Filament) |
| Tareas programadas | scheduler Laravel (`routes/console.php`) + queue worker obligatorio |

### Componentes implementados en código

```
app/
├── Console/Commands/        → fees:generate-monthly · fees:check-status
├── Enums/                   → EnrollmentStatus, FeeStatus, LevelHistoryStatus,
│                              PaymentMethod, PaymentStatus
├── Events/                  → PaymentApproved, PaymentStatusChanged, StudentPromoted
├── Filament/
│   ├── Pages/               → RegisterStudent (wizard), auth/SetPassword
│   ├── Portal/              → PortalDashboard + 4 widgets familiares
│   ├── Resources/           → AcademicLevels, Classrooms, CourseClasses,
│   │                          Payments, Representatives, StudentFees, Students
│   └── Widgets/             → StatsOverview (métricas admin)
├── Http/Middleware/         → EnsurePortalRole, RestrictPanelAccess
├── Listeners/               → NotifyFamilyOfPaymentDecision,
│                              ReconcileStudentFeePayment, SendPromotionNotification
├── Models/                  → 7 modelos + pivote tipado AcademicStudentPivot
├── Notifications/           → FeeStatus, PaymentStatus, StudentRegistered
├── Observer/                → StudentObserver (crea/víncula usuarios)
├── Providers/Filament/      → AdminPanelProvider, PortalPanelProvider
└── Suport/                  → DayOfWeek (enum), Roles (enum)
```

---

## 3. Arquitectura

```mermaid
flowchart TD
    subgraph Clientes
        A[Personal<br/>root/admin/secretary/teacher] -->|verifica en /admin| P1
        F[Representantes y Estudiantes<br/>menores/adultos] -->|acceden a /portal| P2
    end

    subgraph Laravel
        P1["Panel ADMIN<br/>(Filament)"]
        P2["Panel PORTAL<br/>(Filament)"]

        subgraph Seguridad
            M1[RestrictPanelAccess<br/>solo staff]
            M2[EnsurePortalRole<br/>solo student/rep.]
        end

        P1 --- M1
        P2 --- M2

        subgraph Sabores de dominio
            EV[Events: StudentPromoted<br/>PaymentApproved<br/>PaymentStatusChanged]
            LS[Listeners: ReconcileStudentFeePayment<br/>NotifyFamilyOfPaymentDecision<br/>SendPromotionNotification]
            OB[StudentObserver] 
            USR[User::booted → syncRoles]
        end

        subgraph Tareas programadas
            CRON1[ fees:generate-monthly<br/>día 1 · 00:05 · sin overlap ]
            CRON2[ fees:check-status<br/>diario · 08:00 · sin overlap ]
        end
    end

    subgraph Colas
        Q[(queue: database)]
        CI[queue worker<br/>correos + PDFs DomPDF]
    end

    subgraph Datos
        DB[(SQLite)]
    end

    P1 <--> EV --> LS --> Q --> CI
    Q --> CI
    CRON1 --> DB
    CRON2 --> DB
    OB --> DB
    USR --> DB
    CI --> DB
    CI -. envío SMTP .-> GMAIL[SMTP Gmail]
    DB <--> P1
    DB <--> P2
```

### Registro de eventos y listeners

- `AcademicStudentPivot` dispara `StudentPromoted` al crearse una fila `active`.
- `Payment::saved` dispara `PaymentApproved` (si entra/sale de `approved`) y `PaymentStatusChanged` (toda transición).
- Los listeners se registran por **auto-descubrimiento de Laravel 13** (type-hint del evento), no manualmente.
- `SendPromotionNotification` corre **en cola con `afterCommit`** (3 reintentos, backoff 60/300s).

---

## 4. Modelo de negocio

### 4.1 Propuesta de valor

Digitalizar el ciclo completo del estudiante en la academia de danza:

1. **Captación/inscripción** asistida por el personal (wizard), con contrato digital (manifiesto) y documentación (`docs_submitted`).
2. **Seguimiento académico**: historial de niveles (promociones) y clases (recurrentes o temporales) con fechas de entrada/salida.
3. **Cobranza recurrente**: mensualidades generadas automáticamente, recordatorios, vencimientos y control de deuda por familia.
4. **Pagos multimoneda** (VES, USD; Pago Móvil, transferencia, Zelle, Binance USDT, punto de venta, efectivo) con tasa BCV, equivalente USD y comprobante adjunto.
5. **Transparencia para la familia**: portal con deuda, próximos vencimientos, clases, cuotas e historial de pagos.
6. **Evidencia documental**: recibo de pago y constancia de inscripción en PDF.

### 4.2 Actores y roles

Roles existentes (enum `App\Suport\Roles`, columna `users.role` y roles Spatie):

| Rol | Tipo | Acceso | Funciones principales |
|---|---|---|---|
| `root` | staff | `/admin` | Aprobar pagos, presupuestar, todo |
| `admin` | staff | `/admin` | Gestión completa + aprobar/rechazar comprobantes |
| `secretary` | staff | `/admin` | Administración + aprobar/rechazar comprobantes |
| `teacher` | staff | `/admin` | Consulta/gestión de clases y estudiantes |
| `staff` (legacy) | staff | `/admin` | Rol histórico del seeder |
| `representative` | externo | `/portal` | Ve y gestiona a sus estudiantes (menores) |
| `student` | externo | `/portal` | Ve su propia información (adultos) |

**Modelo de acceso**: `User::isStaff()` combina roles Spatie + columna `users.role` (por usuario real detectado sin rol Spatie). El portal aísla por construcción: no usa `discover*`, registra explícitamente sus páginas/widgets.

### 4.3 Reglas de negocio cerradas

| Regla | Valor |
|---|---|
| Vencimiento de cuotas | **Día 10** de cada mes |
| Generación de cuotas | Día 1, 00:05 (`monthlyOn`) — idempotente |
| Nivel sin precio | Se omite la generación y se reporta |
| Aprobación/rechazo de comprobantes | Solo `root`, `admin`, `secretary` |
| Inscripción genera | 12 cuotas; **la primera queda `paid`**; `payment` `approved` vinculado a la 1ª cuota |
| Recordatorio | 3 días antes del vencimiento (estado `pending`) |
| Vencida | `pending`/`partially_paid` con `due_date < hoy` → `overdue` |
| Portal | Login compartido; aislamiento por rol |

### 4.4 Catálogo de estados (enums)

**FeeStatus** (`fees.status`): `pending` Pendiente · `partially_paid` Abonado · `paid` Pagado · `overdue` Vencido

**PaymentStatus** (`payments.status`): `pending` · `approved` · `rejected`

**PaymentMethod**: `pago_movil` · `transferencia_bs` · `efectivo_bs` · `efectivo_usd` · `zelle` · `binance` (USDT) · `punto_de_venta`

**EnrollmentStatus** (`course_class_students.status`): `active` · `transferred` · `finished` · `dropped`

**LevelHistoryStatus** (`academic_student.status`): `active` · `promoted` · `completed` · `dropped`

**Student.status**: `active` · `inactive` · `suspended`

---

## 5. Modelo de datos (ER)

```mermaid
erDiagram
    users ||--o{ students : "user_id"
    users ||--o{ representatives : "user_id"
    users ||--o{ manifesto_acceptances : ""
    users ||--o{ notifications : "notifiable (morph)"

    students ||--o{ representatives : "representative_id (menor)"

    students ||--o{ academic_student : ""
    academic_student }o--|| academic_levels : ""
    academic_student }o--|| users : "user_id (quién asignó)"

    students ||--o{ course_class_students : ""
    course_class_students }o--|| course_classes : ""
    course_class_students }o--o| academic_levels : "academic_level"
    course_class_students }o--o| payments : "payment_id"
    course_class_students }o--|| users : "user_id"

    students ||--o{ student_fees : ""
    student_fees }o--o| academic_levels : "academic_level_id"

    students ||--o{ payments : ""
    payments }o--o| student_fees : "student_fee_id"
    payments }o--o| users : "approved_by"
```

### 5.1 Diccionario de tablas

| Tabla | Claves | Campos principales | Notas |
|---|---|---|---|
| `users` | PK | name, email (unique), password, `role` enum, `manifest_accepted_at` | Autenticación + rol; sincroniza rol Spatie en `saved` |
| `academic_levels` | PK | name, description, `is_active`, `hierarchy`, **`price`** | `price` esperado por código/UI, **migración borrada en git** (ver Hallazgos) |
| `academic_student` | PK, FK student/level/user | `status`, `started_at`, `finished_at` | Historial de niveles; dispara `StudentPromoted` |
| `representatives` | PK, FK user | first/last_name, id_document (unique), phone, email, address, `docs_submitted` | Un representante puede tener N estudiantes |
| `students` | PK, FK user (nullable), FK representative (nullable), softDeletes | datos personales, `birth_date`, `payment_due_day`, `status`, `is_adult`, `registration_date`, `docs_submitted` | `user_id` NULL = adulto autogestionado; con `representative_id` = menor |
| `course_classes` | PK | name, `type` (recurrent/temporary), fechas, `capacity`, `schedule` (JSON), `is_active`, location, desc | Horarios como JSON |
| `course_class_students` | PK, FK class/student/level/user, FK payment (nullable) | `status`, `is_active`, `enrolled_at`, `finished_at` | Inscripción a clase con historial |
| `student_fees` | PK, FK student, FK level (nullable), **UNIQUE (student_id, period)**, **INDEX (status, due_date)** | `period` "YYYY-MM", `amount`, `due_date`, `status` | Cuota mensual; índice único anti-duplicado |
| `payments` | PK, FK student, FK student_fee (nullable), FK approved_by | método, `amount`, `currency` (USD/VES), `exchange_rate`, `amount_in_usd`, referencia, `receipt_path`, `status`, `approved_at`, `rejection_reason` | Multi-moneda + comprobante |
| `manifesto_acceptances` | PK, FK user | `accepted_at`, `ip_address` | Contrato digital; anti-reuso vía `users.manifest_accepted_at` |
| `notifications` | PK uuid, morph `notifiable` | type, data, read_at | Campaña Filament (`data.format=filament`) |
| spatie `roles`/`permissions`/`model_has_roles` | — | — | Fuente secundaria de roles |

---

## 6. Flujos principales (diagramas de flujo)

### 6.1 Inscripción de estudiante

```mermaid
flowchart TD
    A[Staff abre /admin → Proceso de Inscripción] --> B[Wizard Paso 1: Estudiante]
    B --> C{¿Es mayor de edad?}
    C -- No --> D[Wizard Paso 2: Representante]
    C -- Sí --> E[Wizard Paso 3: Pago de inscripción]
    D --> E
    E --> F["Completar Inscripción (clic)"]
    F --> G[DB::transaction]
    G --> H{Crear/recuperar User y Representative}
    H --> I[Crear Student status=active]
    I --> J[Generar 12 cuotas<br/>1ª paid · 11 pending · vence día de mes]
    J --> K[Crear Payment approved<br/>vinculado a la 1ª cuota]
    K --> L[COMMIT]
    L --> M[Notificación encolada StudentRegisteredNotification]
    M --> N[Correo bienvenida: enlace firmado 7 días + PDF recibo + PDF constancia]
    M --> O[Campana staff: inscripción exitosa]
```

### 6.2 Bienvenida / Set-Password / Manifiesto

```mermaid
flowchart TD
    A[Familia abre enlace set-password] --> B{Middleware signed:relative válido?}
    B -- No --> X[403 Enlace inválido o expirado]
    B -- Sí --> C{manifest_accepted_at == null?}
    C -- No --> D[Redirigir a /admin/login o /portal/login según rol]
    C -- Sí --> E[Formulario: contraseña + confirmar + manifiesto]
    E --> F{Marcó aceptar manifiesto?}
    F -- No --> G[Validación: Debes aceptar la normativa]
    F -- Sí --> H[User.password = hash · manifest_accepted_at = now]
    H --> I[Crear manifesto_acceptances con IP]
    I --> J[Login automático]
    J --> K{Es staff?}
    K -- Sí --> L[/admin]
    K -- No --> M[/portal]
```

### 6.3 Cobranza recurrente (mensualidades)

```mermaid
flowchart LR
    subgraph Cron
        C1[ fees:generate-monthly<br/>día 1 · 00:05 ]
        C2[ fees:check-status<br/>diario · 08:00 ]
    end

    C1 --> A[Estudiantes activos con nivel activo]
    A --> B{Nivel tiene price?}
    B -- No --> R[Omitir y reportar 'Sin precio definido']
    B -- Sí --> D[firstOrCreate student_id+period<br/>amount=price · due_date día 10 · status=pending]
    D --> E[Índice único evita duplicados]

    C2 --> F[Cuotas pending/partially_paid<br/>vence antes de hoy]
    F --> G[Update masivo → overdue]
    G --> H[Email + campana FeeStatusNotification overdue]

    C2 --> I[Cuotas pending con vencimiento en 3 días]
    I --> J[Email + campana FeeStatusNotification reminder]
```

### 6.4 Pago con comprobante (pagina cerrada)

```mermaid
flowchart TD
    A[Familia en /portal → Mis cuotas] --> B[Acción Subir Comprobante]
    B --> C{ownsStudent validación en servidor}
    C -- No --> X0[403]
    C -- Sí --> D[Form: estudiante → cuota sin pagar → método → moneda → monto → tasa BCV → referencia → comprobante ≤4MB]
    D --> E[Calcular equivalente USD]
    E --> F[Crear Payment status=pending vinculado a la cuota]
    F --> G[Campana a todo el staff: nuevo comprobante]
    F -. Aviso .-> H[Staff en /admin/payments]
    H --> I{Aprobar o Rechazar}
    I -- Rechazar --> J[Motivo obligatorio → status=rejected]
    J --> K[Email + campana a la familia con motivo]
    I -- Aprobar --> L[status=approved + approved_by + approved_at]
    L --> M[Evento PaymentApproved → ReconcileStudentFeePayment]
    M --> N{Suma USD aprobados ≥ monto cuota?}
    N -- Sí --> O[fee → paid]
    N -- No, > 0 --> P[fee → partially_paid]
    N -- 0 --> Q[fee → pending/overdue según fecha]
    O --> S[Email + campana familia: Pago aprobado]
    P --> S
    S --> T[Staff puede descargar Recibo PDF]
```

### 6.5 Promoción de nivel académico

```mermaid
flowchart TD
    A[Staff asigna nivel activo en Historial Académico] --> B[Pivote academic_student creado status=active]
    B --> C[Nivel previo activo → cierra como 'promoted']
    B --> D[Evento StudentPromoted]
    D --> E[Listener SendPromotionNotification<br/>cola · afterCommit · 3 reintentos]
    E --> F[Destinatario: rep->user ?? student->user]
    F --> G[Email: avance de nivel]
    F --> H[Campana /portal: Avance de nivel]
```

---

## 7. Comandos y tareas programadas

| Comando | Schedule | Descripción |
|---|---|---|
| `fees:generate-monthly [--period=YYYY-MM] [--dry-run]` | día 1 · 00:05 · `withoutOverlapping` | Genera cuotas del período (idempotente) |
| `fees:check-status` | diario · 08:00 · `withoutOverlapping` | Marca `overdue` y envía recordatorios |

Notas: `--dry-run` simula sin escribir; período inválido rechazado; nivel sin precio se omite y lista en el reporte. Requiere **queue worker activo** para los correos.

---

## 8. Hallazgos del auditor

> Ordenados por severidad. Ninguno fue corregido en esta auditoría (solo lectura).

### 🔴 Crítico
1. **Migración `price` eliminada del repositorio.**
   `git status` muestra `D database/migrations/2026_08_22_000002_add_price_to_academic_levels_table.php`.
   El código la exige: `AcademicLevel::$fillable` incluye `price`, `AcademicLevelsTable/Infolist` la muestran, y `GenerateMonthlyFees` lee `$level->price`.
   **Riesgo:** una instalación limpia (`migrate:fresh`) no crearía la columna → la generación de cuotas ignoraría montos y las pantallas de niveles fallarían. La BD actual probablemente la tiene por haberse ejecutado antes del borrado.
   **Acción sugerida:** restaurar/regenerar la migración y verificarla en entorno limpio.

2. **Credenciales SMTP expuestas en `.env`** (archivadas en el repo): `MAIL_PASSWORD` contiene una app-password de Gmail en claro (`hectoryegre@gmail.com`), con `APP_DEBUG=true` sobre un dominio de producción (`gestion.danzastricolor.com`).
   **Acción sugerida:** rotar inmediatamente la contraseña de la cuenta Gmail, mover secretos a variables de entorno no versionadas y apagar debug en producción.

### 🟠 Alto
3. **Seeder con contraseñas en texto plano y roles duplicados.**
   `DatabaseSeeder` crea 2 admins con `'password' => 123456` (no hasheado intencionalmente pero débil) y duplica la lógica de `firstOrCreate` con `syncRoles` solo al último.
   **Acción sugerida:** usar `Hash::make` o StrongPassword, revisar intención de los 2 admins.

4. **Doble fuente de verdad para roles** (`users.role` + Spatie `roles`).
   Se mitiga con `effectiveRoleNames()`/`isStaff()`, pero hay riesgo de desincronización. Considerar migrar a una sola fuente (p. ej. Spatie).

5. **Cambios sin commitear** en `feat-dev`: varios archivos modificados y 4 archivos nuevos sin commit (p. ej. `ClassesRelationManager`, migración de `hierarchy`, PWA manifests). Riesgo de pérdida y de commitear sin intención.

### 🟡 Medio
6. **Aprobación manual de cuotas sin pasar por pagos.**
   `approvePayment` en `StudentFeesTable` fuerza `status=paid` sin crear pago vinculado; documentos cómo caso conocido (Fase 2). Genera inconsistencias entre ingresos registrados y cuotas pagadas.
7. **Registro de auditoría incompleto en cuotas:** `approved_by/approved_at` existen solo en `payments`; la aprobación manual de cuotas no deja trazabilidad.
8. **`AcademicLevel::deleting` envía notificación Filament desde modelo** (acoplamiento modelo→UI); en contexto no-Filament (jobs/console) la notificación esruena en el vacío.
9. **Backlog del portal** (documentado en Fase 3): sin cambio de contraseña, sin descarga de recibo PDF, perfil de solo lectura, sin notificación puntual de aprobación por la vía de la campana (sí por correo).

### 🟢 Bajo / Notas técnicas
10. **PHP CLI sin driver `pdo_sqlite`** en el entorno WSL auditado (el app killer usa otro runtime o falla); verificar el runtime real para ejecutar comandos.
11. **Sin suite de pruebas real** (solo stubs `ExampleTest` de Pest). Las fases documentan verificaciones transaccionales ad-hoc, pero no hay tests persistentes.
12. Comentarios/SQL correcto documentado: en `whereHas` se usa `academic_student.status` (no `wherePivot`) — patrón correcto que debe preservarse.
13. `students.email/id_document` únicos nullable: el formulario de inscripción genera email temporal (`temp_*@danzastricolor.com`) cuando no hay correo; revisar el limpieza de duplicados en reintentos.

### Lo que se está haciendo bien
- **Bloqueo de asignación masiva** (sin `$guarded=[]`, `$fillable` explícitos).
- **Firma relativa** en set-password (independiente de host/puerto).
- **Idempotencia** en generación de cuotas (único + `firstOrCreate`).
- **`withoutOverlapping`** en ambos crons.
- **Eager loading / updates por chunk** en el cron (sin N+1).
- **Validación de propiedad en servidor** (`ownsStudent`) antes de crear pagos del portal.
- **Transacciones atómicas** en inscripción y eventos `afterCommit`.
- **Seguridad por defecto** en middleware de paneles (403 para roles equivocados).

---

## 9. Historias de usuario — Estado actual del sistema

> Inventario funcional del sistema TAL COMO ESTÁ implementado, por módulo, con criterios de aceptación verificables.

### Módulo: Inscripción y Registro

**HU-01 · Registrar un estudiante menor (con representante)**
Como secretaria del staff, quiero inscribir a un alumno menor con todos sus datos y los de su representante, para incorporarlo a la academia.
- [ ] Asistente de 3 pasos (Estudiante → Representante → Pago de inscripción).
- [ ] El paso Representante solo se muestra para menores de edad.
- [ ] Se apoya en representante existente o se crea uno nuevo.
- [ ] Se crean 12 cuotas mensuales; la primera queda `paid`.
- [ ] Se registra el pago de inscripción como `approved` vinculado a la primera cuota.
- [ ] Todo ocurre dentro de una transacción (si algo falla, no quedan datos huérfanos).

**HU-02 · Registrar un estudiante adulto autogestionado**
Como secretaria, quiero inscribir a un alumno mayor de edad sin representante, para que gestione su propia cuenta.
- [ ] El wizard omite el paso de representante.
- [ ] Se crea un usuario propio del estudiante con su correo.

**HU-03 · Recibir bienvenida por correo con contraseña y manifestos**
Como familia recién inscrita, quiero recibir un correo con un enlace para crear mi contraseña y aceptar la normativa, con los documentos PDF adjuntos.
- [ ] El correo se encola (queue worker) con reintentos.
- [ ] Incluye PDF de Recibo de Inscripción y PDF de Constancia.
- [ ] El enlace es firmado, válido 7 días e independiente de host/puerto/esquema.
- [ ] Adjunta enlace de configuración de contraseña y firma de manifiesto.

**HU-04 · Reenviar correo de bienvenida**
Como staff, quiero reenviar la bienvenida cuando el enlace expiró o quedó inválido.
- [ ] Visible solo si el usuario objetivo no completó el registro (`manifest_accepted_at` nulo).
- [ ] Bloquea el envío si no existe pago aprobado (los PDFs lo requieren).
- [ ] Resuelve automáticamente el usuario del representante para menores.

**HU-05 · Establecer contraseña y firmar manifiesto**
Como familia, quiero crear mi contraseña y aceptar la normativa interna desde el enlace.
- [ ] Valida la firma relativa del enlace (403 si inválida/expirada).
- [ ] Bloquea reuso: si ya configuró la contraseña, redirige al login de su panel.
- [ ] Exige marcar la aceptación del manifiesto para continuar.
- [ ] Registra aceptación con IP en `manifesto_acceptances`.
- [ ] Tras completar, aterriza en `/admin` (staff) o `/portal` (familias).

### Módulo: Estudiantes y Representantes

**HU-06 · Gestionar estudiantes (CRUD con soft delete)**
Como staff, quiero listar, ver, editar, desactivar y reactivar estudiantes.
- [ ] Listado con búsqueda por nombre/apellido, cédula/pasaporte, teléfono, correo y representante.
- [ ] Soft delete (Desactivar) con vistas de papelera, restauración y borrado definitivo.
- [ ] Filtro de estado en sistema (activos / desactivados / todos).

**HU-07 · Ver historial académico del estudiante**
Como staff, quiero consultar los niveles por los que ha pasado un estudiante.
- [ ] Tarjetas por nivel con estatus (activo/promovido/completado/retirado) y fechas de inicio/fin.

**HU-08 · Asignar nivel académico y gestionar promociones**
Como staff, quiero asignar un nuevo nivel activo y cerrar el anterior como `promoted`.
- [ ] Al entrar un nivel `active`, el nivel activo previo se cierra automáticamente.
- [ ] Dispara notificación de "Avance de nivel" (correo + campana del portal).
- [ ] Controles de notificación (interna/email) en el formulario.

**HU-09 · Gestionar representantes**
Como staff, quiero administrar representantes (crear, editar, listar, eliminar).
- [ ] CRUD con datos legales (documento, teléfono, correo, dirección) y documentos enviados.

### Módulo: Niveles Académicos y Clases

**HU-10 · Gestionar niveles académicos con precio**
Como staff, quiero crear/editar niveles con su tarifa mensual y visibilidad.
- [ ] El precio es opcional; un nivel sin precio se omite en la generación de cuotas.
- [ ] Protege contra borrado si el nivel tiene estudiantes vinculados.
- [ ] Campo de orden jerárquico (`hierarchy`).

**HU-11 · Gestionar clases (recurrentes y temporales)**
Como staff, quiero crear clases con capacidad, horario (JSON), ubicación y vigencia.
- [ ] Tipo `recurrent` o `temporary` con fechas de inicio/fin opcionales.
- [ ] Inscripción de estudiantes por clase con estado (active/transferred/finished/dropped), fecha de ingreso/salida y nivel académico.
- [ ] Vinculación opcional a un pago.

### Módulo: Cobranza

**HU-12 · Generar cuotas mensuales automáticamente**
Como staff, quiero que el sistema genere la cuota de cada estudiante activo cada mes.
- [ ] Programado día 1 a las 00:05 sin solapamiento.
- [ ] Idempotente: re-ejecutar no duplica (único `student_id+period`).
- [ ] Monto desde `academic_levels.price`; vencimiento el día 10.
- [ ] Niveles sin precio se omiten y se listan en el reporte.
- [ ] Soporta `--period=YYYY-MM` y `--dry-run`.

**HU-13 · Marcar cuotas vencidas y recordar**
Como staff, quiero detectar cuotas vencidas y recordar las próximas por vencer.
- [ ] Diario a las 08:00, sin solapamiento.
- [ ] `pending`/`partially_paid` vencidas → `overdue`.
- [ ] Recordatorio 3 días antes del vencimiento (pendientes).
- [ ] Correo y campana del portal en ambos casos.

**HU-14 · Conciliar automáticamente la cuota con los pagos aprobados**
Como sistema, quiero que el estado de la cuota refleje la suma de pagos aprobados.
- [ ] Suma USD aprobados ≥ cuota → `paid`; > 0 → `partially_paid`; sin pagos → `pending`/`overdue`.
- [ ] Rol: al aprobar un pago se actualiza la cuota automáticamente.
- [ ] Al rechazar/reaperturar un pago la cuota revierte su estado.
- [ ] Proceso idempotente.

### Módulo: Pagos

**HU-15 · Registrar pago con comprobante y multimoneda**
Como staff o familia, quiero registrar un pago con método, moneda, tasa, monto y comprobante.
- [ ] Métodos venezolanos (Pago Móvil, transferencia Bs., efectivo Bs./USD, Zelle, Binance, punto de venta).
- [ ] Moneda VES o USD; si es VES se pide tasa BCV y se calcula el equivalente USD en vivo.
- [ ] Archivo de comprobante obligatorio: JPG, PNG, WEBP o PDF, máx 4 MB (disco público).
- [ ] Referencia/hash opcional.

**HU-16 · Aprobar o rechazar comprobantes (staff)**
Como admin/secretaria, quiero decidir sobre los comprobantes subidos.
- [ ] Aprobar: `approved` + `approved_by` + `approved_at`; requiere confirmación.
- [ ] Rechazar: motivo obligatorio (`rejection_reason`).
- [ ] Acciones visibles solo para `root`/`admin`/`secretary` sobre pagos `pending`.
- [ ] Al decidir, la familia recibe correo y campana (incluido el motivo si fue rechazo).

**HU-17 · Ver y descargar recibo PDF**
Como staff, quiero generar el recibo oficial de un pago aprobado.
- [ ] Acción "Recibo PDF" solo en pagos `approved`.
- [ ] PDF con logo, número de recibo, alumno/CI, cuota, método, montos, tasa, equivalente USD y sello APROBADO.
- [ ] Descarga vía `streamDownload` (compatible con Livewire).

**HU-18 · Vista previa del comprobante**
Como staff, quiero ver el comprobante (imagen o PDF) sin descargarlo.
- [ ] Modal con la imagen o vista previa del PDF si existe en disco público.

### Módulo: Portal familiar

**HU-19 · Ver estado de cuenta y próximos vencimientos**
Como familia, quiero conocer mi deuda total y el próximo vencimiento.
- [ ] Total adeudado en USD + número de cuotas por pagar.
- [ ] Próximo vencimiento marcado en rojo si ya venció.

**HU-20 · Ver mis cuotas mensuales**
Como familia, quiero listar las cuotas de mis estudiantes con estado.
- [ ] Muestra estudiante (si hay varios), período, nivel, monto, vencimiento y estado.
- [ ] Ordenado por período descendente.

**HU-21 · Subir comprobante de pago desde el portal**
Como familia, quiero subir el comprobante de una cuota sin pagar.
- [ ] Selección de estudiante y cuota (solo cuotas `pending`/`partially_paid`/`overdue`).
- [ ] Valida propiedad en servidor (`ownsStudent`), no confía en IDs del cliente.
- [ ] Crea `Payment` en `pending` vinculado a la cuota.
- [ ] Todo el staff recibe aviso en su campana de `/admin/payments`.

**HU-22 · Ver mis clases**
Como familia, quiero ver las clases activas en las que está inscrito el estudiante.
- [ ] Nombre, tipo (recurrente/temporal), lugar y fecha de inscripción (solo clases activas).

**HU-23 · Ver historial de pagos**
Como familia, quiero consultar mis últimos pagos.
- [ ] Últimos 50 pagos: fecha, cuota (o "pago suelto"), método, monto USD, referencia y estado.

### Módulo: Notificaciones

**HU-24 · Notificar decisiones y eventos por correo y campana**
Como sistema, quiero mantener informados a staff y familias.
- [ ] Bienvenida (correo + PDFs) · avance de nivel (correo + campana portal) · recordatorio/vencimiento de cuota (correo + campana) · decisión de comprobante (correo + campana).
- [ ] Notificaciones en cola con reintentos y backoff.
- [ ] Las campanas usan el formato `filament` para renderizar en ambos paneles.

### Módulo: Dashboard y métricas (admin)

**HU-25 · Ver métricas generales**
Como staff, quiero un resumen en el dashboard.
- [ ] Estudiantes activos (vs. totales), clases activas y niveles activos (refresco 30 s).

---

## 10. Backlog conocido (no implementado aún)

Documentado en `docs/FASE-*.md` (Fase 3 pendientes):

1. Cambio de contraseña desde el portal (hoy solo vía set-password).
2. Descarga del recibo PDF desde el portal (existe solo en `/admin`).
3. Perfil editable (datos de contacto) — hoy solo lectura.
4. Definición fina de permisos por vista por rol (backlog).
5. Método de cobro de invitaciones a clases temporales (decisión de producto pendiente).
6. Estrategia definitiva del origen del precio de mensualidad (hoy: nivel académico).
7. Deducción de mensualidad descontando proporcionalización de invitaciones (decisión de producto).
8. Sustitución de la aprobación manual de cuotas por el flujo completo de comprobantes.

---

## 11. Referencias

- Documentación de fases: `docs/FASE-0.md` (higiene/correcciones), `FASE-1.md` (fundamentos de dominio), `FASE-2.md` (cobros recurrentes), `FASE-3.md` (portal familiar).
- Rama activa: `feat-dev` (con cambios sin commitear al momento de la auditoría).
- Archivo de auditoría generado: `AUDITORIA.md` (este documento).