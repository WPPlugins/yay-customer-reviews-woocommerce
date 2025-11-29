<?php

namespace YayRev\Models;

use YayRev\Queue\EmailQueueMetaSchema;
use YayRev\Queue\EmailQueueSchema;

class AnalysticsModel {

	public static function get_analytics( $time_period ) {

		$total_request_sent        = (int) EmailQueueSchema::sent_email_count();
		$email_opened_count        = (int) EmailQueueMetaSchema::count_email_opened( $time_period );
		$total_email_clicked_count = (int) EmailQueueMetaSchema::count_email_clicked_link( $time_period );
		$total_review_count        = count( ReviewsModel::get_reviews( $time_period ) );

		return array(
			'total_request_sent'        => $total_request_sent,
			'email_opened_count'        => $email_opened_count,
			'total_email_clicked_count' => $total_email_clicked_count,
			'total_review_count'        => $total_review_count,
		);
	}
}
