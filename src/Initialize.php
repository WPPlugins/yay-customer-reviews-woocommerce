<?php
namespace YayRev;

use YayRev\SingletonTrait;


/**
 * YayReviews Plugin Initializer
 *
 * @method static Initialize get_instance()
 */
class Initialize {

	use SingletonTrait;

	/**
	 * The Constructor that load the engine classes
	 */
	protected function __construct() {
		\YayRev\Register\RegisterFacade::get_instance();
		RestAPI::get_instance();

		add_action( 'init', [ $this, 'init' ] );
	}

	public function init() {
		Admin::get_instance();
		Frontend::get_instance();
		ModulesRegister::get_instance();
		Ajax::get_instance();

		$this->init_hooks();
		$this->maybe_create_tables();
	}

	private function init_hooks() {
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_scripts' ) );
		add_action( 'wp_head', array( $this, 'render_review_details_portal' ) );
		add_action( 'admin_head', array( $this, 'render_review_details_portal' ) );
	}

	/**
	 * Maybe create database tables if they don't exist
	 * Only runs once per version using transient
	 */
	private function maybe_create_tables() {
		$version_key     = 'yayrev_db_version';
		$current_version = get_option( $version_key, '0' );

		if ( version_compare( $current_version, YAYREV_VERSION, '<' ) ) {
			\YayRev\Queue\EmailQueueSchema::create_table();
			\YayRev\Queue\EmailQueueMetaSchema::create_table();

			if ( class_exists( 'YayRev\Modules\Reward\RewardSchema' ) ) {
				\YayRev\Modules\Reward\RewardSchema::create_table();
			}

			update_option( $version_key, YAYREV_VERSION );
		}
	}

	public function enqueue_scripts() {

		if ( is_admin() && ! yayrev_is_single_review_page() ) {
			return;
		}

		if ( ! is_admin() && ! is_product() ) {
			return;
		}

		$product_id = null;
		if ( ! is_admin() ) {
			global $product;

			if ( $product && $product instanceof \WC_Product ) {
				$product_id = $product->get_id();
			}
		}

		wp_enqueue_script( 'yayrev-media-modal', YAYREV_PLUGIN_URL . 'assets/frontend/js/media-modal.js', array( 'jquery' ), YAYREV_VERSION, true );
		wp_enqueue_style( 'yayrev-tooltip', YAYREV_PLUGIN_URL . 'assets/frontend/css/tooltip.css', array(), YAYREV_VERSION );
		wp_enqueue_script( 'yayrev-tooltip', YAYREV_PLUGIN_URL . 'assets/frontend/js/tooltip.js', array( 'jquery' ), YAYREV_VERSION, true );
		wp_enqueue_style( 'yayrev-common-styles', YAYREV_PLUGIN_URL . 'assets/frontend/css/common-styles.css', array(), YAYREV_VERSION );
		wp_localize_script(
			'yayrev-media-modal',
			'yayrevMediaModal',
			array(
				'ajax_url'   => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'yayrev-media-nonce' ),
				'plugin_url' => YAYREV_PLUGIN_URL,
				'product_id' => $product_id,
			)
		);
	}

	public function render_review_details_portal() {

		if ( is_admin() && ! yayrev_is_single_review_page() ) {
			return;
		}

		if ( ! is_admin() && ! \is_product() ) {
			return;
		}

		?>
		<div class="yayrev-portal yayrev-review-details-portal">
			<div class="yayrev-modal">
				<div class="yayrev-modal-header">
					<h1><?php echo esc_html__( 'Review Details', 'yay-customer-reviews-woocommerce' ); ?></h1>
					<?php if ( ! is_admin() ) : ?>
						<span class="yayrev-view-all-media"><?php echo esc_html__( 'View all', 'yay-customer-reviews-woocommerce' ); ?></span>
					<?php endif; ?>
				</div>
				<div class="yayrev-modal-content"></div>
			</div>
			<div class="yayrev-modal-backdrop"></div>
		</div>
		<?php
	}
}
