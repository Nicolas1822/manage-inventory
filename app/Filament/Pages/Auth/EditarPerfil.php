<?php

namespace App\Filament\Pages\Auth;

use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Pages\Auth\EditProfile;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Hash;

/**
 * «Mi perfil»: el usuario cambia su nombre y su contraseña. El correo lo gestiona el superadmin.
 */
class EditarPerfil extends EditProfile
{
    /** Si entró obligado, al terminar vuelve al inicio del panel. */
    private bool $veniaObligado = false;

    private function usuario(): User
    {
        /** @var User */
        return $this->getUser();
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->usuario()->debe_cambiar_contrasena
            ? 'Tu contraseña fue asignada por el administrador. Elige una contraseña nueva para continuar.'
            : null;
    }

    public function form(Form $form): Form
    {
        return $form->schema([
            $this->getNameFormComponent(),
            $this->getEmailFormComponent()
                ->disabled()
                ->dehydrated(false)
                ->helperText('Para cambiar el correo, pídeselo al administrador.'),
            $this->getPasswordFormComponent()
                ->label('Contraseña nueva')
                ->required(fn (): bool => $this->usuario()->debe_cambiar_contrasena)
                ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                    if (filled($value) && Hash::check($value, $this->usuario()->password)) {
                        $fail('La contraseña nueva debe ser distinta de la actual.');
                    }
                }),
            $this->getPasswordConfirmationFormComponent(),
            TextInput::make('currentPassword')
                ->label('Contraseña actual')
                ->password()
                ->revealable(filament()->arePasswordsRevealable())
                ->autocomplete('current-password')
                ->currentPassword()
                ->required()
                ->visible(fn (Get $get): bool => filled($get('password')))
                ->dehydrated(false),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        // La contraseña solo llega a $data cuando el usuario escribió una nueva y pasó la validación.
        if (array_key_exists('password', $data)) {
            $this->veniaObligado = (bool) $record->debe_cambiar_contrasena;
            $record->forceFill(['debe_cambiar_contrasena' => false]);
        }

        return parent::handleRecordUpdate($record, $data);
    }

    protected function getRedirectUrl(): ?string
    {
        return $this->veniaObligado ? Filament::getUrl() : null;
    }
}
