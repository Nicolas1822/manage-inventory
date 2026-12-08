---
author: Nicolas Gonzalez
branch: dev
status: in-progress
---
# Stock de ventas desde el código (sin triggers)

## Intent

Los cuatro triggers de `database/migrations/triggers/` no se cargaban con `migrate` (solo
`setup.sh` los instalaba aparte). Por eso, en la base de desarrollo, editar una venta o quitarle un
producto no ajustaba el stock. Se reemplazan por un servicio explícito
(`app/Services/StockVentas.php`, opción B): un único sitio valida, bloquea y mueve
`inventario.cantidad_disponible` y `producto.cantidad_vendida`, siempre dentro de una transacción.
Así no hace falta migrar triggers.

## Scope

Dentro:
- Servicio `StockVentas` con `registrar`, `actualizar` y `anular`, todos en transacción con
  `lockForUpdate`. Orden de bloqueo fijo: venta → inventario → producto.
- `CreateVenta`, `EditVenta` y el borrado masivo de ventas pasan por el servicio.
- Borrar una venta devuelve su stock (decisión del dueño, 2026-11-13).
- `estado_disponibilidad` se recalcula en ambos sentidos (agotado ↔ en stock).
- Migración en `alter/` que hace `DROP TRIGGER IF EXISTS` de los cuatro. Se borra `triggers/` y se
  quita de `setup.sh`.
- Constitución, regla 10: deja de mandar triggers SQL.

Fuera:
- Una venta con factura electrónica no se borra: anularla exige una nota crédito ante la DIAN.
  Se avisa y se omite.
- El total de la venta lo sigue calculando el formulario.
- Kardex o historial de movimientos (opción C).

## Checklist

- [x] T1 · Tests rojos del servicio → `php artisan test --filter=StockVentasTest` falla.
- [x] T2 · Servicio y excepciones → `StockVentasTest` en verde.
- [x] T3 · `CreateVenta`, `EditVenta` y `VentaResource` usan el servicio. Se elimina la lógica
      duplicada → tests de integración con Livewire (editar y borrar en lote) en verde.
- [x] T4 · Migración que elimina los triggers, y se borra `triggers/` → `migrate` sin error y 0
      triggers en `information_schema`.
- [x] T5 · Constitución, decisiones e índice de la wiki actualizados → diff revisado.
- [x] T6 · Gate: suite completa en verde y `pint --test --dirty` limpio.
- [x] T7 · Prueba manual en el panel (crear, editar, borrar una venta) → stock correcto en BD y en
      la pantalla de Inventarios tras cada paso.

## Evidence

- T1 (2026-11-13): 16 failed, `Target class [App\Services\StockVentas] does not exist`.
- T2 (2026-11-13): 12 tests del servicio en verde. Fallaban los 4 de Filament, como se esperaba.
- T3 (2026-12-08): `StockVentasTest` 16 passed (77 assertions). Los dos tests de edición usaban
  `fillForm`, que rellena el repeater campo a campo y deja filas sin `precio`. Ahora asignan la
  lista entera con `set('data.productos', …)`, como hace el botón "Agregar".
- T4 (2026-12-08): se instalaron los triggers viejos en `manage_inventory_db` → `antes: 4`;
  `migrate:rollback --step=1` y `migrate` → `DONE`; `despues: 0`. `setup.sh:91` los volvía a
  instalar: línea eliminada.
- T5 (2026-12-08): constitución v1.1.0 (regla 10 y fila en el registro de enmiendas), 3 filas en
  `sdd/decisions.md` y sección `ftd` en `wiki/index.md`.
- T6 (2026-12-08): `php artisan test` → 58 passed (248 assertions), antes 42.
  `pint --test --dirty` → PASS, 8 files.

- T7 (2026-12-08): Chrome, usuario de prueba del negocio "QA claude" (id 202). Productos QA Alfa
  (10) y QA Beta (5). Stock leído en BD tras cada paso:
  1. Crear venta Alfa×3 + Beta×1 → Alfa 7 / vend 3, Beta 4 / vend 1, total 23.000.
  2. Editar: Alfa 3→5 y quitar Beta → Alfa 5 / vend 5, Beta 5 / vend 0, total 25.000.
  3. Editar Alfa a 11 → aviso "Inventario insuficiente … QA Alfa. Disponibles: 10"; BD sin cambios.
  4. Editar: agregar Beta×5 → Beta 0 / vend 5 / agotado 1, total 65.000.
  5. Borrar en lote → venta eliminada; Alfa 10, Beta 5, vend 0, agotado 0. La pantalla de
     Inventarios muestra lo mismo.
  No probado en navegador: borrar una venta con factura electrónica (requiere emitirla en Factus);
  cubierto por `StockVentasTest`.

- Gate previo al commit (2026-12-08, sobre 516e416 + cambios sin commitear): `migrate` → nothing
  to migrate; `php artisan test` → 58 passed (248 assertions); `pint --test --dirty` → PASS,
  8 files; sin secretos en el diff. No ejecutado: nada (no hay más capas en `config.yaml`).

## Next

Commit y push en `dev`. Al fusionar en `main`, el hook pasa este documento a `done`.
