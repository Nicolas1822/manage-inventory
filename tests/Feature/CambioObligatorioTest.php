<?php

namespace Tests\Feature;

use App\Filament\Resources\UserResource;
use App\Models\User;
use App\Services\NegocioActual;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Con una contraseña temporal, el usuario no usa el panel hasta elegir la suya.
 */
class CambioObligatorioTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        // Filament exige FilamentUser fuera de "local"; el panel ya funciona así en desarrollo.
        config(['app.env' => 'local']);
    }

    private function actuarComo(bool $debeCambiar, bool $superadmin = false): User
    {
        $usuario = User::factory()->create();
        $usuario->forceFill([
            'debe_cambiar_contrasena' => $debeCambiar,
            'es_superadmin' => $superadmin,
        ])->save();

        $this->actingAs($usuario);
        app(NegocioActual::class)->refrescar();

        return $usuario;
    }

    public function test_con_la_marca_cualquier_pagina_lleva_al_perfil(): void
    {
        $this->actuarComo(debeCambiar: true, superadmin: true);

        $this->get(Filament::getUrl())->assertRedirect(Filament::getProfileUrl());
        $this->get(UserResource::getUrl('index'))->assertRedirect(Filament::getProfileUrl());
    }

    public function test_con_la_marca_puede_abrir_el_perfil_y_cerrar_sesion(): void
    {
        $this->actuarComo(debeCambiar: true);

        $this->get(Filament::getProfileUrl())
            ->assertOk()
            ->assertSee('Elige una contraseña nueva para continuar', false);

        $this->post(Filament::getLogoutUrl())->assertRedirect();
        $this->assertGuest();
    }

    public function test_sin_la_marca_el_panel_funciona_normal(): void
    {
        $this->actuarComo(debeCambiar: false, superadmin: true);

        $this->get(Filament::getUrl())->assertOk();
        $this->get(UserResource::getUrl('index'))->assertOk();
        $this->get(Filament::getProfileUrl())
            ->assertOk()
            ->assertDontSee('Elige una contraseña nueva para continuar', false);
    }
}
