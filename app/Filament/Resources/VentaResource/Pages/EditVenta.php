<?php

namespace App\Filament\Resources\VentaResource\Pages;

use App\Exceptions\StockInsuficienteException;
use App\Filament\Resources\VentaResource;
use App\Models\Venta;
use App\Services\StockVentas;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Exceptions\Halt;
use Illuminate\Database\Eloquent\Model;

class EditVenta extends EditRecord
{
    protected static string $resource = VentaResource::class;

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    /**
     * Detalles, stock y total se guardan juntos en una transacción.
     *
     * @param  Venta  $record
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            app(StockVentas::class)->actualizar($record, $data['productos'] ?? [], $data);
        } catch (StockInsuficienteException $e) {
            Notification::make()
                ->title('Inventario insuficiente')
                ->body($e->getMessage())
                ->danger()
                ->send();

            throw new Halt;
        }

        return $record;
    }

    protected function afterSave(): void
    {
        Venta::where('id', $this->record->id)->update(['estado_factura_electronica' => false]);
    }
}
