<?php

namespace YayRev\Modules\Reminder;

use YayRev\Models\QueueModel;
use YayRev\Queue\SingleQueue;
use YayRev\SingletonTrait;

/**
 * Singleton class to handle reminder ajax requests.
 *
 * @method static ReminderAjax get_instance()
 */
class ReminderAjax {

	use SingletonTrait;

	protected function __construct() {
		add_action( 'wp_ajax_yayrev_send_reminder_email_queue', array( $this, 'process_queue' ) );
		add_action( 'wp_ajax_yayrev_dismiss_reminder_email_queue', array( $this, 'dismiss_queue' ) );
	}

	/**
	 * Process reminder email queue.
	 *
	 * @return void
	 */
	public function process_queue() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'yayrev_nonce' ) ) {
			wp_send_json_error( array( 'mess' => __( 'Verify nonce failed', 'yay-customer-reviews-woocommerce' ) ) );
		}
		try {
			$queue_id = isset( $_POST['queue_id'] ) ? sanitize_text_field( wp_unslash( $_POST['queue_id'] ) ) : '';
			if ( empty( $queue_id ) ) {
				wp_send_json_error( array( 'mess' => __( 'Invalid email id', 'yay-customer-reviews-woocommerce' ) ) );
			}

			$email_queue = QueueModel::find_by_id( $queue_id );

			if ( empty( $email_queue ) ) {
				wp_send_json_error( array( 'mess' => __( 'No email found', 'yay-customer-reviews-woocommerce' ) ) );
			}

			if ( SingleQueue::STATUS_PENDING === $email_queue->get_status() ) {
				$this->process_pending_reminder_email( $email_queue );
			} else {
				$this->resend_reminder_email( $email_queue );
			}
		} catch ( \Exception $e ) {
			wp_send_json_error( array( 'mess' => $e->getMessage() ) );
		}

		wp_send_json_error( array( 'mess' => __( 'No email sent', 'yay-customer-reviews-woocommerce' ) ) );
	}

	/**
	 * Process pending reminder email.
	 *
	 * @param ReminderQueue $email_queue The email queue.
	 * @return void
	 */
	private function process_pending_reminder_email( $email_queue ) {
		$scheduled_event = $email_queue->get_scheduled_event();

		/**
		 * Check if sending time exists
		 */
		if ( empty( $scheduled_event ) || ! isset( $scheduled_event['timestamp'] ) || ! isset( $scheduled_event['order_id'] ) ) {
			wp_send_json_error( array( 'mess' => __( 'Sending time not exists', 'yay-customer-reviews-woocommerce' ) ) );
		}

		$timestamp    = intval( $scheduled_event['timestamp'] );
		$order_id     = intval( $scheduled_event['order_id'] );
		$queue_id_int = intval( $email_queue->get_id() );

		$command = new SendReminderEmailCommand(
			$order_id,
			$timestamp,
			$queue_id_int
		);

		$returned_email_queue = $command->execute();

		if ( ! $returned_email_queue ) {
			wp_send_json_error( array( 'mess' => __( 'Email sending failed', 'yay-customer-reviews-woocommerce' ) ) );
		}

		wp_send_json_success(
			array(
				'mess'          => __( 'Email sent successfully', 'yay-customer-reviews-woocommerce' ),
				'delivery_time' => $returned_email_queue->get_delivery_time(),
			)
		);
	}

	/**
	 * Resend reminder email.
	 *
	 * @param ReminderQueue $email_queue The email queue.
	 * @return void
	 */
	private function resend_reminder_email( $email_queue ) {

		yayrev_maybe_init_wc_mailer();

		try {

			$email           = new ReminderEmail();
			$scheduled_event = $email_queue->get_scheduled_event();
			$order_id        = intval( $scheduled_event['order_id'] );
			$email_queue_id  = $email_queue->get_id();

			if ( empty( $order_id ) ) {
				wp_send_json_error( array( 'mess' => __( 'Order not found', 'yay-customer-reviews-woocommerce' ) ) );
			}

			$email->trigger( $order_id, $email_queue_id );

			wp_send_json_success(
				array(
					'mess' => __( 'Email sent successfully', 'yay-customer-reviews-woocommerce' ),
				)
			);
		} catch ( \Exception $e ) {
			wp_send_json_error( array( 'mess' => $e->getMessage() ) );
		}
	}

	/**
	 * Dismiss reminder email queue.
	 *
	 * @return void
	 */
	public function dismiss_queue() {
		$nonce = isset( $_POST['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'yayrev_nonce' ) ) {
			return wp_send_json_error( array( 'mess' => __( 'Verify nonce failed', 'yay-customer-reviews-woocommerce' ) ) );
		}
		try {
			$queue_id = isset( $_POST['queue_id'] ) ? sanitize_text_field( wp_unslash( $_POST['queue_id'] ) ) : '';

			if ( empty( $queue_id ) ) {
				wp_send_json_error( array( 'mess' => __( 'Invalid email id', 'yay-customer-reviews-woocommerce' ) ) );
			}

			$email_queue = QueueModel::find_by_id( $queue_id );

			if ( empty( $email_queue ) ) {
				wp_send_json_error( array( 'mess' => __( 'No email found', 'yay-customer-reviews-woocommerce' ) ) );
			}

			if ( 'reminder' !== $email_queue->get_type() ) {
				wp_send_json_error( array( 'mess' => __( 'Invalid email type', 'yay-customer-reviews-woocommerce' ) ) );
			}

			if ( SingleQueue::STATUS_DISMISSED === $email_queue->get_status() ) {
				wp_send_json_error( array( 'mess' => __( 'Email has been dismissed', 'yay-customer-reviews-woocommerce' ) ) );
			}

			if ( SingleQueue::STATUS_SENT === $email_queue->get_status() ) {
				wp_send_json_error( array( 'mess' => __( 'Cannot dismiss email that has been sent', 'yay-customer-reviews-woocommerce' ) ) );
			}

			$scheduled_event = $email_queue->get_scheduled_event();

			if ( empty( $scheduled_event ) || ! isset( $scheduled_event['timestamp'] ) || ! isset( $scheduled_event['order_id'] ) ) {
				wp_send_json_error( array( 'mess' => __( 'Sending time not exists', 'yay-customer-reviews-woocommerce' ) ) );
			}

			// Ensure timestamp is valid
			$timestamp = intval( $scheduled_event['timestamp'] );
			$order_id  = intval( $scheduled_event['order_id'] );

			if ( $timestamp <= 0 ) {
				wp_send_json_error( array( 'mess' => __( 'Invalid sending time', 'yay-customer-reviews-woocommerce' ) ) );
			}

			// Try to unschedule the event with proper error handling
			$unscheduled = $email_queue->dequeue( $order_id );
			if ( is_wp_error( $unscheduled ) ) {
				// Log the error but don't fail the entire operation
				if ( defined( 'WP_DEBUG' ) && WP_DEBUG && defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ) {
					error_log( 'YayReviews: Failed to unschedule event - ' . $unscheduled->get_error_message() ); //phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
				}

				wp_send_json_error( array( 'mess' => __( 'Failed to unschedule queue', 'yay-customer-reviews-woocommerce' ) ) );
			}

			$email_queue->set_status( SingleQueue::STATUS_DISMISSED );
			$email_queue->save();

			wp_send_json_success(
				array(
					'mess' => __( 'Email dismissed successfully', 'yay-customer-reviews-woocommerce' ),
				)
			);

		} catch ( \Exception $e ) {
			return wp_send_json_error( array( 'mess' => $e->getMessage() ) );
		}
	}
}