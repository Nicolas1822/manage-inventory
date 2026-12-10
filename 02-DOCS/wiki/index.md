# Knowledge map

Índice de la wiki del proyecto. Solo se añaden filas; no se borran.

## harness

| Página | Qué contiene |
|---|---|
| [user-profile](harness/user-profile.md) | Perfil del dueño y registro de lenguaje |
| [decisions](harness/decisions.md) | Decisiones del harness rsc |
| [installation-plan](harness/installation-plan.md) | Plan de instalación del harness |

## sdd

| Página | Qué contiene |
|---|---|
| [constitution](sdd/constitution.md) | Reglas no negociables del proyecto |
| [config](sdd/config.yaml) | Comandos y calibración de SDD |
| [decisions](sdd/decisions.md) | Log de decisiones de la cadena SDD |

## sdd/specs

| Spec | Estado | Qué resuelve |
|---|---|---|
| [negocio-compartido](sdd/specs/negocio-compartido.md) | aprobada en autopiloto | Varios usuarios de un negocio comparten inventario, ventas y reportes |

## sdd/plans

| Plan | Estado | Spec |
|---|---|---|
| [negocio-compartido](sdd/plans/negocio-compartido.md) | planned (autopiloto) | [negocio-compartido](sdd/specs/negocio-compartido.md) |

## sdd/verifications

| Verificación | Veredicto | Qué cubre |
|---|---|---|
| [restablecer-contrasena-2026-12-10](sdd/verifications/restablecer-contrasena-2026-12-10.md) | PASS | FTD restablecer-contrasena antes del commit |
| [restablecer-contrasena-copiar-2026-12-10](sdd/verifications/restablecer-contrasena-copiar-2026-12-10.md) | PASS | Botón «Copiar contraseña» (T8) antes del commit |

## ftd

| Funcionalidad | Estado | Qué resuelve |
|---|---|---|
| [stock-ventas-sin-triggers](ftd/stock-ventas-sin-triggers.md) | in-progress | El stock de ventas se ajusta desde el código, sin triggers SQL |
| [roles-negocio-ventas](ftd/roles-negocio-ventas.md) | in-progress | Roles por negocio: solo el administrador edita y borra ventas |
| [restablecer-contrasena](ftd/restablecer-contrasena.md) | in-progress | Restablecer contraseña (temporal visible una vez), «Mi perfil» y cambio obligatorio |
