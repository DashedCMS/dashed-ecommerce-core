<?php

namespace Dashed\DashedEcommerceCore\Filament\Resources;

use Filament\Forms;
use Filament\Tables;
use Filament\Tables\Table;
use Filament\Actions\Action;
use Filament\Schemas\Schema;
use Filament\Actions\BulkAction;
use Filament\Actions\ViewAction;
use Filament\Resources\Resource;
use Dashed\DashedCore\Models\User;
use Illuminate\Support\Collection;
use Filament\Schemas\Components\Section;
use Dashed\DashedEcommerceCore\Models\Cart;
use Dashed\DashedEcommerceCore\Filament\Resources\CartResource\Pages;
use Dashed\DashedEcommerceCore\Filament\Resources\CartResource\RelationManagers\ItemsRelationManager;

class CartResource extends Resource
{
    use \Dashed\DashedCore\Filament\Concerns\TranslatesResourceLabels;

    protected static ?string $model = Cart::class;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shopping-cart';
    protected static string|\UnitEnum|null $navigationGroup = 'E-commerce';
    protected static ?string $navigationLabel = 'Winkelwagens';
    protected static ?string $modelLabel = 'Winkelwagen';
    protected static ?string $pluralModelLabel = 'Winkelwagens';

    public static function form(Schema $schema): Schema
    {
        return $schema->schema([
            Section::make(__('Winkelwagen'))
                ->columnSpanFull()
                ->schema([
                    Forms\Components\TextInput::make('id')
                        ->disabled(),
                    Forms\Components\TextInput::make('type')
                        ->label(__('Type'))
                        ->disabled(),
                    Forms\Components\TextInput::make('user')
                        ->label(__('Gebruiker'))
                        ->disabled(),
                    Forms\Components\TextInput::make('abandoned_email')
                        ->label(__('E-mail (winkelwagen)'))
                        ->disabled()
                        ->visible(fn ($record) => $record && filled($record->abandoned_email)),
                    Forms\Components\TextInput::make('total')
                        ->label(__('Totale waarde'))
                        ->numeric()
                        ->disabled(),
                    Forms\Components\DateTimePicker::make('created_at')
                        ->label(__('Aangemaakt op'))
                        ->displayFormat('d-m-Y H:i')
                        ->disabled(),
                    Forms\Components\DateTimePicker::make('updated_at')
                        ->label(__('Bijgewerkt op'))
                        ->displayFormat('d-m-Y H:i')
                        ->disabled(),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                Tables\Columns\TextColumn::make('id')
                    ->sortable()
                    ->searchable(),
                Tables\Columns\TextColumn::make('type')
                    ->label(__('Type'))
                    ->sortable()
                    ->searchable()
                    ->formatStateUsing(function ($state) {
                        return match ($state) {
                            'default' => 'Webshop',
                            'pos' => 'POS',
                            'handorder' => 'Handorder',
                            'customer-pos' => 'Customer POS',
                            default => $state,
                        };
                    }),
                Tables\Columns\TextColumn::make('user_or_email')
                    ->label(__('Gebruiker'))
                    ->state(fn ($record) => $record->user?->name ?: ($record->abandoned_email ?: null))
                    ->placeholder('-')
                    ->description(fn ($record) => $record->user_id && $record->abandoned_email ? $record->abandoned_email : null)
                    ->searchable(query: function ($query, string $search) {
                        $query->whereHas('user', fn ($q) => $q->where('name', 'like', "%{$search}%"))
                            ->orWhere('abandoned_email', 'like', "%{$search}%");
                    }),
                Tables\Columns\TextColumn::make('total')
                    ->label(__('Totaal'))
                    ->money('eur')
                    ->sortable(),
                Tables\Columns\TextColumn::make('items_sum_quantity')
                    ->sum('items', 'quantity')
                    ->label(__('Items'))
                    ->sortable(),
                Tables\Columns\TextColumn::make('updated_at')->dateTime()->sortable(),
            ])
            ->filters([
                Tables\Filters\SelectFilter::make('type')
                    ->label(__('Type'))
                    ->options([
                        'default' => __('Webshop'),
                        'pos' => __('pos'),
                        'handorder' => __('handorder'),
                        'customer-pos' => __('customer-pos'),
                    ]),
                Tables\Filters\SelectFilter::make('user_id')
                    ->label(__('Gebruiker'))
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => User::query()
                        ->where(fn ($q) => $q->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('name', 'like', "%{$search}%")
                            ->orWhere('email', 'like', "%{$search}%"))
                        ->whereIn('id', Cart::query()->whereNotNull('user_id')->select('user_id'))
                        ->limit(50)
                        ->get()
                        ->mapWithKeys(fn (User $user) => [$user->id => trim(($user->name ?: '') . ' (' . $user->email . ')')])
                        ->all())
                    ->getOptionLabelUsing(fn ($value): ?string => ($user = User::find($value)) ? trim(($user->name ?: '') . ' (' . $user->email . ')') : null),
                Tables\Filters\TernaryFilter::make('is_active')
                    ->label(__('Actief'))
                    ->placeholder(__('Alle winkelmandjes'))
                    ->trueLabel('Alleen actieve')
                    ->falseLabel('Alleen leeg / inactief')
                    ->queries(
                        true: fn (\Illuminate\Database\Eloquent\Builder $q) => $q->whereHas('items'),
                        false: fn (\Illuminate\Database\Eloquent\Builder $q) => $q->whereDoesntHave('items'),
                        blank: fn (\Illuminate\Database\Eloquent\Builder $q) => $q,
                    ),
            ])
            ->toolbarActions([
                BulkAction::make('bulkEmpty')
                    ->label(__('Leeggooien'))
                    ->icon('heroicon-o-trash')
                    ->requiresConfirmation()
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Collection $records) {
                        foreach ($records as $record) {
                            $record->delete();
                        }
                    }),
            ])
            ->recordActions([
                ViewAction::make(),
                \Dashed\DashedEcommerceCore\Filament\Resources\CartResource\Actions\CopyCartToPosAction::make(),

                Action::make('empty')
                    ->label(__('Leeggooien'))
                    ->icon('heroicon-o-trash')
                    ->requiresConfirmation()
                    ->action(function (Cart $record) {
                        $record->delete();
                    }),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            ItemsRelationManager::class,
            \Dashed\DashedEcommerceCore\Filament\Resources\CartResource\RelationManagers\LogsRelationManager::class,
            \Dashed\DashedEcommerceCore\Filament\Resources\CartResource\RelationManagers\CheckoutAbandonmentsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCarts::route('/'),
            'view' => Pages\ViewCart::route('/{record}'),
        ];
    }
}
