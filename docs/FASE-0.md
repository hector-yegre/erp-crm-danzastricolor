# Fase 0 — Higiene y Correcciones Críticas

> Proyecto: Danzas Tricolor (ERP/CRM académico — Laravel 13 + Filament 5)
> Rama: `feat-dev` · Estado: ✅ Implementada y verificada

---

## Objetivo general

Corregir los defectos críticos detectados en la auditoría **sin alterar la lógica de negocio existente**: errores de sintaxis que rompían flujos, vulnerabilidades de seguridad, código muerto/conflictivo y cuellos de botella del cron diario. Todo validado contra el entorno real antes de commitear.

---

## Trabajo realizado

### 1. Bugs críticos (commits `2ca2c21`, `fd7b7f8`, `084bb10`, `b3f346e`, `ec13f76`)

| Problema | Solución |
|---|---|
| `FeeStatusNotification.php` abría con `<?php>` (fatal error del cron al notificar) | Tag corregido a `<?php` |
| Los correos decían "el estudiante" porque no existía el accesor usado | Agregado `getFullNameAttribute()` a `Student` |
| Stub `CheckFeesStatus` duplicaba la firma `fees:check-status` | Eliminado (quedó solo el comando real) |
| `Roles.php` era PHP inválido (`case` dentro de `class`, namespace errado) | Reescrito como enum válido `App\Suport\Roles` con `HasLabel` |
| Flujo SetPassword roto: escribía columna inexistente `terms_accepted_at` | Ahora usa `manifest_accepted_at` + registra en `manifesto_acceptances` (con IP) + bloquea reuso del enlace firmado; eliminada copia muerta del controlador |
| Registro de inscripción sin transacción: fallo a mitad dejaba datos huérfanos | Envuelto en `DB::transaction`; notificación solo tras commit |
| El pago de inscripción no quedaba vinculado a su cuota | `payments.student_fee_id` apunta ahora a la primera cuota |

### 2. Enlace de set-password daba 403 "Invalid signature" (commit `067e3f9`)

**Causa:** la firma cubría la URL absoluta (esquema+host+puerto). El enlace se generaba desde un origen (p. ej. `http://localhost:8000`) distinto del `APP_URL` (`https://gestion.danzastricolor.com`) o del host con que se abría.

**Solución:** firma **relativa** (solo path+query, host-independiente):
- `routes/web.php`: middleware `signed:relative`
- `SetPassword::mount()`: `hasValidSignature(false)`
- `StudentRegisteredNotification`: genera firma relativa y antepone el origen actual al href del correo

**Verificado en vivo:** HTTP 200 con Host `127.0.0.1:8000`, `localhost:8000` y `gestion.danzastricolor.com`. Alterar `{user}`, expiración o firmas antiguas → rechazadas.

⚠️ Los enlaces enviados **antes** de este fix siguen inválidos → usar la nueva acción **"Reenviar Bienvenida"** (ver §3).

### 3. Fase 0 propia (commits `c41ee1e`, `8f353b8`, `0941afb`, `0a1dfb1`, `b34d5d5`, `7ddb1dc`)

#### A. Blindaje de asignación masiva
Eliminado `protected $guarded = []` en `Student`, `CourseClass` y `AcademicLevel` (anulaba el `$fillable`). Ahora `guarded=['*']` por defecto y solo pasan los campos declarados.

#### B. Índices en `student_fees` (migración `2026_08_22_000001`)
- Índice compuesto `(status, due_date)` → acelera las consultas del cron.
- Único `(student_id, period)` → impide cuotas mensuales duplicadas.
- Pre-chequeado: 0 duplicados existentes. Aplicada con éxito.

#### C. Cron `fees:check-status` optimizado
- Eager loading `student.representative.user` + `student.user` (elimina N+1: ~3 queries por cuota).
- Update masivo por chunk en vez de fila por fila.
- Scheduler con `->withoutOverlapping()` (lock en cache database).
- Ejecutado manualmente: corre limpio, sin efectos sobre datos vigentes.

#### D. Acción "Reenviar Bienvenida" (StudentsTable)
Reenvía el correo completo (enlace firmado nuevo de 7 días + PDF recibo/constancia) para alumnos cuyo enlace expiró o quedó inválido:
- Visible solo si hay usuario objetivo (alumno adulto o representante) **y** aún no completó registro (`manifest_accepted_at` null).
- Bloquea el envío sin pago aprobado (los PDF lo requieren) avisando el motivo.
- Para menores resuelve automáticamente el usuario del representante.

#### E. Contraseña temporal eliminada
`TempPass123!` (compartida y conocida) → `Str::password(16)` aleatoria por usuario. El acceso real se define vía enlace firmado. **Comportamiento nuevo intencional:** quien ignore el correo ya no puede entrar con la clave vieja; recuperación = acción "Reenviar Bienvenida". Usuarios previos intactos.

#### F. Bienvenida encolada (`ShouldQueue`)
La generación de 2 PDFs (DomPDF) y el envío SMTP salieron del request HTTP. Configurada con `tries=3`, backoff `[60, 300]`.

---

## ⚠️ Notas operativas

1. **Queue worker obligatorio** para correos de bienvenida (y recordatorios ya encolados):
   - Local: `php artisan queue:work` en otra terminal.
   - Producción: supervisor/systemd (ver Fase 5).
2. **Hay 2 jobs antiguos pendientes** en la tabla `jobs` (previos a esta fase). Al levantar un worker se enviarán como correos reales. Si no corresponden, vaciar con `php artisan queue:clear`.
3. `.env` sin modificaciones. Credenciales SMTP visibles en revisión → **rotar la contraseña de aplicación de Gmail**.
4. En producción tras proxy HTTPS conviene configurar `TrustProxies` para que el href absoluto del correo use `https`.

## Verificación ejecutada

- `php -l` limpio en todos los archivos tocados.
- 13 aserciones estructurales OK (guardeds, índices, unique rechaza duplicados con rollback, ShouldQueue, tries, TempPass eliminado, acción presente, cron optimizado).
- `migrate` aplicada; `schedule:list` muestra el evento; comando ejecutado end-to-end sin errores.
- Firma relativa probada contra 5 orígenes distintos + casos de tampering/expiración.

## Commits de la fase

```
2ca2c21 fix(notificaciones): tag php invalido + full_name
fd7b7f8 fix(console): elimina stub duplicado fees:check-status
084bb10 fix(support): enum Roles reparado
b3f346e fix(auth): manifest_accepted_at + guard anti-reuso + copia muerta fuera
ec13f76 fix(inscripcion): DB::transaction + pago vinculado a primera cuota
067e3f9 fix(auth): firma relativa del enlace set-password (403 invalid signature)
c41ee1e refactor(models): elimina guarded vacio
8f353b8 perf(db): indices student_fees
0941afb perf(console): cron sin N+1 + withoutOverlapping
0a1dfb1 feat(filament): accion Reenviar Bienvenida
b34d5d5 fix(security): password aleatoria en inscripcion
7ddb1dc perf(notifications): bienvenida encolada
```

## Pendiente (siguientes fases)

Fase 1 Arquitectura (Policies, Services, Events) · Fase 2 Motor de mensualidades · Fase 3 Invitaciones a clases temporales · Fase 4 Portal externo · Fase 5 Tests/despliegue. Decisiones de producto pendientes: método de cobro de invitaciones, tipo de portal externo, origen del precio de mensualidad, estrategia de generación de cuotas.
