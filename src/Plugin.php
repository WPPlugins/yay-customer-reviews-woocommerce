<?php
namespace YayRev;

defined( 'ABSPATH' ) || exit;

use YayRev\Admin\AdminMenu;
use YayRev\Contracts\SettingsInterface;
use YayRev\Repositories\SettingsRepository;
use YayRev\Repositories\ReviewRepository;
use YayRev\Repositories\EmailQueueRepository;
use YayRev\Repositories\ImportRepository;
use YayRev\Repositories\QnaQuestionRepository;
use YayRev\Repositories\QnaAnswerRepository;
use YayRev\Services\AppearanceService;
use YayRev\Services\QnaService;
use YayRev\Services\ReviewService;
use YayRev\Services\ReviewPurchaseService;
use YayRev\Services\ReviewLimitService;
use YayRev\Services\OrderReviewStatusService;
use YayRev\Services\PurchaseQueryService;
use YayRev\Services\RatingLinkService;
use YayRev\Services\MediaService;
use YayRev\Support\Sanitize;
use YayRev\Support\ProductExclusionFilter;
use YayRev\Services\EmailService;
use YayRev\Services\EmailTrackingService;
use YayRev\Services\AnalyticsService;
use YayRev\Services\ImportService;
use YayRev\Services\RatingTypeService;
use YayRev\Services\WidgetReviewService;
use YayRev\Services\ReviewDisplayService;
use YayRev\Services\RatingSummaryService;
use YayRev\Services\ReviewReplyService;
use YayRev\Shortcodes\ShortcodeRegistry;
use YayRev\Shortcodes\AllReviewsShortcode;
use YayRev\Http\Controllers\WidgetController;
use YayRev\Http\Controllers\RatingLinkController;
use YayRev\Http\Controllers\SettingsController;
use YayRev\Http\Controllers\MediaController;
use YayRev\Http\Controllers\EmailController;
use YayRev\Http\Controllers\TrackingController;
use YayRev\Http\Controllers\AnalyticsController;
use YayRev\Http\Controllers\ImportController;
use YayRev\Http\Controllers\ToolsController;
use YayRev\Http\Controllers\AutomationController;
use YayRev\Http\Controllers\RatingTypeController;
use YayRev\Http\Controllers\ReviewFilterController;
use YayRev\Http\Controllers\QnaAdminController;
use YayRev\Http\Controllers\QnaPublicController;
use YayRev\Services\QnaSpamService;
use YayRev\Services\QnaEmailService;
use YayRev\Hooks\QnaTabHooks;
use YayRev\Hooks\ReviewFormHooks;
use YayRev\Hooks\MediaUploadHooks;
use YayRev\Hooks\ReviewDisplayHooks;
use YayRev\Hooks\EmailSchedulerHooks;
use YayRev\Hooks\WooReviewRequestHooks;
use YayRev\Hooks\ImportHooks;
use YayRev\Hooks\ProductMetaHooks;
use YayRev\Hooks\CategoryMetaHooks;
use YayRev\Hooks\RatingDisplayHooks;
use YayRev\Hooks\RatingSummaryHooks;
use YayRev\Hooks\ReviewFilterHooks;
use YayRev\Hooks\SchemaHooks;
use YayRev\Hooks\ReviewEnhancedAdminHooks;
use YayRev\Hooks\ReviewReplyAdminHooks;
use YayRev\Hooks\ReviewActionHooks;
use YayRev\Hooks\AdminReviewNotificationHooks;
use YayRev\Hooks\OrderEditHooks;
use YayRev\Hooks\OrderListColumnHooks;
use YayRev\Http\Controllers\OrderManualReminderController;
use YayRev\Http\Controllers\AdminReviewController;
use YayRev\Http\Controllers\ReviewController;
use YayRev\Http\Controllers\MyAccountController;
use YayRev\Services\MyAccountService;
use YayRev\Hooks\MyAccountHooks;
use YayRev\Http\Controllers\AdminController;
use YayRev\Services\SchemaService;
use YayRev\Support\Installer;
use YayRev\Support\Assets;
use YayRev\Register\RegisterFacade;
use YayRev\Integrations\YayMail\Bootstrap as YayMailBootstrap;
use YayRev\Support\Capabilities;

class Plugin {
    private static ?Plugin $instance = null;
    private Container $container;
    private bool $booted = false;

    public static function get_instance(): Plugin {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        $this->container = Container::get_instance();
    }

    /**
     * Boot the plugin
     */
    public function boot(): void {
        if ($this->booted) {
            return;
        }

        $this->register_bindings();
        $this->register_hooks();

        // Check for DB upgrades
        Installer::maybe_upgrade();

        $this->booted = true;

        do_action('yayrev_loaded');
    }

    /**
     * Register service bindings
     */
    private function register_bindings(): void {

        // Admin Menu
        $this->container->singleton(RegisterFacade::class, function () {
            return new RegisterFacade();
        });
        $this->container->singleton(AdminMenu::class, function () {
            return new AdminMenu();
        });

        // Settings
        $this->container->singleton(SettingsInterface::class, function () {
            return new SettingsRepository();
        });

        // Repositories
        $this->container->singleton(ReviewRepository::class, function () {
            return new ReviewRepository();
        });

        // Services
        $this->container->singleton(ReviewService::class, function ($c) {
            return new ReviewService(
                $c->get(SettingsInterface::class),
                $c->get(ReviewRepository::class)
            );
        });

        $this->container->singleton(ReviewPurchaseService::class, function ($c) {
            return new ReviewPurchaseService($c->get(ReviewLimitService::class));
        });

        $this->container->singleton(ReviewLimitService::class, function ($c) {
            return new ReviewLimitService($c->get(SettingsInterface::class), new PurchaseQueryService());
        });

        $this->container->singleton(MediaService::class, function ($c) {
            return new MediaService($c->get(SettingsInterface::class));
        });

        // Widget Review Service
        $this->container->singleton(WidgetReviewService::class, function ($c) {
            return new WidgetReviewService($c->get(SettingsInterface::class));
        });

        // Shortcodes
        $this->container->singleton(ShortcodeRegistry::class, function () {
            return new ShortcodeRegistry();
        });

        $this->container->singleton(AllReviewsShortcode::class, function ($c) {
            return new AllReviewsShortcode(
                $c->get(SettingsInterface::class),
                $c->get(WidgetReviewService::class),
                $c->get(MediaService::class)
            );
        });

        // Review Display Service (handles reviewer name formatting, etc.)
        $this->container->singleton(ReviewDisplayService::class, function ($c) {
            return new ReviewDisplayService($c->get(SettingsInterface::class));
        });

        // Avatar Service (single source of truth for reviewer-avatar rendering)
        $this->container->singleton(\YayRev\Services\AvatarService::class, function () {
            return new \YayRev\Services\AvatarService();
        });

        // Rating Type Service
        $this->container->singleton(RatingTypeService::class, function ($c) {
            return new RatingTypeService($c->get(SettingsInterface::class));
        });

        // Controllers
        $this->container->singleton(SettingsController::class, function ($c) {
            return new SettingsController($c->get(SettingsInterface::class));
        });

        $this->container->singleton(MediaController::class, function ($c) {
            return new MediaController(
                $c->get(MediaService::class),
                $c->get(ReviewRepository::class)
            );
        });

        // Hooks
        $this->container->singleton(ReviewFormHooks::class, function ($c) {
            return new ReviewFormHooks(
                $c->get(SettingsInterface::class),
                $c->get(ReviewService::class),
                $c->get(ReviewPurchaseService::class),
                $c->get(ReviewLimitService::class),
                );
        });

        $this->container->singleton(MediaUploadHooks::class, function ($c) {
            return new MediaUploadHooks($c->get(MediaService::class));
        });

        $this->container->singleton(ReviewDisplayHooks::class, function ($c) {
            return new ReviewDisplayHooks(
                $c->get(SettingsInterface::class),
                $c->get(MediaService::class),
                );
        });

        // Storefront colour tone
        $this->container->singleton(AppearanceService::class, function ($c) {
            return new AppearanceService($c->get(SettingsInterface::class));
        });

        // Assets
        $this->container->singleton(Assets::class, function ($c) {
            return new Assets(
                $c->get(ReviewService::class),
                $c->get(QnaService::class),
                $c->get(AppearanceService::class)
            );
        });

        // Email Queue Repository
        $this->container->singleton(EmailQueueRepository::class, function () {
            return new EmailQueueRepository();
        });

        // Email Tracking Service
        $this->container->singleton(EmailTrackingService::class, function () {
            return new EmailTrackingService();
        });

        // Product Exclusion Filter (shared by every reminder channel: email, WhatsApp, …)
        $this->container->singleton(ProductExclusionFilter::class, function ($c) {
            return new ProductExclusionFilter($c->get(SettingsInterface::class));
        });

        // Email Service
        $this->container->singleton(EmailService::class, function ($c) {
            return new EmailService(
                $c->get(SettingsInterface::class),
                $c->get(EmailQueueRepository::class),
                $c->get(ProductExclusionFilter::class),
                $c->get(EmailTrackingService::class),
                $c->get(ReviewLimitService::class)
            );
        });

        // Email Controller
        $this->container->singleton(EmailController::class, function ($c) {
            return new EmailController(
                $c->get(EmailService::class),
                $c->get(EmailQueueRepository::class),
                $c->get(EmailTrackingService::class)
            );
        });

        // Tracking Controller
        $this->container->singleton(TrackingController::class, function ($c) {
            return new TrackingController(
                $c->get(EmailTrackingService::class)
            );
        });

        // Email Scheduler Hooks (email channel only)
        $this->container->singleton(EmailSchedulerHooks::class, function ($c) {
            return new EmailSchedulerHooks(
                $c->get(SettingsInterface::class),
                $c->get(EmailService::class),
                $c->get(QnaEmailService::class),
                $c->get(EmailQueueRepository::class)
            );
        });

        // Turns off WooCommerce's own review-request email while YayReviews is active
        $this->container->singleton(WooReviewRequestHooks::class, function () {
            return new WooReviewRequestHooks();
        });

        // Review Enhanced Admin Hooks (title & media columns)
        $this->container->singleton(ReviewEnhancedAdminHooks::class, function () {
            return new ReviewEnhancedAdminHooks();
        });

        // Review Reply Admin Hooks (Reply to review popup on WC review screens)
        $this->container->singleton(ReviewReplyAdminHooks::class, function ($c) {
            return new ReviewReplyAdminHooks($c->get(ReviewReplyService::class));
        });

        // Analytics Service
        $this->container->singleton(AnalyticsService::class, function ($c) {
            $service = new AnalyticsService(
                $c->get(ReviewRepository::class),
                $c->get(EmailQueueRepository::class),
                $c->get(EmailTrackingService::class),
                $c->get(MediaService::class)
            );
            return $service;
        });

        // Analytics Controller
        $this->container->singleton(AnalyticsController::class, function ($c) {
            return new AnalyticsController(
                $c->get(AnalyticsService::class)
            );
        });

        // Import Repository
        $this->container->singleton(ImportRepository::class, function () {
            return new ImportRepository();
        });

        // Import Service
        $this->container->singleton(ImportService::class, function ($c) {
            return new ImportService(
                $c->get(ImportRepository::class),
                $c->get(MediaService::class)
            );
        });

        // Import Controller
        $this->container->singleton(ImportController::class, function ($c) {
            return new ImportController(
                $c->get(ImportService::class),
                $c->get(ImportRepository::class)
            );
        });

        // Import Hooks
        $this->container->singleton(ImportHooks::class, function ($c) {
            return new ImportHooks(
                $c->get(ImportService::class)
            );
        });

        // Product Meta Hooks (rating type assignment)
        $this->container->singleton(ProductMetaHooks::class, function ($c) {
            return new ProductMetaHooks(
                $c->get(RatingTypeService::class)
            );
        });

        // Category Meta Hooks (rating type assignment)
        $this->container->singleton(CategoryMetaHooks::class, function ($c) {
            return new CategoryMetaHooks(
                $c->get(RatingTypeService::class)
            );
        });

        // Rating Display Hooks (frontend rating replacement)
        $this->container->singleton(RatingDisplayHooks::class, function ($c) {
            return new RatingDisplayHooks(
                $c->get(RatingTypeService::class),
                $c->get(SettingsInterface::class)
            );
        });

        // Rating Summary Service
        $this->container->singleton(RatingSummaryService::class, function ($c) {
            return new RatingSummaryService(
                $c->get(SettingsInterface::class),
                $c->get(ReviewRepository::class),
                $c->get(RatingTypeService::class)
            );
        });

        // Rating Summary Hooks
        $this->container->singleton(RatingSummaryHooks::class, function ($c) {
            return new RatingSummaryHooks(
                $c->get(SettingsInterface::class),
                $c->get(RatingSummaryService::class),
                $c->get(ReviewRepository::class),
                $c->get(Services\ReviewFilterService::class)
            );
        });

        // Review Filter Hooks (AJAX filtering)
        $this->container->singleton(ReviewFilterHooks::class, function ($c) {
            return new ReviewFilterHooks(
                $c->get(SettingsInterface::class),
                $c->get(Services\ReviewFilterService::class)
            );
        });

        // Schema Service (SEO rich snippets)
        $this->container->singleton(SchemaService::class, function ($c) {
            return new SchemaService(
                $c->get(SettingsInterface::class),
                $c->get(RatingSummaryService::class),
                $c->get(ReviewRepository::class)
            );
        });

        // Schema Hooks (SEO plugin integration)
        $this->container->singleton(SchemaHooks::class, function ($c) {
            return new SchemaHooks(
                $c->get(SchemaService::class)
            );
        });

        // Admin Controller
        $this->container->singleton(AdminController::class, function () {
            return new AdminController();
        });

        // Tools Controller
        $this->container->singleton(ToolsController::class, function ($c) {
            return new ToolsController(
                );
        });

        // Automation Controller
        $this->container->singleton(AutomationController::class, function ($c) {
            return new AutomationController(
                $c->get(SettingsInterface::class)
            );
        });

        // Rating Type Controller
        $this->container->singleton(RatingTypeController::class, function ($c) {
            return new RatingTypeController(
                $c->get(RatingTypeService::class)
            );
        });

        // Review Filter Service & Controller (AJAX filtering)
        $this->container->singleton(Services\ReviewFilterService::class, function ($c) {
            return new Services\ReviewFilterService(
                $c->get(SettingsInterface::class)
            );
        });
        $this->container->singleton(ReviewFilterController::class, function ($c) {
            return new ReviewFilterController(
                $c->get(Services\ReviewFilterService::class)
            );
        });

        // Widget Controller
        $this->container->singleton(WidgetController::class, function ($c) {
            return new WidgetController(
                $c->get(WidgetReviewService::class),
                $c->get(Hooks\NewReviewPageHooks::class)
            );
        });

        // Review Reply Service
        $this->container->singleton(ReviewReplyService::class, function ($c) {
            return new ReviewReplyService(
                $c->get(SettingsInterface::class),
                $c->get(ReviewRepository::class),
                $c->get(ReviewLimitService::class)
            );
        });

        // Review Controller (edit/reply endpoints)
        $this->container->singleton(ReviewController::class, function ($c) {
            return new ReviewController(
                $c->get(ReviewReplyService::class),
                $c->get(ReviewRepository::class),
                $c->get(RatingTypeService::class)
            );
        });

        // My Account Service
        $this->container->singleton(MyAccountService::class, function ($c) {
            return new MyAccountService(
                $c->get(SettingsInterface::class),
                $c->get(ReviewReplyService::class),
                $c->get(RatingTypeService::class)
                );
        });

        // My Account Hooks (WooCommerce My Account reviews tab)
        $this->container->singleton(MyAccountHooks::class, function ($c) {
            return new MyAccountHooks(
                $c->get(MyAccountService::class),
                $c->get(ReviewLimitService::class),
                new PurchaseQueryService()
            );
        });

        // Single Review Page Hooks (/reviews/{id} route)
        $this->container->singleton(Hooks\SingleReviewHooks::class, function ($c) {
            return new Hooks\SingleReviewHooks(
                $c->get(MediaService::class),
                $c->get(SettingsInterface::class)
            );
        });

        // New Review Page Hooks (/reviews/new route) - free + Pro, uses the native
        // comment_form(), not the Pro widget.
        $this->container->singleton(Hooks\NewReviewPageHooks::class, function () {
            return new Hooks\NewReviewPageHooks();
        });

        $this->container->singleton(RatingLinkService::class, function ($c) {
            return new RatingLinkService(new PurchaseQueryService(), $c->get(RatingTypeService::class), $c->get(ReviewRepository::class), $c->get(ReviewService::class), $c->get(MediaService::class), $c->get(ReviewLimitService::class));
        });

        $this->container->singleton(RatingLinkController::class, function ($c) {
            return new RatingLinkController($c->get(RatingLinkService::class));
        });

        // My Account Controller (REST API for reviews pagination)
        $this->container->singleton(MyAccountController::class, function ($c) {
            return new MyAccountController(
                $c->get(MyAccountService::class)
            );
        });

        // Review Action Hooks (frontend edit/reply buttons)
        $this->container->singleton(ReviewActionHooks::class, function ($c) {
            return new ReviewActionHooks(
                $c->get(SettingsInterface::class),
                $c->get(ReviewReplyService::class),
                $c->get(RatingTypeService::class)
            );
        });

        // Admin new-review email notification hook
        $this->container->singleton(AdminReviewNotificationHooks::class, function ($c) {
            return new AdminReviewNotificationHooks($c->get(SettingsInterface::class));
        });

        // Q&A Repositories
        $this->container->singleton(QnaQuestionRepository::class, function () {
            return new QnaQuestionRepository();
        });
        $this->container->singleton(QnaAnswerRepository::class, function () {
            return new QnaAnswerRepository();
        });

        // Q&A Service
        $this->container->singleton(QnaService::class, function ($c) {
            return new QnaService(
                $c->get(SettingsInterface::class),
                $c->get(QnaQuestionRepository::class),
                $c->get(QnaAnswerRepository::class)
            );
        });

        // Q&A Spam Service
        $this->container->singleton(QnaSpamService::class, function ($c) {
            return new QnaSpamService($c->get(SettingsInterface::class));
        });

        // Q&A Email Service
        $this->container->singleton(QnaEmailService::class, function ($c) {
            return new QnaEmailService(
                $c->get(SettingsInterface::class),
                $c->get(EmailQueueRepository::class),
                $c->get(QnaQuestionRepository::class),
                $c->get(QnaAnswerRepository::class)
            );
        });

        // Q&A Admin Controller
        $this->container->singleton(QnaAdminController::class, function ($c) {
            return new QnaAdminController(
                $c->get(SettingsInterface::class),
                $c->get(QnaService::class),
                $c->get(QnaEmailService::class),
                $c->get(QnaQuestionRepository::class),
                $c->get(QnaAnswerRepository::class)
            );
        });

        // Q&A Public Controller
        $this->container->singleton(QnaPublicController::class, function ($c) {
            return new QnaPublicController(
                $c->get(QnaService::class),
                $c->get(QnaSpamService::class),
                $c->get(QnaEmailService::class),
                $c->get(QnaQuestionRepository::class),
                $c->get(QnaAnswerRepository::class),
                $c->get(ReviewDisplayService::class)
            );
        });

        // Q&A Tab Hooks
        $this->container->singleton(QnaTabHooks::class, function ($c) {
            return new QnaTabHooks(
                $c->get(SettingsInterface::class),
                $c->get(QnaQuestionRepository::class)
            );
        });

        // Order edit — manual reminder button, bulk action, REST endpoint
        $this->container->singleton(OrderEditHooks::class, function ($c) {
            return new OrderEditHooks(
                $c->get(EmailService::class),
                $c->get(SettingsInterface::class)
            );
        });
        $this->container->singleton(OrderManualReminderController::class, function ($c) {
            return new OrderManualReminderController($c->get(EmailService::class), $c->get(EmailQueueRepository::class));
        });
        $this->container->singleton(OrderReviewStatusService::class, function ($c) {
            return new OrderReviewStatusService($c->get(ReviewLimitService::class));
        });

        $this->container->singleton(OrderListColumnHooks::class, function ($c) {
            return new OrderListColumnHooks($c->get(EmailService::class));
        });

        // YayMail Integration (conditional - only loads when YayMail active)
        $this->container->singleton(YayMailBootstrap::class, function ($c) {
            return YayMailBootstrap::get_instance(
                $c->get(SettingsInterface::class)
            );
        });
    }

    /**
     * Register WordPress hooks
     */
    private function register_hooks(): void {
        // REST API
        add_action('rest_api_init', [$this, 'register_rest_routes']);

        // Load textdomain
        add_action('init', [$this, 'load_textdomain']);

        // Flush rewrite rules once per version, after all routes/endpoints registered at init 10
        add_action('init', [Support\RewriteRules::class, 'maybe_flush'], 20);

        // Register shortcodes
        add_action('init', function () {
            $this->container->get(ShortcodeRegistry::class)->register();
        });

        // Invalidate widget cache on review changes
        add_action('comment_post', function ($comment_id) {
            $comment = get_comment($comment_id);
            if ($comment && $comment->comment_type === 'review') {
                $this->container->get(WidgetReviewService::class)->invalidate_cache();
            }
        });
        add_action('edit_comment', function ($comment_id) {
            $comment = get_comment($comment_id);
            if ($comment && $comment->comment_type === 'review') {
                $this->container->get(WidgetReviewService::class)->invalidate_cache();
            }
        });
        add_action('deleted_comment', function () {
            $this->container->get(WidgetReviewService::class)->invalidate_cache();
        });

        // Invalidate purchase dropdown cache when order status changes
        add_action('woocommerce_order_status_changed', function ($order_id, $old_status, $new_status) {
            $this->container->get(ReviewPurchaseService::class)->invalidate_cache_purchase_dropdown((int) $order_id, (string) $new_status);
        }, 10, 3);

        // Admin notices
        add_action('admin_notices', [$this, 'activation_notice']);
        add_action('admin_notices', [$this, 'migration_notice']);

        // Disable WordPress emoji scripts and styles
        if ( apply_filters( 'yayrev_should_disable_wp_emoji_scripts_and_styles', true ) ) {
            remove_action('wp_head', 'print_emoji_detection_script', 7);
            remove_action('admin_print_scripts', 'print_emoji_detection_script');
            remove_action('wp_print_styles', 'print_emoji_styles');
            remove_action('admin_print_styles', 'print_emoji_styles');
            remove_filter('the_content_feed', 'wp_staticize_emoji');
            remove_filter('comment_text_rss', 'wp_staticize_emoji');
            remove_filter('wp_mail', 'wp_staticize_emoji_for_email');
        }

        // Allow SVG uploads
        add_filter('upload_mimes', function (array $mimes): array {
            if ($this->is_yayrev_upload()) {
                $mimes['svg'] = 'image/svg+xml';
            }

            return $mimes;
        });

        // Sanitize SVG files on upload
        add_filter('wp_handle_upload_prefilter', [$this, 'sanitize_svg_on_upload']);
        add_filter('wp_handle_sideload_prefilter', [$this, 'sanitize_svg_on_upload']);

        $this->container->get(RegisterFacade::class)->register();
        $this->container->get(AdminMenu::class)->register();
        if ( apply_filters( 'yayrev_enable_product_review_ui', true ) ) {
            // Review form hooks
            $this->container->get(ReviewFormHooks::class)->register();
            // Review display hooks
            $this->container->get(ReviewDisplayHooks::class)->register();
        }

        // Media upload hooks
        $this->container->get(MediaUploadHooks::class)->register();

        // Assets
        $this->container->get(Assets::class)->register();

        // Q&A tab (product page)
        $this->container->get(QnaTabHooks::class)->register();

        // Email scheduler hooks (email channel only)
        $this->container->get(EmailSchedulerHooks::class)->register();

        // Stop WooCommerce's own review-request email so customers aren't asked twice
        $this->container->get(WooReviewRequestHooks::class)->register();

        // Tracking controller hooks (for pixel/click tracking)
        $this->container->get(TrackingController::class)->register();

        // Review enhanced admin hooks (title & media columns)
        $this->container->get(ReviewEnhancedAdminHooks::class)->register();

        // Review reply admin hooks (Reply to review popup on WC review screens)
        $this->container->get(ReviewReplyAdminHooks::class)->register();

        // Import hooks
        $this->container->get(ImportHooks::class)->register();

        // Product meta hooks (rating type assignment)
        $this->container->get(ProductMetaHooks::class)->register();

        // Category meta hooks (rating type assignment)
        $this->container->get(CategoryMetaHooks::class)->register();

        // Rating display hooks (frontend rating replacement)
        $this->container->get(RatingDisplayHooks::class)->register();

        // Rating summary hooks (overall ratings display)
        $this->container->get(RatingSummaryHooks::class)->register();

        // Review filter hooks (AJAX filtering)
        $this->container->get(ReviewFilterHooks::class)->register();

        // Schema hooks (SEO rich snippets)
        $this->container->get(SchemaHooks::class)->register();

        // Review action hooks (edit/reply buttons)
        $this->container->get(ReviewActionHooks::class)->register();

        // Admin new-review email notification
        $this->container->get(AdminReviewNotificationHooks::class)->register();

        // Order edit — manual reminder button + bulk action
        $this->container->get(OrderEditHooks::class)->register();

        // Orders list — "Automation Last Sent" column
        $this->container->get(OrderListColumnHooks::class)->register();
        $this->container->get(OrderReviewStatusService::class)->register();

        // My Account hooks (reviews tab)
        $this->container->get(MyAccountHooks::class)->register();

        // Single review page (/reviews/{id})
        $this->container->get(Hooks\SingleReviewHooks::class)->register();

        // New review page (/reviews/new)
        $this->container->get(Hooks\NewReviewPageHooks::class)->register();

        // YayMail integration (conditional - loads only when YayMail is active)
        $this->container->get(YayMailBootstrap::class);
    }

    /**
     * Register REST routes
     */
    public function register_rest_routes(): void {
        $this->container->get(AdminController::class)->register_routes();
        $this->container->get(SettingsController::class)->register_routes();
        $this->container->get(MediaController::class)->register_routes();
        $this->container->get(EmailController::class)->register_routes();
        $this->container->get(TrackingController::class)->register_routes();
        $this->container->get(AnalyticsController::class)->register_routes();
        $this->container->get(ImportController::class)->register_routes();
        $this->container->get(ToolsController::class)->register_routes();
        $this->container->get(AutomationController::class)->register_routes();
        $this->container->get(OrderManualReminderController::class)->register_routes();
        $this->container->get(RatingTypeController::class)->register_routes();
        $this->container->get(ReviewController::class)->register_routes();
        $this->container->get(ReviewFilterController::class)->register_routes();
        $this->container->get(WidgetController::class)->register_routes();
        $this->container->get(RatingLinkController::class)->register_routes();
        $this->container->get(QnaPublicController::class)->register_routes();
        $this->container->get(MyAccountController::class)->register_routes();
        $this->container->get(QnaAdminController::class)->register_routes();
        $this->container->get(AdminReviewController::class)->register_routes();
    }

    /**
     * Load plugin textdomain
     */
    public function load_textdomain(): void {
        load_plugin_textdomain(
            'yay-customer-reviews-woocommerce',
            false,
            dirname(YAYREV_PLUGIN_BASENAME) . '/languages'
        );
    }

    /**
     * Show activation notice
     */
    public function activation_notice(): void {
        if (!get_transient('yayrev_activated')) {
            return;
        }

        delete_transient('yayrev_activated');

        ?>
        <div class="notice notice-success is-dismissible">
            <p>
                <?php
                printf(
                    esc_html__('Thank you for installing YayReviews! %1$sGet started%2$s', 'yay-customer-reviews-woocommerce'),
                    '<a href="' . esc_url(admin_url('admin.php?page=yayreviews')) . '">',
                    '</a>'
                );
                ?>
            </p>
        </div>
        <?php
    }

    /**
     * Show migration notice (one-time after legacy upgrade)
     */
    public function migration_notice(): void {
        if (!get_transient('yayrev_migrated_notice')) {
            return;
        }

        delete_transient('yayrev_migrated_notice');

        ?>
        <div class="notice notice-info is-dismissible">
            <p>
                <strong><?php esc_html_e('YayReviews:', 'yay-customer-reviews-woocommerce'); ?></strong>
                <?php esc_html_e('Database migrated to new version. Email queue was reset. Please reconfigure your settings.', 'yay-customer-reviews-woocommerce'); ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=yayreviews')); ?>">
                    <?php esc_html_e('Go to Settings', 'yay-customer-reviews-woocommerce'); ?>
                </a>
            </p>
        </div>
        <?php
    }

    /**
     * Get container
     */
    public function container(): Container {
        return $this->container;
    }

    /**
     * Check the current upload from YayReviews admin page.
     */
    private function is_yayrev_upload(): bool {
        // Only the settings image picker uploads through here (SVG allowed).
        if (!Capabilities::can(Capabilities::MANAGE_SETTINGS)) {
            return false;
        }

        // upload request (async-upload.php).
        $request_flag = $_POST['yayrev_upload'] ?? $_REQUEST['yayrev_upload'] ?? '';
        if ((string) $request_flag === '1') {
            return true;
        }

        // wp.media allowed mime types in YayReviews page.
        if (function_exists('get_current_screen')) {
            $screen = get_current_screen();
            if ($screen && $screen->id === 'yaycommerce_page_yayreviews') {
                return true;
            }
        }

        return false;
    }

    /**
     * Sanitize SVG file content on upload.
     *
     * @param array $file The upload file array from WordPress.
     * @return array The (possibly modified) file array.
     */
    public function sanitize_svg_on_upload(array $file): array {
        $ext = strtolower(pathinfo($file['name'] ?? '', PATHINFO_EXTENSION));
        $type = $file['type'] ?? '';

        if ($ext !== 'svg' && $type !== 'image/svg+xml') {
            return $file;
        }

        $svg_content = file_get_contents($file['tmp_name']);
        if ($svg_content === false) {
            $file['error'] = __('Could not read the SVG file.', 'yay-customer-reviews-woocommerce');
            return $file;
        }

        $sanitized = Sanitize::svg($svg_content);
        if ($sanitized === null) {
            $file['error'] = __('Invalid SVG file.', 'yay-customer-reviews-woocommerce');
            return $file;
        }

        file_put_contents($file['tmp_name'], $sanitized);
        return $file;
    }
}
