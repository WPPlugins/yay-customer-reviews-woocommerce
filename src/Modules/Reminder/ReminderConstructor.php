<?php

namespace YayRev\Modules\Reminder;

use YayRev\Interfaces\ModuleSettingsInterface;
use YayRev\Models\SettingsModel;
use YayRev\SingletonTrait;

/**
 * Singleton class to initialize the reminder module.
 *
 * @method static ReminderConstructor get_instance()
 */
class ReminderConstructor implements ModuleSettingsInterface {
	use SingletonTrait;

	private function __construct() {

		$this->init_hooks();

		ReminderAjax::get_instance();
		ReminderCron::get_instance();
	}

	/**
	 * Initialize WordPress and WooCommerce hooks.
	 */
	public function init_hooks() {

		/**
		 * WooCommerce Email
		 */
		add_filter( 'woocommerce_email_classes', array( $this, 'add_reminder_email_class' ) );
		add_filter( 'woocommerce_email_actions', array( $this, 'add_reminder_email_action' ) );
		add_filter( 'woocommerce_email_preview_placeholders', array( $this, 'add_reminder_email_placeholders' ), 10, 2 );
		add_action( 'yayrev_after_update_settings', array( $this, 'update_woocommerce_email_settings' ), 10, 1 );

		/**
		 * Setup classes
		 */
		add_filter( 'yayrev_preview_email_class', array( $this, 'set_preview_email_class' ), 10, 2 );
		add_filter( 'yayrev_get_queue_class', array( $this, 'set_queue_class' ), 10, 2 );

		/**
		 * Alter data
		 */
		add_filter( 'yayrev_admin_localize_data', array( $this, 'add_reminder_localize_data' ), 10, 1 );
		add_filter( 'yayrev_default_settings', array( $this, 'add_default_settings' ), 10, 1 );

		/**
		 * Actions
		 */
		add_action( 'yayrev_wizard_completed', array( $this, 'initialize_data_after_wizard_completed' ), 10, 1 );
	}

	/**
	 * Set the preview email class.
	 * We have preview function in admin to preview the email.
	 * And we need to set the email class to preview the email.
	 *
	 * @param string $email_class The email class.
	 * @param string $email The email type.
	 * @return string The email class.
	 */
	public function set_preview_email_class( $email_class, $email ) {
		if ( 'reminder' === $email ) {
			$email_class = ReminderEmail::class;
		}
		return $email_class;
	}

	/**
	 * Set the queue class.
	 *
	 * @param string $queue_class The queue class.
	 * @param string $type The email type.
	 * @return string The queue class.
	 */
	public function set_queue_class( $queue_class, $type ) {
		if ( 'reminder' === $type ) {
			$queue_class = ReminderQueue::class;
		}
		return $queue_class;
	}

	/**
	 * Define Reminder Email class to be used in WooCommerce.
	 *
	 * @param array $email_classes The email classes.
	 * @return array The email classes.
	 */
	public function add_reminder_email_class( $email_classes ) {
		$reminder_enabled = SettingsModel::get_settings( 'addons.reminder_enabled' );
		if ( $reminder_enabled ) {
			$email_classes['YayRev_Reminder_Email'] = new ReminderEmail();
		}

		return $email_classes;
	}

	/**
	 * Register our custom email action.
	 *
	 * @param array $actions The actions.
	 * @return array The actions.
	 */
	public function add_reminder_email_action( $actions ) {
		// Register our custom email action
		$actions[] = ReminderConstants::EMAIL_ACTION;
		return $actions;
	}

	/**
	 * Add placeholders to the email.
	 *
	 * @param array $placeholders The placeholders.
	 * @param string $email_type The email type.
	 * @return array The placeholders.
	 */
	public function add_reminder_email_placeholders( $placeholders, $email_type ) {
		if ( 'YayRev\Emails\ReminderEmail' === $email_type ) {
			return ( new ReminderPlaceholderProcessor() )->get_placeholders();
		}
		return $placeholders;
	}

	/**
	 * Update WooCommerce email settings when user update settings in admin.
	 *
	 * @param array $saved_data The saved data.
	 * @return void
	 */
	public function update_woocommerce_email_settings( $saved_data ) {
		$email_settings = $saved_data['email'];
		if ( empty( $email_settings['reminder'] ) ) {
			return;
		}
		ReminderEmail::update_email_settings( $email_settings['reminder'] );
	}

	/**
	 * Initialize reminder data after wizard completed.
	 *
	 * @param array $data The data.
	 *   - 'request_review_timing' (string): The request review timing.
	 *   - 'review_type' (string): The review type.
	 * @return void
	 */
	public function initialize_data_after_wizard_completed( array $data ): void {

		$update_data = array(
			'addons'   => array(
				'reminder_enabled' => SettingsModel::get_specific_default_settings( 'addons.reminder_enabled' ),
			),
			'reminder' => array(
				'delay_unit'             => SettingsModel::get_specific_default_settings( 'reminder.delay_unit' ),
				'max_products_per_email' => SettingsModel::get_specific_default_settings( 'reminder.max_products_per_email' ),
				'product_scope'          => SettingsModel::get_specific_default_settings( 'reminder.product_scope' ),
			),
		);

		if ( isset( $data['request_review_timing'] ) ) {
			$update_data['reminder']['delay_amount'] = ! empty( $data['request_review_timing'] ) ? intval( $data['request_review_timing'] ) : SettingsModel::get_specific_default_settings( 'reminder.delay_amount' );
		}

		SettingsModel::update_settings( $update_data );
	}

	/**
	 * Add localize data to the admin.
	 *
	 * @param array $localize_data The localize data.
	 *   - 'wc_email_settings': The WooCommerce email settings.
	 *   - - 'reminder': The reminder email settings.
	 *   - - - 'default' (array): The default email settings.
	 *   - - - 'current' (array): The current email settings.
	 *   - 'sample_email_placeholders': The sample email placeholders.
	 *   - - 'reminder' (array): The reminder email placeholders.
	 * @return array The localize data.
	 */
	public function add_reminder_localize_data( array $localize_data ): array {
		$localize_data['wc_email_settings']['reminder']         = array(
			'default' => ReminderEmail::get_default_email_settings(),
			'current' => ReminderEmail::get_email_settings(),
		);
		$localize_data['sample_email_placeholders']['reminder'] = ( new ReminderPlaceholderProcessor() )->get_placeholders();
		return $localize_data;
	}

	/**
	 * Add default plugin settings.
	 *
	 * @param array $default_settings The default settings.
	 *   - 'addons' (array): The addons settings.
	 *   - 'review' (array): The review settings.
	 *   - 'rewards' (array): The rewards settings.
	 *   - 'optional_fields' (array): The optional fields settings.
	 *   - 'reviewer_profile' (array): The reviewer profile settings.
	 *   - 'wc_settings' (array): The WooCommerce settings.
	 *   - .......
	 * @return array The default settings.
	 */
	public function add_default_settings( array $default_settings ): array {
		$default_settings['reminder'] = ReminderHelper::get_reminder_default_settings();
		return $default_settings;
	}
}
