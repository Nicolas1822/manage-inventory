<?php

namespace App\Filament\Resources;

use App\Exceptions\VentaFacturadaException;
use App\Filament\Resources\VentaResource\Pages;
use App\Models\Inventario;
use App\Models\Producto;
use App\Models\Venta;
use App\Models\VentaDetalle;
use App\Services\NegocioActual;
use App\Services\StockVentas;
use Filament\Forms\Components\Actions;
use Filament\Forms\Components\Actions\Action;
use Filament\Forms\Components\Card;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Grid;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class VentaResource extends Resource
{
    use \App\Filament\Concerns\RequiereNegocio;

    protected static ?string $model = Venta::class;

    protected static ?string $navigationIcon = 'heroicon-o-shopping-cart';

    protected static ?int $navigationSort = 3;

    /**
     * RequiereNegocio exige un negocio activo; además, la VentaPolicy decide por rol.
     */
    public static function canCreate(): bool
    {
        return app(NegocioActual::class)->tieneNegocio() && static::can('create');
    }

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Grid::make(3)
                    ->schema([
                        Card::make()
                            ->columnSpan(1)
                            ->schema([
                                Hidden::make('fecha_venta')
                                    ->dehydrated()
                                    ->default(now()),
                                Section::make('Agregar Productos')
                                    ->schema([
                                        Select::make('agregar_producto_id')
                                            ->label('Nombre del Producto')
                                            ->placeholder('Seleccione el producto')
                                            ->options(function () {
                                                return Producto::query()
                                                    ->join('inventario', 'producto.id', '=', 'inventario.id_producto')
                                                    ->select('producto.id', 'producto.nombre_producto', 'producto.precio_unidad')
                                                    ->distinct()
                                                    ->orderBy('producto.nombre_producto')
                                                    ->get()
                                                    ->mapWithKeys(fn ($producto) => [
                                                        $producto->id => $producto->nombre_producto.' - $'.number_format($producto->precio_unidad, 0, ',', '.'),
                                                    ]);
                                            })
                                            ->searchable()
                                            ->live()
                                            ->afterStateUpdated(function ($state, Set $set) {
                                                if ($precioProducto = Producto::find($state)) {
                                                    $set('precio_unidad', number_format($precioProducto->precio_unidad, 0, '', ','));
                                                }
                                            }),

                                        TextInput::make('precio_unidad')
                                            ->label('Precio')
                                            ->prefix('$')
                                            ->disabled(),

                                        Actions::make([
                                            Action::make('agregar_producto')
                                                ->label('Agregar a la lista')
                                                ->button()
                                                ->action(function (Set $set, Get $get) {
                                                    $productoId = $get('agregar_producto_id');
                                                    if (! $productoId) {
                                                        return;
                                                    }

                                                    $obtenerInventario = Inventario::query()
                                                        ->select('cantidad_disponible')
                                                        ->where('id_producto', $productoId)
                                                        ->first();

                                                    $productosAgregados = $get('productos') ?: [];
                                                    $collectProductos = collect($productosAgregados);

                                                    $key = $collectProductos->search(fn ($producto) => $producto['id_producto'] == $productoId);

                                                    if (! $obtenerInventario->cantidad_disponible) {
                                                        Notification::make()
                                                            ->title('Producto no disponible')
                                                            ->body('Este producto se encuentra agotado por el momento')
                                                            ->danger()
                                                            ->send();
                                                    } elseif ($key !== false) {
                                                        $productosAgregados[$key]['cantidad_vendida_producto']++;

                                                        Notification::make()
                                                            ->title('Cantidad actualizada')
                                                            ->body('Se ha incrementado la cantidad del producto existente.')
                                                            ->success()
                                                            ->send();
                                                    } else {
                                                        $cantidad = 1;
                                                        $obtenerProducto = Producto::find($productoId);

                                                        $productosAgregados[] = [
                                                            'id_producto' => $obtenerProducto->id,
                                                            'nombre' => $obtenerProducto->nombre_producto,
                                                            'precio' => number_format($obtenerProducto->precio_unidad, 0, '', ','),
                                                            'cantidad_vendida_producto' => $cantidad,
                                                            'id_usuario' => auth()->id(),
                                                        ];

                                                        Notification::make()
                                                            ->title('Producto agregado')
                                                            ->success()
                                                            ->send();
                                                    }

                                                    $set('productos', $productosAgregados);
                                                    self::modificarTotal($get, $set);

                                                    $set('agregar_producto_id', null);
                                                    $set('precio_unidad', null);
                                                }),
                                        ])
                                            ->alignCenter(),
                                    ]),
                            ]),

                        Card::make()
                            ->columnSpan(2)
                            ->schema([
                                Section::make('Productos Agregados')
                                    ->schema([
                                        Repeater::make('productos')
                                            ->label(false)
                                            ->defaultItems(0)
                                            ->schema([
                                                Hidden::make('id_producto')
                                                    ->required(),

                                                TextInput::make('nombre')
                                                    ->label('Producto')
                                                    ->disabled(),

                                                TextInput::make('precio')
                                                    ->label('Precio')
                                                    ->disabled(),

                                                TextInput::make('cantidad_vendida_producto')
                                                    ->label('Cantidad')
                                                    ->numeric()
                                                    ->required(true)
                                                    ->minValue(1)
                                                    ->default(1)
                                                    ->live(),
                                            ])
                                            ->columns(3)
                                            ->rule(['array', 'min:1'])
                                            ->validationMessages([
                                                'min' => 'Agrega al menos un producto para realizar la venta',
                                            ])
                                            ->hint(function (Get $get): ?string {
                                                if (count((array) $get('productos')) === 0) {
                                                    return 'Debes agregar al menos un producto para realizar la venta';
                                                }

                                                return null;
                                            })
                                            ->hintColor('danger')
                                            ->columnSpanFull()
                                            ->reorderable(false)
                                            ->addable(false)
                                            ->live()
                                            ->afterStateUpdated(function (Get $get, Set $set) {
                                                self::modificarTotal($get, $set);
                                            })
                                            ->deleteAction(
                                                fn (Action $action) => $action->after(fn (Get $get, Set $set) => self::modificarTotal($get, $set))
                                            )
                                            ->loadStateFromRelationshipsUsing(function (Repeater $component, ?Venta $record) {
                                                if ($record) {
                                                    $productos = $record->ventaDetalle->map(function (VentaDetalle $vd) {
                                                        return [
                                                            'id_producto' => $vd->id_producto,
                                                            'nombre' => $vd->producto->nombre_producto,
                                                            'precio' => number_format($vd->producto->precio_unidad, 0, '', ','),
                                                            'cantidad_vendida_producto' => $vd->cantidad_vendida_producto,
                                                        ];
                                                    })->toArray();

                                                    $component->state($productos);
                                                }
                                            }),
                                        // Los detalles y el stock los guardan CreateVenta y EditVenta con StockVentas.

                                        Placeholder::make('total_label')
                                            ->label('Total:')
                                            ->content(function (Get $get) {
                                                $totalProductosAgregados = $get('productos') ?: [];
                                                $total = collect($totalProductosAgregados)
                                                    ->reduce(function ($carry, $item) {
                                                        $precio = str_replace(',', '', $item['precio']);

                                                        return $carry + ((float) $precio * (int) ($item['cantidad_vendida_producto'] ?? 1));
                                                    }, 0);

                                                return '$'.number_format($total, 0, ',', '.');
                                            })
                                            ->extraAttributes(['class' => 'text-lg font-bold']),

                                    ]),

                            ]),
                        Hidden::make('total_venta')
                            ->default(0),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                Tables\Columns\TextColumn::make('fecha_venta')
                    ->date()
                    ->sortable(),
                Tables\Columns\TextColumn::make('total_venta')
                    ->numeric()
                    ->sortable(),
                Tables\Columns\TextColumn::make('vendedor')
                    ->label('Vendedor')
                    ->state(fn (Venta $record): string => $record->ventaDetalle
                        ->map(fn ($detalle) => $detalle->users?->name)
                        ->filter()
                        ->unique()
                        ->implode(', ')),
                Tables\Columns\TextColumn::make('productos')
                    ->label('Productos')
                    ->default('Mostrar')
                    ->badge()
                    ->color('primary')
                    ->icon('heroicon-m-eye')
                    ->action(
                        Tables\Actions\Action::make('ver_productos')
                            ->label('Productos de la Venta')
                            ->modalHeading('Productos de la Venta')
                            ->modalSubmitAction(false)
                            ->modalCancelActionLabel('Cerrar')
                            ->infolist([
                                RepeatableEntry::make('ventaDetalle')
                                    ->label(false)
                                    ->schema([
                                        TextEntry::make('producto.nombre_producto')
                                            ->label('Producto'),
                                        TextEntry::make('cantidad_vendida_producto')
                                            ->label('Cantidad'),
                                        TextEntry::make('producto.precio_unidad')
                                            ->label('Precio Unitario')
                                            ->money('COP'),
                                    ])
                                    ->columns(3),
                            ])
                    ),
                Tables\Columns\TextColumn::make('updated_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->modifyQueryUsing(function (Builder $query) {
                return $query
                    ->with('ventaDetalle.users')
                    ->orderBy('fecha_venta', 'desc');
            })
            ->filters([
                Filter::make('fecha_venta')
                    ->form([
                        DatePicker::make('fecha_venta_desde')->maxDate(now()),
                        DatePicker::make('fecha_venta_hasta')->maxDate(now()),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        return $query
                            ->when(
                                $data['fecha_venta_desde'],
                                fn (Builder $query, $date): Builder => $query->whereDate('fecha_venta', '>=', $date),
                            )
                            ->when(
                                $data['fecha_venta_hasta'],
                                fn (Builder $query, $date): Builder => $query->whereDate('fecha_venta', '<=', $date),
                            );
                    }),
            ])
            ->actions([
                Tables\Actions\EditAction::make(),
            ])
            ->bulkActions([
                Tables\Actions\BulkActionGroup::make([
                    Tables\Actions\DeleteBulkAction::make()
                        ->using(fn (Collection $records) => self::anularVentas($records)),
                ]),
            ]);
    }

    /**
     * Borra las ventas devolviendo su stock. Las que tienen factura electrónica se omiten.
     *
     * @param  Collection<int, Venta>  $records
     */
    private static function anularVentas(Collection $records): void
    {
        $stock = app(StockVentas::class);
        $omitidas = 0;

        foreach ($records as $venta) {
            try {
                $stock->anular($venta);
            } catch (VentaFacturadaException) {
                $omitidas++;
            }
        }

        if ($omitidas > 0) {
            Notification::make()
                ->title($omitidas === 1
                    ? '1 venta con factura electrónica no se eliminó'
                    : "{$omitidas} ventas con factura electrónica no se eliminaron")
                ->body('Una venta facturada se anula con una nota crédito.')
                ->warning()
                ->send();
        }
    }

    public static function modificarTotal(Get $get, Set $set): void
    {
        $totalProductosAgregados = $get('productos') ?: [];
        $total = collect($totalProductosAgregados)
            ->reduce(function ($carry, $item) {
                $precio = str_replace(',', '', $item['precio']);

                return $carry + ((float) $precio * (int) ($item['cantidad_vendida_producto'] ?? 1));
            }, 0);

        $set('total_venta', $total);
    }

    public static function getRelations(): array
    {
        return [
            //
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListVentas::route('/'),
            'create' => Pages\CreateVenta::route('/create'),
            'edit' => Pages\EditVenta::route('/{record}/edit'),
        ];
    }
}
