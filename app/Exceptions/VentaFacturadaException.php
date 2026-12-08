<?php

namespace App\Exceptions;

use DomainException;

class VentaFacturadaException extends DomainException
{
    public function __construct()
    {
        parent::__construct('La venta tiene factura electrónica: se anula con una nota crédito, no se borra.');
    }
}
