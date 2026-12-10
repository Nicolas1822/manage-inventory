<?php

namespace Tests\Feature;

use App\Filament\Pages\Auth\EditarPerfil;
use App\Models\User;
use App\Services\NegocioActual;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Cada usuario cambia su propia contraseña desde «Mi perfil», demostrando que conoce la actual.
 */
class PerfilTest extends TestCase
{
    use DatabaseTransactions;

    private const ACTUAL = 'actual-1234';

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();

        // Filament exige FilamentUser fuera de "local"; el panel ya funciona así en desarrollo.
        config(['app.env' => 'local']);

        $this->usuario = User::factory()->create(['password' => self::ACTUAL]);
        $this->usuario->forceFill(['debe_cambiar_contrasena' => true])->save();
        $this->actingAs($this->usuario);
        app(NegocioActual::class)->refrescar();
    }

    public function test_el_panel_tiene_pagina_de_perfil(): void
    {
        $this->assertTrue(Filament::getPanel('inventory')->hasProfile());
        $this->get(Filament::getProfileUrl())->assertOk()->assertSee('Contraseña nueva', false);
    }

    public function test_cambia_su_contrasena_con_la_actual_correcta(): void
    {
        Livewire::test(EditarPerfil::class)
            ->fillForm([
                'password' => 'nueva-segura-1',
                'passwordConfirmation' => 'nueva-segura-1',
                'currentPassword' => self::ACTUAL,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->usuario->refresh();
        $this->assertTrue(Hash::check('nueva-segura-1', $this->usuario->password));
        $this->assertFalse($this->usuario->debe_cambiar_contrasena);
    }

    public function test_rechaza_si_la_contrasena_actual_es_incorrecta(): void
    {
        Livewire::test(EditarPerfil::class)
            ->fillForm([
                'password' => 'nueva-segura-1',
                'passwordConfirmation' => 'nueva-segura-1',
                'currentPassword' => 'no-es-la-mia',
            ])
            ->call('save')
            ->assertHasFormErrors(['currentPassword']);

        $this->assertSinCambios();
    }

    public function test_rechaza_si_falta_la_contrasena_actual(): void
    {
        Livewire::test(EditarPerfil::class)
            ->fillForm([
                'password' => 'nueva-segura-1',
                'passwordConfirmation' => 'nueva-segura-1',
            ])
            ->call('save')
            ->assertHasFormErrors(['currentPassword' => 'required']);

        $this->assertSinCambios();
    }

    public function test_rechaza_si_la_confirmacion_no_coincide(): void
    {
        Livewire::test(EditarPerfil::class)
            ->fillForm([
                'password' => 'nueva-segura-1',
                'passwordConfirmation' => 'otra-cosa-22',
                'currentPassword' => self::ACTUAL,
            ])
            ->call('save')
            ->assertHasFormErrors(['password']);

        $this->assertSinCambios();
    }

    public function test_rechaza_repetir_la_contrasena_actual(): void
    {
        Livewire::test(EditarPerfil::class)
            ->fillForm([
                'password' => self::ACTUAL,
                'passwordConfirmation' => self::ACTUAL,
                'currentPassword' => self::ACTUAL,
            ])
            ->call('save')
            ->assertHasFormErrors(['password']);

        $this->assertTrue($this->usuario->refresh()->debe_cambiar_contrasena);
    }

    public function test_obligado_no_puede_guardar_sin_elegir_contrasena(): void
    {
        Livewire::test(EditarPerfil::class)
            ->fillForm(['name' => 'Solo el nombre'])
            ->call('save')
            ->assertHasFormErrors(['password' => 'required']);

        $this->assertSinCambios();
    }

    public function test_el_correo_no_se_puede_cambiar(): void
    {
        $this->usuario->forceFill(['debe_cambiar_contrasena' => false])->save();
        $correo = $this->usuario->email;

        Livewire::test(EditarPerfil::class)
            ->assertFormFieldIsDisabled('email')
            ->set('data.email', 'otro@example.com')
            ->fillForm(['name' => 'Nombre nuevo'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->usuario->refresh();
        $this->assertSame($correo, $this->usuario->email);
        $this->assertSame('Nombre nuevo', $this->usuario->name);
        $this->assertTrue(Hash::check(self::ACTUAL, $this->usuario->password));
    }

    private function assertSinCambios(): void
    {
        $this->usuario->refresh();
        $this->assertTrue(Hash::check(self::ACTUAL, $this->usuario->password));
        $this->assertTrue($this->usuario->debe_cambiar_contrasena);
    }
}
