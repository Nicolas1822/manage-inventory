<?php

namespace App\Filament\Resources\VentaResource\Pages;

use App\Exceptions\StockInsuficienteException;
use App\Filament\Resources\VentaResource;
use App\Models\Venta;
use App\Services\StockVentas;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Exceptions\Halt;

class CreateVenta extends CreateRecord
{
    protected static string $resource = VentaResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Venta
    {
        try {
            return app(StockVentas::class)->registrar($data, $data['productos']);
        } catch (StockInsuficienteException $e) {
            Notification::make()
                ->title('Inventario insuficiente')
                ->body($e->getMessage())
                ->danger()
                ->send();

            throw new Halt;
        }
    }
}
