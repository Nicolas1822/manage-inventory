<?php

namespace App\Exceptions;

use DomainException;

class StockInsuficienteException extends DomainException
{
    /**
     * @param  int  $disponibles  Máximo de unidades que la línea puede tener (stock libre más lo que ya tiene la venta).
     */
    public function __construct(
        public readonly string $producto,
        public readonly int $disponibles,
    ) {
        parent::__construct("No hay suficiente stock para el producto {$producto}. Disponibles: {$disponibles}");
    }
}
