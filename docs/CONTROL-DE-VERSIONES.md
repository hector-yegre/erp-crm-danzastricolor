# Gestión de Control de Versiones — Danzas Tricolor

Este documento define el flujo oficial de ramas, entornos y convenciones de commits para el repositorio `erp-crm-danzastricolor`.

---

## 1. Ramas permanentes y entornos

| Rama | Entorno | Propósito | Regla de integración |
|---|---|---|---|
| **`produccion`** *(y `main`)* | Producción | Versión estable desplegada para la operación real de la academia. | Solo recibe merges desde `qa` (releases validados) o `hotfix/*` urgentes. Nunca commits directos. |
| **`qa`** | Calidad / Pre-producción | Ambiente de validación funcional, pruebas de navegador, reportes PDF y revisión con usuarios antes de salir a producción. | Recibe merges desde `desarrollo` cuando un lote de funcionalidades pasa `php artisan test`. |
| **`desarrollo`** | Desarrollo / Integración | Rama base del trabajo diario donde se integran nuevas funcionalidades, mejoras y correcciones. | Recibe ramas `feature/*`, `fix/*` o `refactor/*`. Debe mantener la suite Pest en verde. |

```mermaid
flowchart LR
    F["feature/* o fix/*"] -->|PR / Merge| DEV["desarrollo"]
    DEV -->|Promoción tras Pest 100%| QA["qa"]
    QA -->|Validación funcional OK| PROD["produccion / main"]
    PROD -. "hotfix/*" .-> PROD
    PROD -. "retro-merge hotfix" .-> QA
    QA -. "retro-merge hotfix" .-> DEV
```

---

## 2. Convención de commits (español · Conventional Commits)

Formato obligatorio:

```text
<tipo>(<alcance>): <resumen imperativo en español>

- Detalle claro de los cambios incluidos y el motivo de negocio/técnico.
```

### Tipos permitidos
- `feat`: nueva funcionalidad visible o de dominio.
- `fix`: corrección de error o vulnerabilidad.
- `refactor`: mejora interna sin cambiar comportamiento externo.
- `test`: adición o mejora de pruebas automatizadas (Pest).
- `docs`: documentación técnica, funcional o de procesos.
- `chore`: tareas de mantenimiento, dependencias o configuración.

### Alcances habituales
`db`, `seguridad`, `docentes`, `academico`, `record-academico`, `cobranza`, `portal`, `notificaciones`, `suite`, `versionado`.

---

## 3. Flujo operativo diario

### Crear una nueva tarea desde `desarrollo`
```bash
git checkout desarrollo
git pull origin desarrollo
git checkout -b feature/nombre-corto-descriptivo
```

### Integrar a `desarrollo` y promover a `qa`
```bash
# 1. Verificar suite de pruebas
php artisan test

# 2. Integrar en desarrollo
git checkout desarrollo
git merge --no-ff feature/nombre-corto-descriptivo
git push origin desarrollo

# 3. Promover a QA para pruebas funcionales
git checkout qa
git merge --no-ff desarrollo -m "chore(release): promueve cambios de desarrollo a qa"
git push origin qa
```

### Promover de `qa` a `produccion` (tras aprobación funcional)
```bash
git checkout produccion
git merge --no-ff qa -m "chore(release): despliega versión validada desde qa a produccion"
git tag -a v1.x.0 -m "Release v1.x.0"
git push origin produccion --tags

# Mantener main sincronizada con produccion
git checkout main
git merge --ff-only produccion
git push origin main
```

### Hotfix urgente en producción
```bash
git checkout produccion
git checkout -b hotfix/descripcion-corta
# ... aplicar fix + test ...
git checkout produccion
git merge --no-ff hotfix/descripcion-corta
git push origin produccion
# Retro-propagar a qa y desarrollo
git checkout qa && git merge --no-ff produccion && git push origin qa
git checkout desarrollo && git merge --no-ff qa && git push origin desarrollo
```
