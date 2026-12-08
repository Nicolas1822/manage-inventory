<?php

namespace Tests\Feature;

use App\Enums\RolNegocio;
use App\Filament\Resources\SesionResource\Pages\EditSesion;
use App\Filament\Resources\SesionResource\RelationManagers\MiembrosRelationManager;
use App\Filament\Resources\VentaResource;
use App\Filament\Resources\VentaResource\Pages\ListVentas;
use App\Models\Sesion;
use App\Models\User;
use App\Models\Venta;
use App\Services\MembresiaNegocio;
use App\Services\NegocioActual;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * El rol del miembro dentro del negocio decide qué puede hacer con las ventas.
 */
class RolesNegocioTest extends TestCase
{
    use DatabaseTransactions;

    private Sesion $negocio;

    protected function setUp(): void
    {
        parent::setUp();

        // Filament exige FilamentUser fuera de "local"; el panel ya funciona así en desarrollo.
        config(['app.env' => 'local']);

        $this->negocio = Sesion::create(['nombre' => 'Roles', 'codigo' => uniqid('rol'), 'estado' => true]);
    }

    private function miembro(?RolNegocio $rol = null): User
    {
        $usuario = User::factory()->create();
        $servicio = new MembresiaNegocio;

        $rol === null
            ? $servicio->asignar($usuario, $this->negocio)
            : $servicio->asignar($usuario, $this->negocio, $rol);

        return $usuario;
    }

    private function superadmin(): User
    {
        $usuario = User::factory()->create();
        $usuario->forceFill(['es_superadmin' => true])->save();

        return $usuario;
    }

    private function actuarComo(User $usuario): void
    {
        $this->actingAs($usuario);
        app(NegocioActual::class)->refrescar();
    }

    private function venta(): Venta
    {
        return Venta::create(['codigo_venta' => rand(1000, 99999), 'fecha_venta' => now()->toDateString(), 'total_venta' => 1000]);
    }

    /**
     * @return array<string, bool>
     */
    private function permisos(User $usuario, Venta $venta): array
    {
        return [
            'viewAny' => $usuario->can('viewAny', Venta::class),
            'create' => $usuario->can('create', Venta::class),
            'update' => $usuario->can('update', $venta),
            'delete' => $usuario->can('delete', $venta),
            'deleteAny' => $usuario->can('deleteAny', Venta::class),
        ];
    }

    public function test_un_miembro_nuevo_es_vendedor_por_defecto(): void
    {
        $this->actuarComo($this->miembro());

        $this->assertSame(RolNegocio::Vendedor, app(NegocioActual::class)->rol());
    }

    public function test_permisos_de_ventas_por_rol(): void
    {
        $esperado = [
            'administrador' => ['viewAny' => true, 'create' => true, 'update' => true, 'delete' => true, 'deleteAny' => true],
            'vendedor' => ['viewAny' => true, 'create' => true, 'update' => true, 'delete' => false, 'deleteAny' => false],
            'observador' => ['viewAny' => true, 'create' => false, 'update' => false, 'delete' => false, 'deleteAny' => false],
        ];

        foreach (RolNegocio::cases() as $rol) {
            $usuario = $this->miembro($rol);
            $this->actuarComo($usuario);

            $this->assertSame($esperado[$rol->value], $this->permisos($usuario, $this->venta()), $rol->value);
        }
    }

    public function test_usuario_sin_negocio_no_tiene_permisos_sobre_ventas(): void
    {
        $usuario = User::factory()->create();
        $this->actuarComo($usuario);

        $this->assertNotContains(true, $this->permisos($usuario, new Venta));
    }

    public function test_superadmin_tiene_los_permisos_del_administrador(): void
    {
        $superadmin = $this->superadmin();
        (new MembresiaNegocio)->asignar($superadmin, $this->negocio, RolNegocio::Observador);
        $this->actuarComo($superadmin);

        $this->assertNotContains(false, $this->permisos($superadmin, $this->venta()));
    }

    public function test_superadmin_sin_negocio_sigue_sin_poder_crear_ventas(): void
    {
        $this->actuarComo($this->superadmin());

        $this->assertFalse(VentaResource::canCreate());
    }

    public function test_observador_no_puede_crear_ventas_desde_el_panel(): void
    {
        $this->actuarComo($this->miembro(RolNegocio::Observador));

        $this->assertFalse(VentaResource::canCreate());
        $this->get(VentaResource::getUrl('index'))->assertOk();
        $this->get(VentaResource::getUrl('create'))->assertForbidden();
    }

    public function test_vendedor_no_ve_el_borrado_en_lote_ni_puede_ejecutarlo(): void
    {
        $this->actuarComo($this->miembro(RolNegocio::Vendedor));
        $venta = $this->venta();

        // Sin los helpers de Filament, que se niegan a llamar una acción oculta:
        // así se envía una petición manipulada desde el navegador.
        Livewire::test(ListVentas::class)
            ->assertTableBulkActionHidden('delete')
            ->call('mountTableBulkAction', 'delete', [$venta->getKey()])
            ->call('callMountedTableBulkAction');

        $this->assertNotNull(Venta::find($venta->id));
    }

    public function test_vendedor_puede_abrir_la_edicion_de_una_venta(): void
    {
        $this->actuarComo($this->miembro(RolNegocio::Vendedor));
        $venta = $this->venta();

        $this->get(VentaResource::getUrl('edit', ['record' => $venta]))->assertOk();
    }

    public function test_observador_no_puede_abrir_la_edicion_de_una_venta(): void
    {
        $this->actuarComo($this->miembro(RolNegocio::Observador));
        $venta = $this->venta();

        $this->get(VentaResource::getUrl('edit', ['record' => $venta]))->assertForbidden();
    }

    public function test_administrador_borra_ventas_en_lote(): void
    {
        $this->actuarComo($this->miembro(RolNegocio::Administrador));
        $venta = $this->venta();

        Livewire::test(ListVentas::class)
            ->assertTableBulkActionVisible('delete')
            ->callTableBulkAction('delete', [$venta]);

        $this->assertNull(Venta::find($venta->id));
    }

    public function test_superadmin_asigna_un_miembro_con_rol(): void
    {
        $usuario = User::factory()->create();
        $this->actuarComo($this->superadmin());

        Livewire::test(MiembrosRelationManager::class, ['ownerRecord' => $this->negocio, 'pageClass' => EditSesion::class])
            ->callTableAction('asignar', data: ['id_user' => $usuario->id, 'rol' => RolNegocio::Observador->value])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('sesion_usuario', [
            'id_sesion' => $this->negocio->id,
            'id_user' => $usuario->id,
            'rol' => 'observador',
        ]);
    }

    public function test_superadmin_cambia_el_rol_de_un_miembro(): void
    {
        $usuario = $this->miembro(RolNegocio::Vendedor);
        $this->actuarComo($this->superadmin());

        Livewire::test(MiembrosRelationManager::class, ['ownerRecord' => $this->negocio, 'pageClass' => EditSesion::class])
            ->assertCanSeeTableRecords([$usuario])
            ->assertSee('Vendedor')
            ->callTableAction('cambiarRol', $usuario, data: ['rol' => RolNegocio::Administrador->value])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('sesion_usuario', [
            'id_sesion' => $this->negocio->id,
            'id_user' => $usuario->id,
            'rol' => 'administrador',
        ]);
    }
}
