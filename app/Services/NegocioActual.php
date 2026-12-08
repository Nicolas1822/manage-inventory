<?php

namespace App\Services;

use App\Enums\RolNegocio;
use App\Models\User;
use Illuminate\Support\Facades\Auth;

/**
 * Resuelve el negocio (sesion) activo del usuario autenticado.
 *
 * Se registra como instancia "scoped": vive una petición, así que un cambio
 * de membresía se ve en la siguiente.
 */
class NegocioActual
{
    private bool $resuelto = false;

    private ?int $id = null;

    private ?RolNegocio $rol = null;

    public function hayUsuario(): bool
    {
        return Auth::check();
    }

    public function esSuperadmin(): bool
    {
        $usuario = Auth::user();

        return $usuario instanceof User && $usuario->es_superadmin;
    }

    /**
     * Id del negocio activo; null sin usuario, sin negocio o con negocio inactivo.
     */
    public function id(): ?int
    {
        $this->resolver();

        return $this->id;
    }

    /**
     * Rol del usuario en el negocio activo; null en los mismos casos que id().
     */
    public function rol(): ?RolNegocio
    {
        $this->resolver();

        return $this->rol;
    }

    public function tieneNegocio(): bool
    {
        return $this->id() !== null;
    }

    public function refrescar(): void
    {
        $this->resuelto = false;
        $this->id = null;
        $this->rol = null;
    }

    private function resolver(): void
    {
        if ($this->resuelto) {
            return;
        }

        $this->resuelto = true;
        $usuario = Auth::user();

        if (! $usuario instanceof User) {
            return;
        }

        $negocio = $usuario->negocios()->where('sesion.estado', true)->first(['sesion.id']);

        if ($negocio === null) {
            return;
        }

        $this->id = (int) $negocio->id;
        $this->rol = RolNegocio::tryFrom((string) $negocio->pivot->rol);
    }
}
