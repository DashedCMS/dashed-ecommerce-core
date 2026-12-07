<?php

namespace Dashed\DashedEcommerceCore\Jobs;

use Illuminate\Bus\Queueable;
use Dashed\DashedCore\Models\User;
use Dashed\DashedCore\Classes\Mails;
use Illuminate\Queue\SerializesModels;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Dashed\DashedEcommerceCore\Models\Order;
use Dashed\DashedEcommerceCore\Classes\Orders;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Dashed\DashedCore\Notifications\AdminNotifier;
use Dashed\DashedEcommerceCore\Classes\OrderOrigins;
use Dashed\DashedCore\Jobs\Concerns\HandlesQueueFailures;
use Dashed\DashedEcommerceCore\Mail\AdminOrderConfirmationMail;
use Dashed\DashedEcommerceCore\Mail\AdminPreOrderConfirmationMail;

class SendInvoiceJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use HandlesQueueFailures;

    public $tries = 3;
    public $timeout = 30;
    public $uniqueFor = 5;

    public Order $order;
    public bool $sendToCustomer = true;
    public bool $sendToAdmin = true;
    public bool $overrideCurrentStatus = false;
    public ?User $sendByUser = null;

    public function uniqueId(): string
    {
        return $this->order->id;
    }

    /**
     * Create a new job instance.
     */
    public function __construct(Order $order, ?User $sendByUser = null, bool $sendToCustomer = true, $sendToAdmin = true, $overrideCurrentStatus = false)
    {
        $this->order = $order;
        $this->sendByUser = $sendByUser;
        $this->sendToCustomer = $sendToCustomer;
        $this->sendToAdmin = $sendToAdmin;
        $this->overrideCurrentStatus = $overrideCurrentStatus;
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        // Genereer de factuur hier ipv synchroon in Order::markAsPaid().
        // Bij POS- en webshop-checkouts blokkeerde DOMPDF anders honderden
        // ms tot enkele seconden per order. De mail-attachments pakken de
        // PDF van disk dus de invoice moet wel klaar staan vóór de send.
        // Het bestelnummer komt eerst, los van alle opslagaanroepen. Hing de
        // bucket (7-12-2026: Spaces gaf time-outs), dan stierf deze job in
        // deleteInvoice() en bleven betaalde orders op PROFORMA staan, zonder
        // nummer, PDF of mail. generateInvoiceId() raakt alleen de database.
        try {
            if (! $this->order->isConcept() && ($this->order->parentCreditOrder || in_array($this->order->status, ['paid', 'waiting_for_confirmation', 'partially_paid'], true))) {
                $this->order->generateInvoiceId();
            }
        } catch (\Throwable $e) {
            report($e);
            \Dashed\DashedEcommerceCore\Models\OrderLog::createLog(
                orderId: $this->order->id,
                note: 'Error generating invoice id in SendInvoiceJob: ' . $e->getMessage(),
                isDebugLog: true,
            );
        }

        try {
            $this->order->deleteInvoice();
            $this->order->createInvoice();
        } catch (\Exception $e) {
            \Dashed\DashedEcommerceCore\Models\OrderLog::createLog(
                orderId: $this->order->id,
                note: 'Error creating invoice in SendInvoiceJob: ' . $e->getMessage(),
                isDebugLog: true,
            );
        }

        $canSendCustomer = ! $this->order->invoice_send_to_customer || $this->overrideCurrentStatus;

        if ($this->sendToCustomer && $canSendCustomer) {
            if ($this->order->email) {
                Orders::sendNotification($this->order, null, $this->sendByUser);
            }
            $this->order->invoice_send_to_customer = 1;
            $this->order->save();
        }

        if ($this->sendToAdmin && OrderOrigins::shouldNotifyAdmin($this->order->order_origin, null, $this->order->site_id)) {
            $channels = OrderOrigins::channelsFor($this->order->order_origin, $this->order->site_id);

            try {
                $adminEmails = Mails::getAdminNotificationEmails();
            } catch (\Throwable $e) {
                $this->logAdminMailFailure($e, null);
                $adminEmails = [];
            }

            // Per adres afvangen: een fout bij het ene adres mag de mail naar
            // het andere niet tegenhouden. Niets wordt doorgegooid, want de
            // klantmail is dan al verstuurd en een retry zou die herhalen.
            foreach ($adminEmails as $notificationInvoiceEmail) {
                try {
                    if ($this->order->contains_pre_orders) {
                        AdminNotifier::send(new AdminPreOrderConfirmationMail($this->order), $notificationInvoiceEmail, $channels);
                    } else {
                        AdminNotifier::send(new AdminOrderConfirmationMail($this->order), $notificationInvoiceEmail, $channels);
                    }
                } catch (\Throwable $e) {
                    $this->logAdminMailFailure($e, $notificationInvoiceEmail);
                }
            }
        }
    }

    /**
     * Een mislukte interne orderbevestiging werd hier voorheen stil
     * ingeslikt, waardoor een site wekenlang zonder interne mail kon zitten
     * zonder dat het ergens zichtbaar was.
     */
    private function logAdminMailFailure(\Throwable $e, ?string $email): void
    {
        report($e);

        try {
            \Dashed\DashedEcommerceCore\Models\OrderLog::createLog(
                orderId: $this->order->id,
                note: 'Error sending admin order confirmation' . ($email ? ' to ' . $email : '') . ': ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine(),
                isDebugLog: true,
            );
        } catch (\Throwable $logException) {
            report($logException);
        }
    }
}
