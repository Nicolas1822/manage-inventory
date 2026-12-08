<?php

namespace App\Services;

use App\Exceptions\StockInsuficienteException;
use App\Exceptions\VentaFacturadaException;
use App\Models\Inventario;
use App\Models\Producto;
use App\Models\Venta;
use App\Models\VentaDetalle;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Único punto que mueve el stock de las ventas (inventario.cantidad_disponible,
 * producto.cantidad_vendida y producto.estado_disponibilidad). Sustituye a los
 * antiguos triggers de venta_detalle.
 *
 * Cada operación corre en una transacción y bloquea las filas siempre en el mismo
 * orden (venta → inventario → producto, cada grupo por id) para que dos operaciones
 * simultáneas no se esperen en cruz. Si aun así hay un deadlock, se reintenta.
 */
class StockVentas
{
    private const INTENTOS = 3;

    /**
     * Crea la venta con sus detalles y descuenta el stock.
     *
     * @param  array{fecha_venta: mixed, total_venta: mixed}  $datosVenta
     * @param  array<int|string, array{id_producto: int|string, cantidad_vendida_producto: int|string}>  $productos
     *
     * @throws StockInsuficienteException si algún producto no alcanza; no se guarda nada.
     */
    public function registrar(array $datosVenta, array $productos): Venta
    {
        $cantidades = $this->cantidadesPorProducto($productos);

        return DB::transaction(function () use ($datosVenta, $cantidades): Venta {
            $this->moverStock($cantidades);

            $venta = Venta::create([
                'codigo_venta' => rand(1000000, 2000000),
                'fecha_venta' => $datosVenta['fecha_venta'],
                'total_venta' => $datosVenta['total_venta'],
            ]);

            foreach ($cantidades as $idProducto => $cantidad) {
                $this->crearDetalle($venta, $idProducto, $cantidad);
            }

            return $venta;
        }, self::INTENTOS);
    }

    /**
     * Deja la venta con exactamente estos productos y ajusta el stock por la diferencia:
     * vende lo que sube o se agrega, devuelve lo que baja o se quita.
     *
     * @param  array<int|string, array{id_producto: int|string, cantidad_vendida_producto: int|string}>  $productos
     * @param  array{total_venta?: mixed}  $datosVenta
     *
     * @throws StockInsuficienteException si algún producto no alcanza; no se guarda nada.
     */
    public function actualizar(Venta $venta, array $productos, array $datosVenta = []): void
    {
        $nuevas = $this->cantidadesPorProducto($productos);

        DB::transaction(function () use ($venta, $nuevas, $datosVenta): void {
            Venta::query()->whereKey($venta->getKey())->lockForUpdate()->firstOrFail();

            // Se leen de la BD tras el bloqueo: los que cargó el formulario pueden estar viejos.
            $detalles = VentaDetalle::query()
                ->where('id_venta', $venta->getKey())
                ->orderBy('id')
                ->get()
                ->groupBy('id_producto');

            $previas = $detalles
                ->map(fn ($filas): int => (int) $filas->sum('cantidad_vendida_producto'))
                ->all();

            $diferencias = [];
            foreach ($nuevas + $previas as $idProducto => $_) {
                $diferencias[$idProducto] = ($nuevas[$idProducto] ?? 0) - ($previas[$idProducto] ?? 0);
            }

            $this->moverStock($diferencias, $previas);

            foreach ($detalles as $idProducto => $filas) {
                if (! isset($nuevas[$idProducto])) {
                    VentaDetalle::query()->whereKey($filas->modelKeys())->delete();

                    continue;
                }

                // Una sola fila por producto: la primera conserva su autor, las sobrantes se borran.
                $filas->first()->update(['cantidad_vendida_producto' => $nuevas[$idProducto]]);
                if ($filas->count() > 1) {
                    VentaDetalle::query()->whereKey($filas->slice(1)->modelKeys())->delete();
                }
            }

            foreach (array_diff_key($nuevas, $previas) as $idProducto => $cantidad) {
                $this->crearDetalle($venta, $idProducto, $cantidad);
            }

            $venta->update(Arr::only($datosVenta, ['total_venta']));
        }, self::INTENTOS);
    }

    /**
     * Borra la venta y sus detalles y devuelve todo su stock. Si la venta ya no existe, no hace nada.
     *
     * @throws VentaFacturadaException si tiene factura electrónica; no se borra nada.
     */
    public function anular(Venta $venta): void
    {
        DB::transaction(function () use ($venta): void {
            $bloqueada = Venta::query()->whereKey($venta->getKey())->lockForUpdate()->first();
            if (! $bloqueada) {
                return;
            }

            if ($bloqueada->facturaElectronica()->exists()) {
                throw new VentaFacturadaException;
            }

            $devoluciones = VentaDetalle::query()
                ->where('id_venta', $bloqueada->getKey())
                ->get()
                ->groupBy('id_producto')
                ->map(fn ($filas): int => -(int) $filas->sum('cantidad_vendida_producto'))
                ->all();

            $this->moverStock($devoluciones);

            VentaDetalle::query()->where('id_venta', $bloqueada->getKey())->delete();
            $bloqueada->delete();
        }, self::INTENTOS);
    }

    /**
     * Aplica las diferencias: positivo vende (resta stock), negativo devuelve (suma stock).
     * Valida todos los productos antes de escribir ninguno.
     *
     * @param  array<int, int>  $diferencias  id_producto => unidades
     * @param  array<int, int>  $enVenta  id_producto => unidades que la venta ya tenía (para el mensaje de error)
     */
    private function moverStock(array $diferencias, array $enVenta = []): void
    {
        $diferencias = array_filter($diferencias, fn (int $diferencia): bool => $diferencia !== 0);
        if ($diferencias === []) {
            return;
        }

        ksort($diferencias);
        $ids = array_keys($diferencias);

        $inventarios = Inventario::query()
            ->whereIn('id_producto', $ids)
            ->orderBy('id_producto')
            ->lockForUpdate()
            ->get()
            ->keyBy('id_producto');

        $productos = Producto::query()
            ->whereKey($ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->keyBy('id');

        foreach ($diferencias as $idProducto => $diferencia) {
            $libres = (int) ($inventarios->get($idProducto)?->cantidad_disponible ?? 0);

            if ($diferencia > $libres) {
                throw new StockInsuficienteException(
                    $productos->get($idProducto)?->nombre_producto ?? 'seleccionado',
                    $libres + ($enVenta[$idProducto] ?? 0),
                );
            }
        }

        foreach ($diferencias as $idProducto => $diferencia) {
            $inventario = $inventarios->get($idProducto);
            $producto = $productos->get($idProducto);

            if ($inventario) {
                $inventario->cantidad_disponible = (int) $inventario->cantidad_disponible - $diferencia;
                $inventario->save();
            }

            if ($producto) {
                $producto->cantidad_vendida = max(0, (int) $producto->cantidad_vendida + $diferencia);
                if ($inventario) {
                    $producto->estado_disponibilidad = $inventario->cantidad_disponible <= 0;
                }
                $producto->save();
            }
        }
    }

    private function crearDetalle(Venta $venta, int $idProducto, int $cantidad): void
    {
        $venta->ventaDetalle()->create([
            'id_producto' => $idProducto,
            'id_usuario' => auth()->id(),
            'cantidad_vendida_producto' => $cantidad,
        ]);
    }

    /**
     * Suma las líneas por producto (el formulario podría repetir uno).
     *
     * @param  array<int|string, array{id_producto: int|string, cantidad_vendida_producto: int|string}>  $productos
     * @return array<int, int> id_producto => cantidad, ordenado por id
     */
    private function cantidadesPorProducto(array $productos): array
    {
        $cantidades = [];

        foreach ($productos as $linea) {
            $idProducto = (int) ($linea['id_producto'] ?? 0);
            $cantidad = (int) ($linea['cantidad_vendida_producto'] ?? 0);

            if ($idProducto < 1 || $cantidad < 1) {
                throw new InvalidArgumentException('Cada producto de la venta necesita un id y una cantidad mayor que cero.');
            }

            $cantidades[$idProducto] = ($cantidades[$idProducto] ?? 0) + $cantidad;
        }

        if ($cantidades === []) {
            throw new InvalidArgumentException('La venta necesita al menos un producto.');
        }

        ksort($cantidades);

        return $cantidades;
    }
}
