<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Quien tiene una contraseña que conoce el superadmin solo puede abrir «Mi perfil» o salir.
 */
class ExigirCambioContrasena
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if (
            $usuario?->debe_cambiar_contrasena
            && ! $request->routeIs('filament.*.auth.profile', 'filament.*.auth.logout')
        ) {
            return redirect()->to(Filament::getProfileUrl());
        }

        return $next($request);
    }
}
