<?php

namespace Dashed\DashedEcommerceCore\Filament\Resources\OrderResource\Actions;

use Filament\Actions\Action;
use Illuminate\Support\Facades\Mail;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Dashed\DashedEcommerceCore\Models\Order;
use Dashed\DashedEcommerceCore\Classes\OrderAddOns\Offer;
use Dashed\DashedEcommerceCore\Mail\OrderAddOnReminderMail;
use Dashed\DashedEcommerceCore\Classes\OrderAddOns\Suggestions;
use Dashed\DashedEcommerceCore\Classes\OrderAddOns\ReminderPlanning;

/**
 * Handmatig een bijbestellink ("Nog iets vergeten?") van een eerdere bestelling pakken of mailen.
 * Alleen zichtbaar zolang de bestelling nog bijbesteld kan worden (Offer::reason() is null).
 */
class AddOnLinkActions
{
    public static function copy(Order $order): Action
    {
        return Action::make('addOnLink')
            ->label(__('Bijbestel-link'))
            ->icon('heroicon-o-link')
            ->color('gray')
            ->visible(fn (): bool => Offer::reason($order) === null)
            ->authorize(fn () => auth()->user()?->can('update', $order) ?? false)
            ->modalHeading(__('Bijbestel-link'))
            ->modalDescription(__('Stuur deze link naar de klant. Wat de klant hiermee bijbestelt, gaat zonder verzendkosten mee met deze bestelling.'))
            ->modalSubmitAction(false)
            ->modalCancelActionLabel(__('Sluiten'))
            ->fillForm(fn (): array => ['url' => Offer::url($order, ['via' => 'handmatig'])])
            ->form([
                Textarea::make('url')
                    ->label(__('Link'))
                    ->readOnly()
                    ->rows(4)
                    ->extraInputAttributes(['onfocus' => 'this.select()']),
            ]);
    }

    public static function mail(Order $order): Action
    {
        return Action::make('addOnMail')
            ->label(__('Bijbestel-link mailen'))
            ->icon('heroicon-o-envelope')
            ->color('gray')
            ->visible(fn (): bool => Offer::reason($order) === null && filled($order->email))
            ->authorize(fn () => auth()->user()?->can('update', $order) ?? false)
            ->requiresConfirmation()
            ->modalHeading(__('Bijbestel-link mailen'))
            ->modalDescription(fn (): string => __('De klant krijgt de mail "Nog iets vergeten?" met de bijbestel-link op :email.', ['email' => $order->email]))
            ->action(function () use ($order): void {
                $locale = $order->locale ?: config('app.locale');
                $suggestions = Suggestions::for($order, ReminderPlanning::SUGGESTIONS);

                Mail::to($order->email)->send(
                    (new OrderAddOnReminderMail(
                        $order,
                        $suggestions->pluck('id')->map(fn ($id) => (int) $id)->all(),
                        Offer::untilText($order, $locale),
                    ))->locale($locale)
                );

                Notification::make()->success()->title(__('Bijbestel-link gemaild'))->send();
            });
    }
}
