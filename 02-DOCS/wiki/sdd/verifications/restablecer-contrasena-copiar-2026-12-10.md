---
type: verification
title: Verificación — restablecer-contrasena (botón copiar) — 2026-12-10
description: Veredicto con evidencia de T8 (botón «Copiar contraseña») antes del commit en dev.
tags: [sdd, verification, ftd]
timestamp: 2026-12-10T00:00:00Z
topic: sdd
slug: restablecer-contrasena
source_state: fcd9aeb (dirty — T8 sin commitear)
---

# Verificación — restablecer-contrasena (botón copiar) — 2026-12-10

Segunda corrida del día; la primera es `restablecer-contrasena-2026-12-10.md` (sobre fcd9aeb).

## Gate del stack

- `php artisan test` → PASS, 90 passed (441 assertions).
- `pint --test --dirty` → PASS, 3 files.
- `migrate`: no hay migraciones nuevas en T8.

## Escaneo del diff

5 archivos. Las temporales vistas en las pruebas de Chrome, la contraseña QA y la del
superadmin → nada. Controles: patrón presente → ENCONTRADO; archivo inexistente → ESCANEO ROTO.

## Checklist / alcance

- [x] T8 · Temporal destacada en `<code>` → test lee el cuerpo tras el sanitizador de Filament.
- [x] Botón copia la temporal → test reconstruye la acción con `fromArray()` y decodifica una vez;
      Chrome: pegado = temporal mostrada.
- [x] Plan B sin HTTPS → test de la función en el panel; Chrome con `isSecureContext = false`,
      portapapeles previo `otro-texto` → pegado = temporal, `navigator.clipboard` sin usar.

## Capas no ejecutadas

- **SUSTITUIDA** — HTTP real sin certificado: se simuló con `isSecureContext = false` en
  `localhost`. No detecta diferencias de un navegador real servido por HTTP (por ejemplo, otra
  política de `execCommand`).
- **NO-APLICA** — navegadores distintos de Chrome: no hay matriz de navegadores en el proyecto.

## Hallazgos descartados

- ninguno. El fallo que encontró Chrome (doble escape) se arregló y tiene test.

## Veredicto: PASS
