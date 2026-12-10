---
author: Nicolas Gonzalez
branch: dev
status: in-progress
---
# Restablecer contraseña y cambio por el propio usuario

## Intent

Si un usuario olvida su contraseña, el superadmin no la puede ver: se guarda como hash
(`'password' => 'hashed'` en `User`) y no hay forma de recuperarla. Guardarla cifrada para
poder leerla se descartó por seguridad (decisión del dueño, 2026-12-10).

En su lugar, el superadmin pulsa «Restablecer contraseña». El sistema genera una contraseña
temporal aleatoria y se la muestra **una sola vez** para que se la pase al usuario.

Ampliación (2026-12-10, pedido del dueño): el panel no tenía página de perfil, así que nadie podía
cambiar su propia contraseña y la temporal se quedaba para siempre. Se agrega «Mi perfil» y, tras
un restablecimiento, el usuario está obligado a elegir una contraseña nueva antes de seguir.

## Scope

Dentro:
- Acción «Restablecer contraseña» en la tabla de usuarios y en la página de edición.
  Pide confirmación antes de actuar.
- Contraseña aleatoria de 12 caracteres (letras y números, sin símbolos para dictarla fácil).
  Se guarda hasheada.
- Se renueva el `remember_token`, así se cierran las sesiones de «Recordarme» del usuario.
- Aviso persistente con la contraseña nueva; no se guarda en ningún otro sitio. La temporal va
  en letra grande monoespaciada y con un botón «Copiar contraseña».

- Página «Mi perfil» (`->profile()` con página propia `EditarPerfil`): nombre editable, correo
  solo lectura, contraseña nueva + confirmación (mín. 8), **contraseña actual obligatoria** para
  cambiarla, y la nueva no puede ser igual a la actual.
- Columna `users.debe_cambiar_contrasena` (por defecto `false`).
  - Se pone en `true` al restablecer, y cuando el superadmin escribe una contraseña al crear o
    editar a **otro** usuario (también la conoce el superadmin).
  - Se pone en `false` cuando el usuario cambia su contraseña en «Mi perfil».
- Middleware `ExigirCambioContrasena`: con la marca activa, cualquier página del panel redirige a
  «Mi perfil»; solo se permiten el perfil y cerrar sesión. Tras cambiarla, vuelve al inicio.

Fuera:
- Bloquear peticiones de Livewire de una página que ya estaba abierta antes de la marca: el
  middleware actúa en las cargas de página (igual que hoy `Authenticate`, que no es persistente).
- «¿Olvidaste tu contraseña?» por correo (opción 3): queda para después; necesita SMTP real.
- Registro de auditoría de quién restableció qué.

## Checklist

- [x] T1 · Tests rojos: el superadmin restablece desde la tabla y desde la edición, la
      contraseña nueva sirve con `Hash::check`, la anterior ya no; un no superadmin recibe 403
      → `--filter=RestablecerContrasenaTest` falla.
- [x] T2 · Acción en `UserResource` (tabla) y `EditUser` (cabecera) → tests en verde.
- [x] T3 · Gate: suite completa en verde y `pint --test --dirty` limpio.
- [x] T4 · Tests rojos de la ampliación: perfil (cambio con contraseña actual correcta,
      rechazo con incorrecta, confirmación distinta, igual a la actual, correo no editable),
      marca al restablecer/crear/editar (no al editarse a sí mismo), redirección del middleware
      → `--filter='RestablecerContrasenaTest|PerfilTest|CambioObligatorioTest'` falla.
- [x] T5 · Migración + cast + `EditarPerfil` + middleware + marca en `UserResource` → en verde.
- [x] T6 · Gate: suite completa en verde y `pint --test --dirty` limpio.
- [x] T7 · Prueba manual en el panel: restablecer, entrar con la temporal, verse obligado a
      cambiarla, entrar con la nueva.
- [x] T8 · Botón «Copiar contraseña» en el aviso, con la temporal destacada y plan B para HTTP
      (pedido del dueño, 2026-12-10) → tests en verde y copia real comprobada en Chrome.

## Evidence

Los tests corren dentro del contenedor (`docker compose exec -T app php artisan test`).

- T1 (2026-12-10): `--filter=RestablecerContrasenaTest` → 3 failed, 1 passed. Fallo: «a table
  action with name [restablecerContrasena] exists». El test del 403 ya pasaba: `canViewAny` y
  `canEdit` ya exigían superadmin.
- T2 (2026-12-10): `restablecerContrasena()` y `configurarAccionRestablecer()` en
  `UserResource`, la acción en la tabla y en la cabecera de `EditUser` → 4 passed
  (51 assertions). Pruebas de que los tests detectan fallos:
  - Mutante sin renovar `remember_token` → 2 failed («No se cerraron las sesiones recordadas»).
  - Mutante que guarda una contraseña distinta de la mostrada → 3 failed («La contraseña nueva
    no sirve»).
  - Código restaurado después de cada mutante.
- T3 (2026-12-10): `php artisan test` → 74 passed (338 assertions), antes 70.
  `pint --test --dirty` → PASS, 3 files.
- T4 (2026-12-10): 3 archivos de test (`RestablecerContrasenaTest` ampliado, `PerfilTest`,
  `CambioObligatorioTest`) → 16 failed, 2 passed. Los 2 que pasan no dependen de la ampliación.
- T5 (2026-12-10): `migrate` → `2026_12_10_000001_add_debe_cambiar_contrasena_to_users_table … DONE`.
  Primera corrida: 2 fallos, los dos errores del test, no del código:
  - «Contraseña actual» solo aparece cuando se escribe una contraseña nueva; el test la buscaba
    en la carga inicial.
  - El usuario obligado no puede guardar solo el nombre (contraseña `required`); es lo esperado,
    así que pasó a ser su propio test.
  Después: 19 passed (138 assertions). Mutantes, cada uno hace fallar exactamente su test:
  - sin `->currentPassword()` → «rechaza si la contraseña actual es incorrecta»;
  - correo sin `disabled()/dehydrated(false)` → «el correo no se puede cambiar»;
  - sin la regla «distinta de la actual» → «rechaza repetir la contraseña actual»;
  - sin limpiar la marca → «cambia su contraseña con la actual correcta»;
  - sin `ExigirCambioContrasena` en el panel → «con la marca cualquier página lleva al perfil»;
  - marcando también al superadmin que se edita a sí mismo → su test.
  Código restaurado después de cada mutante.
- T6 (2026-12-10): `php artisan test` → 89 passed (425 assertions), antes 74.
  `pint --test --dirty` → PASS, 11 files.
- T7 (2026-12-10): Chrome, `http://localhost:8080/inventory`, superadmin y usuario QA
  `claude@mail.com`. Las contraseñas usadas no están en el repo.
  - Superadmin, Usuarios: «Restablecer contraseña» en cada fila → modal de confirmación →
    aviso persistente «Contraseña restablecida para claude@mail.com» con la temporal.
  - El menú del avatar muestra «Perfil».
  - Login con la temporal → aterriza en `/inventory/profile` con el aviso «Tu contraseña fue
    asignada por el administrador…», correo deshabilitado con su ayuda, «Contraseña nueva»
    obligatoria.
  - Abrir `/inventory/ventas` → redirige a `/inventory/profile`.
  - Al escribir la nueva aparecen «Confirmar nueva contraseña» y «Contraseña actual».
    Contraseña actual incorrecta → «La contraseña es incorrecta.», nada guardado.
  - Con la actual correcta → «Cambios guardados», redirige a Escritorio, sin cerrar la sesión.
    Ventas abre normal.
  - BD: `debe_cambiar_contrasena = false` y la temporal ya no sirve (`Hash::check` → false).
  - Salir y entrar con la nueva → Escritorio directo.
  - Detalle visual: en el aviso la temporal se ve en letra pequeña y no tiene botón de copiar
    (resuelto en T8).
- T8 (2026-12-10):
  - Tests primero: el aviso destaca la temporal en `<code>` y tiene la acción `copiarContrasena`
    → 3 failed. Implementado con todo el JavaScript dentro de `x-on:click` → 8 passed.
  - **Chrome lo desmintió:** el clic no copiaba (`writeText` nunca se llamó). Causa: Filament
    escapa los atributos extra de las acciones de un aviso dos veces (al guardarlo en la sesión
    y al reconstruirlo), el navegador decodifica una, y el código llegaba con `&amp;` →
    `SyntaxError`. El test comparaba tras un solo escape, por eso no lo vio.
  - Arreglo: la lógica pasa a `window.copiarAlPortapapeles` en
    `resources/views/filament/copiar-portapapeles.blade.php` (render hook `BODY_END`). El botón
    lleva `data-copiar` (alfanumérica) y una llamada corta sin caracteres escapables.
  - Test nuevo: reconstruye la acción con `AccionAviso::fromArray()` como hace Filament y
    decodifica una vez, igual que el navegador → falla con el código anterior. Más un test de que
    el panel carga la función con `execCommand('copy')`. 9 passed.
  - Mutantes: `&&` en el `x-on:click` → «El navegador no recibiría el código del botón intacto»;
    sin plan B → «el panel carga la función de copiar con plan b»; sin `data-copiar` → «El botón
    no copia esa contraseña». Código restaurado.
  - Chrome: clic → tooltip «¡Copiada!»; pegado en un campo = la temporal mostrada (12
    caracteres). Plan B forzando `isSecureContext = false`, con el portapapeles cargado antes con
    otro texto: el pegado pasó de `otro-texto` a la temporal y `navigator.clipboard` no se usó.
  - `php artisan test` → 90 passed (441 assertions). `pint --test --dirty` → PASS.

## Next

Commit en `dev` (entra en el PR #14). Al fusionar en `main`, el hook pasa este documento a `done`.
