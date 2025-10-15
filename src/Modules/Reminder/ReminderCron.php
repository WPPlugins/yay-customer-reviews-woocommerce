<?php
namespace YayRev\Modules\Reminder;

use YayRev\SingletonTrait;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Singleton class to handle reminder cron.
 *
 * @method static ReminderCron get_instance()
 */
class ReminderCron {
	use SingletonTrait;

	const CRON_HOOK = 'yayrev_reminder_email';

	protected function __construct() {
		/**
		 * Schedule a reminder after order completed.
		 */
		add_action( 'woocommerce_order_status_completed', array( $this, 'schedule_a_reminder_email' ), 10, 1 );

		/**
		 * Action to run reminder schedule.
		 */
		add_action( self::CRON_HOOK, array( $this, 'run_reminder_schedule' ), 10, 2 );
	}

	/**
	 * Schedule a reminder email.
	 *
	 * @param int $order_id The order id.
	 * @return void
	 */
	public function schedule_a_reminder_email( $order_id ) {

		( new ReminderEmailBuilder() )
			->for_order( $order_id )
			->with_delay( ReminderHelper::get_reminder_email_delay_time() )
			->queue();

	}

	/**
	 * Run reminder schedule.
	 *
	 * @param int $order_id The order id.
	 * @param int $queue_id The queue id.
	 * @return void
	 */
	public function run_reminder_schedule( $order_id, $queue_id ) {

		$command = new SendReminderEmailCommand(
			$order_id,
			ReminderHelper::get_reminder_email_delay_time(),
			$queue_id
		);

		$command->execute();

	}
}
