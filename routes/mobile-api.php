<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Dashed\DashedEcommerceCore\Http\Controllers\Api\V1\OrderController;
use Dashed\DashedEcommerceCore\Http\Controllers\Api\V1\PrinterController;
use Dashed\DashedEcommerceCore\Http\Controllers\Api\V1\ProductController;
use Dashed\DashedEcommerceCore\Http\Controllers\Api\V1\CustomerController;
use Dashed\DashedEcommerceCore\Http\Controllers\Api\V1\DiscountController;
use Dashed\DashedEcommerceCore\Http\Controllers\Api\V1\InsightsController;
use Dashed\DashedEcommerceCore\Http\Controllers\Api\V1\PrintJobController;
use Dashed\DashedEcommerceCore\Http\Controllers\Api\V1\ShipmentController;
use Dashed\DashedEcommerceCore\Http\Controllers\Api\V1\PosConceptController;
use Dashed\DashedEcommerceCore\Http\Controllers\Api\V1\OrderReturnController;
use Dashed\DashedEcommerceCore\Http\Controllers\Api\V1\ProductGroupController;
use Dashed\DashedEcommerceCore\Http\Controllers\Api\V1\SalesAnalysisController;
use Dashed\DashedEcommerceCore\Http\Controllers\Api\V1\AutomationRuleController;
use Dashed\DashedEcommerceCore\Http\Controllers\Api\V1\ProductInsightsController;
use Dashed\DashedEcommerceCore\Http\Controllers\Api\V1\DashboardTargetsController;
use Dashed\DashedEcommerceCore\Middleware\EnsureMobilePosAccess;
use Dashed\DashedEcommerceCore\Http\Controllers\Api\V1\OpenOrderProductController;
use Dashed\DashedEcommerceCore\Controllers\Api\PointOfSale\PointOfSaleApiController;
use Dashed\DashedEcommerceCore\Http\Controllers\Api\V1\PosRegisterSessionController;
use Dashed\DashedEcommerceCore\Http\Controllers\Api\V1\CheckoutAbandonmentController;
use Dashed\DashedEcommerceCore\Http\Controllers\Api\V1\OrderProductProductionController;

/**
 * Mobiele kassa: dezelfde PointOfSaleApiController als de web-kassa, maar onder
 * Sanctum + mobile.site + het `pos.use`-recht (de web-routes blijven ongemoeid).
 *
 * @var array<string, string> $posActions
 */
$posActions = [
    'initialize' => 'initialize',
    'update-cart' => 'retrieveCart',
    'get-all-products' => 'getAllProducts',
    'search-products' => 'searchProducts',
    'add-product' => 'addProduct',
    'add-custom-product' => 'addCustomProduct',
    'select-product' => 'selectProduct',
    'update-product' => 'updateProduct',
    'update-product-info' => 'updateProductInfo',
    'change-quantity' => 'changeQuantity',
    'clear-products' => 'clearProducts',
    'remove-discount' => 'removeDiscount',
    'update-customer-data' => 'updateCustomerData',
    'select-shipping-method' => 'selectShippingMethod',
    'remove-shipping-method' => 'removeShippingMethod',
    'select-payment-method' => 'selectPaymentMethod',
    'mark-as-paid' => 'markAsPaid',
    'start-pin-terminal-payment' => 'startPinTerminalPayment',
    'check-pin-terminal-payment' => 'checkPinTerminalPayment',
    'close-payment' => 'closePayment',
    'open-cash-register' => 'openCashRegister',
    'print-receipt' => 'printReceipt',
    'send-invoice' => 'sendInvoice',
    'send-payment-link' => 'sendPaymentLink',
    'retrieve-orders' => 'retrieveOrders',
    'retrieve-cart-for-customer' => 'retrieveCartForCustomer',
    'insert-order-in-pos-cart' => 'insertOrderInPOSCart',
    'cancel-order' => 'cancelOrder',
    'update-search-query-input-mode' => 'updateSearchQueryInputmode',
    'apply-custom-discount' => 'applyCustomDiscount',
    'apply-gift-card' => 'applyGiftCard',
    'remove-gift-card' => 'removeGiftCard',
    'change-product-price' => 'changeProductPrice',
    'get-product-extras' => 'getProductExtras',
    'update-product-extras' => 'updateProductExtras',
    'send-proforma' => 'sendProforma',
    'set-prices-ex-vat' => 'setPricesExVat',
];

Route::prefix('api/v1')
    ->middleware(['auth:sanctum', 'mobile.site'])
    ->group(function () use ($posActions): void {
        // Kassa: zelfde regel als in het CMS, view_pos én pos_enabled op de site.
        Route::prefix('point-of-sale')->middleware(['ability:pos.use', EnsureMobilePosAccess::class])->group(function () use ($posActions): void {
            foreach ($posActions as $path => $action) {
                Route::post($path, [PointOfSaleApiController::class, $action]);
            }

            // Concept-orders ("parkeren") — eigen controller die de ConceptOrderService hergebruikt.
            Route::get('concepts', [PosConceptController::class, 'index']);
            Route::post('save-concept', [PosConceptController::class, 'save']);
            Route::post('load-concept', [PosConceptController::class, 'load']);
            Route::post('copy-order-to-cart', [PosConceptController::class, 'copyOrderToCart']);

            // Dagafsluiting / kasstaat (Z-rapport): één open sessie per user + site + dag.
            Route::post('open-day', [PosRegisterSessionController::class, 'openDay']);
            Route::get('day-summary', [PosRegisterSessionController::class, 'daySummary']);
            Route::post('close-day', [PosRegisterSessionController::class, 'closeDay']);
            Route::get('day-report/{session}', [PosRegisterSessionController::class, 'dayReport']);
        });

        Route::get('product-categories', [ProductGroupController::class, 'categories'])->middleware('ability:products.read');
        Route::get('product-groups', [ProductGroupController::class, 'index'])->middleware('ability:products.read');
        Route::get('product-groups/{productGroup}', [ProductGroupController::class, 'show'])->middleware('ability:products.read');

        Route::get('products', [ProductController::class, 'index'])->middleware('ability:products.read');
        Route::post('products', [ProductController::class, 'store'])->middleware('ability:products.write');
        Route::post('products/bulk', [ProductController::class, 'bulk'])->middleware('ability:products.write');
        Route::get('products/{product}', [ProductController::class, 'show'])->middleware('ability:products.read');
        Route::put('products/{product}', [ProductController::class, 'update'])->middleware('ability:products.write');
        Route::post('products/{product}/duplicate', [ProductController::class, 'duplicate'])->middleware('ability:products.write');
        Route::get('products/{product}/activity', [ProductController::class, 'activity'])->middleware('ability:products.read');

        // Statistieken en inzichten: in het CMS alleen met view_statistics.
        Route::get('statistics/sales-analysis', [SalesAnalysisController::class, 'index'])->middleware(['ability:dashboard.read', 'can:view_statistics']);
        Route::get('statistics/channel-breakdown', [SalesAnalysisController::class, 'channelBreakdown'])->middleware(['ability:dashboard.read', 'can:view_statistics']);

        Route::get('open-order-products', [OpenOrderProductController::class, 'index'])->middleware('ability:orders.read');
        // Goedkoop: alleen een teller. De app vraagt hem elke paar seconden op en herlaadt bij een andere waarde.
        Route::get('order-changes', [OpenOrderProductController::class, 'changes'])->middleware('ability:orders.read');
        // Printstatus per orderregel: {"ready": bool} meldt de regel klaar of weer niet klaar.
        Route::patch('order-products/{orderProduct}/production-ready', [OrderProductProductionController::class, 'update'])->whereNumber('orderProduct')->middleware('ability:orders.write');

        Route::get('insights/products', [ProductInsightsController::class, 'index'])->middleware(['ability:dashboard.read', 'can:view_statistics']);
        Route::get('insights', [InsightsController::class, 'index'])->middleware(['ability:dashboard.read', 'can:view_statistics']);

        // Per-site dashboard-doelen (omzet/bestellingen) per periode instellen.
        // Een management-actie: orders.write plus het recht op het
        // instellingenscherm Verkoopdoelen in het CMS (registerSettingsPage
        // leidt die naam af van 'Verkoopdoelen').
        Route::put('dashboard/targets', [DashboardTargetsController::class, 'update'])->middleware(['ability:orders.write', 'can:view_settings_verkoopdoelen']);

        // Kortingscodes (focus-set CRUD). Eigen abilities discounts.read/write,
        // afgeleid van dezelfde rollen die products.* krijgen.
        Route::get('discounts', [DiscountController::class, 'index'])->middleware('ability:discounts.read');
        Route::get('discounts/{id}', [DiscountController::class, 'show'])->middleware('ability:discounts.read');
        Route::post('discounts', [DiscountController::class, 'store'])->middleware('ability:discounts.write');
        Route::put('discounts/{id}', [DiscountController::class, 'update'])->middleware('ability:discounts.write');
        Route::delete('discounts/{id}', [DiscountController::class, 'destroy'])->middleware(['ability:discounts.write', 'can:delete_discount_code']);

        // Automatiseringsregels: lezen met orders.read, de aan/uit-schakelaar met
        // orders.write — dezelfde rechten als de order-acties die deze regels
        // uitvoeren. Regel-inhoud bewerken kan alleen in het CMS.
        Route::get('automation-rules', [AutomationRuleController::class, 'index'])->middleware('ability:orders.read');
        Route::put('automation-rules/{id}', [AutomationRuleController::class, 'update'])->whereNumber('id')->middleware('ability:orders.write');
        Route::get('automation-rule-runs', [AutomationRuleController::class, 'runs'])->middleware('ability:orders.read');

        Route::get('customers', [CustomerController::class, 'index'])->middleware('ability:orders.read');
        // Klantaccounts zijn gebruikers: in het CMS alleen met view_user.
        Route::get('customers/accounts', [CustomerController::class, 'accounts'])->middleware(['ability:orders.read', 'can:view_user']);
        Route::get('customers/profile', [CustomerController::class, 'profile'])->middleware('ability:orders.read');
        Route::get('customers/annotation', [CustomerController::class, 'annotation'])->middleware('ability:orders.read');
        Route::put('customers/annotation', [CustomerController::class, 'saveAnnotation'])->middleware('ability:orders.write');

        // Pre-order uitval / verlaten winkelmandjes (read-only overzicht).
        Route::get('checkout-abandonments', [CheckoutAbandonmentController::class, 'index'])->middleware('ability:orders.read');

        // Verzend-hub: één overzicht van alle zendingen over de carriers heen.
        Route::get('shipments', [ShipmentController::class, 'index'])->middleware('ability:orders.read');

        Route::get('orders', [OrderController::class, 'index'])->middleware('ability:orders.read');
        Route::get('orders/filter-options', [OrderController::class, 'filterOptions'])->middleware('ability:orders.read');
        Route::get('orders/match', [OrderController::class, 'match'])->middleware('ability:orders.read');

        // Bulk-acties — vóór de orders/{order}-wildcard, anders wordt 'bulk' als
        // order-id opgevangen. Zelfde recht (orders.write) als de single-writes.
        Route::post('orders/bulk/status', [OrderController::class, 'bulkStatus'])->middleware('ability:orders.write');
        Route::post('orders/bulk/fulfillment', [OrderController::class, 'bulkFulfillment'])->middleware('ability:orders.write');
        Route::post('orders/bulk/create-label', [OrderController::class, 'bulkCreateLabel'])->middleware('ability:orders.write');

        Route::get('orders/{order}', [OrderController::class, 'show'])->middleware('ability:orders.read');
        Route::patch('orders/{order}', [OrderController::class, 'update'])->middleware('ability:orders.write');
        Route::patch('orders/{order}/details', [OrderController::class, 'updateDetails'])->middleware('ability:orders.write');
        Route::post('orders/{order}/modify/preview', [OrderController::class, 'modifyPreview'])->middleware('ability:orders.write');
        Route::patch('orders/{order}/modify', [OrderController::class, 'modify'])->middleware('ability:orders.write');
        Route::post('orders/{order}/mark-as-paid', [OrderController::class, 'markAsPaid'])->middleware('ability:orders.write');
        Route::post('orders/{order}/send-confirmation', [OrderController::class, 'sendConfirmation'])->middleware('ability:orders.write');
        Route::post('orders/{order}/regenerate-invoice', [OrderController::class, 'regenerateInvoice'])->middleware('ability:orders.write');
        Route::post('orders/{order}/fulfillment', [OrderController::class, 'changeFulfillment'])->middleware('ability:orders.write');
        Route::post('orders/{order}/return', [OrderController::class, 'returnOrder'])->middleware('ability:orders.write');
        Route::get('orders/{order}/returnable-lines', [OrderController::class, 'returnableLines'])->middleware('ability:orders.read');
        Route::post('orders/{order}/register-return', [OrderController::class, 'registerReturn'])->middleware('ability:orders.write');
        Route::post('orders/{order}/return-label', [ShipmentController::class, 'returnLabel'])->middleware('ability:orders.write');
        Route::post('orders/{order}/packed', [OrderController::class, 'packed'])->middleware('ability:orders.write');
        Route::get('orders/{order}/invoice-url', [OrderController::class, 'invoiceUrl'])->middleware('ability:orders.read');
        Route::get('orders/{order}/packing-slip-url', [OrderController::class, 'packingSlipUrl'])->middleware('ability:orders.read');
        Route::get('orders/{order}/label-url', [OrderController::class, 'labelUrl'])->middleware('ability:orders.read');
        Route::get('orders/{order}/labels', [OrderController::class, 'labels'])->middleware('ability:orders.read');
        Route::post('orders/{order}/label-problem/fix', [OrderController::class, 'fixLabelProblem'])->middleware('ability:orders.write');
        Route::get('orders/{order}/label-options', [OrderController::class, 'labelOptions'])->middleware('ability:orders.read');
        Route::post('orders/{order}/create-label', [OrderController::class, 'createLabel'])->middleware('ability:orders.write');
        Route::delete('orders/{order}/labels/{carrier}/{label}', [OrderController::class, 'deleteLabel'])->whereIn('carrier', ['myparcel', 'veloyd'])->whereNumber('label')->middleware('ability:orders.write');
        Route::post('orders/{order}/notes', [OrderController::class, 'addNote'])->middleware('ability:orders.write');
        Route::post('orders/{order}/payment-link', [OrderController::class, 'sendPaymentLink'])->middleware('ability:orders.write');
        Route::post('orders/{order}/print', [OrderController::class, 'print'])->middleware('ability:orders.write');
        Route::post('orders/{order}/print-documents', [OrderController::class, 'printDocuments'])->middleware('ability:orders.write');
        Route::get('orders/{order}/print-jobs', [OrderController::class, 'printJobs'])->middleware('ability:orders.read');
        Route::get('orders/{order}/actions', [OrderController::class, 'actions'])->middleware('ability:orders.read');
        Route::post('orders/{order}/actions/{key}', [OrderController::class, 'runAction'])->middleware('ability:orders.write');

        // Catalogus van de configureerbare, sequenceable fulfilment-stappen
        // (voor de "Afronden"-knop) — order-loos, dus los van orders/{order}/*.
        Route::get('order-actions/catalog', [OrderController::class, 'actionCatalog'])->middleware('ability:orders.read');

        // Per-site geconfigureerde stap-reeks voor de "Afronden"-knop zelf.
        Route::get('settings/fulfil-flow', [OrderController::class, 'fulfilFlow'])->middleware('ability:orders.read');
        Route::put('settings/fulfil-flow', [OrderController::class, 'saveFulfilFlow'])->middleware('ability:orders.write');

        // Retouren (RMA-workflow). Lezen met orders.read, acties met orders.write,
        // en daarbovenop de rechten van de retourlijst in het CMS.
        Route::get('returns', [OrderReturnController::class, 'index'])->middleware(['ability:orders.read', 'can:view_order_return']);
        // Vóór de {orderReturn}-wildcard, anders worden 'email-defaults' / 'refund-methods' als id opgevat.
        Route::get('returns/email-defaults', [OrderReturnController::class, 'emailDefaults'])->middleware(['ability:orders.read', 'can:view_order_return']);
        Route::get('returns/refund-methods', [OrderReturnController::class, 'refundMethods'])->middleware(['ability:orders.read', 'can:view_order_return']);
        Route::get('returns/{orderReturn}', [OrderReturnController::class, 'show'])->middleware(['ability:orders.read', 'can:view_order_return']);
        Route::get('returns/{orderReturn}/label', [OrderReturnController::class, 'label'])->middleware(['ability:orders.read', 'can:view_order_return']);
        Route::post('returns/{orderReturn}/approve', [OrderReturnController::class, 'approve'])->middleware(['ability:orders.write', 'can:edit_order_return']);
        Route::post('returns/{orderReturn}/reject', [OrderReturnController::class, 'reject'])->middleware(['ability:orders.write', 'can:edit_order_return']);
        Route::post('returns/{orderReturn}/handle', [OrderReturnController::class, 'handle'])->middleware(['ability:orders.write', 'can:edit_order_return']);
        Route::post('returns/{orderReturn}/close', [OrderReturnController::class, 'close'])->middleware(['ability:orders.write', 'can:edit_order_return']);
        Route::post('returns/{orderReturn}/refund', [OrderReturnController::class, 'registerRefund'])->middleware(['ability:orders.write', 'can:edit_order_return']);
        Route::post('returns/{orderReturn}/reply', [OrderReturnController::class, 'reply'])->middleware(['ability:orders.write', 'can:edit_order_return']);
        Route::post('returns/{orderReturn}/email', [OrderReturnController::class, 'sendEmail'])->middleware(['ability:orders.write', 'can:edit_order_return']);

        // Printerbeheer (netwerk-printers voor pakbon/label). Printen zelf loopt via
        // de print-queue + de daemon op de Pi/NAS.
        // Prioriteit-markering op een bestelling (aan/uit).
        Route::post('orders/{order}/priority', [OrderController::class, 'togglePriority'])->middleware('ability:orders.write');
        Route::post('orders/{order}/hold', [OrderController::class, 'setOnHold'])->middleware('ability:orders.write');
        Route::post('orders/{order}/assign', [OrderController::class, 'assign'])->middleware('ability:orders.write');
        Route::delete('orders/{order}/assign', [OrderController::class, 'unassign'])->middleware('ability:orders.write');
        // "Bekijkt nu": de app pingt zolang een bestelling open staat (alleen cache).
        Route::get('orders/{order}/presence', [OrderController::class, 'showPresence'])->middleware('ability:orders.read');
        Route::post('orders/{order}/presence', [OrderController::class, 'presence'])->middleware('ability:orders.read');
        Route::delete('orders/{order}/presence', [OrderController::class, 'leavePresence'])->middleware('ability:orders.read');

        // Print-wachtrij (CMS Print queue): bekijken + retry/cancel per taak.
        Route::get('print-jobs', [PrintJobController::class, 'index'])->middleware('ability:orders.read');
        Route::post('print-jobs/{id}/retry', [PrintJobController::class, 'retry'])->middleware('ability:orders.write');
        Route::post('print-jobs/{id}/cancel', [PrintJobController::class, 'cancel'])->middleware('ability:orders.write');
        Route::get('printers', [PrinterController::class, 'index'])->middleware('ability:orders.write');
        Route::post('printers', [PrinterController::class, 'store'])->middleware('ability:orders.write');
        Route::patch('printers/{printer}', [PrinterController::class, 'update'])->middleware('ability:orders.write');
        Route::delete('printers/{printer}', [PrinterController::class, 'destroy'])->middleware('ability:orders.write');
        Route::post('printers/{printer}/pair', [PrinterController::class, 'pair'])->middleware('ability:orders.write');
    });
