<?php

namespace Dashed\DashedEcommerceCore\Services\Payments;

use Dashed\DashedCore\Models\User;
use Dashed\DashedCore\Classes\Mails;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Cache;
use Dashed\DashedCore\Mail\NotificationMail;
use Dashed\DashedEcommerceCore\Models\Order;
use Dashed\DashedEcommerceCore\Models\OrderLog;
use Dashed\DashedEcommerceCore\Models\OrderPayment;
use Filament\Notifications\Notification as FilamentNotification;
use Dashed\DashedEcommerceCore\Events\Orders\PaymentRefundReportedEvent;

/**
 * De enige plek die de status van een betaling bij de PSP ophaalt en
 * doorzet. Drie plekken vragen dat: de klantpagina na het betalen
 * (TransactionController::complete), de exchange-webhook
 * (TransactionController::exchange) en de Livewire-orderpagina
 * (Livewire\Frontend\Orders\ViewOrder). Ze stonden alle drie los van elkaar,
 * en daardoor draaide de klantpagina de betaling bij een terugbetaling alsnog
 * naar 'refunded' terwijl de twee andere dat al niet meer deden.
 *
 * Bij 'refunded' blijft de betaling staan zoals hij is: een terugbetaling
 * hoort op de creditorder van de retour, niet op de oorspronkelijke betaling.
 * Er gaat wel altijd een orderlog op de bestelling, want dat is het enige
 * spoor voor een PSP waar niets naar PaymentRefundReportedEvent luistert
 * (vandaag Multisafepay, die net als Pay.nl 'refunded' teruggeeft).
 */
class PspStatusResolver
{
    public const TAG_REFUND_REPORTED = 'order.psp-refund-reported';

    public const TAG_STATUS_REGRESSION_IGNORED = 'order.psp-status-regression-ignored';

    /**
     * Haalt de status op bij de PSP van deze betaling en zet hem door.
     *
     * @param  bool  $changeOrderStatus  de exchange zet de orderstatus binnen
     *                                   de lus; de klantpagina's doen dat er
     *                                   zelf na, samen met de GA-hit.
     * @return string|null de nieuwe status van de betaling, of null als er
     *                     niets is doorgezet (onbekende PSP, terugbetaling, of
     *                     een betaalde betaling die terug zou vallen)
     */
    public static function apply(OrderPayment $payment, Order $order, bool $changeOrderStatus): ?string
    {
        foreach (ecommerce()->builder('paymentServiceProviders') ?: [] as $pspId => $psp) {
            if ($payment->psp != $pspId) {
                continue;
            }

            $newStatus = $psp['class']::getOrderStatus($payment);

            if ($newStatus === 'refunded') {
                OrderLog::createLog(
                    orderId: $order->id,
                    tag: self::TAG_REFUND_REPORTED,
                    note: __('Terugbetaling gemeld door :psp op betaling :betaling. De betaling blijft staan; een terugbetaling hoort op de creditorder van de retour.', [
                        'psp' => $pspId,
                        'betaling' => $payment->id,
                    ]),
                );

                PaymentRefundReportedEvent::dispatch($payment);

                return null;
            }

            // Betaald is eindstand. Een PSP die daarna pending of geannuleerd
            // meldt, is een statusopvraag die mislukte (Pay.nl geeft dan
            // 'pending') of een chargeback (bij Pay.nl een code onder nul).
            // Doorzetten haalde de betaling stil uit de betaalde som; nu blijft
            // hij staan en komt er een spoor op de bestelling.
            if ($payment->status === 'paid' && in_array($newStatus, ['pending', 'cancelled'], true)) {
                OrderLog::createLog(
                    orderId: $order->id,
                    tag: self::TAG_STATUS_REGRESSION_IGNORED,
                    note: __(':psp meldt :status op betaling :betaling, die al betaald is. De betaling blijft betaald; controleer bij een chargeback het dashboard van de betaalprovider.', [
                        'psp' => $pspId,
                        'status' => $newStatus,
                        'betaling' => $payment->id,
                    ]),
                );

                if ($newStatus === 'cancelled') {
                    self::notifyChargeback($payment, $order, (string) $pspId);
                }

                return null;
            }

            $newPaymentStatus = $payment->changeStatus($newStatus);

            if ($changeOrderStatus) {
                $order->changeStatus($newPaymentStatus);
            }

            return $newPaymentStatus;
        }

        return null;
    }

    /**
     * Een geannuleerd gemelde betaling die al betaald was, is meestal een
     * chargeback: geld dat terug is bij de klant. Dat mag niet alleen in de
     * orderlog staan. Eén melding per betaling, mail naar de
     * beheerdersadressen en een bel voor iedereen met paneeltoegang.
     */
    protected static function notifyChargeback(OrderPayment $payment, Order $order, string $pspId): void
    {
        if (! Cache::add('psp-chargeback-notified:'.$payment->id, true, now()->addDays(30))) {
            return;
        }

        $title = __('Mogelijke chargeback op bestelling :bestelling', ['bestelling' => $order->invoice_id ?: $order->id]);
        $body = __(':psp meldt de betaling van :bedrag als geannuleerd, terwijl hij al betaald was. De bestelling blijft betaald. Kijk in het dashboard van de betaalprovider of er een chargeback is.', [
            'psp' => $pspId,
            'bedrag' => '€'.number_format((float) $payment->amount, 2, ',', '.'),
        ]);

        rescue(function () use ($title, $body) {
            foreach (Mails::getAdminNotificationEmails() as $email) {
                Mail::to($email)->send(new NotificationMail($body, $title));
            }
        }, report: false);

        rescue(function () use ($title, $body) {
            foreach (User::query()->panelUsers()->get() as $admin) {
                FilamentNotification::make()->title($title)->body($body)->danger()->sendToDatabase($admin);
            }
        }, report: false);
    }
}
