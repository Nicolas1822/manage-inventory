<?php

namespace Tests\Feature;

use App\Enums\RolNegocio;
use App\Exceptions\StockInsuficienteException;
use App\Exceptions\VentaFacturadaException;
use App\Filament\Resources\VentaResource\Pages\EditVenta;
use App\Filament\Resources\VentaResource\Pages\ListVentas;
use App\Models\Cliente;
use App\Models\Factura;
use App\Models\FacturaElectronica;
use App\Models\Inventario;
use App\Models\Municipio;
use App\Models\Producto;
use App\Models\RangosNumeracion;
use App\Models\Sesion;
use App\Models\Tributo;
use App\Models\User;
use App\Models\Venta;
use App\Models\VentaDetalle;
use App\Services\MembresiaNegocio;
use App\Services\NegocioActual;
use App\Services\StockVentas;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * El stock de las ventas se mueve solo desde StockVentas, sin triggers de BD.
 */
class StockVentasTest extends TestCase
{
    use DatabaseTransactions;

    private User $usuario;

    private StockVentas $stock;

    protected function setUp(): void
    {
        parent::setUp();

        // Filament exige FilamentUser fuera de "local"; el panel ya funciona así en desarrollo.
        config(['app.env' => 'local']);

        $this->usuario = User::factory()->create();
        $negocio = Sesion::create(['nombre' => 'Stock', 'codigo' => uniqid('stock'), 'estado' => true]);
        // Editar y borrar ventas es cosa del administrador (VentaPolicy).
        (new MembresiaNegocio)->asignar($this->usuario, $negocio, RolNegocio::Administrador);

        $this->actingAs($this->usuario);
        app(NegocioActual::class)->refrescar();

        $this->stock = app(StockVentas::class);
    }

    private function crearProducto(string $nombre, int $cantidad = 10): Producto
    {
        $factura = Factura::create([
            'codigo_factura' => rand(1000, 99999),
            'fecha_emision' => '2026-01-01',
            'total_factura' => 100000,
            'id_usuario' => auth()->id(),
        ]);

        return Producto::create([
            'lote_producto' => rand(100, 999),
            'nombre_producto' => $nombre,
            'precio_unidad' => 5000,
            'marca' => 'Marca Test',
            'cantidad_total_inicial' => $cantidad,
            'cantidad_vendida' => 0,
            'porcentaje_descuento' => 0,
            'porcentaje_impuesto' => '19',
            'codigo_estandar_id' => 1,
            'excluido' => false,
            'estado_disponibilidad' => false,
            'id_factura' => $factura->id,
        ]);
    }

    /**
     * @param  array<int, int>  $cantidades  id_producto => cantidad
     * @return array<int, array{id_producto: int, cantidad_vendida_producto: int}>
     */
    private function lineas(array $cantidades): array
    {
        return collect($cantidades)
            ->map(fn (int $cantidad, int $id): array => ['id_producto' => $id, 'cantidad_vendida_producto' => $cantidad])
            ->values()
            ->all();
    }

    /**
     * @param  array<int, int>  $cantidades
     */
    private function vender(array $cantidades): Venta
    {
        return $this->stock->registrar(
            ['fecha_venta' => now()->toDateString(), 'total_venta' => 1000],
            $this->lineas($cantidades),
        );
    }

    private function disponible(Producto $producto): int
    {
        return (int) Inventario::where('id_producto', $producto->id)->value('cantidad_disponible');
    }

    private function vendida(Producto $producto): int
    {
        return (int) $producto->fresh()->cantidad_vendida;
    }

    private function agotado(Producto $producto): bool
    {
        return (bool) $producto->fresh()->estado_disponibilidad;
    }

    /**
     * @return array<int, int> id_producto => cantidad
     */
    private function detalles(Venta $venta): array
    {
        return VentaDetalle::where('id_venta', $venta->id)
            ->pluck('cantidad_vendida_producto', 'id_producto')
            ->map(fn ($cantidad): int => (int) $cantidad)
            ->all();
    }

    private function facturar(Venta $venta): void
    {
        $tributo = Tributo::create(['code' => '01', 'name' => 'IVA', 'description' => 'IVA']);
        $municipio = Municipio::create([
            'municipality_code' => '001',
            'municipality_name' => 'Prueba',
            'department_code' => '01',
            'department_name' => 'Prueba',
        ]);
        $cliente = Cliente::create([
            'id_documento_identificacion' => 3,
            'identificacion' => (string) rand(100000, 999999),
            'nombres' => 'Cliente stock',
            'tipo_organizacion' => 2,
            'id_tributo' => $tributo->id,
            'id_municipio' => $municipio->id,
            'id_usuario' => auth()->id(),
        ]);
        $rango = RangosNumeracion::create([
            'document' => 'Factura', 'prefix' => 'SETP', 'current' => 1, 'is_expired' => 0, 'is_active' => 1,
        ]);

        FacturaElectronica::create([
            'id_rango_numeracion' => $rango->id,
            'documento' => '01',
            'codigo_referencia' => 'REF-STOCK',
            'observacion' => 'Prueba',
            'forma_pago' => '1',
            'codigo_metodo_pago' => 10,
            'tipo_operacion' => '10',
            'numero_factura' => 'SETP-STOCK-1',
            'id_cliente' => $cliente->id,
            'id_venta' => $venta->id,
            'id_usuario' => auth()->id(),
        ]);
    }

    public function test_registrar_descuenta_stock_y_suma_vendidos(): void
    {
        $a = $this->crearProducto('Alfa', 10);
        $b = $this->crearProducto('Beta', 5);

        $venta = $this->vender([$a->id => 3, $b->id => 2]);

        $this->assertSame([$a->id => 3, $b->id => 2], $this->detalles($venta));
        $this->assertSame(7, $this->disponible($a));
        $this->assertSame(3, $this->vendida($a));
        $this->assertSame(3, $this->disponible($b));
        $this->assertSame(2, $this->vendida($b));
        $this->assertSame($this->usuario->id, (int) VentaDetalle::where('id_venta', $venta->id)->value('id_usuario'));
    }

    public function test_registrar_sin_stock_suficiente_no_crea_nada(): void
    {
        $a = $this->crearProducto('Alfa', 10);
        $b = $this->crearProducto('Beta', 1);

        try {
            $this->vender([$a->id => 2, $b->id => 2]);
            $this->fail('Debió fallar por stock insuficiente.');
        } catch (StockInsuficienteException $e) {
            $this->assertSame('Beta', $e->producto);
            $this->assertSame(1, $e->disponibles);
        }

        $this->assertSame(0, Venta::count());
        $this->assertSame(10, $this->disponible($a));
        $this->assertSame(0, $this->vendida($a));
        $this->assertSame(1, $this->disponible($b));
    }

    public function test_vender_hasta_cero_marca_agotado(): void
    {
        $a = $this->crearProducto('Alfa', 2);

        $this->vender([$a->id => 2]);

        $this->assertSame(0, $this->disponible($a));
        $this->assertTrue($this->agotado($a));
    }

    public function test_actualizar_subiendo_cantidad_descuenta_la_diferencia(): void
    {
        $a = $this->crearProducto('Alfa', 10);
        $venta = $this->vender([$a->id => 2]);

        $this->stock->actualizar($venta, $this->lineas([$a->id => 5]));

        $this->assertSame([$a->id => 5], $this->detalles($venta));
        $this->assertSame(5, $this->disponible($a));
        $this->assertSame(5, $this->vendida($a));
    }

    public function test_actualizar_bajando_cantidad_devuelve_la_diferencia_y_desmarca_agotado(): void
    {
        $a = $this->crearProducto('Alfa', 4);
        $venta = $this->vender([$a->id => 4]);
        $this->assertTrue($this->agotado($a));

        $this->stock->actualizar($venta, $this->lineas([$a->id => 1]));

        $this->assertSame([$a->id => 1], $this->detalles($venta));
        $this->assertSame(3, $this->disponible($a));
        $this->assertSame(1, $this->vendida($a));
        $this->assertFalse($this->agotado($a));
    }

    public function test_actualizar_quitando_un_producto_devuelve_su_stock(): void
    {
        $a = $this->crearProducto('Alfa', 10);
        $b = $this->crearProducto('Beta', 10);
        $venta = $this->vender([$a->id => 2, $b->id => 3]);

        $this->stock->actualizar($venta, $this->lineas([$a->id => 2]));

        $this->assertSame([$a->id => 2], $this->detalles($venta));
        $this->assertSame(8, $this->disponible($a));
        $this->assertSame(10, $this->disponible($b));
        $this->assertSame(0, $this->vendida($b));
    }

    public function test_actualizar_agregando_un_producto_lo_descuenta(): void
    {
        $a = $this->crearProducto('Alfa', 10);
        $b = $this->crearProducto('Beta', 10);
        $venta = $this->vender([$a->id => 2]);

        $this->stock->actualizar($venta, $this->lineas([$a->id => 2, $b->id => 4]));

        $this->assertSame([$a->id => 2, $b->id => 4], $this->detalles($venta));
        $this->assertSame(8, $this->disponible($a));
        $this->assertSame(6, $this->disponible($b));
        $this->assertSame(4, $this->vendida($b));
    }

    public function test_actualizar_por_encima_del_stock_no_cambia_nada(): void
    {
        $a = $this->crearProducto('Alfa', 5);
        $b = $this->crearProducto('Beta', 10);
        $venta = $this->vender([$a->id => 2, $b->id => 1]);

        try {
            // Se puede llegar como máximo a 5: los 3 que quedan más los 2 que ya tiene la venta.
            $this->stock->actualizar($venta, $this->lineas([$a->id => 6]));
            $this->fail('Debió fallar por stock insuficiente.');
        } catch (StockInsuficienteException $e) {
            $this->assertSame('Alfa', $e->producto);
            $this->assertSame(5, $e->disponibles);
        }

        $this->assertSame([$a->id => 2, $b->id => 1], $this->detalles($venta));
        $this->assertSame(3, $this->disponible($a));
        $this->assertSame(9, $this->disponible($b));
    }

    public function test_anular_devuelve_el_stock_y_borra_la_venta(): void
    {
        $a = $this->crearProducto('Alfa', 3);
        $b = $this->crearProducto('Beta', 10);
        $venta = $this->vender([$a->id => 3, $b->id => 4]);

        $this->stock->anular($venta);

        $this->assertNull(Venta::find($venta->id));
        $this->assertSame([], $this->detalles($venta));
        $this->assertSame(3, $this->disponible($a));
        $this->assertSame(0, $this->vendida($a));
        $this->assertFalse($this->agotado($a));
        $this->assertSame(10, $this->disponible($b));
    }

    public function test_anular_dos_veces_no_devuelve_el_stock_dos_veces(): void
    {
        $a = $this->crearProducto('Alfa', 10);
        $venta = $this->vender([$a->id => 4]);
        $copia = Venta::findOrFail($venta->id);

        $this->stock->anular($venta);
        $this->stock->anular($copia);

        $this->assertSame(10, $this->disponible($a));
        $this->assertSame(0, $this->vendida($a));
    }

    public function test_anular_una_venta_facturada_no_cambia_nada(): void
    {
        $a = $this->crearProducto('Alfa', 10);
        $venta = $this->vender([$a->id => 4]);
        $this->facturar($venta);

        $this->expectException(VentaFacturadaException::class);

        try {
            $this->stock->anular($venta);
        } finally {
            $this->assertNotNull(Venta::find($venta->id));
            $this->assertSame(6, $this->disponible($a));
        }
    }

    public function test_editar_desde_filament_ajusta_el_stock(): void
    {
        $a = $this->crearProducto('Alfa', 10);
        $b = $this->crearProducto('Beta', 10);
        $venta = $this->vender([$a->id => 2, $b->id => 3]);

        Livewire::test(EditVenta::class, ['record' => $venta->getRouteKey()])
            // La lista se asigna entera, como la deja el botón "Agregar a la lista".
            ->set('data.productos', [
                ['id_producto' => $a->id, 'nombre' => 'Alfa', 'precio' => '5,000', 'cantidad_vendida_producto' => 6],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame([$a->id => 6], $this->detalles($venta));
        $this->assertSame(4, $this->disponible($a));
        $this->assertSame(10, $this->disponible($b));
        $this->assertSame(30000, (int) $venta->fresh()->total_venta);
    }

    public function test_editar_desde_filament_sin_stock_no_guarda_nada(): void
    {
        $a = $this->crearProducto('Alfa', 3);
        $venta = $this->vender([$a->id => 1]);
        $total = (int) $venta->total_venta;

        Livewire::test(EditVenta::class, ['record' => $venta->getRouteKey()])
            ->set('data.productos', [
                ['id_producto' => $a->id, 'nombre' => 'Alfa', 'precio' => '5,000', 'cantidad_vendida_producto' => 9],
            ])
            ->call('save')
            ->assertNotified('Inventario insuficiente');

        $this->assertSame([$a->id => 1], $this->detalles($venta));
        $this->assertSame(2, $this->disponible($a));
        $this->assertSame($total, (int) $venta->fresh()->total_venta);
    }

    public function test_borrar_en_lote_desde_filament_devuelve_el_stock(): void
    {
        $a = $this->crearProducto('Alfa', 10);
        $venta = $this->vender([$a->id => 4]);

        Livewire::test(ListVentas::class)
            ->callTableBulkAction('delete', [$venta]);

        $this->assertNull(Venta::find($venta->id));
        $this->assertSame(10, $this->disponible($a));
    }

    public function test_borrar_en_lote_omite_las_ventas_facturadas(): void
    {
        $a = $this->crearProducto('Alfa', 10);
        $facturada = $this->vender([$a->id => 4]);
        $libre = $this->vender([$a->id => 1]);
        $this->facturar($facturada);

        Livewire::test(ListVentas::class)
            ->callTableBulkAction('delete', [$facturada, $libre])
            ->assertNotified('1 venta con factura electrónica no se eliminó');

        $this->assertNotNull(Venta::find($facturada->id));
        $this->assertNull(Venta::find($libre->id));
        $this->assertSame(6, $this->disponible($a));
    }

    public function test_venta_detalle_no_tiene_triggers_en_la_bd(): void
    {
        $triggers = DB::table('information_schema.TRIGGERS')
            ->where('TRIGGER_SCHEMA', DB::getDatabaseName())
            ->where('EVENT_OBJECT_TABLE', 'venta_detalle')
            ->count();

        $this->assertSame(0, $triggers);
    }
}
