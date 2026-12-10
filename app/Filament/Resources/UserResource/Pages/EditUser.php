<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Models\User;
use Filament\Actions;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function getHeaderActions(): array
    {
        return [
            UserResource::configurarAccionRestablecer(Actions\Action::make('restablecerContrasena')),
        ];
    }

    /**
     * @param  User  $record
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $record = parent::handleRecordUpdate($record, $data);

        // El campo solo se guarda cuando se escribió una contraseña.
        if (array_key_exists('password', $data)) {
            UserResource::obligarCambioSiEsDeOtro($record);
        }

        return $record;
    }
}
