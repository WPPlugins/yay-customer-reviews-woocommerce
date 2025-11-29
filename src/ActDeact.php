<?php

namespace YayRev;

use YayRev\Modules\AccountReview\AccountReviewConstructor;
use YayRev\Modules\Reminder\ReminderCron;
use YayRev\Queue\EmailQueueSchema;
use YayRev\Queue\EmailQueueMetaSchema;
use YayRev\SingletonTrait;
/**
 * Activate and deactive method of the plugin and relates.
 */
class ActDeact {
	use SingletonTrait;

	protected function __construct() {}

	public static function activate() {

		update_option( 'yayrev_flush_rewrite_rules', true );

		update_option( 'yayrev_version', YAYREV_VERSION );

		EmailQueueSchema::create_table();

		EmailQueueMetaSchema::create_table();

		if ( class_exists( 'YayRev\Modules\Reward\RewardSchema' ) ) {
			\YayRev\Modules\Reward\RewardSchema::create_table();
		}

		do_action( 'yayrev_activate' );

	}

	public static function deactivate() {
		// remove cron job
		wp_clear_scheduled_hook( ReminderCron::CRON_HOOK );
		do_action( 'yayrev_deactivate' );

		flush_rewrite_rules();
	}
}
