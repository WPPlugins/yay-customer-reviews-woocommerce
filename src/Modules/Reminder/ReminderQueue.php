<?php

namespace YayRev\Modules\Reminder;

use YayRev\Modules\Reminder\ReminderCron;
use YayRev\Queue\SingleQueue;

/**
 * Reminder queue.
 */
class ReminderQueue extends SingleQueue {

	/**
	 * Dequeue the reminder email.
	 *
	 * @param int $order_id The order id.
	 * @return void
	 */
	public function dequeue( $order_id ) {
		$timestamp = $this->get_scheduled_event()['timestamp'];
		return wp_unschedule_event( $timestamp, ReminderCron::CRON_HOOK, array( intval( $order_id ), intval( $this->id ) ) );
	}

	public function on_stage() {
		// TODO: Implement on_stage() method.
	}
}
