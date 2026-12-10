<?php

namespace Tests\Feature;

use App\Filament\Resources\UserResource;
use App\Filament\Resources\UserResource\Pages\CreateUser;
use App\Filament\Resources\UserResource\Pages\EditUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\User;
use App\Services\NegocioActual;
use Filament\Notifications\Actions\Action as AccionAviso;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * El superadmin no puede ver la contraseña (es un hash): la restablece y ve la temporal una vez.
 */
class RestablecerContrasenaTest extends TestCase
{
    use DatabaseTransactions;

    private const CONTRASENA_ANTERIOR = 'anterior-1234';

    protected function setUp(): void
    {
        parent::setUp();

        // Filament exige FilamentUser fuera de "local"; el panel ya funciona así en desarrollo.
        config(['app.env' => 'local']);
    }

    private function superadmin(): User
    {
        $usuario = User::factory()->create();
        $usuario->forceFill(['es_superadmin' => true])->save();

        return $usuario;
    }

    private function usuarioConContrasena(): User
    {
        $usuario = User::factory()->create(['password' => self::CONTRASENA_ANTERIOR]);
        $usuario->forceFill(['remember_token' => 'token-anterior'])->save();

        return $usuario;
    }

    private function actuarComo(User $usuario): void
    {
        $this->actingAs($usuario);
        app(NegocioActual::class)->refrescar();
    }

    /**
     * La contraseña temporal solo existe en el aviso que ve el superadmin.
     */
    private function contrasenaDelAviso(): string
    {
        $avisos = session('filament.notifications', []);
        $this->assertNotEmpty($avisos, 'No se mostró ningún aviso.');

        $aviso = end($avisos);

        // Se lee del HTML tal como lo pinta Filament, después de su sanitizador.
        $cuerpo = (string) str((string) $aviso['body'])->sanitizeHtml();
        $this->assertMatchesRegularExpression('/<code[^>]*>([A-Za-z0-9]+)<\/code>/', $cuerpo, 'La contraseña no está destacada en el aviso.');
        preg_match('/<code[^>]*>([A-Za-z0-9]+)<\/code>/', $cuerpo, $coincidencia);
        $contrasena = $coincidencia[1];

        $copiar = collect($aviso['actions'] ?? [])->firstWhere('name', 'copiarContrasena');
        $this->assertNotNull($copiar, 'El aviso no tiene el botón «Copiar contraseña».');

        // Filament guarda el aviso en la sesión y lo reconstruye para pintarlo: los atributos
        // extra se escapan en cada paso, pero el navegador solo decodifica una vez.
        $atributos = array_map(
            fn ($valor) => html_entity_decode((string) $valor, ENT_QUOTES | ENT_HTML5),
            AccionAviso::fromArray($copiar)->getExtraAttributes(),
        );
        $this->assertSame($contrasena, $atributos['data-copiar'] ?? null, 'El botón no copia esa contraseña.');
        $this->assertSame(
            'window.copiarAlPortapapeles($el.dataset.copiar, $tooltip, $store.theme)',
            $atributos['x-on:click'] ?? null,
            'El navegador no recibiría el código del botón intacto.',
        );

        return $contrasena;
    }

    public function test_el_panel_carga_la_funcion_de_copiar_con_plan_b(): void
    {
        $this->actuarComo($this->superadmin());

        $this->get(UserResource::getUrl('index'))
            ->assertOk()
            ->assertSee('window.copiarAlPortapapeles = ', false)
            ->assertSee('navigator.clipboard.writeText', false)
            ->assertSee("document.execCommand('copy')", false);
    }

    private function assertContrasenaRestablecida(User $usuario): void
    {
        $nueva = $this->contrasenaDelAviso();
        $usuario->refresh();

        $this->assertSame(12, strlen($nueva));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]+$/', $nueva);
        $this->assertTrue(Hash::check($nueva, $usuario->password), 'La contraseña nueva no sirve.');
        $this->assertFalse(Hash::check(self::CONTRASENA_ANTERIOR, $usuario->password), 'La anterior sigue sirviendo.');
        $this->assertNotSame($nueva, $usuario->password, 'Se guardó sin hashear.');
        $this->assertNotSame('token-anterior', $usuario->remember_token, 'No se cerraron las sesiones recordadas.');
        $this->assertTrue($usuario->debe_cambiar_contrasena, 'No se obliga a cambiar la temporal.');
    }

    public function test_superadmin_restablece_desde_la_tabla(): void
    {
        $this->actuarComo($this->superadmin());
        $usuario = $this->usuarioConContrasena();

        Livewire::test(ListUsers::class)
            ->assertTableActionVisible('restablecerContrasena', $usuario)
            ->callTableAction('restablecerContrasena', $usuario)
            ->assertHasNoTableActionErrors();

        $this->assertContrasenaRestablecida($usuario);
    }

    public function test_superadmin_restablece_desde_la_edicion(): void
    {
        $this->actuarComo($this->superadmin());
        $usuario = $this->usuarioConContrasena();

        Livewire::test(EditUser::class, ['record' => $usuario->getRouteKey()])
            ->assertActionVisible('restablecerContrasena')
            ->callAction('restablecerContrasena')
            ->assertHasNoActionErrors();

        $this->assertContrasenaRestablecida($usuario);
    }

    public function test_cada_restablecimiento_genera_una_contrasena_distinta(): void
    {
        $this->actuarComo($this->superadmin());
        $usuario = $this->usuarioConContrasena();

        $pagina = Livewire::test(ListUsers::class);
        $pagina->callTableAction('restablecerContrasena', $usuario);
        $primera = $this->contrasenaDelAviso();
        $pagina->callTableAction('restablecerContrasena', $usuario);
        $segunda = $this->contrasenaDelAviso();

        $this->assertNotSame($primera, $segunda);
        $this->assertTrue(Hash::check($segunda, $usuario->refresh()->password));
    }

    public function test_quien_no_es_superadmin_no_llega_a_la_accion(): void
    {
        $this->actuarComo(User::factory()->create());
        $usuario = $this->usuarioConContrasena();

        $this->get(UserResource::getUrl('index'))->assertForbidden();
        $this->get(UserResource::getUrl('edit', ['record' => $usuario]))->assertForbidden();
        $this->assertTrue(Hash::check(self::CONTRASENA_ANTERIOR, $usuario->refresh()->password));
    }

    public function test_contrasena_puesta_por_el_superadmin_al_editar_obliga_a_cambiarla(): void
    {
        $this->actuarComo($this->superadmin());
        $usuario = $this->usuarioConContrasena();

        Livewire::test(EditUser::class, ['record' => $usuario->getRouteKey()])
            ->fillForm(['password' => 'puesta-por-admin'])
            ->call('save')
            ->assertHasNoFormErrors();

        $usuario->refresh();
        $this->assertTrue(Hash::check('puesta-por-admin', $usuario->password));
        $this->assertTrue($usuario->debe_cambiar_contrasena);
    }

    public function test_editar_sin_tocar_la_contrasena_no_obliga_a_cambiarla(): void
    {
        $this->actuarComo($this->superadmin());
        $usuario = $this->usuarioConContrasena();

        Livewire::test(EditUser::class, ['record' => $usuario->getRouteKey()])
            ->fillForm(['name' => 'Otro nombre'])
            ->call('save')
            ->assertHasNoFormErrors();

        $usuario->refresh();
        $this->assertSame('Otro nombre', $usuario->name);
        $this->assertFalse($usuario->debe_cambiar_contrasena);
        $this->assertTrue(Hash::check(self::CONTRASENA_ANTERIOR, $usuario->password));
    }

    public function test_el_superadmin_que_cambia_su_propia_contrasena_no_queda_obligado(): void
    {
        $superadmin = $this->superadmin();
        $this->actuarComo($superadmin);

        Livewire::test(EditUser::class, ['record' => $superadmin->getRouteKey()])
            ->fillForm(['password' => 'la-mia-nueva'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($superadmin->refresh()->debe_cambiar_contrasena);
    }

    public function test_usuario_creado_por_el_superadmin_debe_cambiar_su_contrasena(): void
    {
        $this->actuarComo($this->superadmin());
        $correo = uniqid('nuevo').'@example.com';

        Livewire::test(CreateUser::class)
            ->fillForm(['name' => 'Nuevo', 'email' => $correo, 'password' => 'inicial-1234'])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertTrue(User::where('email', $correo)->firstOrFail()->debe_cambiar_contrasena);
    }
}
