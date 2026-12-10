<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use App\Services\NegocioActual;
use Filament\Actions;
use Filament\Forms;
use Filament\Forms\Form;
use Filament\Notifications\Actions\Action as AccionAviso;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationLabel = 'Usuarios';

    protected static ?string $modelLabel = 'usuario';

    protected static ?string $pluralModelLabel = 'usuarios';

    protected static ?int $navigationSort = 91;

    private static function esSuperadmin(): bool
    {
        return app(NegocioActual::class)->esSuperadmin();
    }

    public static function canViewAny(): bool
    {
        return self::esSuperadmin();
    }

    public static function canCreate(): bool
    {
        return self::esSuperadmin();
    }

    public static function canEdit(Model $record): bool
    {
        return self::esSuperadmin();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /**
     * La contraseña se guarda como hash y no se puede leer. El superadmin la reemplaza por una
     * temporal que solo se muestra en el aviso, una vez.
     */
    public static function restablecerContrasena(User $usuario): void
    {
        // Sin símbolos: se dicta o se copia sin confusiones.
        $temporal = Str::password(12, symbols: false);

        $usuario->forceFill([
            'password' => $temporal,
            'remember_token' => Str::random(60),
            'debe_cambiar_contrasena' => true,
        ])->save();

        // Filament sanitiza el cuerpo: admite HTML con `style`, pero borra cualquier JavaScript.
        // La copia va en una acción del aviso. Sus atributos se escapan dos veces por el camino,
        // así que solo llevan caracteres que el escape no toca: la contraseña (alfanumérica) y una
        // llamada a `copiarAlPortapapeles` (resources/views/filament/copiar-portapapeles.blade.php).
        Notification::make()
            ->title("Contraseña restablecida para {$usuario->email}")
            ->body(
                'Contraseña temporal:<br>'
                .'<code style="font-family: ui-monospace, SFMono-Regular, Menlo, monospace; font-size: 1.25rem; '
                .'font-weight: 600; letter-spacing: 0.08em; user-select: all;">'.e($temporal).'</code><br>'
                .'Cópiala ahora: no se volverá a mostrar.'
            )
            ->actions([
                AccionAviso::make('copiarContrasena')
                    ->label('Copiar contraseña')
                    ->icon('heroicon-o-clipboard-document')
                    ->button()
                    ->extraAttributes([
                        'data-copiar' => $temporal,
                        'x-on:click' => 'window.copiarAlPortapapeles($el.dataset.copiar, $tooltip, $store.theme)',
                    ]),
            ])
            ->success()
            ->persistent()
            ->send();
    }

    /**
     * Si el superadmin escribe la contraseña de otro usuario, la conoce: el usuario debe cambiarla.
     */
    public static function obligarCambioSiEsDeOtro(User $usuario): void
    {
        if ($usuario->getKey() === auth()->id()) {
            return;
        }

        $usuario->forceFill(['debe_cambiar_contrasena' => true])->save();
    }

    /**
     * Misma acción en la tabla (Tables\Actions) y en la cabecera de edición (Actions).
     */
    public static function configurarAccionRestablecer(Tables\Actions\Action|Actions\Action $accion): Tables\Actions\Action|Actions\Action
    {
        return $accion
            ->label('Restablecer contraseña')
            ->icon('heroicon-o-key')
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Restablecer contraseña')
            ->modalDescription('Se generará una contraseña temporal nueva y la actual dejará de funcionar. La verás una sola vez.')
            ->modalSubmitActionLabel('Restablecer')
            ->visible(fn (): bool => self::esSuperadmin())
            ->action(fn (User $record) => self::restablecerContrasena($record));
    }

    public static function form(Form $form): Form
    {
        return $form->schema([
            Forms\Components\TextInput::make('name')
                ->label('Nombre')
                ->required()
                ->maxLength(255),
            Forms\Components\TextInput::make('email')
                ->email()
                ->required()
                ->maxLength(255)
                ->unique(ignoreRecord: true),
            Forms\Components\TextInput::make('password')
                ->label('Contraseña')
                ->password()
                ->revealable()
                ->required(fn (string $operation): bool => $operation === 'create')
                ->dehydrated(fn (?string $state): bool => filled($state))
                ->minLength(8),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('name')->label('Nombre')->searchable()->sortable(),
                Tables\Columns\TextColumn::make('email')->searchable(),
                Tables\Columns\TextColumn::make('negocios.nombre')->label('Negocio'),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
                self::configurarAccionRestablecer(Tables\Actions\Action::make('restablecerContrasena')),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
