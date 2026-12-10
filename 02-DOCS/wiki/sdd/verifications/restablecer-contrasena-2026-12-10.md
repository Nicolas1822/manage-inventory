---
type: verification
title: Verificación — restablecer-contrasena — 2026-12-10
description: Veredicto con evidencia del FTD restablecer-contrasena antes del commit en dev.
tags: [sdd, verification, ftd]
timestamp: 2026-12-10T00:00:00Z
topic: sdd
slug: restablecer-contrasena
source_state: 34f0644 (dirty — cambios del FTD sin commitear)
---

# Verificación — restablecer-contrasena — 2026-12-10

Fuente: FTD `ftd/restablecer-contrasena.md` (sin spec SDD; el alcance y el checklist del FTD hacen
de criterios). Comandos de `sdd/config.yaml`, una corrida después de la última edición.

## Gate del stack

- `docker compose exec -T app php artisan migrate` → Nothing to migrate (la migración nueva ya aplicada).
- `docker compose exec -T app php artisan test` → PASS, 89 passed (425 assertions).
- `docker compose exec -T app ./vendor/bin/pint --test --dirty` → PASS, 11 files.

## Escaneo del diff (gate propio)

Sobre los 13 archivos cambiados o nuevos.

- Contraseñas de la prueba manual y del superadmin (`grep -F`) → nada.
- `dd(` / `dump(` / `ray(` en los 11 PHP → nada.
- Controles: un patrón presente (`debe_cambiar_contrasena`) → ENCONTRADO; `dd(` en un archivo
  malo de prueba → ENCONTRADO; un archivo inexistente en la lista → ESCANEO ROTO (rc=2), no pasa.
- La primera corrida en zsh no separó la lista de archivos: el control de rotura la marcó como
  rota en vez de dar un falso "nada". Repetida en bash.
- Límite: solo busca esas cadenas literales; no detecta otros secretos.

## Checklist del FTD

- [x] T1 tests rojos de restablecer → evidencia en el FTD (3 failed, 1 passed).
- [x] T2 acción en tabla y edición → `RestablecerContrasenaTest` en verde.
- [x] T3 gate de la primera parte → 74 passed.
- [x] T4 tests rojos de la ampliación → 16 failed, 2 passed.
- [x] T5 migración, perfil, middleware y marca → 19 passed; 6 mutantes, cada uno detectado.
- [x] T6 gate → 89 passed, pint PASS (repetido hoy arriba).
- [x] T7 prueba manual en Chrome → recorrido completo registrado en el FTD.

## Alcance del FTD (criterios)

- [x] Restablecer genera una temporal de 12 alfanuméricos, hasheada, visible una vez →
      `test_superadmin_restablece_desde_la_tabla` / `_desde_la_edicion`, y T7.
- [x] Renueva `remember_token` → `assertContrasenaRestablecida` y el mutante de T2.
- [x] Solo el superadmin → `test_quien_no_es_superadmin_no_llega_a_la_accion`.
- [x] «Mi perfil»: correo solo lectura, contraseña actual obligatoria, confirmación, distinta de
      la actual → `PerfilTest` (8 tests) y T7.
- [x] La marca se pone al restablecer, crear o editar a otro, no a uno mismo → 4 tests en
      `RestablecerContrasenaTest`.
- [x] La marca se quita al cambiar la contraseña → `test_cambia_su_contrasena_con_la_actual_correcta`
      y la consulta a la BD en T7.
- [x] El middleware redirige al perfil, permite el perfil y salir → `CambioObligatorioTest` y T7.

## Capas no ejecutadas

- **NO-APLICA** — análisis estático (PHPStan/Larastan): el proyecto no lo tiene configurado.
- **NO-APLICA** — cobertura: `config.yaml` no define un umbral; la suite no mide cobertura.
- **SUSTITUIDA** — auditoría de dependencias: no se añadió ninguna dependencia; no se corrió
  `composer audit`. No detecta vulnerabilidades ya presentes en `composer.lock`.

## Hallazgos descartados

- Peticiones de Livewire de una página abierta antes de la marca no pasan por el middleware —
  aceptado como límite y anotado en «Fuera» del FTD; igual que `Authenticate` hoy (no persistente,
  `InventoryPanelProvider.php`).

## Veredicto: PASS

Todos los comandos en verde, las 7 tareas con evidencia y cada punto del alcance con un test o
una observación en el panel.
