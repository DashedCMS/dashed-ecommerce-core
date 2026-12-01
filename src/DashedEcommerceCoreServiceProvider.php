<?php

namespace Dashed\DashedEcommerceCore;

use Livewire\Livewire;
use Dashed\DashedCore\Models\User;
use Illuminate\Support\Facades\Gate;
use App\Providers\AppServiceProvider;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Dashed\DashedCore\Classes\Locales;
use Spatie\LaravelPackageTools\Package;
use Dashed\DashedCore\Retention\Termijn;
use Filament\Forms\Components\TextInput;
use Dashed\DashedCore\Retention\Retention;
use Illuminate\Console\Scheduling\Schedule;
use Dashed\DashedEcommerceCore\Models\Order;
use Filament\Forms\Components\Builder\Block;
use Dashed\DashedEcommerceCore\Models\Product;
use Dashed\DashedEcommerceCore\Models\Wishlist;
use Dashed\DashedEcommerceCore\Models\ProductGroup;
use Dashed\DashedEcommerceCore\Commands\MigrateToV3;
use Dashed\DashedEcommerceCore\Enums\PrintJobStatus;
use Dashed\DashedEcommerceCore\Commands\SendInvoices;
use Dashed\DashedEcommerceCore\Classes\WishlistHelper;
use Dashed\DashedEcommerceCore\Commands\ClearOldCarts;
use Dashed\DashedEcommerceCore\Commands\PruneCartLogs;
use Dashed\DashedEcommerceCore\Models\ProductCategory;
use Spatie\LaravelPackageTools\PackageServiceProvider;
use Dashed\DashedEcommerceCore\Commands\CancelOldOrders;
use Dashed\DashedEcommerceCore\Models\AbandonedCartEmail;
use Dashed\DashedEcommerceCore\Filament\Pages\POS\POSPage;
use Dashed\DashedEcommerceCore\Livewire\Frontend\Cart\Cart;
use Dashed\DashedEcommerceCore\Livewire\Orders\CancelOrder;
use Dashed\DashedEcommerceCore\Livewire\Orders\CreateOrderLog;
use Dashed\DashedEcommerceCore\Commands\SendAbandonedCartEmails;
use Dashed\DashedEcommerceCore\Livewire\Frontend\Account\Orders;
use Dashed\DashedEcommerceCore\Livewire\Frontend\Cart\AddToCart;
use Dashed\DashedEcommerceCore\Livewire\Frontend\Cart\CartCount;
use Dashed\DashedEcommerceCore\Livewire\Frontend\Cart\CartPopup;
use Dashed\DashedEcommerceCore\Livewire\Orders\AddPaymentToOrder;
use Dashed\DashedEcommerceCore\Commands\UpdateProductInformations;
use Dashed\DashedEcommerceCore\Filament\Pages\POS\POSCustomerPage;
use Dashed\DashedEcommerceCore\Livewire\Frontend\Cart\AddedToCart;
use Dashed\DashedEcommerceCore\Livewire\Frontend\Orders\ViewOrder;
use Dashed\DashedEcommerceCore\Livewire\Orders\Infolists\LogsList;
use Dashed\DashedEcommerceCore\Livewire\Frontend\Checkout\Checkout;
use Dashed\DashedEcommerceCore\Livewire\Orders\CreateTrackAndTrace;
use Dashed\DashedEcommerceCore\Commands\RecalculatePurchasesCommand;
use Dashed\DashedEcommerceCore\Livewire\Frontend\Products\Searchbar;
use Dashed\DashedEcommerceCore\Livewire\Frontend\Products\ShowProduct;
use Dashed\DashedEcommerceCore\Livewire\Orders\Infolists\PaymentsList;
use Dashed\DashedEcommerceCore\Middleware\EcommerceFrontendMiddleware;
use Dashed\DashedEcommerceCore\Filament\Pages\Settings\POSSettingsPage;
use Dashed\DashedEcommerceCore\Filament\Pages\Settings\VATSettingsPage;
use Dashed\DashedEcommerceCore\Filament\Resources\ShippingZoneResource;
use Dashed\DashedEcommerceCore\Livewire\Frontend\Products\ShowProducts;
use Dashed\DashedEcommerceCore\Livewire\Orders\ChangeOrderRetourStatus;
use Dashed\DashedEcommerceCore\Livewire\Orders\Infolists\ViewStatusses;
use Dashed\DashedEcommerceCore\Filament\Resources\PaymentMethodResource;
use Dashed\DashedEcommerceCore\Filament\Resources\ShippingClassResource;
use Dashed\DashedEcommerceCore\Filament\Widgets\Statistics\ProductCards;
use Dashed\DashedEcommerceCore\Filament\Widgets\Statistics\ProductChart;
use Dashed\DashedEcommerceCore\Filament\Widgets\Statistics\ProductTable;
use Dashed\DashedEcommerceCore\Filament\Widgets\Statistics\RevenueCards;
use Dashed\DashedEcommerceCore\Filament\Widgets\Statistics\RevenueChart;
use Dashed\DashedEcommerceCore\Commands\UpdateExpiredGlobalDiscountCodes;
use Dashed\DashedEcommerceCore\Filament\Pages\Settings\OrderSettingsPage;
use Dashed\DashedEcommerceCore\Filament\Resources\ShippingMethodResource;
use Dashed\DashedEcommerceCore\Filament\Widgets\Statistics\DiscountCards;
use Dashed\DashedEcommerceCore\Filament\Widgets\Statistics\DiscountChart;
use Dashed\DashedEcommerceCore\Filament\Widgets\Statistics\DiscountTable;
use Dashed\DashedEcommerceCore\Services\AbandonedCart\CartAbandonedSource;
use Dashed\DashedEcommerceCore\Filament\Pages\Settings\InvoiceSettingsPage;
use Dashed\DashedEcommerceCore\Filament\Pages\Settings\ProductSettingsPage;
use Dashed\DashedEcommerceCore\Filament\Resources\OrderLogTemplateResource;
use Dashed\DashedEcommerceCore\Livewire\Frontend\Categories\ShowCategories;
use Dashed\DashedEcommerceCore\Livewire\Orders\Infolists\OrderProductsList;
use Dashed\DashedEcommerceCore\Filament\Pages\Settings\CheckoutSettingsPage;
use Dashed\DashedEcommerceCore\Http\Middleware\CaptureAttributionMiddleware;
use Dashed\DashedEcommerceCore\Livewire\Frontend\Products\StockNotification;
use Dashed\DashedEcommerceCore\Livewire\Orders\ChangeOrderFulfillmentStatus;
use Dashed\DashedEcommerceCore\Livewire\Orders\SendOrderConfirmationToEmail;
use Dashed\DashedEcommerceCore\Services\AbandonedCart\AbandonedCartTriggers;
use Dashed\DashedEcommerceCore\Filament\Widgets\Statistics\ProductGroupCards;
use Dashed\DashedEcommerceCore\Filament\Widgets\Statistics\ProductGroupChart;
use Dashed\DashedEcommerceCore\Filament\Widgets\Statistics\ProductGroupTable;
use Dashed\DashedEcommerceCore\Commands\BackfillOrderFlowEnrollmentNextMailAt;
use Dashed\DashedEcommerceCore\Commands\BackfillOrderFlowEnrollmentReviewUrls;
use Dashed\DashedEcommerceCore\Services\AbandonedCart\WishlistAbandonedSource;
use Dashed\DashedEcommerceCore\Filament\Pages\Settings\OrderCancelSettingsPage;
use Dashed\DashedEcommerceCore\Livewire\Orders\SendOrderToFulfillmentCompanies;
use Dashed\DashedEcommerceCore\Livewire\Orders\Infolists\PaymentInformationList;
use Dashed\DashedEcommerceCore\Filament\Pages\Settings\CustomerMatchSettingsPage;
use Dashed\DashedEcommerceCore\Filament\Widgets\Statistics\ActionStatisticsCards;
use Dashed\DashedEcommerceCore\Filament\Widgets\Statistics\ActionStatisticsChart;
use Dashed\DashedEcommerceCore\Filament\Widgets\Statistics\ActionStatisticsTable;
use Dashed\DashedEcommerceCore\Livewire\Frontend\Products\CrossSellVariantPicker;
use Dashed\DashedEcommerceCore\Livewire\Orders\Infolists\ShippingInformationList;
use Dashed\DashedEcommerceCore\Filament\Widgets\Orders\OrderOutstandingStatsWidget;
use Dashed\DashedEcommerceCore\Filament\Pages\Settings\DefaultEcommerceSettingsPage;
use Dashed\DashedEcommerceCore\Livewire\Orders\Infolists\AttributionInformationList;
use Dashed\DashedEcommerceCore\Services\AbandonedCart\CancelledOrderAbandonedSource;
use Dashed\DashedEcommerceCore\Filament\Resources\CartResource\Widgets\CartActiveStat;
use Dashed\DashedEcommerceCore\Livewire\Orders\Infolists\CustomerInformationBlockList;
use Dashed\DashedEcommerceCore\Filament\Resources\OrderResource\Widgets\OrderUnhandledStat;
use Dashed\DashedEcommerceCore\Jobs\AbandonedCart\ScheduleAbandonedCartEmailsForWishlistJob;
use Dashed\DashedEcommerceCore\Commands\CheckPastDuePreorderDatesForProductsWithoutStockCommand;
use Dashed\DashedEcommerceCore\Filament\Resources\ProductResource\Widgets\ProductOutOfStockStat;
use Dashed\DashedEcommerceCore\Filament\Resources\AbandonedCartFlowResource\Widgets\AbandonedCartFlowStats;
use Dashed\DashedEcommerceCore\Filament\Resources\AbandonedCartFlowResource\RelationManagers\FlowStepsRelationManager;

class DashedEcommerceCoreServiceProvider extends PackageServiceProvider
{
    public static string $name = 'dashed-ecommerce-core';

    public function registeringPackage()
    {
        // RecommendationRegistry must be a singleton so that
        // `cms()->registerRecommendationStrategy()` and the
        // RecommendationService share the same instance. Without this
        // bind every `app(RecommendationRegistry::class)` returns a
        // fresh empty registry and strategies registered at boot are
        // lost.
        $this->app->singleton(
            \Dashed\DashedEcommerceCore\Services\Recommendations\RecommendationRegistry::class
        );
    }

    public function bootingPackage()
    {
        // Opnieuw bestellen, verwijsprogramma en klantprofiel.
        \Dashed\DashedEcommerceCore\Support\CustomerLoyalty::boot();

        // Geen e-mailadres of postcode als land op een klantaccount (blokkeerde de checkout).
        \Dashed\DashedEcommerceCore\Support\UserCountryGuard::boot();

        // De productoverzichtspagina levert de SearchAction van het WebSite-schema (dashed-core).
        // Winkelwagen, afrekenen, bestellingen en verlanglijst horen nooit in de
        // index; gelezen door RobotsDecision in dashed-core.
        if (class_exists(\Dashed\DashedCore\Classes\Seo\RobotsDecision::class)) {
            cms()->builder('noindexPageSettings', ['cart_page_id', 'checkout_page_id', 'orders_page_id', 'wishlist_page_id', 'order_page_id', 'return_page_id']);
            // Routes zonder paginamodel die alleen voor één klant bedoeld zijn.
            cms()->builder('noindexPaths', ['return-status', 'proforma', 'pay/order', 'download-invoice', 'download-packing-slip']);
        }

        if (class_exists(\Dashed\DashedCore\Classes\Seo\BusinessProfile::class)) {
            cms()->builder('organizationProfileSettings', ['product_overview_page_id']);
            cms()->builder('siteSearchUrl', [function (string $siteId): ?string {
                $pageId = \Dashed\DashedCore\Models\Customsetting::get('product_overview_page_id', $siteId);

                // Bewust niet publicShowable(): die scope is een no-op voor een
                // ingelogde admin en kijkt naar de actieve site, terwijl het
                // profiel forever gecachet wordt en per site opgebouwd.
                $page = $pageId ? \Dashed\DashedPages\Models\Page::query()
                    ->whereKey($pageId)
                    ->where('public', 1)
                    ->whereJsonContains('site_ids', $siteId)
                    ->first() : null;

                if (! $page) {
                    return null;
                }

                return \Dashed\DashedCore\Classes\Sites::url($page->getUrl(app()->getLocale()), $siteId) . '?search={search_term_string}';
            }]);

            // De zoek-URL staat in het gecachete profiel; een andere slug of
            // depubliceren van de overzichtspagina moet hem verversen.
            $forgetIfOverview = function (\Dashed\DashedPages\Models\Page $page): void {
                foreach (\Dashed\DashedCore\Classes\Sites::getSites() as $site) {
                    if ((string) \Dashed\DashedCore\Models\Customsetting::get('product_overview_page_id', $site['id']) === (string) $page->getKey()) {
                        \Dashed\DashedCore\Classes\Seo\BusinessProfile::forget();

                        return;
                    }
                }
            };
            \Dashed\DashedPages\Models\Page::saved($forgetIfOverview);
            \Dashed\DashedPages\Models\Page::deleted($forgetIfOverview);
        }

        // Gewicht in de zoekpopup van het menu (NavigationSearch in dashed-core).
        cms()->builder('navigationSearchPriority', [
            \Dashed\DashedEcommerceCore\Filament\Resources\OrderResource::class => 95,
            \Dashed\DashedEcommerceCore\Filament\Resources\ProductResource::class => 90,
            \Dashed\DashedEcommerceCore\Filament\Resources\ProductGroupResource::class => 85,
            \Dashed\DashedEcommerceCore\Filament\Resources\QuoteResource::class => 60,
            \Dashed\DashedEcommerceCore\Filament\Resources\OrderReturnResource::class => 55,
        ]);

        // De proforma-checkout-view van dit package gebruikt <x-checkout-master>. Dat component is
        // projectspecifiek (clean checkout-layout) en ontbrak op de meeste sites, waardoor
        // `php artisan view:cache` bij elke deploy afbrak met "Unable to locate a class or view for
        // component [checkout-master]". Deze fallback-map zorgt dat het component altijd resolvet.
        // Blade doorzoekt resources/views/components van het project eerst, dus een eigen
        // checkout-master.blade.php overschrijft deze default nog steeds.
        \Illuminate\Support\Facades\Blade::anonymousComponentPath(
            __DIR__ . '/../resources/views/component-fallbacks'
        );

        // Contact naar de Conversions API bij elk verstuurd formulier (dashed-forms).
        // Synchroon: het event-ID moet nog in de Livewire-payload voor de pixel.
        if (class_exists(\Dashed\DashedForms\Events\FormSubmitted::class)) {
            \Illuminate\Support\Facades\Event::listen(
                \Dashed\DashedForms\Events\FormSubmitted::class,
                function (\Dashed\DashedForms\Events\FormSubmitted $event): void {
                    if ($event->meta_event_id !== null || app()->runningInConsole()) {
                        return;
                    }

                    $form = rescue(fn () => \Dashed\DashedForms\Models\Form::find($event->form_id), null, false);
                    $formName = $form?->name;
                    $contact = rescue(fn () => \Dashed\DashedEcommerceCore\Services\Meta\FormSubmissionUserData::fromFormInput($event->form_input_id), [], false);
                    $result = app(\Dashed\DashedEcommerceCore\Services\Meta\MetaBrowserEvents::class)->contact(
                        $event->email,
                        is_string($formName) ? $formName : null,
                        is_array($contact) ? $contact : [],
                        $event->locale,
                        \Dashed\DashedEcommerceCore\Services\Meta\FormSubmissionUserData::isNewsletter($form),
                    );
                    $event->meta_event_id = $result['metaEventId'] ?? null;
                }
            );
        }

        // Elke verzonden order-mail (klant of beheerder, ongeacht CMS/app/command/job)
        // wordt via deze listener bij de order gelogd. De order wordt afgeleid uit de
        // publieke mailable-properties (order/orderReturn/trackAndTrace).
        \Illuminate\Support\Facades\Event::listen(
            \Illuminate\Mail\Events\MessageSent::class,
            \Dashed\DashedEcommerceCore\Listeners\LogSentOrderMail::class,
        );

        // "Is ermee bezig": printstatus van een orderregel gewijzigd. De events
        // komen uit de productiestroom; alleen luisteren als ze bestaan.
        foreach ([
            'Dashed\\DashedEcommerceCore\\Events\\Orders\\OrderProductProductionReady',
            'Dashed\\DashedEcommerceCore\\Events\\Orders\\OrderProductProductionNotReady',
            'Dashed\\DashedEcommerceCore\\Events\\OrderProductProductionReady',
            'Dashed\\DashedEcommerceCore\\Events\\OrderProductProductionNotReady',
        ] as $productionEvent) {
            if (class_exists($productionEvent)) {
                \Illuminate\Support\Facades\Event::listen(
                    $productionEvent,
                    \Dashed\DashedEcommerceCore\Listeners\Orders\MarkWorkingOnProductionChange::class,
                );
            }
        }

        // Offertes: meldingen hangen aan events, zodat akkoord, afwijzing en
        // omzetten zelf niets van mails weten.
        \Illuminate\Support\Facades\Event::listen(
            [\Dashed\DashedEcommerceCore\Events\Quotes\QuoteAccepted::class, \Dashed\DashedEcommerceCore\Events\Quotes\QuoteRejected::class],
            \Dashed\DashedEcommerceCore\Listeners\Quotes\NotifyAdminsOfQuoteAnswer::class,
        );

        // Klantmails bij akkoord, afwijzing, intrekken en verlopen.
        \Illuminate\Support\Facades\Event::listen(
            [
                \Dashed\DashedEcommerceCore\Events\Quotes\QuoteAccepted::class,
                \Dashed\DashedEcommerceCore\Events\Quotes\QuoteRejected::class,
                \Dashed\DashedEcommerceCore\Events\Quotes\QuoteWithdrawn::class,
                \Dashed\DashedEcommerceCore\Events\Quotes\QuoteExpired::class,
            ],
            \Dashed\DashedEcommerceCore\Listeners\Quotes\SendQuoteCustomerMail::class,
        );

        // De print-queue-routes (routes/print-queue-api.php) beschermen elke
        // daemon-call met de 'ensure.printer'-alias. Die moet hier geregistreerd
        // worden, anders faalt elke call met "Target class [ensure.printer] does
        // not exist".
        $this->app['router']->aliasMiddleware(
            'ensure.printer',
            \Dashed\DashedEcommerceCore\Http\Middleware\EnsurePrinter::class
        );

        // Retourlabel mislukt → app-push. De veloyd/myparcel-listeners loggen bij
        // een mislukte labelgeneratie met tag 'order.return-label-failed'; we
        // koppelen daaraan de meest recente open retour van de order.
        \Dashed\DashedEcommerceCore\Models\OrderLog::created(function ($log): void {
            if ($log->tag !== 'order.return-label-failed') {
                return;
            }
            $return = \Dashed\DashedEcommerceCore\Models\OrderReturn::query()
                ->where('order_id', $log->order_id)
                ->open()
                ->latest('id')
                ->first();
            if ($return) {
                \Dashed\DashedEcommerceCore\Support\ReturnNotifier::labelFailed($return);
            }
        });

        // Verzendlabel mislukt → app-push met de echte oorzaak. De vervoerders
        // bewaren de ruwe fout in 'error' op hun labelrecord.
        foreach ([
            \Dashed\DashedEcommerceVeloyd\Models\VeloydOrder::class,
            \Dashed\DashedEcommerceMyParcel\Models\MyParcelOrder::class,
        ] as $labelModel) {
            if (class_exists($labelModel)) {
                $labelModel::saved(fn ($label) => \Dashed\DashedEcommerceCore\Support\LabelProblemNotifier::fromLabel($label));
                $labelModel::saved(fn ($label) => \Dashed\DashedEcommerceCore\Support\StaleLabelErrorCleaner::fromLabel($label));
            }
        }

        // Register the product price fields at package boot (runs in every
        // context) rather than only in the Filament panel plugin. The product
        // import runs in a queue worker that never boots a panel, so a panel-only
        // registration left productPriceFields empty there and the import silently
        // skipped every price update.
        ecommerce()->builder('productPriceFields', [
            'price' => [
                'label' => 'Prijs van het product',
                'helperText' => 'Voorbeeld: 10.25',
                'required' => true,
            ],
            'new_price' => [
                'label' => 'Vorige prijs (de hogere prijs)',
                'helperText' => 'Voorbeeld: 14.25',
            ],
        ]);

        // Dagelijks transactioneel werk bovenaan, analyse eronder. Retouren en
        // Print queue werden nooit geregistreerd en zakten daardoor onder Export.
        cms()->registerNavigationGroup('E-commerce', 10);
        cms()->registerNavigationGroup('Retouren', 15);
        cms()->registerNavigationGroup('Producten', 20);
        cms()->registerNavigationGroup('Statistieken', 65);
        cms()->registerNavigationGroup('Export', 70);
        // Printers en printwachtrij hebben een eigen kop, vlak boven Systeem.
        cms()->registerNavigationGroup('Printers', 90);

        \Illuminate\Support\Facades\RateLimiter::for('google-ads-customer-match', function (\Illuminate\Http\Request $request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by($request->ip() ?? 'unknown');
        });

        \Illuminate\Support\Facades\RateLimiter::for('dashed-export-api', function (\Illuminate\Http\Request $request) {
            return \Illuminate\Cache\RateLimiting\Limit::perMinute(60)->by(substr(hash('sha256', (string) $request->bearerToken()), 0, 16) . '|' . ($request->ip() ?? 'unknown'));
        });

        \Dashed\DashedEcommerceCore\Classes\OrderOrigins::register('own', 'Webshop', true);
        \Dashed\DashedEcommerceCore\Classes\OrderOrigins::register('pos', 'POS', false);

        // Schermen met openstaande bestellingen (app, CMS, tv) herladen zodra deze teller verandert.
        \Dashed\DashedEcommerceCore\Support\Orders\OrderChanges::register();

        \Dashed\DashedEcommerceCore\Models\Order::observe(
            \Dashed\DashedEcommerceCore\Listeners\SendLatePaidAdminNotification::class
        );

        \Dashed\DashedEcommerceCore\Models\Order::observe(
            \Dashed\DashedEcommerceCore\Observers\MetaPurchaseObserver::class
        );

        \Dashed\DashedEcommerceCore\Models\Order::observe(
            \Dashed\DashedEcommerceCore\Observers\GiftcardIssueObserver::class
        );

        // Bijbestellen: koppelen bij betaling, annuleren/vervangen van de hoofdorder, track & trace,
        // geen eigen Veloyd/MyParcel-zending, en gratis verzending in de bijbestel-modus.
        \Dashed\DashedEcommerceCore\Classes\OrderAddOns\Linker::register();
        \Dashed\DashedEcommerceCore\Classes\OrderAddOns\CheckoutMode::registerShippingValueResolver();

        $this->registerPopupTemplates();

        cms()
            ->emailBlock('order-details', \Dashed\DashedEcommerceCore\Mail\EmailBlocks\OrderDetailsBlock::class)
            ->emailBlock('order-address', \Dashed\DashedEcommerceCore\Mail\EmailBlocks\OrderAddressBlock::class)
            ->emailBlock('order-methods', \Dashed\DashedEcommerceCore\Mail\EmailBlocks\OrderMethodsBlock::class)
            ->emailBlock('order-note', \Dashed\DashedEcommerceCore\Mail\EmailBlocks\OrderNoteBlock::class)
            ->emailBlock('order-track-and-trace', \Dashed\DashedEcommerceCore\Mail\EmailBlocks\OrderTrackAndTraceBlock::class)
            ->emailBlock('order-add-on-offer', \Dashed\DashedEcommerceCore\Mail\EmailBlocks\OrderAddOnOfferBlock::class);

        // Twee guards: dashed-core kan ouder zijn en emailBlock nog niet
        // kennen, en een webshop zonder nieuwsbriefmodule heeft deze blokken
        // nergens voor nodig.
        if (method_exists(cms(), 'emailBlock') && app()->bound('newsletter')) {
            cms()->emailBlock('products', \Dashed\DashedEcommerceCore\Mail\EmailBlocks\ProductsBlock::class);
            cms()->emailBlock('auto-products', \Dashed\DashedEcommerceCore\Mail\EmailBlocks\AutoProductsBlock::class);
            cms()->emailBlock('discount-code', \Dashed\DashedEcommerceCore\Mail\EmailBlocks\DiscountCodeBlock::class);
            cms()->emailBlock('wishlist', \Dashed\DashedEcommerceCore\Mail\EmailBlocks\WishlistBlock::class);
        }

        // Zelfde guard als bij de nieuwsbriefblokken hierboven, plus een op
        // het register zelf: dit pakket kan tegen een oudere nieuwsbrief
        // draaien die de AI-generator nog niet kent.
        if (app()->bound('newsletter') && class_exists(\Dashed\DashedNewsletter\Ai\SearchToolRegistry::class)) {
            \Dashed\DashedNewsletter\Facades\Newsletter::registerSearchTool(new \Dashed\DashedEcommerceCore\Ai\NewsletterTools\ProductSearchTool());
            \Dashed\DashedNewsletter\Facades\Newsletter::registerSearchTool(new \Dashed\DashedEcommerceCore\Ai\NewsletterTools\ProductGroupSearchTool());
            \Dashed\DashedNewsletter\Facades\Newsletter::registerSearchTool(new \Dashed\DashedEcommerceCore\Ai\NewsletterTools\CategorySearchTool());
        }

        cms()
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\OrderConfirmationMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\OrderAddOnReminderMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\AdminOrderConfirmationMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\PreOrderConfirmationMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\AdminPreOrderConfirmationMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\OrderCancelledMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\OrderCancelledWithCreditMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\AdminOrderCancelledMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\AdminPaymentStartFailedMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\AdminCheckoutErrorMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\AdminNewOrderReturnMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\OrderConfirmationForFulfillerMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\FulfillmentStatus\FulfillmentStatusUnhandledMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\FulfillmentStatus\FulfillmentStatusHandledMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\FulfillmentStatus\FulfillmentStatusInTreatmentMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\FulfillmentStatus\FulfillmentStatusPackedMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\FulfillmentStatus\FulfillmentStatusReadyForPickupMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\FulfillmentStatus\FulfillmentStatusShippedMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\OrderNoteMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\TrackandTraceMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\ProductOnLowStockEmail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\ProductsWithPastDuePreOrderDateMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\FinanceExportMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\FinanceReportMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\OrderListExportMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\ProductListExportMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\PaymentLinkMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\PaymentReminderMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\OrderModifiedMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\ProformaCheckoutMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\OrderReturn\OrderReturnRequestedMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\OrderReturn\OrderReturnApprovedMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\OrderReturn\OrderReturnRejectedMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\OrderReturn\OrderReturnProcessedMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\OrderReturn\OrderReturnRefundedMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\QuoteMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\QuoteReminderMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\Quotes\QuoteAcceptedCustomerMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\Quotes\QuoteRejectedCustomerMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\Quotes\QuoteWithdrawnCustomerMail::class)
            ->registerMailable(\Dashed\DashedEcommerceCore\Mail\Quotes\QuoteExpiredCustomerMail::class);

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\AbandonedCartFlowResource::class,
            title: 'Verlaten winkelwagen flows',
            intro: 'Hier beheer je geautomatiseerde herinneringsmails voor klanten die hun winkelwagen hebben achtergelaten zonder af te rekenen.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Nieuwe flows aanmaken met een herkenbare naam en bijbehorende kortingsprefix.
- Per flow meerdere stappen instellen, zodat klanten op verschillende momenten een herinnering krijgen.
- Een flow activeren via de **Activeer** knop, zodat deze vanaf dat moment automatisch wordt uitgevoerd.
- Bestaande flows bewerken, dupliceren of verwijderen als een campagne is afgelopen.
MARKDOWN,
                ],
            ],
            tips: [
                'Er kan maar een flow tegelijk actief zijn. Als je een nieuwe flow activeert, wordt de vorige automatisch uitgezet.',
                'Gebruik een unieke kortingsprefix per flow, zo kun je later makkelijk zien welke flow welke bestellingen heeft opgeleverd.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\OrderHandledFlowResource::class,
            title: 'Afgehandelde-bestelling flows',
            intro: 'Hier beheer je geautomatiseerde opvolg-mails voor bestellingen die op fulfillment_status = handled (afgehandeld) zijn gezet, bijvoorbeeld een review-verzoek 14 dagen na verzending.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Een flow aanmaken met meerdere opvolg-stappen, elk met een eigen wachttijd in minuten.
- Per stap een onderwerp en blokken (heading, paragraaf, knop, afbeelding, scheidingslijn, USPs, kortingscode) instellen.
- Een test-mail per stap naar je eigen adres sturen om de inhoud te controleren.
- Een actieve flow op bestaande afgehandelde bestellingen toepassen via de knop **Toepassen op bestaande**.
- Per flow instellen of een klik op een knop of afbeelding-link de rest van de flow voor die bestelling annuleert.
MARKDOWN,
                ],
            ],
            tips: [
                'Per trigger kan één flow actief zijn; flows met verschillende triggers kunnen tegelijk aan. Activeer je een flow, dan gaan andere flows met dezelfde trigger automatisch uit.',
                'Gebruik :firstName: of :customerName: in onderwerp en tekst om de mail persoonlijker te maken.',
                'Met de cooldown sla je de mail over wanneer dezelfde klant net een nieuwe bestelling heeft geplaatst, zo voorkom je dat een review-verzoek vlak na een nieuwe aankoop binnenkomt.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\CartResource::class,
            title: 'Winkelwagens',
            intro: 'Hier krijg je inzicht in alle actieve winkelwagens in je webshop, kassa, hand-orders en klant-POS sessies.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Bekijken welke klanten op dit moment producten in hun winkelwagen hebben staan.
- Filteren op type winkelwagen: web, kassa, hand-order of klant-POS.
- Per winkelwagen zien om welke klant het gaat, welk totaalbedrag erin zit en hoeveel items er zijn toegevoegd.
- Een winkelwagen leeggooien via de **Leeggooien** actie als deze blijft hangen of opgeschoond moet worden.
- Meerdere winkelwagens tegelijk leeggooien via de bulk actie.
MARKDOWN,
                ],
            ],
            tips: [
                'Een winkelwagen leeggooien is onomkeerbaar. Controleer eerst of de klant de bestelling niet alsnog wil afronden.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\DiscountCodeResource::class,
            title: 'Kortingscodes',
            intro: 'Hier beheer je alle kortingscodes en promo codes die klanten kunnen gebruiken tijdens het afrekenen.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Kortingscodes aanmaken als percentage korting of vast bedrag korting.
- Per code instellen voor welke producten of categorieen deze geldt.
- Een voorraadlimiet instellen, zodat een code bijvoorbeeld maar 100 keer gebruikt kan worden.
- Een limiet per klant instellen, zodat dezelfde klant een code niet eindeloos kan inwisselen.
- Een geldigheidsperiode instellen met start- en einddatum.
- Losse codes aanmaken of in een keer een hele batch unieke codes genereren voor bijvoorbeeld een campagne.
MARKDOWN,
                ],
            ],
            tips: [
                'Bij meerdere websites kun je per code aangeven op welke site hij geldig is.',
                'Een batch aanmaken is ideaal voor campagnes waar iedere klant een unieke code nodig heeft.',
                'Zet een einddatum op je actiecodes om te voorkomen dat ze na de campagne alsnog worden gebruikt.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\FulfillmentCompanyResource::class,
            title: 'Fulfillment bedrijven',
            intro: 'Hier beheer je externe partners die jouw bestellingen inpakken en verzenden namens jouw webshop.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Fulfillment partners toevoegen met naam en e-mailadres.
- Instellen of orders automatisch naar dit bedrijf worden doorgezet zodra ze betaald zijn.
- Zien hoeveel producten er aan ieder fulfillment bedrijf zijn gekoppeld.
- Bestaande fulfillment partners bewerken of verwijderen als de samenwerking stopt.
MARKDOWN,
                ],
            ],
            tips: [
                'Zet automatische verwerking alleen aan als je er zeker van bent dat de partner direct aan de slag kan met nieuwe bestellingen.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\GiftcardResource::class,
            title: 'Cadeaukaarten',
            intro: 'Hier beheer je alle digitale cadeaukaarten die klanten kunnen kopen en inwisselen in je webshop.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Cadeaukaarten bekijken met het originele saldo, het gereserveerde bedrag en het bedrag dat al is uitgegeven.
- Handmatig nieuwe cadeaukaarten aanmaken, bijvoorbeeld voor een winactie of als compensatie.
- Een minimum bedrag instellen dat per keer ingewisseld moet worden.
- Bepalen op welke producten of categorieen de cadeaukaart geldig is.
- Het transactielogboek per cadeaukaart inzien om te volgen wanneer en waar hij is gebruikt.
MARKDOWN,
                ],
            ],
            tips: [
                'Het gereserveerde bedrag is het deel dat in een lopende bestelling staat maar nog niet definitief is afgeboekt.',
                'Controleer het transactielogboek als een klant vragen heeft over zijn of haar resterend saldo.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\OrderLogTemplateResource::class,
            title: 'Bestel log templates',
            intro: 'Hier beheer je herbruikbare e-mail templates die je vanuit het bestelling detail scherm naar klanten kunt sturen.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Templates aanmaken voor veelvoorkomende updates, zoals "betaling ontvangen", "in behandeling" of "verzonden".
- Variabelen gebruiken in de tekst, zodat klantnaam, bestelnummer en andere ordergegevens automatisch worden ingevuld.
- Bestaande templates aanpassen of verwijderen als de boodschap niet meer klopt.
MARKDOWN,
                ],
            ],
            tips: [
                'Deze templates staan niet in het hoofdmenu. Je bereikt ze via de instellingen en gebruikt ze vanaf het bestelling detail scherm.',
                'Test een nieuwe template eerst op een eigen test-bestelling om te zien of alle variabelen goed worden ingevuld.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\OrderResource::class,
            title: 'Bestellingen',
            intro: 'Hier beheer je alle bestellingen die binnenkomen via de webshop, kassa, hand-orders en marketplace integraties.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Bestellingen bekijken, filteren en doorzoeken op bestelnummer of klantnaam.
- Betaalstatus en fulfillment status volgen via gekleurde badges.
- Een bestelling openen en handmatig wijzigen, bijvoorbeeld voor klantnotities of adresaanpassingen.
- Snelle acties uitvoeren via de **Acties** knop: status wijzigen, bevestigingsmail opnieuw versturen of een log notitie met bijlage toevoegen.
- Per bestelling de factuur of pakbon downloaden.
MARKDOWN,
                ],
                [
                    'heading' => 'Bulk acties',
                    'body' => <<<MARKDOWN
- Meerdere bestellingen tegelijk selecteren om in een keer alle facturen of pakbonnen te downloaden als samengevoegde PDF.
- De fulfillment status van meerdere bestellingen tegelijk wijzigen, bijvoorbeeld als je een batch hebt verzonden.
MARKDOWN,
                ],
            ],
            tips: [
                'Gebruik de filters bovenaan om snel naar openstaande, betaalde of geannuleerde bestellingen te springen.',
                'De badge in de navigatie laat zien hoeveel nieuwe bestellingen er zijn binnengekomen.',
                'Bulk factuur downloads voegen alle PDFs samen tot een document, handig voor de boekhouding.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\PaymentMethodResource::class,
            title: 'Betaalmethodes',
            intro: 'Hier configureer je de betaalmethodes die klanten kunnen gebruiken in de webshop, aan de kassa of bij achteraf betalen.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Betaalmethodes toevoegen en bepalen voor welke omgeving ze beschikbaar zijn (online, kassa of achteraf).
- Per methode eventuele extra kosten instellen die de klant betaalt.
- Een methode koppelen aan een payment provider, zodat betalingen automatisch worden verwerkt.
- Bij kassa betaalmethodes de gekoppelde PIN terminal selecteren.
- Instellen of een methode een aanbetaling vraagt in plaats van het volledige bedrag.
MARKDOWN,
                ],
            ],
            tips: [
                'Deze pagina staat niet in het hoofdmenu. Je bereikt hem via de betalingen instellingen.',
                'Controleer bij kassa methodes altijd of de juiste PIN terminal gekoppeld is, anders kunnen betalingen niet worden doorgestuurd.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\PricePerUserResource::class,
            title: 'Prijs per gebruiker',
            intro: 'Hier stel je persoonlijke kortingen in voor specifieke klanten op een of meerdere productcategorieen.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Per klant een vaste korting instellen op een of meerdere productcategorieen.
- Kiezen of het om een vast bedrag korting of een percentage korting gaat.
- Bestaande afspraken aanpassen of verwijderen als de klantprijs verandert.
- Inloggen namens de betreffende klant, zodat je kunt zien wat hij of zij aan prijzen ziet in de webshop.
MARKDOWN,
                ],
            ],
            tips: [
                'Met de inlog-als actie controleer je snel of de klant inderdaad de juiste prijzen ziet op de webshop.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\ProductCategoryResource::class,
            title: 'Product categorieen',
            intro: 'Hier beheer je de categorieen waarin je producten zijn ingedeeld, inclusief de inhoud van de categoriepaginas en SEO instellingen.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Nieuwe categorieen aanmaken en bestaande bewerken of verwijderen.
- De volgorde van categorieen aanpassen door ze te verslepen.
- Per categorie een eigen pagina inrichten met content blokken zoals tekst, afbeeldingen, banners en productoverzichten.
- SEO instellen per categorie: titel, meta beschrijving en deelafbeelding voor social media.
- Categorieen nesten (subcategorieen) om een duidelijke structuur voor je webshop te maken.
MARKDOWN,
                ],
            ],
            tips: [
                'De volgorde waarin je categorieen hier zet, is de volgorde waarin ze in het menu en overzichten verschijnen.',
                'Vul altijd de SEO velden in, dit helpt je categoriepaginas om beter gevonden te worden.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\ProductCharacteristicResource::class,
            title: 'Product kenmerken',
            intro: 'Hier beheer je herbruikbare kenmerken zoals kleur, maat of materiaal, die je vervolgens aan producten kunt koppelen.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Nieuwe kenmerken aanmaken die je later bij producten kunt invullen.
- De volgorde van kenmerken aanpassen door ze te verslepen.
- Per kenmerk bepalen of hij zichtbaar is op de webshop of alleen intern wordt gebruikt.
- Interne notities toevoegen die niet zichtbaar zijn voor klanten.
MARKDOWN,
                ],
            ],
            tips: [
                'Zet een kenmerk op verborgen als je hem alleen intern gebruikt, bijvoorbeeld voor leveranciersinformatie.',
                'De volgorde bepaalt hoe kenmerken op de productpagina worden getoond aan klanten.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\Settings\AbandonedCartSettingsPage::class,
            title: 'Verlaten winkelwagen mails instellingen',
            intro: 'Stuur automatisch herinneringen naar klanten die producten in hun winkelwagen hebben gelegd maar de bestelling niet hebben afgerond. Je kunt tot drie mails achter elkaar versturen en de derde mail eventueel voorzien van een kortingscode.',
            sections: [
                [
                    'heading' => 'Wat kun je hier instellen?',
                    'body' => <<<MARKDOWN
Op deze pagina bouw je een reeks van maximaal drie herinner-mails:

- **Mail 1**: een eerste vriendelijke herinnering, meestal een paar uur na het verlaten van de winkelwagen.
- **Mail 2**: een vervolgmail, vaak een dag later. Hier kun je de :product: variabele gebruiken in het onderwerp om het product te tonen.
- **Mail 3**: een laatste poging waarin je optioneel een kortingscode meegeeft om de klant alsnog over de streep te trekken.

Per mail bepaal je hoeveel uren er moeten verstrijken voordat de mail wordt verstuurd. De wachttijd telt vanaf het vorige moment in de flow (bij mail 1 vanaf het verlaten van de winkelwagen, bij mail 2 vanaf het versturen van mail 1, enzovoort).
MARKDOWN,
                ],
                [
                    'heading' => 'Wanneer gebruik je dit?',
                    'body' => <<<MARKDOWN
Verlaten winkelwagen mails zijn een bewezen manier om gemiste omzet terug te halen. Een paar richtlijnen:

- Houd mail 1 kort en behulpzaam, niet pusherig. Vaak helpt het al om de klant er alleen aan te herinneren.
- Geef niet te snel een kortingscode weg. Klanten die regelmatig hun winkelwagen verlaten leren dan dat ze altijd korting kunnen krijgen.
- Test de teksten en timing rustig uit en kijk via je mailstatistieken wat het beste werkt voor jouw doelgroep.
MARKDOWN,
                ],
            ],
            fields: [
                'Mails actief' => 'Hoofdschakelaar voor de hele flow. Zet deze uit om tijdelijk geen herinneringen te versturen, zonder dat je de instellingen van de losse mails kwijt raakt.',
                'Mail 1 vertraging' => 'Aantal uren na het verlaten van de winkelwagen voordat de eerste mail wordt verstuurd. Een waarde tussen 1 en 4 uur werkt voor de meeste webshops het beste.',
                'Mail 1 onderwerp' => 'Onderwerp van de eerste herinnering. Houd het persoonlijk en behulpzaam.',
                'Mail 2 vertraging' => 'Aantal uren na het versturen van mail 1 voordat de tweede mail volgt. Een dag (24 uur) is een gangbare keuze.',
                'Mail 2 onderwerp' => 'Onderwerp van de tweede mail. Je kunt :product: gebruiken om de naam van het achtergelaten product in het onderwerp te tonen.',
                'Mail 3 actief' => 'Schakel de derde mail in als je een laatste poging wilt doen, eventueel met een kortingscode.',
                'Mail 3 vertraging' => 'Aantal uren na het versturen van mail 2 voordat de derde mail wordt verstuurd. Vaak 24 tot 48 uur.',
                'Mail 3 onderwerp' => 'Onderwerp van de derde mail. Maak het urgent maar niet drammerig.',
                'Kortingstype' => 'Kies wat voor korting je in mail 3 aanbiedt. Geen korting, een vast bedrag in euro of een percentage over het totaalbedrag.',
                'Kortingswaarde' => 'Het bedrag of percentage van de korting. Bij een vast bedrag vul je euros in, bij een percentage een getal tussen 1 en 100.',
                'Geldigheid korting' => 'Aantal dagen dat de kortingscode geldig blijft nadat mail 3 is verstuurd. Een korte geldigheid (3 tot 7 dagen) zorgt voor meer urgentie.',
            ],
            tips: [
                'Test de hele flow eerst met je eigen e-mailadres door zelf een winkelwagen te verlaten.',
                'Kijk regelmatig naar de open- en klikpercentages om de timing en onderwerpen verder te verbeteren.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\Settings\CheckoutSettingsPage::class,
            title: '',
            intro: 'Bepaal hoe het afrekenproces eruit ziet voor je klanten. Welke velden zijn verplicht, of er automatisch adressen worden ingevuld, hoe valuta wordt getoond en welke betaal- en verzendmethodes standaard geselecteerd staan. Deze pagina is per site instelbaar, zodat je voor iedere webshop een eigen checkout kunt configureren.',
            sections: [
                [
                    'heading' => 'Wat kun je hier instellen?',
                    'body' => <<<MARKDOWN
De checkout instellingen vallen uiteen in een paar groepen:

- **Verplichte velden**: bepaal of klanten een account moeten aanmaken, of voornaam verplicht is, of een bedrijfsnaam gevraagd wordt en of een telefoonnummer nodig is.
- **Adres aanvullen**: koppel een externe dienst (Google, PostNL of postcode.tech) zodat klanten alleen postcode en huisnummer hoeven in te vullen.
- **Valuta en weergave**: kies hoe bedragen worden getoond en of het valutasymbool zichtbaar is.
- **Standaard selecties**: laat automatisch de eerste betaal- en verzendmethode aanstaan om de checkout sneller te maken.
MARKDOWN,
                ],
                [
                    'heading' => 'Verplichte velden, optioneel of verborgen?',
                    'body' => <<<MARKDOWN
Bij de meeste velden kies je tussen drie opties:

- **Verborgen**: het veld wordt niet getoond aan de klant.
- **Optioneel**: het veld wordt getoond maar de klant hoeft het niet in te vullen.
- **Verplicht**: zonder dit veld kan de klant niet afrekenen.

Vraag alleen wat je echt nodig hebt. Hoe minder velden, hoe minder klanten de checkout halverwege verlaten.
MARKDOWN,
                ],
                [
                    'heading' => 'Welke adres-API kies je?',
                    'body' => <<<MARKDOWN
Adres aanvullen werkt met verschillende leveranciers, afhankelijk van de versie van je checkout:

- **Google Maps**: gebruikt door de oude checkout. Vereist een Google API key met de Places API ingeschakeld.
- **PostNL**: voor de nieuwe checkout. Werkt alleen voor Nederlandse adressen, vereist een PostNL key.
- **postcode.tech**: alternatief voor de nieuwe checkout, ook Nederland en Belgie. Vraag een gratis key aan op postcode.tech.

Je kunt prima maar een van deze drie invullen. De checkout kiest automatisch de juiste op basis van wat beschikbaar is.
MARKDOWN,
                ],
            ],
            fields: [
                'Klantaccount vereiste' => 'Bepaalt of een klant een account moet hebben om te kunnen bestellen. Uit betekent gast-checkout, optioneel laat de klant kiezen, verplicht dwingt registratie af. Verplicht maken verlaagt vrijwel altijd de conversie.',
                'Voor- en achternaam' => 'Kies of de klant alleen een achternaam invult of zowel voornaam als achternaam. Voor B2C webshops is voor en achternaam gebruikelijk.',
                'Bedrijfsnaam' => 'Verberg de bedrijfsnaam helemaal, maak hem optioneel of verplicht hem. B2B webshops zetten dit vaak op verplicht, B2C op verborgen of optioneel.',
                'Telefoon bezorgadres' => 'Een telefoonnummer is vooral handig voor de bezorger. Veel vervoerders gebruiken het om de klant te bellen bij problemen tijdens de bezorging.',
                'Bezorgadres als factuuradres' => 'Aan betekent dat het bezorgadres standaard ook als factuuradres wordt gebruikt. De klant kan dat afwijken als hij wil. Dit scheelt invultijd.',
                'Adres auto-aanvullen' => 'Aan zorgt dat het adres automatisch wordt aangevuld op basis van postcode en huisnummer. Vereist dat een van de adres-API keys hieronder is ingevuld.',
                'Extra scripts bevestigpagina' => 'Extra scripts (bijvoorbeeld voor conversie-tracking) die alleen op de bestel-bevestigingspagina geladen worden. Plak hier de complete code inclusief script tags.',
                'Google Maps API sleutel' => 'Google Maps API key, alleen nodig voor de oude checkout. Vraag de key aan in Google Cloud Console en zet de Places API aan.',
                'PostNL API sleutel' => 'PostNL API key voor het automatisch aanvullen van Nederlandse adressen in de nieuwe checkout. Aan te vragen via je PostNL zakelijke account.',
                'postcode.tech API sleutel' => 'API key van postcode.tech voor het aanvullen van adressen. Een gratis key is voldoende voor de meeste webshops.',
                'BCC e-mailadres' => 'Stuur een blinde kopie van elke orderbevestiging naar dit adres. Handig voor je administratie of als achtervang.',
                'Forceer checkout pagina' => 'Aan betekent dat de klant vanuit de winkelwagen direct naar de checkout pagina gaat in plaats van de eenstaps variant. Gebruik dit als je een uitgebreide checkout pagina hebt ingericht.',
                'Valuta weergave' => 'Bepaalt hoe bedragen worden weergegeven (bijvoorbeeld 12,50 of 12.50 of met punt als duizendtalscheiding).',
                'Valutasymbool tonen' => 'Aan toont het euroteken (of een ander symbool) bij elke prijs. Uit toont alleen het bedrag.',
                'Eerste betaalmethode voorselecteren' => 'Aan zorgt dat de eerste betaalmethode in de lijst standaard al is aangevinkt. Dat kan de checkout sneller maken, maar zet de populairste methode bovenaan.',
                'Eerste verzendmethode voorselecteren' => 'Idem voor verzendmethodes. Handig als er een duidelijke standaard is, bijvoorbeeld bezorging in Nederland.',
            ],
            tips: [
                'Test je checkout zelf met een echte bestelling op een testbetaling, zo zie je precies wat klanten doorlopen.',
                'Hoe minder verplichte velden, hoe hoger je conversie. Vraag alleen wat je echt nodig hebt.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\Settings\DefaultEcommerceSettingsPage::class,
            title: 'Google Merchant Center en Google Ads instellingen',
            intro: 'Koppel je webshop aan Google Merchant Center om producten te tonen in Google Shopping en om Google klantbeoordelingen te verzamelen, en meet aankopen als Google Ads-conversie. Deze instellingen kun je per site instellen.',
            sections: [
                [
                    'heading' => 'Wat kun je hier instellen?',
                    'body' => <<<MARKDOWN
Op deze pagina koppel je de basis-integratie met Google Merchant Center:

- **Merchant Center ID**: het nummer van jouw account, nodig om de juiste winkel te identificeren.
- **Klantbeoordelingen survey**: Google stuurt klanten na een bestelling automatisch een uitnodiging om je winkel te beoordelen.
- **Klantbeoordelingen badge**: het bekende sterren-keurmerk dat je op je website kunt tonen zodra je voldoende reviews hebt verzameld.

Je hebt zelf een actief Google Merchant Center account nodig en moet daar de productfeed en het programma voor klantbeoordelingen aanzetten.
MARKDOWN,
                ],
                [
                    'heading' => 'Google Ads-conversie',
                    'body' => <<<MARKDOWN
Vul je een conversie-ID en een conversielabel in, dan meet de bedankpagina elke betaalde bestelling als Google Ads-aankoop, met het orderbedrag en het ordernummer als transactie-ID. Dat gebeurt maar één keer per bestelling, ook als de klant de pagina herlaadt, en alleen met marketingtoestemming van de bezoeker.

Het werkt ook als de site alleen Google Tag Manager gebruikt: de Google-tag voor het Ads-ID wordt dan zelf geladen. Heb je in Tag Manager al een eigen Google Ads-aankooptag, haal die dan weg of laat hem staan; door het gedeelde transactie-ID telt Google Ads een aankoop maar één keer.

Met enhanced conversions gaan e-mail, telefoon en adres van de bestelling gehasht mee, zodat Google meer aankopen aan een klik kan koppelen. Zet enhanced conversions ook aan bij de conversieactie in Google Ads, met de Google-tag als methode.
MARKDOWN,
                ],
            ],
            fields: [
                'Merchant Center ID' => 'Het ID van jouw Google Merchant Center account. Te vinden bovenaan in Merchant Center, vaak een nummer van 8 tot 10 cijfers.',
                'Klantbeoordelingen survey' => 'Aan zorgt dat klanten na een bestelling automatisch een mail krijgen van Google met het verzoek om de winkel te beoordelen. Activeer eerst het programma in Merchant Center.',
                'Klantbeoordelingen badge' => 'Aan toont de Google klantbeoordelingen badge op je website zodra je genoeg reviews hebt verzameld (Google hanteert een minimum aantal).',
                'Google Ads conversie-ID' => 'Begint met AW-, gevolgd door cijfers. Te vinden in Google Ads bij Doelen, Conversies, de aankoopactie, Tag instellen. Leeg betekent uit.',
                'Google Ads conversielabel voor aankopen' => 'Het deel na de schuine streep in send_to (AW-123456789/dit-deel). Zonder label wordt er niets gemeten.',
                'Enhanced conversions aanzetten' => 'Stuurt gehashte klantgegevens van de bestelling mee voor een betere koppeling aan advertentieklikken.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\Settings\InvoiceSettingsPage::class,
            title: 'Factuurnummers instellingen',
            intro: 'Bepaal hoe factuurnummers worden opgebouwd voor deze site. Je kunt kiezen tussen oplopende nummers (vereist door de Nederlandse Belastingdienst voor de meeste situaties) of willekeurige IDs. Per site instelbaar.',
            sections: [
                [
                    'heading' => 'Wat kun je hier instellen?',
                    'body' => <<<MARKDOWN
Een factuurnummer bestaat uit drie onderdelen:

- **Voorvoegsel**: een vast stukje tekst aan het begin, bijvoorbeeld het jaar of een afkorting van je bedrijf.
- **Het nummer zelf**: oplopend (1, 2, 3, ...) of willekeurig (gebaseerd op een patroon).
- **Achtervoegsel**: een vast stukje tekst aan het einde.

Een factuur kan er bijvoorbeeld uitzien als `2026-00123-NL` waarbij `2026-` het voorvoegsel is, `00123` het oplopende nummer en `-NL` het achtervoegsel.
MARKDOWN,
                ],
                [
                    'heading' => 'Oplopend of willekeurig?',
                    'body' => <<<MARKDOWN
Voor de Nederlandse Belastingdienst moeten facturen in principe een doorlopende, opvolgende reeks vormen. Kies daarom in de meeste gevallen voor oplopende nummers.

Willekeurige IDs zijn alleen handig in specifieke situaties, bijvoorbeeld als je facturatie via een ander systeem regelt en alleen unieke kenmerken nodig hebt. Overleg in dat geval met je boekhouder of accountant.
MARKDOWN,
                ],
            ],
            fields: [
                'Willekeurig factuurnummer' => 'Aan zorgt dat factuurnummers willekeurig worden opgebouwd op basis van een patroon. Uit gebruikt een oplopende reeks, wat in de meeste gevallen verplicht is voor de boekhouding.',
                'Willekeurig patroon' => 'Patroon voor willekeurige factuurnummers. Een sterretje (*) wordt vervangen door een willekeurig teken. Bijvoorbeeld `INV-****` levert nummers als `INV-A3K9` op.',
                'Huidig factuurnummer' => 'Het huidige factuurnummer van waaruit verder geteld wordt. Pas dit alleen aan als je weet wat je doet, want bestaande facturen kunnen niet hetzelfde nummer hebben.',
                'Voorvoegsel' => 'Vast stukje tekst aan het begin van het factuurnummer, maximaal 5 tekens. Veel gebruikt: het jaartal of een afkorting.',
                'Achtervoegsel' => 'Vast stukje tekst aan het einde van het factuurnummer, maximaal 5 tekens.',
            ],
            tips: [
                'Overleg met je boekhouder voordat je halverwege een boekjaar de nummering aanpast.',
                'Een voorvoegsel met het jaartal (zoals `2026-`) maakt het terugzoeken van facturen makkelijker.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\Settings\OrderAddOnSettingsPage::class,
            title: '',
            intro: 'Laat klanten na een betaalde webshopbestelling nog iets toevoegen dat zonder verzendkosten in dezelfde doos meegaat. Per site instelbaar.',
            sections: [
                [
                    'heading' => 'Hoe werkt bijbestellen?',
                    'body' => 'Na een betaalde webshopbestelling (niet via een marktplaats of de kassa, niet ophalen, niet alleen digitaal) krijgt de klant een aanbod om nog iets toe te voegen. Dat aanbod staat op de gekozen plekken: de bedankpagina, de orderbevestiging, een losse herinneringsmail en de ordertracker of het account. De bijbestelling is een gewone order met een eigen factuur, maar zonder verzendkosten. Zodra die betaald is wordt hij stil op afgehandeld gezet: geen eigen verzendlabel, geen statusmail. De producten staan bij de eerste order (banner, pakbon), zodat ze samen worden ingepakt, en de track & trace van de eerste order wordt overgenomen. Het aanbod sluit zodra de eerste order niet meer in een van de gekozen statussen staat of de ingestelde tijd voorbij is. Komt een betaling binnen nadat de eerste order al verder is, of wordt de eerste order geannuleerd, dan gaat de bijbestelling los de deur uit en krijg je een melding.',
                ],
            ],
            fields: [
                'Bijbestellen aan' => 'Uit: geen aanbod en geen mail meer. Al verstuurde links tonen dat het aanbod gesloten is; lopende bijbestellingen gaan gewoon mee.',
                'Statussen' => 'Zolang de eerste order in een van deze fulfillment statussen staat, kan er nog worden bijbesteld. Meestal alleen "Niet afgehandeld".',
                'Uren na betaling' => 'Hoe lang na betaling het aanbod hoogstens open blijft. 0 = geen limiet, dan sluit alleen de status het aanbod.',
                'Herinneringsmail' => 'Hoeveel minuten na betaling de herinneringsmail gaat (minimaal 5), alleen als het aanbod dan nog open is en er niets is bijbesteld. Per e-mailadres hoogstens één mail per ingesteld aantal dagen.',
                'Aanbod tonen op' => 'Op welke plekken de klant het aanbod ziet.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\Settings\OrderCancelSettingsPage::class,
            title: '',
            intro: 'Bepaal naar welke fulfillment status een bestelling automatisch wordt gezet zodra die wordt geannuleerd. Per site instelbaar.',
            sections: [
                [
                    'heading' => 'Wat kun je hier instellen?',
                    'body' => 'Wanneer een bestelling wordt geannuleerd (door de klant of door jou) moet duidelijk zijn welke fulfillment status de bestelling daarna krijgt. Die status bepaalt onder andere of er nog mails worden verstuurd, of de voorraad wordt teruggeboekt en hoe de bestelling in overzichten verschijnt. Kies hier de status die het beste past bij jouw werkwijze, bijvoorbeeld "Geannuleerd" of "Terugbetaald".',
                ],
            ],
            fields: [
                'Status bij annulering' => 'De fulfillment status waar een bestelling automatisch naartoe gaat zodra die wordt geannuleerd. Zorg dat de gekozen status bestaat in je lijst met fulfillment statussen.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\Settings\OrderSettingsPage::class,
            title: '',
            intro: 'Beheer hoe bestellingen worden binnengehaald, geprint, gemeld en bevestigd aan klanten. Deze pagina bundelt vier onderwerpen: koppelingen met externe verkoopkanalen, printers voor facturen en paklijsten, interne notificatie e-mails per site en mails die klanten ontvangen wanneer hun bestelling van fulfillment status verandert. De notificatie e-mails zijn per site instelbaar en de status-mails zijn per taal te vertalen.',
            sections: [
                [
                    'heading' => 'Wat kun je hier instellen?',
                    'body' => <<<MARKDOWN
De pagina is opgedeeld in vier blokken:

- **Order APIs**: koppelingen met externe verkoopkanalen zoals Bol.com en Channable. Per koppeling voeg je een rij toe met de juiste gegevens.
- **Printers**: configureer de printers voor facturen en paklijsten. Je kunt voor beide een eigen printer kiezen.
- **Notificatie e-mails per site**: bepaal welke interne mailadressen een melding krijgen bij nieuwe bestellingen, lage voorraad of als BCC op alle bestelmails.
- **Fulfillment status mails**: voor elke fulfillment status (zoals "In behandeling", "Verzonden", "Bezorgd") kun je een aparte e-mail aan de klant aanzetten, met een eigen onderwerp en inhoud per taal.
MARKDOWN,
                ],
                [
                    'heading' => 'Printers koppelen',
                    'body' => <<<MARKDOWN
Voor zowel de factuurprinter als de paklijstprinter kies je een verbindingstype:

- **CUPS**: voor printers die via een Linux/Mac CUPS server beschikbaar zijn. Vul de printernaam in zoals die in CUPS bekend staat.
- **Netwerk**: een netwerkprinter die direct op een IP adres aanspreekbaar is. Vul het IP adres of de hostnaam in.
- **Windows**: voor een printer op een Windows server. Vul de gedeelde naam van de printer in.

Laat de instelling leeg als je niet automatisch wilt printen.
MARKDOWN,
                ],
                [
                    'heading' => 'Mails bij wisseling van fulfillment status',
                    'body' => <<<MARKDOWN
Voor elke fulfillment status kun je apart bepalen of er een mail naar de klant gaat. Dat is handig om je klant op de hoogte te houden zonder dat je elke wijziging zelf hoeft te communiceren. Per status leg je vast:

- Of de mail uberhaupt verstuurd wordt (toggle).
- Het onderwerp van de mail.
- De inhoud van de mail (rich text editor).

Omdat je site meertalig kan zijn, voer je deze waarden per taal in. Vergeet niet beide talen te vullen, anders krijgen klanten in een andere taal een lege mail.
MARKDOWN,
                ],
            ],
            fields: [
                'Order API koppelingen' => 'Voeg per externe verkoopkanaal (Bol.com, Channable en dergelijke) een rij toe met de bijbehorende API gegevens. Het soort velden hangt af van de gekozen integratie.',
                'Factuurprinter verbinding' => 'Manier waarop de factuurprinter wordt aangesproken. Kies CUPS voor Linux/Mac printservers, Netwerk voor printers met een eigen IP en Windows voor gedeelde Windows printers.',
                'Factuurprinter naam' => 'De naam, het IP adres of de share van de printer, afhankelijk van het gekozen verbindingstype. Verplicht zodra je een type kiest.',
                'Paklijstprinter verbinding' => 'Verbindingstype voor de paklijstprinter. Werkt op dezelfde manier als de factuurprinter en mag een andere printer zijn.',
                'Paklijstprinter naam' => 'De naam, het IP adres of de share van de paklijstprinter.',
                'Orderbevestiging e-mails' => 'E-mailadressen die een interne kopie krijgen van iedere bestelbevestiging voor deze site. Druk op Enter na elk adres om meerdere te kunnen toevoegen.',
                'Lage voorraad e-mails' => 'E-mailadressen die een melding krijgen zodra een product onder de minimum voorraad zakt. Handig voor inkoop of magazijn.',
                'BCC orderbevestigingen' => 'E-mailadressen die als BCC op alle bestelmails worden meegestuurd. Gebruik dit als je een centrale archiefmailbox hebt.',
                'Fulfillment mail actief' => 'Schakel deze fulfillment status mail in of uit. Per status en per taal kun je een eigen instelling kiezen, dus vergeet niet alle talen te controleren.',
                'Fulfillment mail onderwerp' => 'Onderwerp van de mail die de klant krijgt zodra de bestelling deze status bereikt. Houd het kort en duidelijk, bijvoorbeeld "Je bestelling is verzonden".',
                'Fulfillment mail inhoud' => 'Inhoud van de status-mail. Schrijf hier de boodschap die de klant moet zien. Je kunt opmaak, afbeeldingen en links gebruiken via de editor. Vul deze ook in voor iedere taal die je site ondersteunt.',
            ],
            tips: [
                'Test elke status-mail door zelf een testbestelling door de fulfillment heen te schuiven.',
                'Houd de inhoud van status-mails kort en informatief, klanten lezen ze snel diagonaal.',
                'Zet voor de printers altijd eerst handmatig een testprint klaar voordat je live gaat.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\Settings\POSSettingsPage::class,
            title: '',
            intro: 'Stel het kassasysteem in voor verkoop in een fysieke winkel. Je bepaalt of de kassa actief is, welke bonnenprinter wordt gebruikt en hoe het kasboek wordt bijgehouden.',
            sections: [
                [
                    'heading' => 'Wat kun je hier instellen?',
                    'body' => <<<MARKDOWN
De kassapagina bundelt drie onderwerpen:

- **POS aan of uit**: de hoofdschakelaar die bepaalt of het kassagedeelte beschikbaar is in het admin paneel.
- **Bonnenprinter**: de printer waarop kassabonnen worden afgedrukt, met dezelfde verbindingsopties als de factuurprinter (CUPS, netwerk of Windows).
- **Kasboek**: of je het contante geld in de lade wilt bijhouden en met welk startbedrag.

De optie "automatisch printen" kun je gebruiken om bonnen meteen uit de printer te laten rollen, zowel voor verkopen via de kassa als voor bestellingen die daarbuiten binnenkomen.
MARKDOWN,
                ],
                [
                    'heading' => 'Wanneer gebruik je het kasboek?',
                    'body' => <<<MARKDOWN
Een kasboek is alleen relevant als je daadwerkelijk contant geld aanneemt in een fysieke winkel. Het kasboek houdt bij hoeveel contant geld er in de lade zit, hoeveel erbij komt door verkopen en hoeveel eruit gaat door bijvoorbeeld wisselgeld of afstortingen.

Werk je alleen met pin en online betalingen? Dan kun je het kasboek uit laten staan.
MARKDOWN,
                ],
            ],
            fields: [
                'POS actief' => 'Hoofdschakelaar voor de kassa-functionaliteit. Uit verbergt het hele kassagedeelte in het admin paneel.',
                'Bonnenprinter verbinding' => 'Verbindingstype voor de bonnenprinter. CUPS voor Linux/Mac, Netwerk voor een printer met eigen IP en Windows voor een gedeelde Windows printer.',
                'Bonnenprinter naam' => 'De naam, het IP adres of de share van de bonnenprinter, afhankelijk van het gekozen verbindingstype.',
                'Kassalade aanwezig' => 'Aan als je een fysieke kassalade hebt waarin contant geld zit. Hiermee komen extra opties zoals het kasboek beschikbaar.',
                'Kasboek bijhouden' => 'Aan zorgt dat alle contante mutaties (verkopen, wisselgeld, afstortingen) automatisch in het kasboek worden bijgehouden.',
                'Startbedrag kassa' => 'Het startbedrag in euro dat aan het begin van de dag in de kassalade zit. Wordt gebruikt als beginsaldo van het kasboek.',
                'Automatisch bon printen (POS)' => 'Aan zorgt dat na elke verkoop via de kassa direct een bon wordt afgedrukt. Uit laat je de bon handmatig printen of overslaan.',
                'Automatisch bon printen (andere bestellingen)' => 'Aan print ook automatisch een bon voor bestellingen die niet via de kassa binnenkomen, bijvoorbeeld online bestellingen die je in de winkel verwerkt.',
            ],
            tips: [
                'Test de bonnenprinter eerst met een proefverkoop voordat je live gaat in de winkel.',
                'Begin elke werkdag met het juiste startbedrag in de kassalade om verschillen in het kasboek te voorkomen.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\Settings\ProductSettingsPage::class,
            title: '',
            intro: 'Bepaal hoe producten worden getoond, gesorteerd en gefilterd in je webshop. Ook welke pagina dient als winkelwagen, checkout of orderoverzicht stel je hier in. Per site configureerbaar.',
            sections: [
                [
                    'heading' => 'Wat kun je hier instellen?',
                    'body' => <<<MARKDOWN
De pagina is opgedeeld in een paar groepen:

- **Toevoegen aan winkelwagen**: bepaal wat er gebeurt nadat een klant op "in winkelwagen" klikt.
- **Sortering en filters**: kies de standaard sortering op productoverzichten en hoe filterwaarden worden geordend.
- **Variaties**: stel in hoe productvariaties (zoals maat en kleur) zich gedragen.
- **Pagina koppelingen**: koppel de juiste content pagina aan functies zoals winkelwagen, checkout en orderbevestiging.
- **Voorraad en categorieen**: extra opties voor voorraadweergave en categoriepagina\'s.
MARKDOWN,
                ],
            ],
            fields: [
                'Redirect na in winkelwagen' => 'Wat er gebeurt na het toevoegen aan de winkelwagen. `same` blijft op dezelfde pagina, `cart` stuurt naar de winkelwagen en `checkout` direct naar afrekenen.',
                'Sortering filter opties' => 'Volgorde van filterwaarden in de zijbalk. `order` gebruikt de handmatig ingestelde volgorde, `name` sorteert alfabetisch.',
                'Datum in toekomst verplicht' => 'Bepaalt of de "weer op voorraad vanaf" datum in de toekomst moet liggen om getoond te worden. Voorkomt dat verlopen data per ongeluk zichtbaar blijven.',
                'Standaard sortering producten' => 'Standaard sortering op productoverzichten: prijs, aantal verkopen, voorraad, aanmaakdatum, handmatige volgorde of via productgroepen.',
                'Richting productsortering' => 'Richting van de standaardsortering. DESC is van hoog naar laag (of nieuw naar oud), ASC is van laag naar hoog.',
                'Standaard sortering categorieen' => 'Standaard sortering binnen een categoriepagina. Kan afwijken van de algemene productoverzichten.',
                'Richting categoriesortering' => 'Richting van de sortering binnen categoriepagina\'s.',
                'Producten per pagina' => 'Aantal producten dat per pagina wordt getoond op overzichten. Gangbare waardes liggen tussen 12 en 48.',
                'Producten overzicht pagina' => 'Welke pagina dient als algemeen productoverzicht. Wordt gebruikt voor links naar "alle producten".',
                'Winkelwagen pagina' => 'De pagina die als winkelwagen fungeert. Hier komt de klant terecht na het toevoegen van een product (afhankelijk van de redirect instelling).',
                'Afreken pagina' => 'De pagina waar de klant afrekent.',
                'Bestellingen overzicht pagina' => 'De pagina met het overzicht van eerdere bestellingen van de ingelogde klant.',
                'Bestelling detail pagina' => 'De pagina die een individuele bestelling toont, zoals de orderbevestiging direct na betaling.',
                'Livewire variatie stijl' => 'Aan gebruikt een eenvoudige Livewire variant van de variatieselector. Let op: dit vereist een specifieke implementatie in je theme. Laat uit als je niet zeker weet of je theme dit ondersteunt.',
                'Redirect bij variatie wijzig' => 'Aan stuurt de klant automatisch naar de juiste URL zodra hij een andere variatie kiest, zodat de URL altijd het juiste product weergeeft.',
                'Categorie index actief' => 'Aan zorgt dat er een overzichtspagina van alle categorieen beschikbaar is, met links naar de losse categoriepagina\'s.',
                'Groep vullen met eerste product' => 'Aan vult een productgroep automatisch met het eerste onderliggende product als de groep zelf wordt geopend, zodat de klant niet eerst een variant hoeft te kiezen.',
                'Bundel product afbeeldingen' => 'Aan toont op een bundelproduct ook de afbeeldingen van de losse producten in de bundel, in plaats van alleen de bundel-afbeelding zelf.',
            ],
            tips: [
                'De juiste pagina koppelingen zijn cruciaal: een verkeerde verwijzing leidt tot 404 fouten in de checkout flow.',
                'Test de standaard sortering met een paar voorbeeldproducten om te zien hoe het er voor klanten uitziet.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\Settings\VATSettingsPage::class,
            title: '',
            intro: 'Bepaal of prijzen in de webshop inclusief of exclusief BTW worden getoond en berekend. Per site instelbaar, zodat je voor B2C en B2B sites een eigen keuze kunt maken.',
            sections: [
                [
                    'heading' => 'Wat kun je hier instellen?',
                    'body' => <<<MARKDOWN
Met deze instelling kies je per site hoe prijzen worden verwerkt:

- **Inclusief BTW**: de getoonde prijs bevat al de belasting. Tijdens het afrekenen wordt de BTW uit de prijs gehaald en apart vermeld.
- **Exclusief BTW**: de getoonde prijs is zonder belasting. BTW wordt tijdens het afrekenen bovenop de prijs berekend.

De meeste consumentenwebshops tonen prijzen inclusief BTW. B2B webshops tonen vaak exclusief BTW.
MARKDOWN,
                ],
                [
                    'heading' => 'Wanneer gebruik je dit?',
                    'body' => <<<MARKDOWN
Bepaal de keuze aan de hand van je doelgroep:

- Verkoop je vooral aan particulieren? Kies dan inclusief BTW. Dat is in Nederland verplicht voor consumentenprijzen.
- Verkoop je vooral aan zakelijke klanten met een geldig BTW nummer? Dan is exclusief BTW gebruikelijker, omdat de klant de BTW toch terugvordert.

Verander deze instelling niet halverwege een lopende periode. Dat veroorzaakt inconsistentie in historische bestellingen en kan tot vervelende vragen van de boekhouder leiden.
MARKDOWN,
                ],
            ],
            fields: [
                'Prijzen inclusief BTW' => 'Aan betekent dat alle prijzen in de webshop inclusief BTW zijn. Uit betekent dat BTW bovenop de prijs komt bij het afrekenen. Verander deze instelling niet halverwege een lopende periode, dat veroorzaakt inconsistentie in historische bestellingen.',
            ],
            tips: [
                'Voor een Nederlandse consumentenwebshop is inclusief BTW vrijwel altijd de juiste keuze.',
                'Overleg bij twijfel met je boekhouder voordat je de instelling aanpast.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\ProductExtraResource::class,
            title: 'Product extras',
            intro: 'Beheer herbruikbare extra opties die je aan producten kunt koppelen, zoals een geschenkverpakking, spoedlevering of verlengde garantie. Maak een extra een keer aan en koppel hem daarna aan zoveel producten, groepen of categorieen als je wilt.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Nieuwe extras aanmaken met een naam, prijs en eventuele afbeelding.
- Bepalen of een extra verplicht of optioneel is voor de klant.
- Meerdere waardes toevoegen binnen een extra (bijvoorbeeld verschillende verpakkingsformaten).
- Bestaande extras aanpassen, verbergen of verwijderen.
- De volgorde aanpassen door rijen te verslepen.
MARKDOWN,
                ],
                [
                    'heading' => 'Koppelen aan producten',
                    'body' => 'Een extra doet pas iets wanneer hij ergens aan hangt. Open de extra en kies aan welke producten, productgroepen of categorieen je hem wilt koppelen. Voor grote catalogi zijn er bulk acties: koppel in een klik aan alle producten, alle groepen of alle categorieen tegelijk.',
                ],
            ],
            tips: [
                'Gebruik duidelijke, korte namen. Klanten lezen de extras op de productpagina snel door.',
                'Zet een extra alleen op verplicht als het echt noodzakelijk is. Verplichte extras kunnen anders de conversie drukken.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\ProductFaqResource::class,
            title: 'Product FAQs',
            intro: 'Stel sets met veelgestelde vragen samen die je aan producten of categorieen koppelt. Zo krijgen klanten direct op de productpagina antwoord op vragen die anders tot twijfel of een supportticket leiden.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Een nieuwe set aanmaken met een eigen titel.
- Zoveel vraag-antwoord paren toevoegen als nodig binnen een set.
- De antwoorden opmaken met koppen, vet, lijstjes en links via de rich editor.
- Bestaande sets aanpassen of verwijderen.
- De volgorde van vragen binnen een set bepalen door ze te verslepen.
MARKDOWN,
                ],
                [
                    'heading' => 'FAQ sets koppelen',
                    'body' => 'Een FAQ set wordt pas getoond als je hem koppelt. Open een product of categorie en kies welke FAQ sets daar getoond moeten worden. Hang je een set aan een categorie, dan erven alle producten in die categorie diezelfde vragen automatisch.',
                ],
            ],
            tips: [
                'Maak generieke sets zoals "Verzending", "Retour" en "Onderhoud" zodat je ze op veel producten kunt hergebruiken.',
                'Houd antwoorden kort. Verwijs voor details naar een aparte pagina.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\ProductFilterOptionResource::class,
            title: 'Product filter opties',
            intro: 'Individuele waardes binnen een filter, zoals "Rood" en "Blauw" bij het filter Kleur, of "S", "M" en "L" bij Maat. De opties die hier bestaan verschijnen als aanvinkbare keuzes in de filterbalk op de productoverzichten.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => 'Filter opties beheer je meestal direct vanuit het bijbehorende filter, niet vanuit deze losse lijst. Vanuit de filter zelf voeg je nieuwe opties toe, bepaal je de volgorde en vul je extra velden in afhankelijk van het filtertype.',
                ],
                [
                    'heading' => 'Type-afhankelijke velden',
                    'body' => 'Welke velden je per optie invult hangt af van het type filter waarin de optie zit. Bij een gewoon tekst- of knopfilter is een naam genoeg. Bij een afbeeldingsfilter verschijnt automatisch een upload veld zodat je bijvoorbeeld een kleurstaal of materiaalfoto kunt toevoegen.',
                ],
            ],
            tips: [
                'Kies korte, duidelijke namen. "Rood" werkt beter dan "Rood gemeleerd uniseks".',
                'Zet vergelijkbare opties in een logische volgorde, bijvoorbeeld maten van klein naar groot.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\ProductFilterResource::class,
            title: 'Product filters',
            intro: 'Definieer de filters die bezoekers op de productoverzichten kunnen gebruiken, zoals Kleur, Maat, Merk of Opslagcapaciteit. Per filter bepaal je hoe het eruitziet en welke opties erin komen.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Nieuwe filters aanmaken met een naam die klanten zien.
- Het weergavetype kiezen: een dropdown, knoppen, kleurstalen of afbeeldingen.
- Bepalen of voorraad meegenomen wordt, zodat opties waarvoor niks op voorraad is automatisch verdwijnen.
- Bestaande filters aanpassen of verwijderen.
- De volgorde aanpassen zodat de voor jou belangrijkste filters bovenaan staan.
MARKDOWN,
                ],
                [
                    'heading' => 'Opties per filter beheren',
                    'body' => 'Elk filter heeft zijn eigen lijst met opties, te beheren via het tabblad aan de rechterkant van een filter. Daar voeg je de individuele waardes toe, zoals de verschillende kleuren bij een filter Kleur of maten bij een filter Maat.',
                ],
            ],
            tips: [
                'Kies per filter bewust een type. Knoppen werken goed voor maten, kleurstalen voor kleuren, een dropdown voor lange lijsten.',
                'Houd het aantal filters overzichtelijk. Te veel filters leidt klanten af in plaats van te helpen.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\ProductGroupResource::class,
            title: 'Product groepen',
            intro: 'Een productgroep bundelt variaties van hetzelfde product, bijvoorbeeld een shirt in meerdere maten en kleuren. De groep deelt de algemene informatie, categorieen, filters en kenmerken, terwijl elke variatie zijn eigen prijs, voorraad en SKU heeft.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Een nieuwe groep aanmaken met naam, beschrijving, categorieen en afbeeldingen.
- Kenmerken en filters instellen die voor alle variaties gelden.
- Variaties aan de groep koppelen of nieuwe aanmaken.
- Content toevoegen zoals rich text, FAQ sets en product tabs.
- Groepen aanpassen, dupliceren of verwijderen.
MARKDOWN,
                ],
                [
                    'heading' => 'Variaties automatisch aanmaken',
                    'body' => 'Bovenaan een groep staat de actie "Ontbrekende variaties aanmaken". Die bekijkt de filters die je op de groep hebt gezet (zoals Maat en Kleur) en maakt in een keer alle combinaties aan die nog niet bestaan. Een badge laat zien hoeveel combinaties er ontbreken. Combinaties die je nooit wilt verkopen vink je uit en sluit je met de schakelaar onderin uit; ze tellen dan niet meer mee. Via de knop "Uitgesloten variaties" zet je ze later weer terug.',
                ],
                [
                    'heading' => 'AI beschrijvingen',
                    'body' => 'Binnen een groep vind je een AI knop waarmee je een productbeschrijving automatisch laat genereren op basis van de titel, kenmerken en filters. Het resultaat kun je daarna vrij bewerken voordat je opslaat.',
                ],
            ],
            tips: [
                'Zet eerst de filters goed, dan pas variaties aanmaken. Zo klopt de combinatiematrix meteen.',
                'Houd beschrijving, FAQ en tabs op de groep. Dan blijft alles consistent tussen de variaties.',
                'Controleer AI gegenereerde teksten altijd op toon, feiten en doelgroep voordat je ze publiceert.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\ProductResource::class,
            title: 'Producten',
            intro: 'Het hart van je catalogus. Hier beheer je alle producten van je webshop, zowel zelfstandige items als variaties binnen een productgroep. Per product stel je prijs, voorraad, filters, kenmerken en content in.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Nieuwe producten aanmaken of bestaande bewerken.
- Prijs, kortingsprijs, SKU, barcode en voorraad beheren.
- Producten koppelen aan categorieen en filters.
- Afbeeldingen, beschrijvingen, FAQ en tabs toevoegen.
- Bundelproducten samenstellen uit meerdere losse producten.
- Producten zichtbaar of onzichtbaar maken in de winkel.
MARKDOWN,
                ],
                [
                    'heading' => 'Tabbladen in een product',
                    'body' => <<<MARKDOWN
Binnen een product zijn de instellingen verdeeld over tabbladen zodat je snel bij het juiste onderdeel bent:

- Algemeen: titel, beschrijving, afbeeldingen en categorieen.
- Voorraad: aantallen, waarschuwingen en backorder instellingen.
- Prijs en SKU: verkoopprijs, aanbiedingsprijs, kostprijs en codes.
- Filters: koppelingen met filter opties zoals kleur en maat.
- Kenmerken: technische specificaties en eigenschappen.
- Content: rich tekst, FAQ sets en product tabs.
MARKDOWN,
                ],
                [
                    'heading' => 'Snelle bewerkingen',
                    'body' => 'In de productlijst staat een snelle actie knop waarmee je prijs en voorraad direct in een klein pop-up venster kunt aanpassen, zonder het hele product te hoeven openen. Ideaal voor dagelijkse prijs- en voorraadupdates.',
                ],
            ],
            tips: [
                'Gebruik de snelle acties voor dagelijkse prijs- en voorraadupdates. Dat scheelt enorm veel klikken.',
                'Vul altijd duidelijke SKU codes in. Dat maakt bestellingen, pickprocessen en integraties met boekhouding veel makkelijker.',
                'Werk zoveel mogelijk met productgroepen bij producten met variaties, in plaats van losse producten per maat of kleur.',
                'Controleer AI teksten altijd voordat je publiceert.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\ProductTabResource::class,
            title: 'Product tabs',
            intro: 'Herbruikbare content tabs die op productpagina\'s verschijnen, zoals "Specificaties", "Onderhoud" of "In de doos". Maak een tab een keer aan en koppel hem aan zoveel producten of categorieen als je wilt.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Nieuwe tabs aanmaken met een titel en rijke inhoud.
- Inhoud opmaken met koppen, lijstjes, tabellen, links en afbeeldingen via de rich editor.
- Bestaande tabs aanpassen zodat de wijziging direct op alle gekoppelde producten doorwerkt.
- Tabs verwijderen wanneer ze niet meer gebruikt worden.
MARKDOWN,
                ],
                [
                    'heading' => 'Koppelen aan producten',
                    'body' => 'Een tab is pas zichtbaar als hij ergens gekoppeld is. Open de tab en kies aan welke producten of categorieen hij moet verschijnen. Is hij aan een categorie gekoppeld, dan erven alle producten in die categorie de tab automatisch.',
                ],
            ],
            tips: [
                'Maak generieke tabs zoals "Onderhoud", "Garantie" en "Specificaties" die je op veel producten kunt hergebruiken.',
                'Gebruik tabellen in de rich editor voor specificaties.',
                'Koppel tabs bij voorkeur aan categorieen in plaats van losse producten.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\ShippingClassResource::class,
            title: 'Verzendklassen',
            intro: 'Met verzendklassen reken je aanvullende verzendkosten voor producten die meer dan gemiddeld kosten om te versturen, bijvoorbeeld op basis van afmeting of gewicht. Per klasse stel je per verzendzone een eigen toeslag in.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Nieuwe klassen aanmaken met een eigen naam.
- Per actieve verzendzone een prijs instellen die bovenop de standaard verzendkosten komt.
- Bestaande klassen aanpassen of verwijderen.
- Klassen beschikbaar maken zodat je ze op producten kunt selecteren.
MARKDOWN,
                ],
                [
                    'heading' => 'Hoe klassen werken',
                    'body' => 'Wanneer je een verzendklasse aanmaakt verschijnen automatisch velden voor elke verzendzone die in je webshop bestaat. Tijdens de checkout pakt de webshop de klasse van elk product in de winkelwagen en telt de toeslag op bij de gekozen verzendmethode.',
                ],
            ],
            tips: [
                'Houd het aantal klassen beperkt. Drie of vier duidelijke categorieen werkt beter dan tien nauwelijks verschillende.',
                'Controleer je toeslagen regelmatig tegen de werkelijke verzendprijzen van je vervoerder.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\ShippingMethodResource::class,
            title: 'Verzendmethodes',
            intro: 'Verzendmethodes zijn de opties die klanten tijdens de checkout zien, zoals "Standaard verzending", "Express", "Afhalen in de winkel" of "Gratis vanaf 75 euro". Per methode bepaal je de kosten en onder welke voorwaarden hij getoond wordt.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Een naam en beschrijving invullen zoals klanten ze in de checkout zien.
- Kosten instellen: vast bedrag, variabel op basis van order of gewicht, of gratis vanaf een drempel.
- Minimum en maximum order waardes instellen om de methode alleen te tonen in de juiste range.
- Bepaalde producten uitsluiten waarbij de methode niet gebruikt mag worden.
- De methode actief of inactief maken.
MARKDOWN,
                ],
                [
                    'heading' => 'Waar het vandaan komt',
                    'body' => 'Verzendmethodes horen altijd bij een verzendzone. Je beheert ze daarom vanuit de zone zelf, waar ze onder elkaar gegroepeerd staan.',
                ],
            ],
            tips: [
                'Gebruik duidelijke namen die de klant meteen begrijpt. "Levering 1-2 werkdagen" werkt beter dan "Standaard".',
                'Zet een drempel voor gratis verzending, dat verhoogt vaak het gemiddelde orderbedrag.',
                'Sluit grote of zware producten uit bij bezorgopties die ze niet aankunnen.',
            ],
        );

        cms()->registerResourceDocs(
            resource: \Dashed\DashedEcommerceCore\Filament\Resources\ShippingZoneResource::class,
            title: 'Verzendzones',
            intro: 'Verzendzones verdelen de wereld in gebieden waar je op een eigen manier wilt verzenden en factureren. Per zone kies je welke landen erbij horen, welke BTW regels gelden, welke betaalmethodes uitgesloten zijn en welke verzendmethodes beschikbaar zijn.',
            sections: [
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Nieuwe zones aanmaken, bijvoorbeeld Nederland, Belgie, Europa en Rest van de wereld.
- Per zone de landen selecteren die erbij horen.
- BTW regels instellen die voor de landen in de zone gelden.
- Betaalmethodes verbieden die in die regio niet gebruikt moeten worden.
- Verzendmethodes toevoegen die bij de zone horen.
MARKDOWN,
                ],
                [
                    'heading' => 'OSS en BTW per land',
                    'body' => 'Voor verkopen binnen de EU ondersteunen verzendzones de One-Stop Shop regeling. Daarmee reken je het BTW tarief van het land van de koper in plaats van je eigen BTW tarief, zodra je boven de Europese drempel uitkomt. Per land in de zone kun je het juiste tarief instellen.',
                ],
            ],
            tips: [
                'Begin met een zone voor je thuisland en een voor de rest van je leveringsgebied.',
                'Zet OSS BTW tarieven goed zodra je actief in meerdere EU landen verkoopt.',
                'Verbied betaalmethodes per zone als bepaalde opties in een regio niet werken, zoals iDEAL buiten Nederland.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\Statistics\ActionsStatisticsPage::class,
            title: 'Winkelwagen acties statistieken',
            intro: 'Op deze pagina zie je hoe vaak klanten producten in hun winkelwagen leggen en er weer uithalen. Zo krijg je inzicht in twijfelmomenten tijdens het winkelen.',
            sections: [
                [
                    'heading' => 'Wat zie je hier?',
                    'body' => <<<MARKDOWN
- Een lijngrafiek die het aantal toegevoegde producten vergelijkt met het aantal verwijderde producten over de gekozen periode.
- Statistiek-kaarten met de totale aantallen en gemiddelden per dag.
- Een tabel met de producten die het vaakst worden toegevoegd aan de winkelwagen.
- Een tabel met de producten die het vaakst weer uit de winkelwagen verdwijnen.
MARKDOWN,
                ],
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => 'Kies een datumbereik om de trends over die periode te bekijken. De grafiek en tabellen worden automatisch bijgewerkt zodra je de datums aanpast.',
                ],
            ],
            fields: [
                'Startdatum' => 'Het begin van de periode waarover je de winkelwagen acties wil bekijken.',
                'Einddatum' => 'Het einde van de periode waarover je de winkelwagen acties wil bekijken.',
            ],
            tips: [
                'Als een product vaak wordt toegevoegd maar ook vaak weer verwijderd, kan dat wijzen op onduidelijke prijzen, verzendkosten die laat zichtbaar worden of twijfel over de productinformatie.',
                'Vergelijk een rustige week met een actieweek om te zien of kortingen daadwerkelijk meer producten in de winkelwagen krijgen.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\Statistics\DiscountStatisticsPage::class,
            title: 'Korting statistieken',
            intro: 'Op deze pagina zie je hoe goed je kortingscodes presteren. Zo weet je welke acties omzet opleveren en hoeveel korting je in totaal weggeeft.',
            sections: [
                [
                    'heading' => 'Wat zie je hier?',
                    'body' => <<<MARKDOWN
- Een lijngrafiek met het totale kortingsbedrag per dag binnen de gekozen periode.
- Statistiek-kaarten met het aantal bestellingen met korting, de totale omzet, het totaal aan gegeven korting, de gemiddelde korting per bestelling en het aantal verkochte producten.
- Een tabel met alle bestellingen waarop een kortingscode is gebruikt.
MARKDOWN,
                ],
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => 'Kies eerst een periode. Filter daarna op een specifieke kortingscode als je maar een actie wil bekijken, of laat het leeg om alle codes samen te zien. Met de order status kun je bijvoorbeeld alleen betaalde bestellingen meenemen.',
                ],
            ],
            fields: [
                'Periode' => 'Het datumbereik waarover de kortingen worden berekend.',
                'Kortingscode' => 'Kies een specifieke kortingscode, of laat leeg om alle codes samen te analyseren.',
                'Order status' => 'Bepaal welke bestellingen worden meegeteld, bijvoorbeeld alleen betaalde of alleen verzonden bestellingen.',
            ],
            tips: [
                'Vergelijk de totale omzet van bestellingen met korting met het bedrag aan gegeven korting om te zien of een actie rendabel was.',
                'Een hoge gemiddelde korting per bestelling kan betekenen dat de code vooral door grote klanten wordt gebruikt.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\Statistics\PaymentMethodStatisticsPage::class,
            title: 'Betaalmethode statistieken',
            intro: 'Op deze pagina zie je per betaalmethode hoe vaak er geprobeerd, betaald en afgehaakt wordt. Zo zie je waar klanten vastlopen en wanneer een betaalprovider een slechte dag had.',
            sections: [
                [
                    'heading' => 'Wat telt als poging?',
                    'body' => <<<MARKDOWN
- Elke betaling die voor een bestelling gestart wordt is een poging, ook als de klant het daarna nog een keer probeert. Drie mislukte iDEAL-pogingen en daarna een geslaagde tellen dus als drie mislukt en een betaald.
- Terugbetalingen en verrekeningen tellen niet mee: dat is boekhouding, geen poging.
- Het slagingspercentage is betaald gedeeld door betaald plus mislukt. Een poging die nog open staat is nog niet afgelopen en telt daarom niet mee.
- Een poging telt op de datum waarop de betaling gestart is.
MARKDOWN,
                ],
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => 'Kies een periode en eventueel een herkomst, zoals de webshop of de kassa. Klik in de tabel op een aantal betaald of mislukt om de bestellingen erachter te openen.',
                ],
            ],
            fields: [
                'Periode' => 'Het datumbereik van de betaalpogingen.',
                'Herkomst' => 'Waar de bestelling vandaan komt. Leeg is alles.',
            ],
            tips: [
                'Een methode met veel open pogingen en weinig betaald kan betekenen dat klanten de betaalpagina verlaten zonder af te ronden.',
                'Zie je op een dag een piek in mislukte pogingen bij een methode, kijk dan bij je betaalprovider of er toen een storing was.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\Statistics\ProductGroupStatisticsPage::class,
            title: 'Product groep statistieken',
            intro: 'Op deze pagina zie je hoe hele productgroepen presteren in plaats van losse producten. Handig om te ontdekken welke categorieen het beste lopen.',
            sections: [
                [
                    'heading' => 'Wat zie je hier?',
                    'body' => <<<MARKDOWN
- Een lijngrafiek met het aantal verkochte producten per dag, opgeteld per groep.
- Statistiek-kaarten met totalen en gemiddelden over de gekozen periode.
- Een tabel met alle productgroepen, gesorteerd op aantal verkochte producten.
MARKDOWN,
                ],
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => 'Kies een periode om de verkopen over die tijd te bekijken. Met de taalfilter kijk je naar een specifieke taalversie van je shop. Gebruik het zoekveld om snel een bepaalde groep terug te vinden.',
                ],
            ],
            fields: [
                'Periode' => 'Het datumbereik waarover de verkopen per groep worden berekend.',
                'Taal' => 'Bekijk de cijfers voor een specifieke taal of voor alle talen samen.',
                'Zoeken op groepsnaam' => 'Filter de tabel snel op een deel van de naam van een productgroep.',
            ],
            tips: [
                'Groepen die achterblijven op de ranglijst verdienen soms extra aandacht op de homepage of in een nieuwsbrief.',
                'Door per taal te filteren zie je of bepaalde groepen beter aanslaan in een specifieke markt.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\Statistics\ProductStatisticsPage::class,
            title: 'Product statistieken',
            intro: 'Op deze pagina zie je hoeveel er per product verkocht wordt. Zo weet je direct welke producten goed lopen en welke wat extra aandacht kunnen gebruiken.',
            sections: [
                [
                    'heading' => 'Wat zie je hier?',
                    'body' => <<<MARKDOWN
- Een lijngrafiek met het aantal verkochte producten per dag binnen de gekozen periode.
- Statistiek-kaarten met totalen en gemiddelden.
- Een tabel met al je producten, gesorteerd op aantal verkochte eenheden.
MARKDOWN,
                ],
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => 'Kies een periode en eventueel een taal om in te zoomen op een specifieke markt. Met het zoekveld vind je snel een bepaald product terug in de tabel.',
                ],
            ],
            fields: [
                'Periode' => 'Het datumbereik waarover de verkopen per product worden berekend.',
                'Taal' => 'Bekijk de cijfers voor een specifieke taal of voor alle talen samen.',
                'Zoeken op productnaam' => 'Filter de tabel snel op een deel van de productnaam.',
            ],
            tips: [
                'Producten onderaan de lijst zijn kandidaten voor een actie, een betere productfoto of een uitgebreidere beschrijving.',
                'Vergelijk twee periodes om te zien of een product na een aanpassing beter of juist slechter verkoopt.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\Statistics\RevenueStatisticsPage::class,
            title: 'Omzet statistieken',
            intro: 'Op deze pagina vind je het meest uitgebreide overzicht van je omzet, kosten en bestellingen. Je kunt op veel manieren filteren om precies de cijfers te zien die je zoekt.',
            sections: [
                [
                    'heading' => 'Wat zie je hier?',
                    'body' => <<<MARKDOWN
- Een lijngrafiek met je omzet over de tijd, instelbaar per uur, dag, week, maand, kwartaal of jaar.
- Statistiek-kaarten met het aantal bestellingen, de totale omzet, betaalkosten, verzendkosten, gegeven kortingen, BTW en het gemiddelde bestelbedrag.
- Uitgebreide filters om in te zoomen op betaalmethode, status, retouren en de herkomst van bestellingen.
MARKDOWN,
                ],
                [
                    'heading' => 'Hoe gebruik je de filters?',
                    'body' => 'Begin met een periode preset zoals deze maand of vorige maand, of vul zelf een start- en einddatum in. Kies daarna de granulariteit waarmee de grafiek wordt getekend. Met de overige filters maak je de selectie steeds specifieker. De grafiek en kaarten worden automatisch bijgewerkt.',
                ],
            ],
            fields: [
                'Periode preset' => 'Snelle keuze tussen deze maand, vorige maand, dit jaar of een eigen datumbereik.',
                'Granulariteit' => 'Hoe gedetailleerd de grafiek is: per uur, dag, week, maand, kwartaal of jaar.',
                'Startdatum' => 'Het begin van de periode als je een eigen datumbereik kiest.',
                'Einddatum' => 'Het einde van de periode als je een eigen datumbereik kiest.',
                'Order status' => 'Beperk de cijfers tot bestellingen met een bepaalde status.',
                'Betaalmethode' => 'Bekijk alleen bestellingen die met een specifieke betaalmethode zijn afgerekend.',
                'Fulfillment status' => 'Filter op de verwerkingsstatus van een bestelling.',
                'Retour status' => 'Laat alleen bestellingen zien die geheel of gedeeltelijk zijn geretourneerd, of sluit retouren juist uit.',
                'Order herkomst' => 'Filter op waar de bestelling vandaan komt, bijvoorbeeld je eigen webshop of een marktplaats.',
            ],
            tips: [
                'Vergelijk maand op maand door eerst de huidige maand te bekijken en daarna de vorige maand te kiezen.',
                'Kies een kortere granulariteit zoals per uur om te zien op welk moment van de dag de meeste bestellingen binnenkomen.',
                'Door op betaalmethode te filteren zie je direct welke methode de meeste omzet oplevert en wat je aan transactiekosten kwijt bent.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\Exports\ExportInvoicesPage::class,
            title: 'Facturen exporteren',
            intro: 'Op deze pagina maak je in een keer een PDF aan met de facturen over een gekozen periode. Je ontvangt het bestand per e-mail zodra de export klaar is.',
            sections: [
                [
                    'heading' => 'Wat zie je hier?',
                    'body' => <<<MARKDOWN
- Een formulier waarin je de periode invult waarover je facturen wilt exporteren.
- Een keuze voor de modus: alle bestellingen samenvoegen op een overzichtsfactuur, of alle losse facturen onder elkaar in een PDF.
- Een knop om de export te starten en een bevestiging dat deze is ingepland.
MARKDOWN,
                ],
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => 'Vul een startdatum en einddatum in, kies de modus en klik op de knop om de export te starten. Grote exports worden op de achtergrond verwerkt en komen automatisch in je inbox terecht.',
                ],
            ],
            fields: [
                'Startdatum' => 'De eerste dag waarvan je de facturen wil meenemen in de export.',
                'Einddatum' => 'De laatste dag waarvan je de facturen wil meenemen in de export.',
                'Modus' => 'Kies of je alle bestellingen op een overzichtsfactuur wil, of dat je alle losse facturen samengevoegd in een PDF wil ontvangen.',
            ],
            tips: [
                'Voor je boekhouding is de losse facturen modus meestal het handigst, omdat elke factuur zijn eigen regels en nummers houdt.',
                'Controleer of het e-mailadres van je gebruikersaccount klopt, want daar wordt de export naartoe gestuurd.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\Exports\ExportOrdersPage::class,
            title: 'Bestellingen exporteren',
            intro: 'Op deze pagina zet je je bestellingen om naar een Excel bestand. Handig voor je boekhouding, voor analyses of om gegevens door te geven aan een collega.',
            sections: [
                [
                    'heading' => 'Wat zie je hier?',
                    'body' => <<<MARKDOWN
- Een formulier met een optionele startdatum en einddatum zodat je zelf bepaalt welke bestellingen er meegaan.
- Een keuze voor het type export: normaal, met een regel per bestelling, of per factuurregel, met een regel per product in de bestelling.
- Een knop om de export te starten.
MARKDOWN,
                ],
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => 'Laat de datums leeg om alle bestellingen mee te nemen, of vul een periode in om het overzicht kleiner te maken. Kies daarna het type dat past bij wat je wil doen en start de export.',
                ],
            ],
            fields: [
                'Startdatum' => 'Optioneel. De eerste dag waarvan bestellingen worden meegenomen. Leeg laten betekent vanaf het begin.',
                'Einddatum' => 'Optioneel. De laatste dag waarvan bestellingen worden meegenomen. Leeg laten betekent tot en met vandaag.',
                'Type' => 'Kies Normaal voor een regel per bestelling, of Per factuurregel voor een regel per besteld product.',
            ],
            tips: [
                'De optie Per factuurregel is ideaal als je wil analyseren welke producten samen in een bestelling worden gekocht.',
                'De normale export is het handigst voor een snel overzicht van omzet en klantgegevens.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\Exports\ExportProductsPage::class,
            title: 'Producten exporteren',
            intro: 'Op deze pagina exporteer je je productcatalogus naar een Excel bestand. Handig om voorraad te controleren of om in bulk prijzen aan te passen en terug te importeren.',
            sections: [
                [
                    'heading' => 'Wat zie je hier?',
                    'body' => <<<MARKDOWN
- Een schakelaar om te kiezen of je alleen openbare producten of ook niet zichtbare producten wil meenemen.
- Een knop om de export direct te starten.
MARKDOWN,
                ],
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => 'Zet de schakelaar aan als je alleen producten wil die zichtbaar zijn in je shop. Laat hem uit om echt alle producten te exporteren, inclusief concepten en verborgen items. Klik daarna op de knop om het bestand aan te maken.',
                ],
            ],
            fields: [
                'Alleen openbare producten' => 'Zet aan om alleen producten mee te nemen die op dit moment zichtbaar zijn in de shop. Laat uit voor de volledige catalogus.',
            ],
            tips: [
                'Gebruik deze export als uitgangspunt voor bulk prijsaanpassingen, pas de kolommen aan in Excel en importeer het bestand daarna terug.',
                'Voor een inventariscontrole is de volledige catalogus vaak nuttiger dan alleen de openbare producten.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\POS\POSPage::class,
            title: 'Kassa',
            intro: 'De kassa voor je fysieke winkel. Zoek producten, voeg ze toe aan de winkelwagen, pas kortingen toe en reken af met de klant.',
            sections: [
                [
                    'heading' => 'Wat zie je hier?',
                    'body' => <<<MARKDOWN
De kassa bestaat uit een paar vaste onderdelen die je tijdens het afrekenen gebruikt:

- **Productzoekbalk** om snel artikelen te vinden op naam, SKU of barcode.
- **Winkelwagen** met alle toegevoegde producten, aantallen en regelprijzen.
- **Kortingen sectie** waar je een kortingscode invoert of een nieuwe code aanmaakt.
- **Klantgegevens formulier** voor naam, adres en contactinformatie.
- **Actieknoppen** om als concept op te slaan, een concept te laden of door te gaan naar de betaling.
- **Fullscreen toggle** waarmee je de rest van het dashboard verbergt.
MARKDOWN,
                ],
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => <<<MARKDOWN
- Producten zoeken en toevoegen aan de winkelwagen.
- Aantallen aanpassen of losse regelprijzen overschrijven.
- Een kortingscode toepassen of ter plekke een nieuwe korting aanmaken.
- Klantgegevens invullen of een bestaande klant ophalen uit de database.
- De bestelling als concept opslaan zodat je er later op terug kunt komen.
- Een eerder opgeslagen concept weer openen en afronden.
- Doorgaan naar betaling om af te rekenen met pin, contant of een andere methode.
MARKDOWN,
                ],
            ],
            tips: [
                'Test de bonnenprinter aan het begin van de dag zodat je tijdens een drukke piek niet voor verrassingen komt te staan.',
                'Gebruik de fullscreen modus tijdens drukke momenten. Zo zie je alleen de kassa en raak je niet afgeleid door andere menu items.',
            ],
        );

        cms()->registerSettingsDocs(
            page: \Dashed\DashedEcommerceCore\Filament\Pages\POS\POSCustomerPage::class,
            title: 'Kassa klant scherm',
            intro: 'Een tweede scherm dat je naast de kassa plaatst zodat de klant tijdens het afrekenen mee kan kijken met de winkelwagen en het totaalbedrag.',
            sections: [
                [
                    'heading' => 'Wat zie je hier?',
                    'body' => 'Deze pagina is bedoeld als klantweergave bij de kassa. Je opent hem op een tweede beeldscherm of tablet dat naar de klant is gericht. De klant ziet de regels uit de winkelwagen en het lopende totaal meelopen terwijl jij afrekent. Let op: deze pagina is op dit moment beperkt geimplementeerd.',
                ],
                [
                    'heading' => 'Wat kun je hier doen?',
                    'body' => 'Dit scherm is puur bedoeld om te tonen. Je bedient het niet zelf tijdens het afrekenen, je gebruikt de gewone kassa daarvoor. Open deze pagina op het tweede scherm en laat hem daar openstaan.',
                ],
            ],
        );

        $this->app->booted(function () {
            $schedule = app(Schedule::class);
            // Oudere dashed-core zonder ScheduleSpread: de taken blijven op hun oude tijd.
            $spreadAt = fn (string $time, string $task): string => class_exists(\Dashed\DashedCore\Classes\ScheduleSpread::class) ? \Dashed\DashedCore\Classes\ScheduleSpread::at($time, $task) : $time;
            $spreadMinute = fn (string $task): int => class_exists(\Dashed\DashedCore\Classes\ScheduleSpread::class) ? \Dashed\DashedCore\Classes\ScheduleSpread::minute($task) : 0;
            // Tevredenheidsvraag na levering (dashed-core >= deze release).
            if (class_exists(\Dashed\DashedCore\Satisfaction\Satisfaction::class)) {
                $schedule->command(\Dashed\DashedEcommerceCore\Commands\SendDeliverySatisfactionCommand::class)
                    ->dailyAt($spreadAt('10:00', 'send-delivery-satisfaction'))
                    ->when(fn () => \Dashed\DashedEcommerceCore\Commands\SendDeliverySatisfactionCommand::hasWork())
                    ->withoutOverlapping();
            }
            $schedule->command(CheckPastDuePreorderDatesForProductsWithoutStockCommand::class)
                ->daily();
            $schedule->job(new \Dashed\DashedEcommerceCore\Jobs\StoreProductCompletenessJob())
                ->dailyAt('04:15')
                ->name('dashed:product-completeness');
            // Belgische straten en gemeentes: alleen als een site ze aan heeft, binnen een dag na aanzetten en daarna maandelijks.
            $schedule->command(\Dashed\DashedEcommerceCore\Commands\ImportBelgianAddressesCommand::class)
                ->dailyAt($spreadAt('04:35', 'import-belgian-addresses'))
                ->when(fn () => \Dashed\DashedEcommerceCore\Services\Address\BelgianAddresses::importDue())
                ->withoutOverlapping(120);
            $schedule->command(CancelOldOrders::class)
                ->everyFifteenMinutes()
                ->when(fn () => CancelOldOrders::hasWork())
                ->withoutOverlapping(60);
            $schedule->command(UpdateProductInformations::class)
                ->dailyAt($spreadAt('00:00', 'update-product-informations'))
                ->withoutOverlapping();
            $schedule->command(UpdateExpiredGlobalDiscountCodes::class)
                ->everyFiveMinutes()
                ->when(fn () => UpdateExpiredGlobalDiscountCodes::hasWork())
                ->withoutOverlapping();
            $schedule->command(ClearOldCarts::class)
                ->dailyAt($spreadAt('00:00', 'clear-old-carts'))
                ->withoutOverlapping();
            $schedule->command(\Dashed\DashedEcommerceCore\Commands\SendDailyBriefingCommand::class)
                ->dailyAt('08:00')
                ->withoutOverlapping();
            $schedule->command(\Dashed\DashedEcommerceCore\Commands\CheckLowStock::class)
                ->hourlyAt($spreadMinute('check-low-stock'))
                ->when(fn () => \Dashed\DashedEcommerceCore\Commands\CheckLowStock::hasWork())
                ->withoutOverlapping();
            $schedule->command(\Dashed\DashedEcommerceCore\Commands\NotifyBackInStockCommand::class)
                ->hourly()
                ->withoutOverlapping();
            $schedule->command(SendAbandonedCartEmails::class)
                ->everyFiveMinutes()
                ->when(fn () => SendAbandonedCartEmails::hasWork())
                ->withoutOverlapping();

            $schedule->command(\Dashed\DashedEcommerceCore\Commands\RequeueStalePrintJobsCommand::class)
                ->everyFiveMinutes()
                ->when(fn () => \Dashed\DashedEcommerceCore\Commands\RequeueStalePrintJobsCommand::hasWork())
                ->withoutOverlapping();

            $schedule->command(\Dashed\DashedEcommerceCore\Commands\SendOrderHandledFlowEmails::class)
                ->hourlyAt($spreadMinute('send-order-handled-flow-emails'))
                ->withoutOverlapping();

            $schedule->command(\Dashed\DashedEcommerceCore\Commands\RunTimeBasedAutomationRules::class)
                ->hourly()
                ->when(fn () => \Dashed\DashedEcommerceCore\Commands\RunTimeBasedAutomationRules::hasWork())
                ->withoutOverlapping();

            // Recommendation co-purchase precompute. Default 03:xx per site; allow
            // site-specific override via Customsetting on high-volume stores.
            $cron = (string) \Dashed\DashedCore\Models\Customsetting::get('recommendation_copurchase_recompute_cron', null, $spreadMinute('recommendations-rebuild').' 3 * * *');
            $schedule->command('dashed:recommendations:rebuild')
                ->cron($cron)
                ->withoutOverlapping();

            $schedule->job(new \Dashed\DashedEcommerceCore\Jobs\PrintQueue\SyncShippingLabelPrintJobsJob())
                ->everyMinute()
                ->when(fn () => \Dashed\DashedEcommerceCore\Jobs\PrintQueue\SyncShippingLabelPrintJobsJob::hasWork())
                ->withoutOverlapping()
                ->name('print-queue:sync-shipping-labels');

            $schedule->command(\Dashed\DashedEcommerceCore\Commands\PrintQueue\RetryFailedPrintJobsCommand::class)
                ->everyMinute()
                ->when(fn () => \Dashed\DashedEcommerceCore\Commands\PrintQueue\RetryFailedPrintJobsCommand::hasWork())
                ->withoutOverlapping();

            $schedule->command(\Dashed\DashedEcommerceCore\Commands\PrintQueue\PrinterHealthCheckCommand::class)
                ->everyFiveMinutes()
                ->when(fn () => \Dashed\DashedEcommerceCore\Commands\PrintQueue\PrinterHealthCheckCommand::hasWork());

            $schedule->command(\Dashed\DashedEcommerceCore\Commands\SendPaymentRemindersCommand::class)
                ->dailyAt('09:00')
                ->withoutOverlapping();

            // Bijbestellen: de herinneringsmail "Nog iets vergeten?" (alleen in productie; het commando zelf
            // weigert daarbuiten ook zonder --force).
            $schedule->command(\Dashed\DashedEcommerceCore\Commands\SendOrderAddOnRemindersCommand::class)
                ->everyFiveMinutes()
                ->when(fn () => app()->environment('production'))
                ->withoutOverlapping(10);

            // Omzetalarm: drie uur duidelijk minder betaalde bestellingen dan
            // normaal is meestal een kapotte checkout of betaalprovider.
            $schedule->command(\Dashed\DashedEcommerceCore\Commands\CheckRevenueAlarmCommand::class)
                ->everyThirtyMinutes()
                ->when(fn () => \Dashed\DashedEcommerceCore\Commands\CheckRevenueAlarmCommand::hasWork())
                ->withoutOverlapping();
            $schedule->command(\Dashed\DashedEcommerceCore\Commands\ExpireQuotesCommand::class)
                ->dailyAt('00:30')
                ->withoutOverlapping();
            $schedule->command(\Dashed\DashedEcommerceCore\Commands\SendQuoteRemindersCommand::class)
                ->dailyAt('09:00')
                ->withoutOverlapping();
            // Doelgroepen naar Meta: elke nacht het verschil, op zondag alles vervangen.
            // Het commando slaat sites over waar de koppeling uit staat.
            $schedule->command(\Dashed\DashedEcommerceCore\Commands\SyncMetaAudiencesCommand::class)
                ->dailyAt($spreadAt('04:15', 'meta-audiences'))
                ->withoutOverlapping();
            $schedule->command(\Dashed\DashedEcommerceCore\Commands\SyncMetaAudiencesCommand::class, ['--full'])
                ->weeklyOn(0, $spreadAt('05:15', 'meta-audiences-full'))
                ->withoutOverlapping();
            // Carrier-logboek: rows older than CarrierApiLog::RETENTION_DAYS (60) days go.
            $schedule->command('model:prune', ['--model' => [\Dashed\DashedEcommerceCore\Models\CarrierApiLog::class]])
                ->dailyAt($spreadAt('03:40', 'prune-carrier-api-logs'))
                ->name('dashed:prune-carrier-api-logs')
                ->withoutOverlapping();
        });

        // Register the v1 recommendation strategy stack. Each strategy is
        // resolved as a singleton from the container so DI just works.
        cms()->registerRecommendationStrategy(app(\Dashed\DashedEcommerceCore\Services\Recommendations\Strategies\FrequentlyBoughtTogetherStrategy::class));
        cms()->registerRecommendationStrategy(app(\Dashed\DashedEcommerceCore\Services\Recommendations\Strategies\CategoryAffinityStrategy::class));
        cms()->registerRecommendationStrategy(app(\Dashed\DashedEcommerceCore\Services\Recommendations\Strategies\CustomManualStrategy::class));
        cms()->registerRecommendationStrategy(app(\Dashed\DashedEcommerceCore\Services\Recommendations\Strategies\GapClosingStrategy::class));

        // Register de twee ingebouwde verlaten-wagen-triggers in het triggerregister.
        // Statisch, dus ook actief in tests; een pakket of app kan er zelf een bijzetten
        // (zie AbandonedCartTriggers).
        AbandonedCartTriggers::register(
            'cart_with_email',
            __('Verlaten winkelwagen (met email)'),
            __('Start flow wanneer een cart een emailadres krijgt en niet wordt afgerond.'),
            fn (AbandonedCartEmail $record) => ($cart = $record->cart()->with(['items.product'])->first()) ? new CartAbandonedSource($cart) : null,
        );
        AbandonedCartTriggers::register(
            'cancelled_order',
            __('Geannuleerde bestelling (niet betaald)'),
            __('Start flow wanneer een bestelling wordt geannuleerd zonder dat er ooit betaald is.'),
            fn (AbandonedCartEmail $record) => ($order = $record->cancelledOrder()->with(['orderProducts.product'])->first()) ? new CancelledOrderAbandonedSource($order) : null,
        );
        AbandonedCartTriggers::register(
            'wishlist',
            __('Verlanglijst met e-mailadres'),
            __('Start flow wanneer iemand met een bekend e-mailadres iets op zijn verlanglijst zet en daarna een tijd niets meer doet.'),
            fn (AbandonedCartEmail $record) => ($wishlist = $record->wishlist()->first()) ? new WishlistAbandonedSource($wishlist) : null,
        );

        // Elke wijziging aan een lijst met e-mailadres plant de reeks opnieuw.
        // Config-guard omdat afterCommit in tests niet beschermt (de test-
        // transactiemanager slaat de testtransactie over).
        WishlistHelper::afterChange(function (Wishlist $wishlist): void {
            if ($wishlist->email && config('dashed-ecommerce-core.wishlist_flows_enabled', true)) {
                ScheduleAbandonedCartEmailsForWishlistJob::dispatch($wishlist->id)->afterCommit();
            }
        });

        //Stats components
        Livewire::component('revenue-chart', RevenueChart::class);
        Livewire::component('revenue-cards', RevenueCards::class);
        Livewire::component('product-chart', ProductChart::class);
        Livewire::component('product-cards', ProductCards::class);
        Livewire::component('product-table', ProductTable::class);
        Livewire::component('product-group-chart', ProductGroupChart::class);
        Livewire::component('product-group-cards', ProductGroupCards::class);
        Livewire::component('product-group-table', ProductGroupTable::class);
        Livewire::component('discount-chart', DiscountChart::class);
        Livewire::component('discount-cards', DiscountCards::class);
        Livewire::component('discount-table', DiscountTable::class);
        Livewire::component('action-statistics-chart', ActionStatisticsChart::class);
        Livewire::component('action-statistics-cards', ActionStatisticsCards::class);
        Livewire::component('action-statistics-table', ActionStatisticsTable::class);

        // Resource header widgets
        Livewire::component('dashed.dashed-ecommerce-core.filament.resources.order-resource.widgets.order-unhandled-stat', OrderUnhandledStat::class);
        Livewire::component('dashed.dashed-ecommerce-core.filament.widgets.orders.order-outstanding-stats-widget', OrderOutstandingStatsWidget::class);
        Livewire::component('dashed.dashed-ecommerce-core.filament.widgets.orders.order-workflow-stats-widget', \Dashed\DashedEcommerceCore\Filament\Widgets\Orders\OrderWorkflowStatsWidget::class);
        Livewire::component('dashed.dashed-ecommerce-core.filament.widgets.revenue.alltime-revenue-stats', \Dashed\DashedEcommerceCore\Filament\Widgets\Revenue\AlltimeRevenueStats::class);
        Livewire::component('dashed.dashed-ecommerce-core.filament.widgets.aurora.kpi-row-widget', \Dashed\DashedEcommerceCore\Filament\Widgets\Aurora\KpiRowWidget::class);
        Livewire::component('dashed.dashed-ecommerce-core.filament.widgets.aurora.revenue-trend-chart', \Dashed\DashedEcommerceCore\Filament\Widgets\Aurora\RevenueTrendChart::class);
        Livewire::component('dashed.dashed-ecommerce-core.filament.widgets.aurora.sales-channels-widget', \Dashed\DashedEcommerceCore\Filament\Widgets\Aurora\SalesChannelsWidget::class);
        Livewire::component('dashed.dashed-ecommerce-core.filament.widgets.aurora.recent-orders-widget', \Dashed\DashedEcommerceCore\Filament\Widgets\Aurora\RecentOrdersWidget::class);
        Livewire::component('dashed.dashed-ecommerce-core.filament.resources.cart-resource.widgets.cart-active-stat', CartActiveStat::class);
        Livewire::component('dashed.dashed-ecommerce-core.filament.resources.product-resource.widgets.product-out-of-stock-stat', ProductOutOfStockStat::class);

        //Backend components
        Livewire::component('change-order-fulfillment-status', ChangeOrderFulfillmentStatus::class);
        Livewire::component('change-order-retour-status', ChangeOrderRetourStatus::class);
        Livewire::component('add-payment-to-order', AddPaymentToOrder::class);
        Livewire::component('cancel-order', CancelOrder::class);
        Livewire::component('send-order-to-fulfillment-companies', SendOrderToFulfillmentCompanies::class);
        Livewire::component('send-order-confirmation-to-email', SendOrderConfirmationToEmail::class);
        Livewire::component('create-order-log', CreateOrderLog::class);
        Livewire::component('order-shipping-information-list', ShippingInformationList::class);
        Livewire::component('order-payment-information-list', PaymentInformationList::class);
        Livewire::component('order-order-products-list', OrderProductsList::class);
        Livewire::component('order-payments-list', PaymentsList::class);
        Livewire::component('order-logs-list', LogsList::class);
        Livewire::component('order-abandonment-diagnosis-list', \Dashed\DashedEcommerceCore\Livewire\Orders\Infolists\OrderAbandonmentDiagnosisList::class);
        Livewire::component('order-customer-information-block-list', CustomerInformationBlockList::class);
        Livewire::component('order-attribution-information-list', AttributionInformationList::class);
        Livewire::component('order-view-statusses', ViewStatusses::class);
        Livewire::component('order-label-problem-banner', \Dashed\DashedEcommerceCore\Livewire\Orders\LabelProblemBanner::class);
        Livewire::component('order-carrier-api-logs', \Dashed\DashedEcommerceCore\Livewire\Orders\CarrierApiLogsList::class);
        Livewire::component('order-add-on-banner', \Dashed\DashedEcommerceCore\Livewire\Orders\OrderAddOnBanner::class);
        Livewire::component('order-presence-banner', \Dashed\DashedEcommerceCore\Livewire\Orders\OrderPresenceBanner::class);
        Livewire::component('order-create-track-and-trace', CreateTrackAndTrace::class);

        //Frontend components
        Livewire::component('cart.cart', Cart::class);
        Livewire::component('cart.cart-count', CartCount::class);
        Livewire::component('cart.add-to-cart', AddToCart::class);
        Livewire::component('cart.added-to-cart-popup', AddedToCart::class);
        Livewire::component('cart.cart-popup', CartPopup::class);
        // B5 T29 cutover REVERTED — legacy CartSuggestions houdt de
        // "bijna gratis verzending"-progress UI en is snel. De nieuwe
        // CartRecommendations component vertraagde de checkout en
        // verloor de layout. `cart.cart-suggestions` wijst weer naar
        // CartSuggestions; `cart-recommendations` blijft beschikbaar
        // voor expliciet gebruik maar zit niet meer in cart/checkout.
        Livewire::component('cart.cart-suggestions', \Dashed\DashedEcommerceCore\Livewire\Frontend\Cart\CartSuggestions::class);
        Livewire::component('cart-recommendations', \Dashed\DashedEcommerceCore\Livewire\Frontend\Cart\CartRecommendations::class);
        Livewire::component('cart.quick-add-product', \Dashed\DashedEcommerceCore\Livewire\Frontend\Cart\QuickAddProduct::class);
        Livewire::component('order-add-ons.suggestions', \Dashed\DashedEcommerceCore\Livewire\Frontend\OrderAddOns\Suggestions::class);
        Livewire::component('product-finder-quiz', \Dashed\DashedEcommerceCore\Livewire\Frontend\ProductFinder\ProductFinderQuiz::class);
        Livewire::component('order-withdrawal', \Dashed\DashedEcommerceCore\Livewire\Frontend\OrderWithdrawal::class);
        Livewire::component('order-return-thread', \Dashed\DashedEcommerceCore\Livewire\Frontend\OrderReturnThread::class);
        Livewire::component('checkout.checkout', Checkout::class);
        Livewire::component('checkout.proforma-checkout', \Dashed\DashedEcommerceCore\Livewire\Frontend\Checkout\ProformaCheckout::class);
        Livewire::component('categories.show-categories', ShowCategories::class);
        Livewire::component('products.show-products', ShowProducts::class);
        Livewire::component('products.show-product', ShowProduct::class);
        Livewire::component('products.stock-notification', StockNotification::class);
        Livewire::component('products.cross-sell-variant-picker', CrossSellVariantPicker::class);
        Livewire::component('products.searchbar', Searchbar::class);
        Livewire::component('account.orders', Orders::class);
        Livewire::component('wishlist.toggle', \Dashed\DashedEcommerceCore\Livewire\Frontend\Wishlist\WishlistToggle::class);
        Livewire::component('wishlist.count', \Dashed\DashedEcommerceCore\Livewire\Frontend\Wishlist\WishlistCount::class);
        Livewire::component('wishlist.wishlist', \Dashed\DashedEcommerceCore\Livewire\Frontend\Wishlist\WishlistPage::class);
        Livewire::component('orders.view-order', ViewOrder::class);
        Livewire::component('quotes.quote-page', \Dashed\DashedEcommerceCore\Livewire\Frontend\Quotes\QuotePage::class);

        Livewire::component(
            'dashed.dashed-ecommerce-core.filament.resources.abandoned-cart-flow-resource.relation-managers.flow-steps-relation-manager',
            FlowStepsRelationManager::class,
        );
        Livewire::component(
            'dashed.dashed-ecommerce-core.filament.resources.abandoned-cart-flow-resource.widgets.abandoned-cart-flow-stats',
            AbandonedCartFlowStats::class,
        );
        Livewire::component(
            'dashed.dashed-ecommerce-core.filament.resources.order-handled-flow-resource.widgets.order-handled-flow-stats',
            \Dashed\DashedEcommerceCore\Filament\Resources\OrderHandledFlowResource\Widgets\OrderHandledFlowStats::class,
        );
        Livewire::component(
            'dashed.dashed-ecommerce-core.filament.resources.order-handled-flow-resource.widgets.order-handled-flow-enrollments',
            \Dashed\DashedEcommerceCore\Filament\Resources\OrderHandledFlowResource\Widgets\OrderHandledFlowEnrollments::class,
        );
        Livewire::component(
            'dashed.dashed-ecommerce-core.filament.resources.giftcard-resource.widgets.giftcard-stats',
            \Dashed\DashedEcommerceCore\Filament\Resources\GiftcardResource\Widgets\GiftcardStats::class,
        );
        Livewire::component(
            'dashed.dashed-ecommerce-core.filament.widgets.product.product-open-orders-widget',
            \Dashed\DashedEcommerceCore\Filament\Widgets\Product\ProductOpenOrdersWidget::class,
        );
        Livewire::component(
            'dashed.dashed-ecommerce-core.filament.widgets.product.product-group-open-orders-widget',
            \Dashed\DashedEcommerceCore\Filament\Widgets\Product\ProductGroupOpenOrdersWidget::class,
        );

        //POS components
        Livewire::component('point-of-sale', POSPage::class);
        Livewire::component('customer-point-of-sale', POSCustomerPage::class);

        User::addDynamicRelation('orders', function (User $model) {
            return $model->hasMany(Order::class)
                ->whereIn('status', ['paid', 'waiting_for_confirmation', 'partially_paid'])
                ->orderBy('created_at', 'DESC');
        });

        User::addDynamicRelation('allOrders', function (User $model) {
            return $model->hasMany(Order::class)
                ->orderBy('created_at', 'DESC');
        });

        User::addDynamicRelation('lastOrder', function (User $model) {
            return $model->orders()->latest()->first();
        });

        User::addDynamicRelation('lastOrderFromAllOrders', function (User $model) {
            return $model->allOrders()->latest()->first();
        });

        //        $builderBlockClasses = [];
        //        if (config('dashed-ecommerce-core.registerDefaultBuilderBlocks', true)) {
        //            $builderBlockClasses[] = 'builderBlocks';
        //        }

        $builderBlockClasses[] = 'defaultPageBuilderBlocks';

        cms()->builder('builderBlockClasses', [
            self::class => $builderBlockClasses,
        ]);

        cms()->builder('createDefaultPages', [
            self::class => 'createDefaultPages',
        ]);

        cms()->builder('publishOnUpdate', [
            'dashed-ecommerce-core-config',
            'dashed-ecommerce-core-assets',
        ]);


        cms()->builder('blockDisabledForCache', [
            'orders-block',
            'cart-block',
            'checkout-block',
            'view-order-block',
            'all-products',
            'wishlist-block',
        ]);

        cms()->builder('plugins', [
            new DashedEcommerceCorePlugin(),
        ]);

        // Samenvatting-mails: registreer de e-commerce contributors
        // bij de centrale registry uit dashed-core. De builder-API
        // mergt automatisch met eerder geregistreerde contributors.
        cms()->builder('summaryContributors', [
            \Dashed\DashedEcommerceCore\Services\Summary\RevenueSummaryContributor::class,
            \Dashed\DashedEcommerceCore\Services\Summary\AbandonedCartSummaryContributor::class,
            \Dashed\DashedEcommerceCore\Services\Summary\OrderFlowSummaryContributor::class,
        ]);

        // Verkoopanalyse: de ingebouwde analyses aanmelden bij het register.
        // De builder-API mergt automatisch met eerder geregistreerde analyses,
        // zodat een ander pakket er zelf een kan toevoegen.
        cms()->builder('salesAnalyses', [
            \Dashed\DashedEcommerceCore\Support\Analysis\Analyses\KeyFiguresAnalysis::class,
            \Dashed\DashedEcommerceCore\Support\Analysis\Analyses\TopProductsAnalysis::class,
            \Dashed\DashedEcommerceCore\Support\Analysis\Analyses\MoversAnalysis::class,
            \Dashed\DashedEcommerceCore\Support\Analysis\Analyses\ProductGroupAnalysis::class,
            \Dashed\DashedEcommerceCore\Support\Analysis\Analyses\TimelineAnalysis::class,
            \Dashed\DashedEcommerceCore\Support\Analysis\Analyses\UnsoldStockAnalysis::class,
            \Dashed\DashedEcommerceCore\Support\Analysis\Analyses\ReorderAdviceAnalysis::class,
            \Dashed\DashedEcommerceCore\Support\Analysis\Analyses\ConcentrationAnalysis::class,
            \Dashed\DashedEcommerceCore\Support\Analysis\Analyses\VariantSpreadAnalysis::class,
        ]);

        // De productcategorieën op het hoogste niveau in /llms.txt (LlmsTxt in
        // dashed-core, vanaf de versie die de haak kent).
        if (class_exists(\Dashed\DashedCore\Classes\Seo\LlmsTxt::class)) {
            cms()->builder(\Dashed\DashedCore\Classes\Seo\LlmsTxt::BUILDER, [
                'productCategories' => function (string $siteId, string $locale, int $limit): ?array {
                    $llms = \Dashed\DashedCore\Classes\Seo\LlmsTxt::class;
                    $query = $llms::visibleQuery(ProductCategory::class, $siteId)->whereNull('parent_id');

                    $links = [];
                    foreach ($llms::ordered($query)->limit($limit * 2)->get() as $category) {
                        if ($link = $llms::link($category, $siteId, $locale)) {
                            $links[] = $link;
                        }

                        if (count($links) >= $limit) {
                            break;
                        }
                    }

                    return ['title' => __('Productcategorieën', [], $locale), 'links' => $links];
                },
            ]);
        }

        // Bestel-, winkelwagen- en downloadroutes horen niet in een zoekmachine.
        cms()->builder(\Dashed\DashedCore\Classes\RobotsTxtBuilder::BUILDER, [
            '/download-invoice/',
            '/download-packing-slip/',
            '/quote/',
            '/download-quote/',
            '/proforma/',
            '/pay/',
            '/return-status/',
            '/restore-cart',
            '/recover-order/',
            '/abandoned-cart/',
            '/add-to-cart/',
            '/update-to-cart/',
            '/remove-from-cart/',
            '/apply-discount-code',
            '/ecommerce/',
        ]);

        // Aurora: de nieuwe standaardindeling, bovenaan (negatieve sort). De
        // werkdagbanner (-50) en "Heeft aandacht nodig" (-25) komen uit dashed-core.
        // Alleen in de Aurora-indeling; classic houdt het oude dashboard.
        if ($auroraWidgets = static::auroraDashboardWidgets()) {
            cms()->builder('dashboardWidgets', $auroraWidgets);
        }

        cms()->builder('dashboardPriorities', \Dashed\DashedEcommerceCore\Classes\Dashboard\EcommercePriorities::sources());

        cms()->builder('dashboardWidgets', [
            'ec-outstanding-invoices' => ['widget' => \Dashed\DashedEcommerceCore\Filament\Widgets\Orders\OrderOutstandingStatsWidget::class,          'label' => 'Openstaande facturen',         'width' => 'full',      'sort' => 10],
            'ec-revenue' => ['widget' => \Dashed\DashedEcommerceCore\Filament\Widgets\Revenue\RevenueStats::class,                         'label' => 'Omzet',                        'width' => 'full',      'sort' => 15],
            'ec-alltime-revenue' => ['widget' => \Dashed\DashedEcommerceCore\Filament\Widgets\Revenue\AlltimeRevenueStats::class,                  'label' => 'Omzet (totaal)',               'width' => 'full',      'sort' => 20],
            'ec-cart-statistics' => ['widget' => \Dashed\DashedEcommerceCore\Filament\Widgets\Dashboard\CartStatistics::class,                     'label' => 'Winkelmand-statistieken',      'width' => 'full',      'sort' => 25],
            'ec-soldout' => ['widget' => \Dashed\DashedEcommerceCore\Filament\Widgets\Dashboard\SoldoutCount::class,                       'label' => 'Uitverkocht',                  'width' => 'full',      'sort' => 30],
            'ec-print-queue' => ['widget' => \Dashed\DashedEcommerceCore\Filament\Widgets\PrintQueueWidget::class,                             'label' => 'Printwachtrij',                'width' => 'full',      'sort' => 35],
            'ec-payment-methods' => ['widget' => \Dashed\DashedEcommerceCore\Filament\Widgets\Revenue\PaymentMethodPieChartWidget::class,          'label' => 'Betaalmethodes',               'width' => 'full', 'sort' => 40],
            'ec-revenue-return-chart' => ['widget' => \Dashed\DashedEcommerceCore\Filament\Widgets\Revenue\MonthlyRevenueAndReturnLineChartStats::class, 'label' => 'Omzet & retouren (grafiek)',  'width' => 'full', 'sort' => 45],
            'ec-doelen' => ['widget' => \Dashed\DashedEcommerceCore\Filament\Widgets\Statistics\DoelenWidget::class,                      'label' => 'Verkoopdoelen',                'width' => 'full',      'sort' => 12],
            'ec-most-wished' => ['widget' => \Dashed\DashedEcommerceCore\Filament\Widgets\Dashboard\MostWishedProducts::class,                'label' => 'Meest gewenst',                'width' => 'full',      'sort' => 32],
        ]);

        Gate::policy(\Dashed\DashedEcommerceCore\Models\Cart::class, \Dashed\DashedEcommerceCore\Policies\CartPolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\DiscountCode::class, \Dashed\DashedEcommerceCore\Policies\DiscountCodePolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\FulfillmentCompany::class, \Dashed\DashedEcommerceCore\Policies\FulfillmentCompanyPolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\OrderLogTemplate::class, \Dashed\DashedEcommerceCore\Policies\OrderLogTemplatePolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\Order::class, \Dashed\DashedEcommerceCore\Policies\OrderPolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\OrderReturn::class, \Dashed\DashedEcommerceCore\Policies\OrderReturnPolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\ReturnReason::class, \Dashed\DashedEcommerceCore\Policies\ReturnReasonPolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\PaymentMethod::class, \Dashed\DashedEcommerceCore\Policies\PaymentMethodPolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\ProductCategory::class, \Dashed\DashedEcommerceCore\Policies\ProductCategoryPolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\ProductCharacteristics::class, \Dashed\DashedEcommerceCore\Policies\ProductCharacteristicsPolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\ProductExtra::class, \Dashed\DashedEcommerceCore\Policies\ProductExtraPolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\ProductFaq::class, \Dashed\DashedEcommerceCore\Policies\ProductFaqPolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\ProductFilterOption::class, \Dashed\DashedEcommerceCore\Policies\ProductFilterOptionPolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\ProductFilter::class, \Dashed\DashedEcommerceCore\Policies\ProductFilterPolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\ProductGroup::class, \Dashed\DashedEcommerceCore\Policies\ProductGroupPolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\Product::class, \Dashed\DashedEcommerceCore\Policies\ProductPolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\ProductTab::class, \Dashed\DashedEcommerceCore\Policies\ProductTabPolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\ShippingClass::class, \Dashed\DashedEcommerceCore\Policies\ShippingClassPolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\ShippingMethod::class, \Dashed\DashedEcommerceCore\Policies\ShippingMethodPolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\ShippingZone::class, \Dashed\DashedEcommerceCore\Policies\ShippingZonePolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\Gs1Run::class, \Dashed\DashedEcommerceCore\Policies\Gs1RunPolicy::class);
        Gate::policy(\Dashed\DashedEcommerceCore\Models\Quote::class, \Dashed\DashedEcommerceCore\Policies\QuotePolicy::class);

        cms()->registerRolePermissions('E-commerce', [
            'view_order' => 'Bestellingen bekijken',
            'edit_order' => 'Bestellingen bewerken',
            'delete_order' => 'Bestellingen verwijderen',
            'view_order_return' => 'Retouren bekijken',
            'edit_order_return' => 'Retouren bewerken',
            'view_return_reason' => 'Retourredenen bekijken',
            'edit_return_reason' => 'Retourredenen bewerken',
            'view_cart' => 'Winkelwagens bekijken',
            'edit_cart' => 'Winkelwagens bewerken',
            'delete_cart' => 'Winkelwagens verwijderen',
            'view_product' => 'Producten bekijken',
            'edit_product' => 'Producten bewerken',
            'delete_product' => 'Producten verwijderen',
            'view_product_category' => 'Productcategorieën bekijken',
            'edit_product_category' => 'Productcategorieën bewerken',
            'delete_product_category' => 'Productcategorieën verwijderen',
            'view_product_characteristics' => 'Productkenmerken bekijken',
            'edit_product_characteristics' => 'Productkenmerken bewerken',
            'delete_product_characteristics' => 'Productkenmerken verwijderen',
            'view_product_extra' => 'Productextras bekijken',
            'edit_product_extra' => 'Productextras bewerken',
            'delete_product_extra' => 'Productextras verwijderen',
            'view_product_faq' => 'Product FAQ bekijken',
            'edit_product_faq' => 'Product FAQ bewerken',
            'delete_product_faq' => 'Product FAQ verwijderen',
            'view_product_filter' => 'Productfilters bekijken',
            'edit_product_filter' => 'Productfilters bewerken',
            'delete_product_filter' => 'Productfilters verwijderen',
            'view_product_filter_option' => 'Productfilteropties bekijken',
            'edit_product_filter_option' => 'Productfilteropties bewerken',
            'delete_product_filter_option' => 'Productfilteropties verwijderen',
            'view_product_group' => 'Productgroepen bekijken',
            'edit_product_group' => 'Productgroepen bewerken',
            'delete_product_group' => 'Productgroepen verwijderen',
            'view_product_tab' => 'Producttabs bekijken',
            'edit_product_tab' => 'Producttabs bewerken',
            'delete_product_tab' => 'Producttabs verwijderen',
            'view_discount_code' => 'Kortingscodes bekijken',
            'edit_discount_code' => 'Kortingscodes bewerken',
            'delete_discount_code' => 'Kortingscodes verwijderen',
            'view_order_log_template' => 'Orderlog templates bekijken',
            'edit_order_log_template' => 'Orderlog templates bewerken',
            'delete_order_log_template' => 'Orderlog templates verwijderen',
            'view_pos' => 'Point of Sale bekijken',
            'view_quote' => 'Offertes bekijken',
            'edit_quote' => 'Offertes bewerken',
            'delete_quote' => 'Offertes verwijderen',
        ]);

        cms()->registerRolePermissions('Verzending', [
            'view_fulfillment_company' => 'Fulfillment bedrijven bekijken',
            'edit_fulfillment_company' => 'Fulfillment bedrijven bewerken',
            'delete_fulfillment_company' => 'Fulfillment bedrijven verwijderen',
            'view_shipping_class' => 'Verzendklassen bekijken',
            'edit_shipping_class' => 'Verzendklassen bewerken',
            'delete_shipping_class' => 'Verzendklassen verwijderen',
            'view_shipping_method' => 'Verzendmethoden bekijken',
            'edit_shipping_method' => 'Verzendmethoden bewerken',
            'delete_shipping_method' => 'Verzendmethoden verwijderen',
            'view_shipping_zone' => 'Verzendzones bekijken',
            'edit_shipping_zone' => 'Verzendzones bewerken',
            'delete_shipping_zone' => 'Verzendzones verwijderen',
        ]);

        cms()->registerRolePermissions('Betalingen', [
            'view_payment_method' => 'Betaalmethoden bekijken',
            'edit_payment_method' => 'Betaalmethoden bewerken',
            'delete_payment_method' => 'Betaalmethoden verwijderen',
        ]);

        cms()->registerRolePermissions('Statistics', [
            'view_statistics' => 'Statistieken bekijken',
        ]);

        cms()->registerRolePermissions('Export', [
            'view_exports' => 'Exports bekijken',
        ]);

        if (class_exists(\Dashed\DashedMobileApi\MobileApiRegistry::class)) {
            /** @var \Dashed\DashedMobileApi\MobileApiRegistry $mobileApi */
            $mobileApi = $this->app->make(\Dashed\DashedMobileApi\MobileApiRegistry::class);

            $version = \Composer\InstalledVersions::isInstalled('dashed/dashed-ecommerce-core')
                ? \Composer\InstalledVersions::getPrettyVersion('dashed/dashed-ecommerce-core')
                : null;
            $mobileApi->registerCapability('ecommerce', ['version' => $version]);

            $mobileApi->registerAbilities(['products.read', 'products.write', 'orders.read', 'orders.write', 'discounts.read', 'discounts.write', 'pos.use']);
            // De app volgt de CMS-rechten: elke app-ability leunt op de
            // permissie van het bijbehorende scherm in het CMS. Routes waar
            // het CMS strenger is (statistieken, retouren, klantaccounts,
            // kassa, verkoopdoelen) vragen daarbovenop een eigen can:-check,
            // zie routes/mobile-api.php.
            if (method_exists($mobileApi, 'registerAbilityPermissions')) {
                $mobileApi->registerAbilityPermissions([
                    'products.read' => 'view_product',
                    'products.write' => 'edit_product',
                    'orders.read' => 'view_order',
                    'orders.write' => 'edit_order',
                    'discounts.read' => 'view_discount_code',
                    'discounts.write' => 'edit_discount_code',
                    'pos.use' => 'view_pos',
                ]);
            }

            // Dagoverzicht in de app: de secties met omzet en bestellingen
            // alleen voor wie in het CMS bestellingen mag zien.
            if (method_exists($mobileApi, 'registerSummarySectionPermissions')) {
                $mobileApi->registerSummarySectionPermissions([
                    \Dashed\DashedEcommerceCore\Services\Summary\RevenueSummaryContributor::key() => 'view_order',
                    \Dashed\DashedEcommerceCore\Services\Summary\AbandonedCartSummaryContributor::key() => 'view_order',
                    \Dashed\DashedEcommerceCore\Services\Summary\OrderFlowSummaryContributor::key() => 'view_order',
                    \Dashed\DashedEcommerceCore\Services\Summary\CustomerMatchSummaryContributor::key() => 'view_order',
                ]);
            }

            // App-notificatietypes waar een gebruiker per stuk voor kan kiezen.
            // method_exists-guard: een oudere mobile-api zonder deze methode mag
            // geen fatal geven bij een deploy met versie-skew.
            if (method_exists($mobileApi, 'registerNotificationTypes')) {
                $mobileApi->registerNotificationTypes([
                    ['key' => 'order.payment_started', 'label' => 'Betaling gestart', 'description' => 'Een klant is met een betaling begonnen.', 'group' => 'Bestellingen', 'sound' => 'default', 'ability' => 'orders.read', 'default' => false],
                    ['key' => 'order.paid', 'label' => 'Bestelling betaald', 'description' => 'Een bestelling is betaald.', 'group' => 'Bestellingen', 'sound' => 'order', 'ability' => 'orders.read', 'default' => true],
                    ['key' => 'order.cancelled', 'label' => 'Geannuleerde bestelling', 'description' => 'Een bestelling is geannuleerd.', 'group' => 'Bestellingen', 'sound' => 'default', 'ability' => 'orders.read', 'default' => true],
                    ['key' => 'stock.low', 'label' => 'Lage voorraad', 'description' => 'Een product zakt onder de voorraaddrempel.', 'group' => 'Producten', 'sound' => 'default', 'ability' => 'products.read', 'default' => false],
                    ['key' => 'daily.briefing', 'label' => 'Dagstart', 'description' => 'Krijg \'s ochtends een samenvatting: omzet van gisteren + wat er vandaag te verzenden is en welke producten lage voorraad hebben.', 'group' => 'Dashboard', 'sound' => 'default', 'ability' => 'dashboard.read', 'default' => false],
                    ['key' => 'return.requested', 'label' => 'Nieuw retourverzoek', 'description' => 'Een klant of chat meldt een retour aan.', 'group' => 'Retouren', 'sound' => 'order', 'ability' => 'orders.read', 'default' => true],
                    ['key' => 'return.auto_approved', 'label' => 'Retour automatisch goedgekeurd', 'description' => 'Een retour is via de auto-accept-regels meteen goedgekeurd.', 'group' => 'Retouren', 'sound' => 'default', 'ability' => 'orders.read', 'default' => true],
                    ['key' => 'return.label_failed', 'label' => 'Retourlabel mislukt', 'description' => 'Het aanmaken van een retourlabel is mislukt.', 'group' => 'Retouren', 'sound' => 'default', 'ability' => 'orders.read', 'default' => true],
                    ['key' => 'order.label_failed', 'label' => 'Verzendlabel mislukt', 'description' => 'Een verzendlabel kon niet worden aangemaakt of opgehaald.', 'group' => 'Bestellingen', 'sound' => 'default', 'ability' => 'orders.read', 'default' => true],
                ]);
            }

            // Order-origins waaruit de gebruiker order-notificaties kan kiezen
            // (gelijk aan de admin-instelling op de website).
            if (method_exists($mobileApi, 'registerOrderOrigins')) {
                $mobileApi->registerOrderOrigins([
                    ['key' => 'own', 'label' => 'Webshop', 'default' => true],
                    ['key' => 'pos', 'label' => 'Kassa (POS)', 'default' => false],
                    ['key' => 'Bol', 'label' => 'Bol.com', 'default' => true],
                    ['key' => 'etsy', 'label' => 'Etsy', 'default' => true],
                ]);
            }

            // Order-acties (ViewOrder-pagina) die de app dynamisch kan tonen/uitvoeren.
            \Dashed\DashedEcommerceCore\Support\MobileOrderActions::register($mobileApi);

            // Triggers voor automatiseringsregels die uitgaan van een Order.
            \Dashed\DashedEcommerceCore\Support\OrderAutomationTriggers::register($mobileApi);

            // Tijd-triggers (B2) voor automatiseringsregels die op tijd vuren.
            \Dashed\DashedEcommerceCore\Support\TimeAutomationTriggers::register($mobileApi);

            // Klant-triggers (B3) voor automatiseringsregels die op een nieuwe
            // klant of een N-de bestelling vuren.
            \Dashed\DashedEcommerceCore\Support\CustomerAutomationTriggers::register($mobileApi);

            // Voorraad-triggers (B3) voor automatiseringsregels die op lage/
            // herstelde voorraad vuren (scan-gebaseerd, geen event).
            \Dashed\DashedEcommerceCore\Support\StockAutomationTriggers::register($mobileApi);

            $mobileApi->registerDashboardContributor(function (string $siteId, $period = null): array {
                // Oudere mobile-api roept de contributor zonder periode aan; val
                // dan terug op vandaag zodat er geen ArgumentCountError ontstaat.
                if (! $period) {
                    $period = (object) ['start' => now()->startOfDay(), 'end' => now()->endOfDay()];
                }

                $orderModel = \Dashed\DashedEcommerceCore\Models\Order::class;

                $paidInRange = $orderModel::query()
                    ->where('site_id', $siteId)
                    ->countsAsRevenue()
                    ->whereBetween('created_at', [$period->start, $period->end])
                    ->get(['id', 'total', 'created_at']);

                $revenue = round((float) $paidInRange->sum('total'), 2);
                $orders = $paidInRange->count();

                // Onafgehandeld is de huidige achterstand (totaal) en wordt
                // bewust NIET door de geselecteerde periode beïnvloed.
                $unhandledOrders = $orderModel::query()
                    ->where('site_id', $siteId)
                    ->where('fulfillment_status', 'unhandled')
                    ->countsAsRevenue()
                    ->count();

                $series = [];
                foreach ($period->buckets() as $bucket) {
                    $sum = $paidInRange
                        ->filter(fn ($order) => $order->created_at >= $bucket['start'] && $order->created_at < $bucket['end'])
                        ->sum('total');

                    $series[] = ['label' => $bucket['label'], 'value' => round((float) $sum, 2)];
                }

                // Per-site doelen (omzet/bestellingen) per periode. Sleutel volgt
                // de eigen periode-key zodat vandaag/week/maand/jaar elk een eigen
                // doel hebben. 0 = geen doel (de app behandelt 0 als "geen doel").
                $periodKey = $period->key ?? 'today';

                return [
                    'revenue' => $revenue,
                    'orders' => $orders,
                    'average_order_value' => $orders > 0 ? round($revenue / $orders, 2) : 0.0,
                    'unhandled_orders' => $unhandledOrders,
                    'revenue_series' => $series,
                    'revenue_target' => (float) (\Dashed\DashedCore\Models\Customsetting::get('dashboard_revenue_target_' . $periodKey, $siteId) ?: 0),
                    'orders_target' => (int) (\Dashed\DashedCore\Models\Customsetting::get('dashboard_orders_target_' . $periodKey, $siteId) ?: 0),
                    'returns_requested' => \Dashed\DashedEcommerceCore\Models\OrderReturn::query()
                        ->where('site_id', $siteId)->requested()->count(),
                ];
            });

            // AI Ops-Copilot: actuele verkoop-/fulfilment-/voorraad-snapshot als
            // context. De copilot baseert hierop zijn antwoorden.
            if (method_exists($mobileApi, 'registerCopilotContext')) {
                $mobileApi->registerCopilotContext(function (string $siteId): string {
                    $orderModel = \Dashed\DashedEcommerceCore\Models\Order::class;
                    $productModel = \Dashed\DashedEcommerceCore\Models\Product::class;
                    $fmt = fn (float $n): string => '€ ' . number_format($n, 2, ',', '.');

                    $sum = fn ($from) => $orderModel::query()->where('site_id', $siteId)->countsAsRevenue()
                        ->whereBetween('created_at', [$from, now()])->get(['total']);

                    $today = $sum(now()->startOfDay());
                    $week = $sum(now()->startOfWeek());
                    $month = $sum(now()->startOfMonth());

                    $unhandled = $orderModel::query()->where('site_id', $siteId)
                        ->where('fulfillment_status', 'unhandled')->isPaid()->count();

                    $low = $productModel::thisSite($siteId)->where('use_stock', true)
                        ->where('out_of_stock_sellable', false)
                        ->where(function ($q): void {
                            $q->whereColumn('stock', '<=', 'low_stock_notification_limit')->orWhere('stock', '<=', 0);
                        })
                        ->orderBy('stock')->limit(20)->get(['name', 'stock', 'sku']);

                    $lines = [];
                    $lines[] = 'VERKOOP (betaalde bestellingen, tot nu):';
                    $lines[] = '- Vandaag: ' . $fmt((float) $today->sum('total')) . ' over ' . $today->count() . ' bestellingen';
                    $lines[] = '- Deze week: ' . $fmt((float) $week->sum('total')) . ' over ' . $week->count() . ' bestellingen';
                    $lines[] = '- Deze maand: ' . $fmt((float) $month->sum('total')) . ' over ' . $month->count() . ' bestellingen';
                    $lines[] = '';
                    $lines[] = 'FULFILMENT:';
                    $lines[] = '- Nog te verzenden (betaald + onafgehandeld): ' . $unhandled;
                    $lines[] = '';
                    $lines[] = 'VOORRAAD — producten op/onder drempel of uitverkocht (max 20):';
                    if ($low->isEmpty()) {
                        $lines[] = '- Geen producten onder de voorraaddrempel.';
                    } else {
                        foreach ($low as $p) {
                            $lines[] = '- ' . $p->name . ($p->sku ? " [{$p->sku}]" : '') . ': ' . (int) $p->stock . ' op voorraad';
                        }
                    }

                    return implode("\n", $lines);
                    // Omzet, bestellingen en voorraad: alleen met view_order in
                    // de context (een oudere mobile-api negeert dit argument).
                }, 'view_order');
            }

            // Globaal zoeken: orders / producten / klanten. Elke provider hergebruikt
            // exact dezelfde zoekquery als de bijbehorende list-controller en levert
            // max. 5 items in de afgesproken item-vorm (type/id/title/subtitle/route).
            if (method_exists($mobileApi, 'registerSearchProvider')) {
                // Bestellingen — zelfde kolommen als OrderController@index (?search).
                $mobileApi->registerSearchProvider(function (string $siteId, string $query): array {
                    // Pakbon-/order-barcode 'order-<id>' (zie packing-slip.blade) → ook op order-id matchen.
                    $orderId = str($query)->lower()->startsWith('order-')
                        ? (int) str($query)->after('-')->trim()->toString()
                        : (ctype_digit($query) ? (int) $query : null);

                    $orders = \Dashed\DashedEcommerceCore\Models\Order::query()
                        ->where('site_id', $siteId)
                        ->where(function ($q) use ($query, $orderId): void {
                            foreach (['invoice_id', 'first_name', 'last_name', 'email', 'company_name', 'city'] as $column) {
                                $q->orWhere($column, 'like', "%{$query}%");
                            }
                            if ($orderId) {
                                $q->orWhere('id', $orderId);
                            }
                        })
                        ->orderByDesc('created_at')
                        ->limit(5)
                        ->get(['id', 'invoice_id', 'first_name', 'last_name', 'email', 'total']);

                    return $orders->map(function ($order): array {
                        $name = trim((string) (($order->first_name ?? '') . ' ' . ($order->last_name ?? ''))) ?: ($order->email ?? '');
                        $title = $order->invoice_id ? "#{$order->invoice_id}" : "Bestelling {$order->id}";

                        return [
                            'type' => 'order',
                            'id' => $order->id,
                            'title' => $title,
                            'subtitle' => $name !== '' ? $name : null,
                            'route' => "/order/{$order->id}",
                        ];
                    })->all();
                });

                // Producten — zelfde search-scope als ProductController@index (?search).
                $mobileApi->registerSearchProvider(function (string $siteId, string $query): array {
                    $products = \Dashed\DashedEcommerceCore\Models\Product::thisSite($siteId)
                        ->search($query)
                        ->orderBy('id')
                        ->limit(5)
                        ->get();

                    return $products->map(function ($product): array {
                        $sku = $product->sku ? (string) $product->sku : null;

                        return [
                            'type' => 'product',
                            'id' => $product->id,
                            'title' => (string) $product->name,
                            'subtitle' => $sku,
                            'route' => "/product/{$product->id}",
                        ];
                    })->all();
                });

                // Klanten — geaggregeerd op e-mail, zelfde kolommen als CustomerController@index.
                $mobileApi->registerSearchProvider(function (string $siteId, string $query): array {
                    $like = '%' . $query . '%';

                    $rows = \Dashed\DashedEcommerceCore\Models\Order::query()
                        ->where('site_id', $siteId)
                        ->whereNotNull('email')
                        ->where('email', '!=', '')
                        ->where(function ($q) use ($like): void {
                            $q->where('email', 'like', $like)
                                ->orWhere('first_name', 'like', $like)
                                ->orWhere('last_name', 'like', $like)
                                ->orWhere('company_name', 'like', $like)
                                ->orWhere('phone_number', 'like', $like);
                        })
                        ->groupBy('email')
                        ->selectRaw('email, MAX(first_name) as first_name, MAX(last_name) as last_name')
                        ->orderByRaw('MAX(created_at) DESC')
                        ->limit(5)
                        ->get();

                    return $rows->map(function ($row): array {
                        $name = trim((string) (($row->first_name ?? '') . ' ' . ($row->last_name ?? '')));

                        return [
                            'type' => 'customer',
                            'id' => $row->email,
                            'title' => $name !== '' ? $name : (string) $row->email,
                            'subtitle' => $name !== '' ? (string) $row->email : null,
                            'route' => '/customer/' . rawurlencode((string) $row->email),
                        ];
                    })->all();
                });
            }

            $this->loadRoutesFrom(__DIR__ . '/../routes/mobile-api.php');
        }

        self::registreerBewaartermijnen();
        self::registreerVertaalbaren();
        self::registreerWijzigbareVelden();

        // Eigen productreviews en productvragen (standaard uit per site).
        \Dashed\DashedEcommerceCore\Services\ProductReviews\ProductReviewsModule::boot();

        // AVG-verzoeken (inzage en verwijdering). Guard: een oudere
        // dashed-core kent de registry nog niet.
        if (method_exists(cms(), 'registerPersonalDataProvider')) {
            cms()->registerPersonalDataProvider(\Dashed\DashedEcommerceCore\PersonalData\EcommercePersonalDataProvider::class);
        }

        // Volledigheidsregels voor de balk op de bewerkpagina van een product
        // (zie ProductCompleteness en Completeness in dashed-core).
        rescue(fn () => \Dashed\DashedEcommerceCore\Classes\ProductCompleteness::registerRules(), report: false);

        // Kortingscodes op de campagnekalender van dashed-core.
        \Dashed\DashedEcommerceCore\Classes\Calendar\DiscountCodeCalendar::register();

        // Webshoppunten op de livegang-checklist van dashed-core.
        \Dashed\DashedEcommerceCore\Classes\LaunchChecklistItems::register();

        // Bronnen voor de rapportbouwer van dashed-core.
        if (class_exists(\Dashed\DashedCore\Reports\ReportSource::class)) {
            cms()->builder('reportSources', [
                \Dashed\DashedEcommerceCore\Reports\OrdersReportSource::class,
                \Dashed\DashedEcommerceCore\Reports\OrderLinesReportSource::class,
                \Dashed\DashedEcommerceCore\Reports\CustomersReportSource::class,
                \Dashed\DashedEcommerceCore\Reports\ReturnsReportSource::class,
            ]);
        }

        // Beveiligingsmaatregelen uit het playbook (september 2026): bewaking
        // van geldvelden, betaalmethodes en handmatige betaalmarkeringen, en
        // twee rijen op de Beveiligingscheck. Zie EcommerceActionMonitor en
        // ManualPaymentPin.
        \Dashed\DashedEcommerceCore\Classes\EcommerceActionMonitor::register();

        if (class_exists(\Dashed\DashedCore\Security\SecurityCheck::class) && method_exists(\Dashed\DashedCore\Security\SecurityCheck::class, 'extend')) {
            \Dashed\DashedCore\Security\SecurityCheck::extend(function (): array {
                $pin = \Dashed\DashedEcommerceCore\Classes\ManualPaymentPin::configured();
                $ownActive = \Dashed\DashedEcommerceCore\Models\PaymentMethod::query()->where('psp', 'own')->where('type', 'online')->where('active', true)->pluck('name')->all();

                return [
                    [
                        'key' => 'manual_paid_pin',
                        'label' => __('Pincode bij handmatig op betaald zetten'),
                        'status' => $pin ? \Dashed\DashedCore\Security\SecurityCheck::OK : \Dashed\DashedCore\Security\SecurityCheck::WARNING,
                        'detail' => $pin
                            ? __('Gezet (MANUAL_PAID_PIN): een gekaapte beheersessie kan geen bestelling op betaald zetten zonder de pincode.')
                            : __('Niet gezet: iedereen met een beheersessie kan een bestelling handmatig op betaald zetten. Zet MANUAL_PAID_PIN in .env als de webshop na betaling iets uitlevert.'),
                    ],
                    [
                        'key' => 'own_psp_checkout',
                        'label' => __('Handmatige betaling in de checkout'),
                        'status' => $ownActive === [] ? \Dashed\DashedCore\Security\SecurityCheck::OK : \Dashed\DashedCore\Security\SecurityCheck::WARNING,
                        'detail' => $ownActive === []
                            ? __('Geen actieve checkoutbetaalmethode met psp own.')
                            : __('Actief met psp own (kost niets, loopt langs geen PSP): :namen. Zet DASHED_ALLOW_OWN_PSP_IN_CHECKOUT=false of draai dashed:disable-own-payment-methods als dit niet de bedoeling is.', ['namen' => implode(', ', $ownActive)]),
                    ],
                ];
            });
        }
    }

    /**
     * Producten en de rest van de webshopinstellingen aanmelden bij het
     * vertaalstatus-overzicht.
     *
     * Statisch, naar het voorbeeld van registreerBewaartermijnen(). Guarded
     * op class_exists: dashed-ecommerce-core kent dashed-translations niet
     * als afhankelijkheid.
     *
     * FulfillmentCompany staat hier bewust niet bij: het model heeft
     * `public $translatable = [];` (HasTranslations staat er zelfs
     * uitgecommentarieerd), dus er is niets om te vertalen. Zie de
     * uitsluiting met dezelfde reden in TranslatableRegistryGuardTest.
     *
     * ProductVariant staat hier ook niet meer bij. Het model declareert wel
     * `public $translatable = ['name', 'images']`, maar gebruikt de trait
     * HasTranslations niet, dus `getTranslation()` bestaat er niet en elke
     * vingerafdruk gooit een Error. In de saved-listener wordt die gesmoord,
     * maar de nulmeting en de rescan draaien met `rescue(..., report: true)`
     * en zouden bij de eerste `migrate` van een klant een uitzondering per
     * variantrij melden. De trait alsnog toevoegen is geen optie binnen dit
     * werk: dat verandert hoe `name` en `images` in de hele applicatie gelezen
     * worden. Staat met dezelfde reden op de uitsluitlijst in
     * TranslatableRegistryGuardTest.
     */
    /**
     * Velden van een product die je kunt inplannen (Wijziging inplannen) en
     * in bulk bewerken (Bewerken op de productlijst). Prijzen gaan via
     * price en new_price: current_price en discount_price rekent
     * calculatePrices() daar zelf uit, via UpdateProductInformationJob uit de
     * saved-hook. Prijsgroepen en prijzen per klant staan los daarvan en
     * veranderen hier niet mee. Guarded op class_exists: dashed-core kent
     * ChangeFields pas sinds deze versie.
     */
    public static function registreerWijzigbareVelden(): void
    {
        if (! class_exists(\Dashed\DashedCore\Classes\Changes\ChangeFields::class)) {
            return;
        }

        $field = fn (string $key) => \Dashed\DashedCore\Classes\Changes\ChangeField::make($key);

        \Dashed\DashedCore\Classes\Changes\ChangeFields::register(Product::class, fn () => [
            $field('price')->label(__('Prijs'))->number(0.01),
            $field('new_price')->label(__('Vorige prijs (doorgestreept)'))->number(0)->nullable()
                ->helperText(__('Kies "Overnemen van Prijs" en verlaag de prijs met een percentage voor een actie met doorgestreepte prijs.')),
            $field('stock')->label(__('Voorraad'))->integer(),
            $field('use_stock')->label(__('Voorraad bijhouden'))->boolean(),
            $field('stock_status')->label(__('Voorraadstatus'))->select(fn () => [
                'in_stock' => __('Op voorraad'),
                'out_of_stock' => __('Niet op voorraad'),
            ]),
            $field('public')->label(__('Openbaar'))->boolean(),
            $field('productCategories')->label(__('Categorieën'))
                ->relation('productCategories', fn () => ProductCategory::query()->get()->mapWithKeys(fn ($category) => [$category->id => (string) $category->name])->all())
                ->helperText(__('Let op: staat bij de productgroep "Synchroniseer categorieën naar producten" aan (de standaard), dan zet de groep de categorieën van het product meteen weer gelijk aan die van de groep.')),
            $field('shippingClasses')->label(__('Verzendklassen'))
                ->relation('shippingClasses', fn () => \Dashed\DashedEcommerceCore\Models\ShippingClass::query()->get()->mapWithKeys(fn ($class) => [$class->id => (string) $class->name])->all()),
        ], fn () => __('Product'));
    }

    public static function registreerVertaalbaren(): void
    {
        if (! class_exists(\Dashed\DashedTranslations\Classes\Translatables\TranslatableRegistry::class)) {
            return;
        }

        $registry = \Dashed\DashedTranslations\Classes\Translatables\TranslatableRegistry::class;
        $make = fn (string $model, string $label, ?string $resource = null) => tap(
            \Dashed\DashedTranslations\Classes\Translatables\Translatable::make($model)->label($label)->group(__('Webshop')),
            fn ($t) => $resource ? $t->urlVia($resource) : null
        );

        $m = '\\Dashed\\DashedEcommerceCore\\Models\\';
        $r = '\\Dashed\\DashedEcommerceCore\\Filament\\Resources\\';

        $registry::register($make($m . 'Product', __('Producten'), $r . 'ProductResource')->contentChildren());
        $registry::register($make($m . 'ProductGroup', __('Productgroepen'), $r . 'ProductGroupResource')->contentChildren());
        $registry::register($make($m . 'ProductCategory', __('Productcategorieën'), $r . 'ProductCategoryResource')->contentChildren());
        $registry::register($make($m . 'ProductFilter', __('Productfilters'), $r . 'ProductFilterResource')
            ->child('productFilterOptions', $m . 'ProductFilterOption', fn ($option) => $option->productFilter));
        $registry::register($make($m . 'ProductExtra', __('Product-extra\'s'), $r . 'ProductExtraResource')
            ->child('productExtraOptions', $m . 'ProductExtraOption', fn ($option) => $option->productExtra));
        // Een kenmerkwaarde heeft zelf geen naam en geen eigen beheerscherm: hij
        // wordt bewerkt in de repeater "Kenmerken" op de bewerkpagina van het
        // product (of de productgroep) waar hij aan hangt. Zonder deze twee
        // closures leest het overzicht duizenden regels als "#1234" en verbergt
        // de knop "Open" zichzelf. product_id en product_group_id zijn allebei
        // nullable (zie 2025_01_30_113210_create_product_groups_table), en het
        // model kent alleen een product()-relatie; de groep wordt daarom
        // rechtstreeks opgezocht in plaats van via een relatie die er niet is.
        $registry::register($make($m . 'ProductCharacteristic', __('Productkenmerkwaarden'))
            ->name(function ($record) {
                $eigenaar = $record->product?->name
                    ?? ($record->product_group_id ? \Dashed\DashedEcommerceCore\Models\ProductGroup::find($record->product_group_id)?->name : null);
                $kenmerk = $record->productCharacteristic?->name;

                return match (true) {
                    filled($eigenaar) && filled($kenmerk) => $eigenaar . ' - ' . $kenmerk,
                    filled($eigenaar) => $eigenaar,
                    filled($kenmerk) => $kenmerk,
                    default => '#' . $record->getKey(),
                };
            })
            ->url(function ($record) {
                if ($record->product) {
                    return rescue(fn () => \Dashed\DashedEcommerceCore\Filament\Resources\ProductResource::getUrl('edit', ['record' => $record->product]), null, false);
                }

                $groep = $record->product_group_id ? \Dashed\DashedEcommerceCore\Models\ProductGroup::find($record->product_group_id) : null;

                return $groep
                    ? rescue(fn () => \Dashed\DashedEcommerceCore\Filament\Resources\ProductGroupResource::getUrl('edit', ['record' => $groep]), null, false)
                    : null;
            }));
        $registry::register($make($m . 'ProductCharacteristics', __('Productkenmerken'), $r . 'ProductCharacteristicResource'));
        $registry::register($make($m . 'ProductFaq', __('Product-FAQ\'s'), $r . 'ProductFaqResource'));
        $registry::register($make($m . 'ProductTab', __('Producttabs'), $r . 'ProductTabResource'));
        $registry::register($make($m . 'ShippingMethod', __('Verzendmethodes'), $r . 'ShippingMethodResource'));
        $registry::register($make($m . 'ShippingClass', __('Verzendklassen'), $r . 'ShippingClassResource'));
        $registry::register($make($m . 'ShippingZone', __('Verzendzones'), $r . 'ShippingZoneResource'));
        $registry::register($make($m . 'PaymentMethod', __('Betaalmethodes'), $r . 'PaymentMethodResource'));
        $registry::register($make($m . 'ReturnReason', __('Retourredenen'), $r . 'ReturnReasonResource'));
        $registry::register($make($m . 'OrderLogTemplate', __('Orderlogsjablonen'), $r . 'OrderLogTemplateResource'));
        $registry::register($make($m . 'PinTerminal', __('Pinterminals')));
        $registry::register($make($m . 'AbandonedCartFlowStep', __('Verlaten-winkelwagen-stappen')));
        $registry::register($make($m . 'OrderHandledFlowStep', __('Afgehandeld-flow-stappen')));
    }

    /**
     * De logboeken van dashed-ecommerce-core aanmelden bij het bewaartermijnenregister.
     *
     * Statisch en apart van bootingPackage(), zodat een test hem opnieuw kan
     * aanroepen na app(RetentionRegistry::class)->flush(). Deze __()-aanroepen
     * mogen niet in registeringPackage() staan: die fase draait voordat de
     * vertaalservice klaarstaat en zou de hele boot laten klappen.
     */
    public static function registreerBewaartermijnen(): void
    {
        cms()->registerRetention(
            Retention::make('cart_logs')
                ->label(__('Winkelwagenlogboek'))
                ->pakket('dashed-ecommerce-core', __('Webshop'))
                ->tabel('dashed__cart_logs')
                ->termijn(
                    Termijn::make('cart_logs', 90, 'created_at')
                        ->label(__('Winkelwagenlogboek bewaren (dagen)'))
                        ->uitleg(__('Wat er in winkelwagens gebeurde. Standaard: 90 dagen.'))
                )
        );

        cms()->registerRetention(
            Retention::make('api_subscription_logs')
                ->label(__('Aanmeldingen bij externe diensten'))
                ->pakket('dashed-ecommerce-core', __('Webshop'))
                ->tabel('dashed__api_subscription_logs')
                ->termijn(
                    Termijn::make('api_subscription_logs', 90, 'created_at')
                        ->label(__('Aanmeldlogboek bewaren (dagen)'))
                        ->uitleg(__('Elke poging om een e-mailadres door te zetten naar een externe dienst, geslaagd of niet. Standaard: 90 dagen.'))
                )
        );

        cms()->registerRetention(
            Retention::make('meta_capi_events')
                ->label(__('Logboek Meta Conversions API'))
                ->pakket('dashed-ecommerce-core', __('Webshop'))
                ->tabel('dashed__meta_capi_events')
                ->termijn(
                    Termijn::make('meta_capi_events', 90, 'created_at')
                        ->label(__('Logboek Meta Conversions API bewaren (dagen)'))
                        ->uitleg(__('Elk aankoop-event dat naar Meta is gestuurd, met de response. Standaard: 90 dagen.'))
                )
        );

        // Terug-op-voorraad: een verstuurde melding heeft na drie maanden geen
        // doel meer, een aanvraag die na een jaar nog wacht is een product dat
        // niet terugkomt.
        cms()->registerRetention(
            Retention::make('stock_notifications')
                ->label(__('Terug-op-voorraad-meldingen'))
                ->pakket('dashed-ecommerce-core', __('Webshop'))
                ->tabel('dashed__stock_notifications')
                ->termijn(
                    Termijn::make('stock_notifications_sent', 90, 'notified_at')
                        ->label(__('Verstuurde terug-op-voorraad-meldingen bewaren (dagen)'))
                        ->uitleg(__('Gerekend vanaf het versturen. Standaard: 90 dagen.'))
                        ->filter(fn ($query) => $query->whereNotNull('notified_at'))
                )
                ->termijn(
                    Termijn::make('stock_notifications_pending', 365, 'created_at')
                        ->label(__('Wachtende terug-op-voorraad-aanvragen bewaren (dagen)'))
                        ->uitleg(__('Aanvragen voor een product dat in die tijd niet terugkwam. Standaard: 365 dagen.'))
                        ->filter(fn ($query) => $query->whereNull('notified_at'))
                )
        );

        cms()->registerRetention(
            Retention::make('order_tracking')
                ->label(__('Klantsignalen bij bestellingen'))
                ->pakket('dashed-ecommerce-core', __('Webshop'))
                ->tabel('dashed__order_tracking')
                ->termijn(
                    Termijn::make('order_tracking', 90, 'created_at')
                        ->label(__('Klantsignalen bij bestellingen bewaren (dagen)'))
                        ->uitleg(__('Cookies, browser en toestemming van het moment van bestellen, nodig voor de Meta Conversions API. Standaard: 90 dagen.'))
                )
        );

        cms()->registerRetention(
            Retention::make('ecommerce_action_logs')
                ->label(__('Handelingenlogboek webshop'))
                ->pakket('dashed-ecommerce-core', __('Webshop'))
                ->tabel('dashed__ecommerce_action_logs')
                // Geen eigen opruimer, bewust: de generieke TabelOpruimer verwijdert
                // rechtstreeks in de database. EcommerceActionLog::deleted herberekent
                // add_to_cart_count en remove_from_cart_count op het gekoppelde product
                // over de overgebleven regels, en dat zijn twee aggregaties over de hele
                // tabel per verwijderde rij: tweehonderdduizend queries bij honderdduizend
                // rijen. Dat de tellers laag komen te staan voorkomt deze keuze niet, want
                // dezelfde herberekening hangt ook aan saved en draait dus bij de
                // eerstvolgende add-to-cart alsnog over wat er over is.
                ->termijn(
                    Termijn::make('ecommerce_action_logs', 180, 'created_at')
                        ->label(__('Handelingenlogboek bewaren (dagen)'))
                        ->uitleg(__('Handelingen op producten, groepen en bestellingen. Standaard: 180 dagen.'))
                )
        );

        cms()->registerRetention(
            Retention::make('print_jobs')
                ->label(__('Afdrukopdrachten'))
                ->pakket('dashed-ecommerce-core', __('Webshop'))
                ->tabel('dashed__print_jobs')
                ->termijn(
                    // Gemeten vanaf updated_at, niet created_at: een opdracht
                    // die lang in de wachtrij stond is pas afgerond op het
                    // moment dat hij op done of cancelled kwam te staan.
                    Termijn::make('print_jobs', 90, 'updated_at')
                        ->label(__('Afgeronde afdrukopdrachten bewaren (dagen)'))
                        ->uitleg(__('Afgeronde en geannuleerde opdrachten. Standaard: 90 dagen.'))
                        ->instellingssleutel('print_queue.job_retention_days')
                        ->filter(fn ($query) => $query->whereIn('status', [
                            PrintJobStatus::Done->value,
                            PrintJobStatus::Cancelled->value,
                        ]))
                )
                ->termijn(
                    Termijn::make('print_jobs_failed', 365, 'failed_at')
                        ->label(__('Mislukte afdrukopdrachten bewaren (dagen)'))
                        ->uitleg(__('Langer dan de afgeronde, want een mislukte opdracht wil je nog kunnen nakijken. Standaard: 365 dagen.'))
                        ->instellingssleutel('print_queue.failed_job_retention_days')
                        ->filter(fn ($query) => $query->where('status', PrintJobStatus::Failed->value))
                )
        );

        cms()->registerRetention(
            Retention::make('wishlists')
                ->label(__('Verlanglijsten van gasten'))
                ->pakket('dashed-ecommerce-core', __('Webshop'))
                ->tabel('dashed__wishlists')
                ->termijn(
                    Termijn::make('wishlists', 365, 'last_activity_at')
                        ->label(__('Gastverlanglijsten bewaren (dagen)'))
                        ->uitleg(__('Lijsten zonder account en zonder e-mailadres waar zo lang niets mee gedaan is. Lijsten met account of e-mail blijven. Standaard: 365 dagen.'))
                        ->filter(fn ($query) => $query->whereNull('user_id')->whereNull('email'))
                )
        );

        cms()->registerRetention(
            Retention::make('gs1_runs')
                ->label(__('GS1-runs'))
                ->pakket('dashed-ecommerce-core', __('Webshop'))
                ->tabel('dashed__gs1_runs')
                ->opruimer(new \Dashed\DashedEcommerceCore\Retention\Gs1RunsOpruimer())
                ->termijn(
                    Termijn::make('gs1_runs', 365, 'created_at')
                        ->label(__('GS1-runs bewaren (dagen)'))
                        ->uitleg(__('Verwerkte GS1-bestanden met hun toewijzingen. Standaard: 365 dagen.'))
                )
        );

        cms()->registerRetention(
            Retention::make('meta_audience_logs')
                ->label(__('Logboek doelgroepen naar Meta'))
                ->pakket('dashed-ecommerce-core', __('Webshop'))
                ->tabel('dashed__meta_audience_logs')
                ->termijn(
                    Termijn::make('meta_audience_logs', 90, 'created_at')
                        ->label(__('Logboek doelgroepen naar Meta bewaren (dagen)'))
                        ->uitleg(__('Elke synchronisatie van een doelgroep met Meta, geslaagd of niet. Standaard: 90 dagen.'))
                )
        );
    }

    public static function builderBlocks()
    {
        $defaultBlocks = [
            Block::make('all-products')
                ->label(__('Alle producten'))
                ->schema([]),
            Block::make('few-products')
                ->label(__('Paar producten'))
                ->schema([
                    AppServiceProvider::getDefaultBlockFields(),
                    TextInput::make('title')
                        ->label(__('Titel')),
                    TextInput::make('subtitle')
                        ->label(__('Subtitel')),
                    TextInput::make('amount_of_products')
                        ->label(__('Aantal producten'))
                        ->integer()
                        ->required()
                        ->default(4)
                        ->minValue(1)
                        ->maxValue(100),
                    Toggle::make('useCartRelatedItems')
                        ->label(__('Gebruik gerelateerde producten uit winkelwagen om de lijst aan te vullen')),
                    Select::make('products')
                        ->label(__('Producten'))
                        ->helperText(__('Leeg laten om automatisch aan te vullen, indien je iets invult, worden alleen de ingevulde getoond'))
                        ->multiple()
                        ->searchable()
                        ->preload()
                        ->options(function () {
                            $options = [];

                            foreach (Product::publicShowable()->get() as $product) {
                                $options[$product->id] = $product->nameWithParents;
                            }

                            return $options;
                        }),
                ]),
            Block::make('categories')
                ->label(__('Categorieeen'))
                ->schema([
                    AppServiceProvider::getDefaultBlockFields(),
                    TextInput::make('title')
                        ->label(__('Titel'))
                        ->required(),
                    Select::make('categories')
                        ->label(__('Categorieën'))
                        ->searchable()
                        ->preload()
                        ->multiple()
                        ->options(function () {
                            return ProductCategory::all()->mapWithKeys(function ($category) {
                                return [$category->id => $category->nameWithParents];
                            });
                        }),
                ]),
        ];

        cms()
            ->builder('blocks', $defaultBlocks);
    }

    public static function defaultPageBuilderBlocks()
    {
        $defaultBlocks = [
            Block::make('orders-block')
                ->label(__('Bestellingen'))
                ->schema([]),
            Block::make('cart-block')
                ->label(__('Winkelwagen'))
                ->schema([]),
            Block::make('checkout-block')
                ->label(__('Checkout'))
                ->schema([]),
            Block::make('view-order-block')
                ->label(__('Bestelling'))
                ->schema([]),
            Block::make('wishlist-block')
                ->label(__('Verlanglijst'))
                ->schema([]),
            Block::make('product-finder')
                ->label(__('Product finder'))
                ->schema([
                    Select::make('finder_id')
                        ->label(__('Finder'))
                        ->options(\Dashed\DashedEcommerceCore\Models\ProductFinder::query()
                            ->where('is_active', true)->pluck('name', 'id'))
                        ->required()
                        ->searchable(),
                ]),
            Block::make('return-form')
                ->label(__('Retour / ontbindingsfunctie'))
                ->schema([
                    TextInput::make('title')
                        ->label(__('Titel'))
                        ->default('Koop ongedaan maken'),
                    \Filament\Forms\Components\Textarea::make('intro')
                        ->label(__('Introtekst'))
                        ->rows(3),
                    \Filament\Forms\Components\Toggle::make('in_container')
                        ->label(__('In container'))
                        ->default(true),
                    \Filament\Forms\Components\Toggle::make('top_margin')
                        ->label(__('Marge boven'))
                        ->default(true),
                    \Filament\Forms\Components\Toggle::make('bottom_margin')
                        ->label(__('Marge onder'))
                        ->default(true),
                ]),
        ];

        cms()
            ->builder('blocks', $defaultBlocks);
    }

    public function configurePackage(Package $package): void
    {

        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        //        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'dashed-ecommerce-core');

        //        $this->publishes([
        //            __DIR__ . '/../resources/views/frontend' => resource_path('views/vendor/dashed-ecommerce-core/frontend'),
        //            __DIR__ . '/../resources/views/emails' => resource_path('views/vendor/dashed-ecommerce-core/emails'),
        //        ], 'dashed-ecommerce-core-views');

        $this->publishes([
            __DIR__ . '/../resources/templates' => resource_path('views/' . config('dashed-core.site_theme', 'dashed')),
            __DIR__ . '/../resources/component-templates' => resource_path('views/components'),
        ], 'dashed-templates');

        cms()->builder(
            'frontendMiddlewares',
            [
                EcommerceFrontendMiddleware::class,
                CaptureAttributionMiddleware::class,
                \Dashed\DashedEcommerceCore\Http\Middleware\CaptureMetaClickId::class,
            ]
        );

        cms()->registerRouteModel(Product::class, 'Product');
        cms()->registerRouteModel(ProductGroup::class, 'Product groep');
        cms()->registerRouteModel(ProductCategory::class, 'Product categorie');

        if (method_exists(cms(), 'registerContentQualityModel')) {
            cms()->registerContentQualityModel(
                \Dashed\DashedEcommerceCore\Models\Product::class,
                \Dashed\DashedEcommerceCore\Filament\Resources\ProductResource::class,
                'Product'
            );
            cms()->registerContentQualityModel(
                \Dashed\DashedEcommerceCore\Models\ProductCategory::class,
                \Dashed\DashedEcommerceCore\Filament\Resources\ProductCategoryResource::class,
                'Productcategorie'
            );
            cms()->registerContentQualityModel(
                \Dashed\DashedEcommerceCore\Models\ProductGroup::class,
                \Dashed\DashedEcommerceCore\Filament\Resources\ProductGroupResource::class,
                'Productgroep'
            );
        }

        if (method_exists(cms(), 'registerContentQualityCheck')) {
            cms()->registerContentQualityCheck(new \Dashed\DashedEcommerceCore\ContentQuality\ProductWithoutImageCheck());
        }

        // Bestelcondities voor de nieuwsbriefsegmenten. Los gekoppeld: dit
        // package vereist dashed-newsletter niet, want de webshop moet ook
        // draaien zonder nieuwsbriefmodule. De guard kijkt naar de binding en
        // niet naar de klasse, zodat de conditieklassen (die een interface uit
        // dat package implementeren) pas geladen worden als hij er echt is.
        //
        // In booted() en niet hier rechtstreeks: configurePackage() draait in de
        // register-fase, en dashed-ecommerce-core komt daarin vóór
        // dashed-newsletter. De binding bestaat op dit moment dus nog niet en de
        // condities zouden stilzwijgend nooit geregistreerd worden.
        $this->app->booted(function (): void {
            if (! app()->bound('newsletter')) {
                return;
            }

            app('newsletter')->registerSegmentCondition(new \Dashed\DashedEcommerceCore\Newsletter\OrderTotalCondition());
            app('newsletter')->registerSegmentCondition(new \Dashed\DashedEcommerceCore\Newsletter\LastOrderDateCondition());
            app('newsletter')->registerSegmentCondition(new \Dashed\DashedEcommerceCore\Newsletter\WishlistCondition());
            app('newsletter')->registerSegmentCondition(new \Dashed\DashedEcommerceCore\Newsletter\OrderCountCondition());
            app('newsletter')->registerSegmentCondition(new \Dashed\DashedEcommerceCore\Newsletter\PurchasedCondition());

            // De eigen nieuwsbrief moet overal te kiezen zijn waar een koppeling
            // als Laposta dat ook is. Zonder deze registratie staat hij wel bij
            // de formulieren en niet bij de bestellingen.
            forms()->builder(
                'orderApiClasses',
                array_merge(forms()->builder('orderApiClasses'), [
                    'newsletter-order-api' => [
                        'name' => 'Nieuwsbrieflijst in het CMS',
                        'class' => \Dashed\DashedEcommerceCore\Newsletter\NewsletterOrderAPI::class,
                    ],
                ])
            );
        });

        cms()->registerSettingsPage(DefaultEcommerceSettingsPage::class, 'Algemene Ecommerce', 'banknotes', 'Algemene Ecommerce instellingen');
        cms()->registerSettingsPage(InvoiceSettingsPage::class, 'Facturatie instellingen', 'document-check', 'Instellingen voor de facturatie');
        cms()->registerSettingsPage(OrderSettingsPage::class, 'Bestellingen', 'banknotes', 'Instellingen voor de bestellingen');
        cms()->registerSettingsPage(OrderLogTemplateResource::class, 'Bestel log templates', 'newspaper', 'Stel templates in voor bestel logs');
        cms()->registerSettingsPage(PaymentMethodResource::class, 'Betaalmethodes', 'credit-card', 'Stel handmatige betaalmethodes in');
        cms()->registerSettingsPage(VATSettingsPage::class, 'BTW instellingen', 'receipt-percent', 'Beheren hoe je winkel belastingen in rekening brengt');
        cms()->registerSettingsPage(OrderCancelSettingsPage::class, 'Annuleer bestelling instellingen', 'arrow-uturn-left', 'Beheer instellingen voor het annuleren van bestellingen');
        cms()->registerSettingsPage(\Dashed\DashedEcommerceCore\Filament\Pages\Settings\ReturnSettingsPage::class, 'Retour-instellingen', 'arrow-uturn-left', 'Beheer regels voor het automatisch goedkeuren van retouren');
        cms()->registerSettingsPage(\Dashed\DashedEcommerceCore\Filament\Resources\ApiClientResource::class, 'API-koppelingen', 'key', 'API-sleutels voor externe partijen, zoals een marketingbureau dat orderdata ophaalt');
        cms()->registerSettingsPage(\Dashed\DashedEcommerceCore\Filament\Pages\Settings\MetaCapiSettingsPage::class, 'Meta Conversions API', 'signal', 'Stuur aankopen ook vanaf de server naar Meta');
        cms()->registerSettingsPage(\Dashed\DashedEcommerceCore\Filament\Pages\Settings\MetaAudienceSettingsPage::class, 'Doelgroepen naar Meta', 'user-group', 'Nieuwsbrieflijsten, segmenten en prijsgroepen als Custom Audience naar Meta');
        cms()->registerSettingsPage(ProductSettingsPage::class, 'Product instellingen', 'shopping-bag', 'Beheren instellingen over je producten');
        cms()->registerSettingsPage(CheckoutSettingsPage::class, 'Afreken instellingen', 'shopping-cart', 'Je online betaalprocess aanpassen');
        cms()->registerSettingsPage(ShippingClassResource::class, 'Verzendklasses', 'truck', 'Is een product breekbaar of veel groter? Reken een meerprijs');
        cms()->registerSettingsPage(ShippingZoneResource::class, 'Verzendzones', 'truck', 'Bepaal waar je allemaal naartoe verstuurd');
        cms()->registerSettingsPage(ShippingMethodResource::class, 'Verzendmethodes', 'truck', 'Maak verzendmethodes aan');
        cms()->registerSettingsPage(POSSettingsPage::class, 'Point of Sale', 'banknotes', 'Bewerk je POS');
        cms()->registerSettingsPage(CustomerMatchSettingsPage::class, 'Google Ads Customer Match', 'megaphone', 'HTTPS-feed met gehashte klantdata voor Google Ads Customer Match');
        cms()->registerSettingsPage(\Dashed\DashedEcommerceCore\Filament\Pages\Settings\Gs1SettingsPage::class, 'GS1 / EAN instellingen', 'qr-code', 'Standaardwaarden voor het GS1-export en EAN-toewijzing');
        cms()->registerSettingsPage(\Dashed\DashedEcommerceCore\Filament\Pages\Settings\PrintQueueSettingsPage::class, 'Print queue', 'printer', 'Instellingen voor de print queue (auto print, health check, retentie)');
        cms()->registerSettingsPage(\Dashed\DashedEcommerceCore\Filament\Pages\Settings\DoelenSettingsPage::class, 'Verkoopdoelen', 'flag', 'Stel omzet- en bestellingsdoelen in per dag, week, maand en jaar');
        cms()->registerSettingsPage(\Dashed\DashedEcommerceCore\Filament\Pages\Settings\WishlistSettingsPage::class, 'Verlanglijst', 'heart', 'Verlanglijst aan of uit per site');
        cms()->registerSettingsPage(\Dashed\DashedEcommerceCore\Filament\Pages\Settings\OrderAddOnSettingsPage::class, 'Bijbestellen', 'archive-box-arrow-down', 'Klanten nog iets laten toevoegen dat in dezelfde doos meegaat');
        cms()->registerSettingsPage(\Dashed\DashedEcommerceCore\Filament\Pages\Settings\OnAccountSettingsPage::class, 'Op rekening', 'document-currency-euro', 'Betaaltermijn, kredietlimiet, blokkade en betaalherinneringen voor klanten op rekening');
        cms()->registerSettingsPage(\Dashed\DashedEcommerceCore\Filament\Pages\Settings\CustomerLoyaltySettingsPage::class, 'Klantenbinding', 'user-group', 'Opnieuw bestellen en het verwijsprogramma');
        cms()->registerSettingsPage(\Dashed\DashedEcommerceCore\Filament\Pages\Settings\QuoteSettingsPage::class, 'Offertes', 'document-text', 'Nummerformaat, geldigheidsduur, standaardteksten en herinneringen voor offertes');

        $package
            ->name('dashed-ecommerce-core')
            ->hasTranslations()
            ->hasRoutes([
                'frontend',
                'point-of-sale',
                'google-ads',
                'order-handled-frontend',
                'order-add-ons-frontend',
                'print-queue-api',
                'export-api',
                'product-reviews',
                'customer-loyalty',
            ])
            ->hasConfigFile([
                'dashed-ecommerce-core',
                'dompdf',
            ])
            ->hasViews()
            ->hasCommands([
                \Dashed\DashedEcommerceCore\Commands\SyncMetaAudiencesCommand::class,
                \Dashed\DashedEcommerceCore\Commands\SendDeliverySatisfactionCommand::class,
                \Dashed\DashedEcommerceCore\Commands\ProcessReferralsCommand::class,
                \Dashed\DashedEcommerceCore\Commands\ImportBelgianAddressesCommand::class,
                \Dashed\DashedEcommerceCore\Commands\PrivatizeProductExtraFilesCommand::class,
                \Dashed\DashedEcommerceCore\Commands\DisableOwnPaymentMethodsCommand::class,
                \Dashed\DashedEcommerceCore\Commands\MetaCapiTestCommand::class,
                CheckPastDuePreorderDatesForProductsWithoutStockCommand::class,
                \Dashed\DashedEcommerceCore\Commands\PrivatizeInvoicesCommand::class,
                \Dashed\DashedEcommerceCore\Commands\RequeueStalePrintJobsCommand::class,
                RecalculatePurchasesCommand::class,
                CancelOldOrders::class,
                SendInvoices::class,
                UpdateProductInformations::class,
                MigrateToV3::class,
                UpdateExpiredGlobalDiscountCodes::class,
                ClearOldCarts::class,
                SendAbandonedCartEmails::class,
                \Dashed\DashedEcommerceCore\Commands\SendOrderHandledFlowEmails::class,
                PruneCartLogs::class,
                BackfillOrderFlowEnrollmentReviewUrls::class,
                BackfillOrderFlowEnrollmentNextMailAt::class,
                \Dashed\DashedEcommerceCore\Commands\BackfillOrderProductStockStatus::class,
                \Dashed\DashedEcommerceCore\Commands\BackfillAbandonedCartConversions::class,
                \Dashed\DashedEcommerceCore\Commands\RebuildRecommendationCoPurchaseCommand::class,
                \Dashed\DashedEcommerceCore\Commands\PrintQueue\RetryFailedPrintJobsCommand::class,
                \Dashed\DashedEcommerceCore\Commands\PrintQueue\CleanupOldPrintJobsCommand::class,
                \Dashed\DashedEcommerceCore\Commands\PrintQueue\PrinterHealthCheckCommand::class,
                \Dashed\DashedEcommerceCore\Commands\PrintQueue\TestPrintBothCommand::class,
                \Dashed\DashedEcommerceCore\Commands\PrintQueue\BackfillPrintedShippingLabelsCommand::class,
                \Dashed\DashedEcommerceCore\Commands\CleanupPriceGroupUserPricingCommand::class,
                \Dashed\DashedEcommerceCore\Commands\SendDailyBriefingCommand::class,
                \Dashed\DashedEcommerceCore\Commands\CheckLowStock::class,
                \Dashed\DashedEcommerceCore\Commands\NotifyBackInStockCommand::class,
                \Dashed\DashedEcommerceCore\Commands\RunTimeBasedAutomationRules::class,
                \Dashed\DashedEcommerceCore\Commands\SendPaymentRemindersCommand::class,
                \Dashed\DashedEcommerceCore\Commands\ExpireQuotesCommand::class,
                \Dashed\DashedEcommerceCore\Commands\CheckRevenueAlarmCommand::class,
                \Dashed\DashedEcommerceCore\Commands\SendQuoteRemindersCommand::class,
                \Dashed\DashedEcommerceCore\Commands\IssueMissingGiftcardsCommand::class,
                \Dashed\DashedEcommerceCore\Commands\SendOrderAddOnRemindersCommand::class,
                \Dashed\DashedEcommerceCore\Commands\SendProductReviewRequestsCommand::class,
            ]);

    }

    public static function createDefaultPages(): void
    {
        if (! \Dashed\DashedCore\Models\Customsetting::get('product_overview_page_id')) {
            $page = new \Dashed\DashedPages\Models\Page();
            foreach (Locales::getActivatedLocalesFromSites() as $locale) {
                $page->setTranslation('name', $locale, 'Producten');
                $page->setTranslation('slug', $locale, 'producten');
                $page->setTranslation('content', $locale, [
                    [
                        'data' => [
                            'in_container' => true,
                            'top_margin' => true,
                            'bottom_margin' => true,
                        ],
                        'type' => 'all-products',
                    ],
                ]);
            }
            $page->save();

            \Dashed\DashedCore\Models\Customsetting::set('product_overview_page_id', $page->id);
        }

        if (! \Dashed\DashedCore\Models\Customsetting::get('orders_page_id')) {
            $page = new \Dashed\DashedPages\Models\Page();
            foreach (Locales::getActivatedLocalesFromSites() as $locale) {
                $page->setTranslation('name', $locale, 'Bestellingen');
                $page->setTranslation('slug', $locale, 'bestellingen');
                $page->setTranslation('content', $locale, [
                    [
                        'data' => [
                            'in_container' => true,
                            'top_margin' => true,
                            'bottom_margin' => true,
                        ],
                        'type' => 'orders-block',
                    ],
                ]);
            }
            $page->save();

            \Dashed\DashedCore\Models\Customsetting::set('orders_page_id', $page->id);

            $page->metadata()->create([
                'noindex' => true,
            ]);
        }

        if (! \Dashed\DashedCore\Models\Customsetting::get('wishlist_page_id')) {
            $page = new \Dashed\DashedPages\Models\Page();
            foreach (Locales::getActivatedLocalesFromSites() as $locale) {
                $page->setTranslation('name', $locale, match ($locale) {
                    'de' => 'Wunschliste', 'en' => 'Wishlist', default => 'Verlanglijst'
                });
                $page->setTranslation('slug', $locale, match ($locale) {
                    'de' => 'wunschliste', 'en' => 'wishlist', default => 'verlanglijst'
                });
                $page->setTranslation('content', $locale, [
                    [
                        'data' => ['in_container' => true, 'top_margin' => true, 'bottom_margin' => true],
                        'type' => 'wishlist-block',
                    ],
                ]);
            }
            $page->save();

            \Dashed\DashedCore\Models\Customsetting::set('wishlist_page_id', $page->id);

            $page->metadata()->create(['noindex' => true]);
        }

        if (! \Dashed\DashedCore\Models\Customsetting::get('order_page_id')) {
            $page = new \Dashed\DashedPages\Models\Page();
            foreach (Locales::getActivatedLocalesFromSites() as $locale) {
                $page->setTranslation('name', $locale, 'Bestelling');
                $page->setTranslation('slug', $locale, 'bestelling');
                $page->setTranslation('content', $locale, [
                    [
                        'data' => [
                            'in_container' => true,
                            'top_margin' => true,
                            'bottom_margin' => true,
                        ],
                        'type' => 'view-order-block',
                    ],
                ]);
            }
            $page->save();

            \Dashed\DashedCore\Models\Customsetting::set('order_page_id', $page->id);

            $page->metadata()->create([
                'noindex' => true,
            ]);
        }

        if (! \Dashed\DashedCore\Models\Customsetting::get('cart_page_id')) {
            $page = new \Dashed\DashedPages\Models\Page();
            foreach (Locales::getActivatedLocalesFromSites() as $locale) {
                $page->setTranslation('name', $locale, 'Winkelwagen');
                $page->setTranslation('slug', $locale, 'winkelwagen');
                $page->setTranslation('content', $locale, [
                    [
                        'data' => [
                            'in_container' => true,
                            'top_margin' => true,
                            'bottom_margin' => true,
                        ],
                        'type' => 'cart-block',
                    ],
                ]);
            }
            $page->save();

            \Dashed\DashedCore\Models\Customsetting::set('cart_page_id', $page->id);
        }

        if (! \Dashed\DashedCore\Models\Customsetting::get('checkout_page_id')) {
            $page = new \Dashed\DashedPages\Models\Page();
            foreach (Locales::getActivatedLocalesFromSites() as $locale) {
                $page->setTranslation('name', $locale, 'Afrekenen');
                $page->setTranslation('slug', $locale, 'afrekenen');
                $page->setTranslation('content', $locale, [
                    [
                        'data' => [
                            'in_container' => true,
                            'top_margin' => true,
                            'bottom_margin' => true,
                        ],
                        'type' => 'checkout-block',
                    ],
                ]);
            }
            $page->save();

            \Dashed\DashedCore\Models\Customsetting::set('checkout_page_id', $page->id);
        }

        \Dashed\DashedEcommerceCore\Support\DefaultReturnPage::createIfMissing();
    }

    protected function registerPopupTemplates(): void
    {
        if (! class_exists(\Dashed\DashedPopups\PopupTemplates\PopupTemplateRegistry::class)) {
            return;
        }

        $registry = \Dashed\DashedPopups\PopupTemplates\PopupTemplateRegistry::class;

        $registry::register('welkom_10_korting', [
            'label' => 'Welkom: 10% korting (email capture)',
            'attributes' => [
                'type' => 'discount',
                'active' => false,
                'title' => 'Krijg 10% welkomstkorting',
                'discount_percentage' => 10,
                'discount_valid_days' => 14,
                'auto_apply_discount' => true,
                'trigger_type' => 'delay',
                'trigger_value' => 8,
                'show_again_after' => 20160,
            ],
            'blocks' => [
                ['type' => 'heading', 'data' => ['text' => 'Welkom!', 'level' => 'h2']],
                ['type' => 'discount_highlight', 'data' => ['label' => 'Krijg nu', 'value' => '10%', 'suffix' => 'korting']],
                ['type' => 'paragraph', 'data' => ['text' => 'Vul je e-mailadres in en ontvang direct een kortingscode in je mand.']],
                ['type' => 'usp_list', 'data' => ['items' => [
                    'Geldig op alle producten',
                    '14 dagen geldig',
                    'Eenmalig te gebruiken',
                ]]],
            ],
        ]);

        $registry::register('exit_intent_last_chance', [
            'label' => 'Exit-intent: laatste kans (email capture)',
            'attributes' => [
                'type' => 'discount',
                'active' => false,
                'title' => 'Wacht nog even!',
                'discount_percentage' => 10,
                'discount_valid_days' => 14,
                'auto_apply_discount' => true,
                'trigger_type' => 'exit_intent',
                'trigger_value' => 0,
                'show_again_after' => 20160,
            ],
            'blocks' => [
                ['type' => 'heading', 'data' => ['text' => 'Wacht nog even!', 'level' => 'h2']],
                ['type' => 'paragraph', 'data' => ['text' => 'Voor je gaat: een laatste kans op 10% korting op je bestelling.']],
                ['type' => 'discount_highlight', 'data' => ['label' => 'Speciaal voor jou', 'value' => '10%', 'suffix' => 'korting']],
                ['type' => 'usp_list', 'data' => ['items' => [
                    'Geldig op alle producten',
                    '14 dagen geldig',
                    'Eenmalig te gebruiken',
                ]]],
            ],
        ]);

        $registry::register('seasonal_campaign', [
            'label' => 'Seasonal: Black Friday / kerst (email capture)',
            'attributes' => [
                'type' => 'discount',
                'active' => false,
                'title' => 'Speciale aanbieding',
                'discount_percentage' => 15,
                'discount_valid_days' => 7,
                'auto_apply_discount' => true,
                'trigger_type' => 'scroll',
                'trigger_value' => 40,
                'show_again_after' => 10080,
            ],
            'blocks' => [
                ['type' => 'heading', 'data' => ['text' => 'Speciale aanbieding', 'level' => 'h2']],
                ['type' => 'paragraph', 'data' => ['text' => 'Voeg hier je seizoenstekst toe en pas het kortingspercentage aan naar behoefte.']],
                ['type' => 'discount_highlight', 'data' => ['label' => 'Tijdelijk', 'value' => '15%', 'suffix' => 'korting']],
            ],
        ]);
    }

    /**
     * The Aurora dashboard widgets, only when the Aurora layout is on. With
     * DASHED_CMS_LAYOUT=classic this is empty and the old dashboard stays.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function auroraDashboardWidgets(): array
    {
        if (! class_exists(\Dashed\DashedCore\Classes\CmsLayout::class) || ! \Dashed\DashedCore\Classes\CmsLayout::enabled()) {
            return [];
        }

        return [
            'ec-aurora-kpis' => ['widget' => \Dashed\DashedEcommerceCore\Filament\Widgets\Aurora\KpiRowWidget::class, 'label' => 'Kerncijfers', 'width' => 'full', 'sort' => -40],
            'ec-aurora-revenue-trend' => ['widget' => \Dashed\DashedEcommerceCore\Filament\Widgets\Aurora\RevenueTrendChart::class, 'label' => 'Omzetontwikkeling', 'width' => 3, 'sort' => -30],
            'ec-aurora-sales-channels' => ['widget' => \Dashed\DashedEcommerceCore\Filament\Widgets\Aurora\SalesChannelsWidget::class, 'label' => 'Omzet per verkoopkanaal', 'width' => 2, 'sort' => -20],
            'ec-aurora-recent-orders' => ['widget' => \Dashed\DashedEcommerceCore\Filament\Widgets\Aurora\RecentOrdersWidget::class, 'label' => 'Recente bestellingen', 'width' => 2, 'sort' => -15],
        ];
    }
}
