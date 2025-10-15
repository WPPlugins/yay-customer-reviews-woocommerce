<?php

namespace YayRev\Queue;

use YayRev\Models\QueueModel;

abstract class SingleQueue {

	protected $id;
	protected $type;
	protected $subject;
	protected $body;
	protected $status;
	protected $customer_email;
	protected $created_at;
	protected $scheduled_event;
	protected $email_data;

	//Create a enum constant for status
	const STATUS_PENDING   = '0';
	const STATUS_SENT      = '1';
	const STATUS_DISMISSED = '2';

	public function __construct( $data ) {

		if ( empty( $data ) ) {
			return;
		}

		$this->id              = $data->id ?? '';
		$this->type            = $data->type ?? 'reminder';
		$this->subject         = $data->subject ?? '';
		$this->body            = $data->body ?? '';
		$this->status          = $data->status ?? self::STATUS_PENDING;
		$this->customer_email  = $data->customer_email ?? '';
		$this->created_at      = $data->created_at ?? '';
		$this->scheduled_event = $data->scheduled_event ?? '';
		$this->email_data      = maybe_unserialize( $data->email_data ?? '' );
	}

	public function get_id() {
		return $this->id;
	}

	public function get_type() {
		return $this->type;
	}

	public function get_subject() {
		return $this->subject;
	}

	public function get_body() {
		return $this->body;
	}

	/**
	 * Get the status of the email queue
	 *
	 * @return int The status of the email queue. 0: pending, 1: sent, 2: dismissed
	 */
	public function get_status() {
		return $this->status;
	}

	public function get_customer_email() {
		return $this->customer_email;
	}

	public function get_created_at() {
		return $this->created_at;
	}

	public function get_scheduled_event() {
		return maybe_unserialize( $this->scheduled_event );
	}

	public function get_email_data() {
		return $this->email_data;
	}

	public function get_delivery_time() {
		if ( self::STATUS_PENDING == $this->get_status() ) {
			return __( 'Send in', 'yay-customer-reviews-woocommerce' ) . ' ' . human_time_diff( $this->get_scheduled_event()['timestamp'], time() );
		}
		if ( self::STATUS_SENT == $this->get_status() ) {
			return $this->get_created_at();
		}
		return '';
	}

	public function set_created_at( $created_at ) {
		$this->created_at = $created_at;
	}

	public function set_status( $status ) {
		$this->status = $status;
	}

	public function get_object_data() {
		return array(
			'id'              => $this->get_id(),
			'type'            => $this->get_type(),
			'status'          => $this->get_status(),
			'customer_email'  => $this->get_customer_email(),
			'created_at'      => $this->get_created_at(),
			'scheduled_event' => $this->get_scheduled_event(),
			'email_data'      => $this->get_email_data(),
			'delivery_time'   => $this->get_delivery_time(),
		);
	}

	public function save() {
		return QueueModel::update(
			$this->get_id(),
			array(
				'type'            => $this->type,
				'status'          => $this->status,
				'customer_email'  => $this->customer_email,
				'created_at'      => $this->created_at,
				'scheduled_event' => $this->scheduled_event,
				'email_data'      => maybe_serialize( $this->email_data ),
			)
		);
	}
}
