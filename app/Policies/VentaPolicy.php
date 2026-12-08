<?php

namespace App\Policies;

use App\Enums\RolNegocio;
use App\Models\User;
use App\Models\Venta;
use App\Services\NegocioActual;
use Illuminate\Support\Facades\Auth;

/**
 * Qué puede hacer cada rol del negocio con las ventas. Qué ventas ve cada uno
 * lo decide el NegocioScope, no esta clase.
 */
class VentaPolicy
{
    /**
     * El superadmin tiene los mismos permisos que el administrador del negocio.
     */
    public function before(User $user): ?bool
    {
        return $user->es_superadmin ? true : null;
    }

    public function viewAny(User $user): bool
    {
        return $this->rol($user) !== null;
    }

    public function view(User $user, Venta $venta): bool
    {
        return $this->rol($user) !== null;
    }

    public function create(User $user): bool
    {
        return $this->puedeOperar($user);
    }

    public function update(User $user, Venta $venta): bool
    {
        return $this->puedeOperar($user);
    }

    public function delete(User $user, Venta $venta): bool
    {
        return $this->rol($user) === RolNegocio::Administrador;
    }

    public function deleteAny(User $user): bool
    {
        return $this->rol($user) === RolNegocio::Administrador;
    }

    /**
     * Crear y editar: administrador y vendedor. El observador solo consulta.
     */
    private function puedeOperar(User $user): bool
    {
        return in_array($this->rol($user), [RolNegocio::Administrador, RolNegocio::Vendedor], true);
    }

    /**
     * Para el usuario autenticado reutiliza el rol ya resuelto en la petición:
     * Filament consulta la policy una vez por fila de la tabla.
     */
    private function rol(User $user): ?RolNegocio
    {
        return $user->is(Auth::user())
            ? app(NegocioActual::class)->rol()
            : $user->rolEnNegocio();
    }
}
