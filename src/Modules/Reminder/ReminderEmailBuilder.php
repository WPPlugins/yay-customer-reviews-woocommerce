<?php

namespace YayRev\Modules\Reminder;

use YayRev\Models\QueueModel;

/**
 * Reminder email builder.
 */
final class ReminderEmailBuilder {

	/**
	 * The order id.
	 *
	 * @var int
	 */
	private $order_id;

	/**
	 * The delay.
	 *
	 * @var int
	 */
	private $delay;

	/**
	 * Add order id.
	 *
	 * @param int $order_id The order id.
	 * @return self
	 */
	public function for_order( int $order_id ): self {
		$this->order_id = $order_id;
		return $this;
	}

	/**
	 * Add delay time.
	 *
	 * @param int $delay The delay.
	 * @return self
	 */
	public function with_delay( int $delay ): self {
		$this->delay = $delay;
		return $this;
	}

	/**
	 * Create the command and persist it.
	 *
	 * @return SendReminderEmailCommand|null The command.
	 */
	public function queue() {

		$order = \wc_get_order( $this->order_id );

		if ( ! $order ) {
			// Invalid order.
			return null;
		}

		$command = new SendReminderEmailCommand(
			$this->order_id,
			$this->delay
		);

		if ( ! $command->valid_to_queue() ) {
			// Not valid data to queue.
			return null;
		}

		$id = QueueModel::create( $command->to_array() );

		if ( empty( $id ) ) {
			// Failed to create email queue.
			return null;
		}

		$schedule_result = wp_schedule_single_event( $command->timestamp(), ReminderCron::CRON_HOOK, array( intval( $this->order_id ), intval( $id ) ) );

		if ( false === $schedule_result || is_wp_error( $schedule_result ) ) {
			QueueModel::mark_dismissed( $id );
			// Failed to schedule reminder email.
			return null;
		}

		$command->mark_order_as_reminder_pending();

		return $command;
	}
}
