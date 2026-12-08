<?php

namespace App\Services;

use App\Enums\RolNegocio;
use App\Exceptions\UsuarioYaAsignadoException;
use App\Models\Sesion;
use App\Models\User;

/**
 * Altas y bajas de usuarios en un negocio. Un usuario solo puede estar en uno.
 */
class MembresiaNegocio
{
    /**
     * @throws UsuarioYaAsignadoException si el usuario ya está en otro negocio.
     */
    public function asignar(User $usuario, Sesion $negocio, RolNegocio $rol = RolNegocio::Vendedor): void
    {
        $actual = $usuario->negocios()->first();

        if ($actual === null) {
            $usuario->negocios()->attach($negocio->id, ['rol' => $rol->value]);

            return;
        }

        if ($actual->id !== $negocio->id) {
            throw UsuarioYaAsignadoException::enNegocio($actual->nombre);
        }
    }

    public function cambiarRol(User $usuario, Sesion $negocio, RolNegocio $rol): void
    {
        $usuario->negocios()->updateExistingPivot($negocio->id, ['rol' => $rol->value]);
    }

    public function retirar(User $usuario, Sesion $negocio): void
    {
        $usuario->negocios()->detach($negocio->id);
    }
}
