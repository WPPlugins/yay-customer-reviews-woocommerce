<?php

namespace YayRev\Models;

class ReviewsModel {

	/**
	 * Get reviews filtered by time period
	 *
	 * @param string $time_period The time period to filter by ('week', 'month', 'year').
	 * @return array The reviews.
	 */
	public static function get_reviews( $time_period ) {
		$args = array(
			'status'  => 'approve',
			'type'    => 'review',
			'order'   => 'DESC',
			'orderby' => 'date',
		);

		if ( ! empty( $time_period ) ) {
			$date_query = array();
			$now        = new \DateTime();
			$today      = $now->format( 'Y-m-d' );

			switch ( $time_period ) {
				case 'week':
					$dow    = (int) $now->format( 'N' );
					$monday = clone $now;
					$monday->modify( '-' . ( $dow - 1 ) . ' days' );
					$date_query = array(
						'after'     => $monday->format( 'Y-m-d' ),
						'before'    => $today,
						'inclusive' => true,
					);
					break;
				case 'month':
					$date_query = array(
						'after'     => $now->format( 'Y-m-01' ),
						'before'    => $today,
						'inclusive' => true,
					);
					break;
				case 'year':
					$date_query = array(
						'after'     => $now->format( 'Y-01-01' ),
						'before'    => $today,
						'inclusive' => true,
					);
					break;
			}

			$args['date_query'] = $date_query;
		}

		$comments = get_comments( $args );

		$reviews = array();
		foreach ( $comments as $comment ) {
			$rating = get_comment_meta( $comment->comment_ID, 'rating', true );
			if ( ! empty( $rating ) ) {
				$avatar_url = '';
				if ( ! empty( $comment->user_id ) ) {
					$avatar_url = get_avatar_url( $comment->user_id );
				} elseif ( ! empty( $comment->comment_author_email ) ) {
					$avatar_url = get_avatar_url( $comment->comment_author_email );
				}

				$reviews[] = (object) array(
					'review_id'            => $comment->comment_ID,
					'review_post_id'       => $comment->comment_post_ID,
					'review_author'        => $comment->comment_author,
					'review_author_email'  => $comment->comment_author_email,
					'review_author_id'     => $comment->user_id,
					'review_author_avatar' => $avatar_url,
					'review_date'          => $comment->comment_date,
					'review_content'       => $comment->comment_content,
					'rating'               => $rating,
				);
			}
		}

		return $reviews;
	}
}
