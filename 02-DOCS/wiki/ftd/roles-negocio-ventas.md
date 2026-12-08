---
author: Nicolas Gonzalez
branch: dev
status: in-progress
---
# Roles dentro del negocio (módulo de ventas)

## Intent

Hoy cualquier miembro de un negocio puede borrar ventas. Se agrega un rol a la membresía
(`sesion_usuario.rol`) y una `VentaPolicy`, para que solo el administrador (y el superadmin) borre
ventas. El superadmin asigna y cambia el rol desde la pestaña «Miembros» del negocio.

Era la decisión diferida «Roles dentro del negocio» de `sdd/specs/negocio-compartido.md`.

## Scope

Dentro:
- Enum `RolNegocio`: Administrador, Vendedor, Observador.
- Columna `rol` en `sesion_usuario`. Los miembros existentes pasan a Administrador (decisión del
  dueño, 2026-12-08). Los nuevos, Vendedor por defecto (mínimo privilegio).
- `VentaPolicy`:
  | Acción | Administrador | Vendedor | Observador |
  |---|---|---|---|
  | Ver | sí | sí | sí |
  | Crear | sí | sí | no |
  | Editar | sí | sí | no |
  | Eliminar | sí | no | no |
  El superadmin tiene los mismos permisos que el administrador (decisión del dueño, 2026-12-08).
  Sigue sin ver ventas si no tiene negocio: eso lo decide el `NegocioScope`, no la policy.
- «Miembros»: elegir el rol al asignar, columna con el rol y acción «Cambiar rol».

Fuera:
- Permisos en otros módulos (productos, inventario, clientes, facturas).
- Que el administrador del negocio gestione sus propios miembros.
- Impedir que un negocio se quede sin administrador.
- Tabla `rol` antigua (sin uso): no se toca.
- `spatie/laravel-permission` / `filament-shield`: demasiado para 3 roles y un módulo.

## Checklist

- [x] T1 · Tests rojos: policy por rol, borrado en lote oculto para vendedor, rol por defecto y
      cambio de rol → `php artisan test --filter=RolesNegocioTest` falla.
- [x] T2 · Migración + enum + relaciones con pivote + `NegocioActual::rol()` → `migrate` sin error
      y los miembros existentes quedan como `administrador` en BD.
- [x] T3 · `VentaPolicy`, registro y `VentaResource::canCreate()` combinado → `RolesNegocioTest`
      en verde.
- [x] T4 · «Miembros»: rol al asignar, columna y «Cambiar rol» → tests de Livewire en verde.
- [x] T5 · Gate: suite completa en verde y `pint --test --dirty` limpio.
- [x] T6 · Prueba manual en el panel: vendedor no ve «Eliminar», administrador sí.

## Evidence

Los tests corren dentro del contenedor (`docker compose exec -T app php artisan test`): desde el
host, `mysql` no resuelve.

- T1 (2026-12-08): `--filter=RolesNegocioTest` → 11 failed, `Class "App\Enums\RolNegocio" not found`.
- T2 (2026-12-08): antes, 3 filas en `sesion_usuario`. `migrate` → `2026_12_08_000002_add_rol_to_sesion_usuario_table … DONE`.
  Después: `administrador 3`; columna `rol varchar(20) NOT NULL DEFAULT 'vendedor'`.
- T3 (2026-12-08): `RolesNegocioTest` → 11 passed (38 assertions). Pruebas de que los tests
  detectan fallos:
  - Mutante `deleteAny` → `true`: el test del vendedor falla («is hidden … Failed asserting»).
    Policy restaurada.
  - El vendedor llama directamente a `mountTableBulkAction` + `callMountedTableBulkAction`, como
    una petición manipulada, y la venta sigue existiendo. La misma llamada como administrador
    sí la borra («null is not null»). Así que el bloqueo es del servidor, no solo de la vista.
  - `VentaResource` usa `RequiereNegocio::canCreate()`, que tapaba la policy: ahora combina
    negocio activo + `can('create')`.
- T4 (2026-12-08): tests de Livewire de `MiembrosRelationManager` (asignar con rol, columna
  «Vendedor», «Cambiar rol» → `administrador` en BD) en verde, dentro de los 11 de T3.
- T5 (2026-12-08): `php artisan test` → primero 4 fallos en `StockVentasTest`: su usuario ahora
  entraba como vendedor y esos tests editan y borran. Su `setUp` lo asigna como Administrador.
  Después: 69 passed (286 assertions), antes 58. `pint --test --dirty` → PASS, 13 files.
- T6 (2026-12-08): Chrome, usuario QA `claude@mail.com` del negocio «QA claude» (id 202). Se le
  puso una contraseña de prueba nueva, porque no se conocía la anterior. Venta de prueba id 266
  (sin detalles).
  - Como vendedor, en `/inventory/ventas`: la fila sin casilla de selección, sin «Editar», con
    «Crear venta» visible.
  - Como administrador: casillas, «Editar» y «Borrar seleccionados» → confirmar → venta 266
    eliminada en BD (`count = 0`).
  - El usuario QA queda como administrador, el rol con el que empezó.
  - No probado en navegador: la pestaña «Miembros» como superadmin; está cubierta por los
    tests de Livewire.

- Ajuste (2026-12-08, pedido del dueño): el vendedor sí edita ventas. Tests primero:
  `RolesNegocioTest` → 2 failed (matriz de permisos y «vendedor puede abrir la edición»). Tras
  cambiar `VentaPolicy::update`: `php artisan test` → 70 passed (287 assertions);
  `pint --test --dirty` → PASS, 13 files. Nuevo test: el observador recibe 403 al abrir la
  edición.

- Gate previo al commit (2026-12-08, sobre b930e8e + cambios sin commitear), comandos de
  `sdd/config.yaml`: `migrate` → nothing to migrate; `php artisan test` → 70 passed
  (287 assertions); `pint --test --dirty` → PASS, 13 files. Escaneo del diff (`dd(`, `dump(`,
  `ray(`, claves, la contraseña QA): una sola coincidencia, `in_array(` en `VentaPolicy`, falso
  positivo; la contraseña de prueba no está en el repo. No ejecutado: nada (no hay más capas en
  `config.yaml`).

## Next

Commit y push en `dev`. Al fusionar en `main`, el hook pasa este documento a `done`.
