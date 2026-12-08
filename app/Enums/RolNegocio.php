<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Rol de un usuario dentro de su negocio (columna sesion_usuario.rol).
 * El superadmin es un rol de plataforma y no aparece aquí.
 */
enum RolNegocio: string implements HasColor, HasLabel
{
    case Administrador = 'administrador';
    case Vendedor = 'vendedor';
    case Observador = 'observador';

    public function getLabel(): string
    {
        return match ($this) {
            self::Administrador => 'Administrador',
            self::Vendedor => 'Vendedor',
            self::Observador => 'Observador',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Administrador => 'success',
            self::Vendedor => 'info',
            self::Observador => 'gray',
        };
    }
}
