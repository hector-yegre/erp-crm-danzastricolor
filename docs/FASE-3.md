# Fase 3 — Portal familiar `/portal`

Fecha: 2026-08-22 · Rama: `feat-dev`

## Decisión técnica (elegida con el cliente)

**Opción B: panel Filament dedicado en `/portal`.**
Aislamiento por construcción: el panel no usa `discover*`, solo registra
explícitamente sus páginas y widgets, por lo que ninguna ruta o recurso del
panel admin es alcanzable desde el portal. Login compartido: las mismas
cuentas `users` sirven para ambos paneles; el rol decide a dónde puede ir.

```
/admin   → staff (root, admin, secretary, teacher)  · RestrictPanelAccess
/portal  → student y representative                 · EnsurePortalRole
```

## Alcance entregado

### 1. Panel y seguridad (commit `16890b6`)

| Pieza | Detalle |
|---|---|
| `PortalPanelProvider` | id `portal`, path `/portal`, login propio, branding "Danzas Tricolor · Familias", color ámbar |
| `EnsurePortalRole` | Solo roles externos entran; el staff recibe 403 con mensaje orientativo |
| `User::ownsStudent()` | Validación de propiedad reutilizando `getAccessibleStudentIds()` |

### 2. Dashboard familiar (commit `71b813b`)

Widgets en orden:

1. **Stats de deuda**: total adeudado USD + próximo vencimiento (rojo si venció).
2. **Mis cuotas mensuales**: tabla de todas las cuotas de los estudiantes del
   representante/alumno con estado (`FeeStatus` enum). Acción **Subir
   Comprobante** por cada cuota por pagar:
   - estudiante → cuota → método (`PaymentMethod`) → moneda VES/USD →
     monto + tasa BCV (equivalente USD calculado en vivo) → referencia →
     foto del capture (obligatoria, máx 4 MB).
   - Crea `Payment` con `status=pending` vinculado a la cuota.
   - El personal lo ve en `/admin/payments` y al aprobarlo el listener de
     Fase 1 actualiza la cuota automáticamente. Cierra así el ciclo:
     *sube comprobante → staff aprueba → cuota pagada*.
3. **Mis clases**: clases activas del alumno (nombre, tipo, horario JSON
   formateado, lugar, inscripción).
4. **Historial de pagos**: últimos 50 pagos con estados.

Seguridad del flujo: validación `ownsStudent()` en servidor antes de crear
el pago; los IDs del cliente nunca se confían ciegamente.

Además, al recibir un comprobante nuevo, todo el personal con rol staff
recibe una notificación en su campana del `/admin` con enlace directo.

### 3. Notificaciones in-app (commit `c712cd5`)

- Avance de nivel ahora también llega a la campana del portal
  (`database` channel además del correo).
- Los recordatorios de cuotas ya escribían a `database` desde antes;
  hoy sí son visibles por primera vez.

## Verificación (14 aserciones OK)

```
[OK] Middleware/Panel/Dashboard/4 Widgets existen
[OK] Rep ve a sus 2 hijos                    [OK] Alumno adulto se ve a sí mismo
[OK] ownsStudent positivo                    [OK] Admin NO es rol externo
[OK] ownsStudent negativo                    [OK] Promoción entrega notificación database al rep
[OK] Rollback limpio                         [OK] Lint 9 archivos / rutas portal registradas
```

## Flujo completo recomendado para probar

1. Staff crea estudiante menor → bienvenida por correo → set-password.
2. El representante entra a `/portal` (no a `/admin`; ahí verá 403).
3. Ve clases activas, cuota pendiente y stats de deuda.
4. Sube comprobante de la cuota.
5. Staff recibe aviso en campana → aprueba en `/admin/payments`.
6. La cuota pasa sola a `partially_paid`/`paid`; el rep refresca y lo ve.

## Pendientes conocidos (backlog)

- Cambio de contraseña desde el portal (hoy solo vía recuperación/set-password).
- Descarga del recibo PDF desde el portal (el PDF existe en `/admin`).
- Perfil editable (datos de contacto) — hoy solo lectura vía AccountWidget.
- Notificación al aprobarse/rechazarse un comprobante hacia la familia.
