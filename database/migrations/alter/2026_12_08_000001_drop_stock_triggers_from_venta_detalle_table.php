<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * El stock de las ventas lo mueve App\Services\StockVentas. Si alguna base de datos
 * tiene instalados los antiguos triggers de venta_detalle, el stock se ajustaría dos
 * veces, así que se eliminan. En una base sin triggers esta migración no hace nada.
 */
return new class extends Migration
{
    private const TRIGGERS = [
        'trg_after_update_venta_detalle_update_cantidad_vendida',
        'trg_after_update_venta_detalle_update_cantidad_disponible',
        'update_before_delete_cantidad_vendida',
        'update_before_delete_cantidad_disponible',
    ];

    public function up(): void
    {
        foreach (self::TRIGGERS as $trigger) {
            DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
        }
    }

    public function down(): void
    {
        // No se recrean: junto al código actual descontarían el stock dos veces.
    }
};
