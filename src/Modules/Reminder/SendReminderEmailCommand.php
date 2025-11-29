<?php

namespace YayRev\Modules\Reminder;

use YayRev\Modules\Reminder\ReminderHelper;
use YayRev\Models\QueueModel;
use YayRev\Queue\SingleQueue;

/**
 * Send reminder email command.
 */
final class SendReminderEmailCommand {

	/**
	 * The order id.
	 *
	 * @var int
	 */
	private $order_id;

	/**
	 * The customer email.
	 *
	 * @var string
	 */
	private $customer_email;

	/**
	 * The timestamp.
	 *
	 * @var int
	 */
	private $timestamp;

	/**
	 * The id.
	 *
	 * @var int
	 */
	private $id;

	/**
	 * The order reminder flag meta key.
	 *
	 * @var string
	 */
	const ORDER_REMINDER_FLAG_META_KEY = '_yayrev_reminder_email_scheduled_sent';

	/**
	 * The order reminder flag sent.
	 *
	 * @var string
	 */
	const ORDER_REMINDER_FLAG_SENT     = 'sent';

	/**
	 * The order reminder flag pending.
	 *
	 * @var string
	 */
	const ORDER_REMINDER_FLAG_PENDING  = 'pending';

	/**
	 * Construct the command.
	 *
	 * @param int $order_id The order id.
	 * @param int $timestamp The timestamp.
	 * @param int|null $id The id.
	 */
	public function __construct(
		$order_id,
		$timestamp,
		$id = null
	) {
		$this->order_id  = $order_id;
		$this->timestamp = $timestamp;
		$this->id        = $id;

		if ( $this->is_valid_order() ) {
			$this->customer_email = $this->get_order()->get_billing_email();
		}
	}

	/**
	 * Get the id.
	 *
	 * @return int|null The id.
	 */
	public function id(): ?int {
		return $this->id;
	}
	public function timestamp(): int {
		return $this->timestamp;
	}

	/**
	 * Check if the order is valid.
	 *
	 * @return bool True if the order is valid, false otherwise.
	 */
	public function is_valid_order(): bool {
		return $this->order_id && is_a( $this->get_order(), 'WC_Order' );
	}

	/**
	 * Check if the command is valid to queue.
	 *
	 * @return bool True if the command is valid to queue, false otherwise.
	 */
	public function valid_to_queue(): bool {
		// Check timestamp validity
		if ( $this->timestamp < time() ) {
			return false;
		}

		return $this->is_valid_order() && ! $this->is_order_reminder_sent() && ReminderHelper::can_send_reminder_email( $this->order_id );
	}

	/**
	 * Get the order.
	 *
	 * @return \WC_Order The order.
	 */
	public function get_order(): \WC_Order {
		return \wc_get_order( $this->order_id );
	}

	/**
	 * Execute the command.
	 *
	 * @return SingleQueue|null The queue.
	 */
	public function execute(): ?SingleQueue {

		$email_queue = QueueModel::find_by_id( $this->id );

		if ( ! $email_queue ) {
			return null;
		}

		if ( ! $this->valid_to_queue() ) {
			$email_queue->set_status( SingleQueue::STATUS_DISMISSED );
			$email_queue->save();
			return null;
		}

		/** Trigger the real e-mail */
		try {
			do_action( ReminderConstants::EMAIL_ACTION, $this->order_id, $this->id );
			$email_queue->set_status( SingleQueue::STATUS_SENT );
			$email_queue->set_created_at( current_time( 'mysql' ) );
			$this->mark_order_as_reminder_sent( $this->order_id );
		} catch ( \Exception $e ) {
			$email_queue->set_status( SingleQueue::STATUS_DISMISSED );
		}

		$email_queue->dequeue( $this->order_id );
		$email_queue->save();

		return $email_queue;
	}

	/**
	 * Convert the command to array.
	 *
	 * @return array The command as array.
	 */
	public function to_array(): array {
		return array(
			'type'            => 'reminder',
			'status'          => SingleQueue::STATUS_PENDING,
			'customer_email'  => $this->customer_email,
			'created_at'      => current_time( 'mysql' ),
			'scheduled_event' => maybe_serialize(
				array(
					'timestamp' => $this->timestamp,
					'hook'      => ReminderCron::CRON_HOOK,
					'order_id'  => $this->order_id,
				)
			),
			'email_data'      => maybe_serialize( ReminderHelper::get_reminder_settings() ),
		);
	}

	/**
	 * Mark the order as reminder sent.
	 *
	 * @return void
	 */
	public function mark_order_as_reminder_sent() {

		if ( ! $this->order_id ) {
			return;
		}

		update_post_meta( $this->order_id, self::ORDER_REMINDER_FLAG_META_KEY, self::ORDER_REMINDER_FLAG_SENT );

	}

	/**
	 * Mark the order as reminder pending.
	 *
	 * @return void
	 */
	public function mark_order_as_reminder_pending() {
		if ( ! $this->order_id ) {
			return;
		}
		update_post_meta( $this->order_id, self::ORDER_REMINDER_FLAG_META_KEY, self::ORDER_REMINDER_FLAG_PENDING );
	}

	/**
	 * Check if the order is reminder sent.
	 *
	 * @return bool True if the order is reminder sent, false otherwise.
	 */
	public function is_order_reminder_sent(): bool {
		return self::ORDER_REMINDER_FLAG_SENT === get_post_meta( $this->order_id, self::ORDER_REMINDER_FLAG_META_KEY, true );
	}

}
