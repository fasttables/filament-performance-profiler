<?php

namespace Workbench\App\Filament\Resources\Products;

use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Workbench\App\Filament\Resources\Products\Pages\CreateProduct;
use Workbench\App\Filament\Resources\Products\Pages\ListProducts;
use Workbench\App\Models\Product;

/**
 * An ordinary table to profile, 1,000 rows per page by default so the browser stages show.
 * The supplier column is not eager loaded on purpose, so the profiler reports an N+1 query.
 */
class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    /** A long form: 60 fields, a third of them selects and date pickers with their own Alpine component. */
    public static function form(Schema $schema): Schema
    {
        $fields = [
            TextInput::make('name')->required(),
            TextInput::make('sku')->required(),
            Select::make('supplier_id')->relationship('supplier', 'name')->required(),
            Select::make('status')->options(['active' => 'Active', 'draft' => 'Draft', 'archived' => 'Archived'])->required(),
            TextInput::make('price')->numeric()->required(),
            TextInput::make('stock')->numeric()->required(),
        ];

        foreach (range(1, 18) as $i) {
            $fields[] = TextInput::make("attribute_{$i}")->dehydrated(false);
            $fields[] = Select::make("option_{$i}")->options(['a' => 'A', 'b' => 'B'])->native(false)->dehydrated(false);
            $fields[] = DatePicker::make("date_{$i}")->native(false)->dehydrated(false);
        }

        return $schema->components($fields)->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('sku')->copyable()->searchable(),
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('supplier_name')->label('Supplier')
                    ->state(fn (Product $record): string => $record->supplier->name),
                TextColumn::make('status')->badge(),
                TextColumn::make('price')->money('usd', divideBy: 100)->sortable(),
                TextColumn::make('stock')->numeric()->sortable(),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('restock')->action(fn () => null),
                    Action::make('archive')->action(fn () => null),
                    DeleteAction::make(),
                ]),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([25, 100, 1000])
            ->defaultPaginationPageOption(1000);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
        ];
    }
}
