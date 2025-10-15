<?php

namespace YayRev\Modules\HighlightReviews;

use YayRev\Constants\BaseConstants;
use YayRev\SingletonTrait;

/**
 * Manage highlight reviews module
 *
 * @method static HighlightReviewsConstructor get_instance()
 * @since 1.0.2
 */
class HighlightReviewsConstructor {

	use SingletonTrait;

	/**
	 * Reviews screen ID
	 */
	const REVIEWS_SCREEN_ID = 'product_page_product-reviews';

	/**
	 * Highlight meta key
	 */
	const HIGHLIGHT_META_KEY = 'highlight';

	protected function __construct() {

		/**
		 * Admin reviews page
		 */
		add_filter( 'woocommerce_product_reviews_table_columns', array( $this, 'add_highlight_column' ) );
		add_filter( 'manage_' . self::REVIEWS_SCREEN_ID . '_sortable_columns', array( $this, 'mark_highlight_column_as_sortable' ) );
		add_action( 'woocommerce_product_reviews_table_column_highlight', array( $this, 'render_highlight_column_content' ) );
		add_filter( 'bulk_actions-' . self::REVIEWS_SCREEN_ID, array( $this, 'add_bulk_actions' ) );
		add_action( 'admin_footer', array( $this, 'add_styles_for_highlight_column' ) );

		/**
		 * Admin review page
		 */
		add_filter( 'edit_comment_misc_actions', array( $this, 'add_highlight_to_single_review_misc_actions' ), 10, 2 );

		/**
		 * Manage requests
		 */
		add_action( 'load-' . self::REVIEWS_SCREEN_ID, array( $this, 'handle_single_review_highlight_request' ) );
		add_action( 'load-' . self::REVIEWS_SCREEN_ID, array( $this, 'handle_bulk_highlight_request' ) );
		add_filter( 'removable_query_args', array( $this, 'remove_highlight_params_from_query' ) );

		/**
		 * Frontend
		 */
		add_filter( 'comment_class', array( $this, 'add_class_to_define_highlight_review' ), 10, 3 );
		add_action( 'wp_footer', array( $this, 'add_highlight_icon_to_review_item' ) );
		add_action( 'yayrev_media_modal_before_author_avatar', array( $this, 'render_highlight_icon_in_media_modal' ) );
		add_filter( 'comments_clauses', array( $this, 'alter_query_to_order_reviews_by_highlight' ), 10, 2 );
	}

	/**
	 * Add highlight column to reviews table
	 * Insert at 2nd position
	 *
	 * @param array $columns The columns.
	 * @return array The columns.
	 */
	public function add_highlight_column( $columns ) {
		$columns = array_slice( $columns, 0, 2, true ) + array( 'highlight' => __( 'Highlight', 'yay-customer-reviews-woocommerce' ) ) + array_slice( $columns, 2, null, true );
		return $columns;
	}

	/**
	 * Mark highlight column as sortable
	 *
	 * @param array $sortable_columns The sortable columns.
	 * @return array The sortable columns.
	 */
	public function mark_highlight_column_as_sortable( $sortable_columns ) {
		$sortable_columns['highlight'] = 'highlight';
		return $sortable_columns;
	}

	/**
	 * Render highlight column
	 *
	 * @param WP_Comment $review The review.
	 * @return void
	 */
	public function render_highlight_column_content( $review ) {

		if ( ! yayrev_is_wc_review( $review ) ) {
			return;
		}

		if ( yayrev_is_review_reply( $review ) ) {
			return;
		}

		if ( BaseConstants::REVIEW_STATUS_APPROVED !== $review->comment_approved ) {
			return;
		}

		$is_highlighted = self::get_highlight_status( $review->comment_ID );
		$wrapper_class  = 'yayrev-highlight-status';
		$current_url    = admin_url( 'admin.php?page=product-reviews' );
		$query_args     = array(
			'_wpnonce' => wp_create_nonce( 'yayrev-highlight-reviews' ),
		);
		if ( $is_highlighted ) {
			$query_args['unhighlight'] = $review->comment_ID;
			$wrapper_class            .= ' yayrev-highlight-status--highlighted';
		} else {
			$query_args['highlight'] = $review->comment_ID;
		}
		$current_url = add_query_arg( $query_args, $current_url );
		?>
		<div class="<?php echo esc_attr( $wrapper_class ); ?>">
			<a href="<?php echo esc_url( $current_url ); ?>" aria-label="<?php echo esc_attr( $is_highlighted ? __( 'Unhighlight', 'yay-customer-reviews-woocommerce' ) : __( 'Highlight', 'yay-customer-reviews-woocommerce' ) ); ?>">
				<svg xmlns="http://www.w3.org/2000/svg " width="24" height="24" viewBox="0 0 24 24" fill="#ffa80f">
				<g clip-path="url(#clip0_2826_105455)">
				<path d="M19.1292 15.9501H12.7892V22.0601H11.2892V15.9501H4.94922L6.43924 9.77005H9.09924L9.82922 5.39008L8.04922 4.06006L7.65924 2.82007L8.70923 2.06006H15.3792L16.4292 2.82007L16.0392 4.06006L14.2592 5.39008L14.9892 9.77005H17.6392L19.1292 15.9501Z" fill="white" style="fill: var(--fillg);"></path>
				</g>
				<defs>
				<clipPath id="clip0_2826_105455">
				<rect width="24" height="24" fill="white"></rect>
				</clipPath>
				</defs>
				</svg>
			</a>
		</div>
		<?php
	}

	/**
	 * Add bulk actions to reviews table
	 * Add to 3rd position
	 *
	 * @param array $actions The actions.
	 * @return array The actions.
	 */
	public function add_bulk_actions( $actions ) {
		$actions = array_slice( $actions, 0, 2, true ) + array( 'unhighlight' => __( 'Unhighlight', 'yay-customer-reviews-woocommerce' ) ) + array_slice( $actions, 2, null, true );
		$actions = array_slice( $actions, 0, 2, true ) + array( 'highlight' => __( 'Highlight', 'yay-customer-reviews-woocommerce' ) ) + array_slice( $actions, 2, null, true );
		return $actions;
	}

	/**
	 * Get highlight status for a review
	 *
	 * @param int $comment_id The comment ID.
	 * @return bool The highlight status.
	 */
	public static function get_highlight_status( $comment_id ) {
		return get_comment_meta( $comment_id, self::HIGHLIGHT_META_KEY, true );
	}

	/**
	 * Add styles for highlight column
	 *
	 * @return void
	 */
	public function add_styles_for_highlight_column() {
		$screen = get_current_screen();
		if ( self::REVIEWS_SCREEN_ID !== $screen->id ) {
			return;
		}
		?>
		<style>
			th.manage-column.column-highlight {
				width: 100px;
			}
			td.highlight.column-highlight {
				background: transparent;
			}
			.yayrev-highlight-status {
				cursor: pointer;
				width: fit-content;
				opacity: 0;
				margin-left: 15px;
			}
			.yayrev-highlight-status a {
				display: flex;
			}
			.yayrev-highlight-status.yayrev-highlight-status--highlighted {
				opacity: 1;
				visibility: visible;
			}
			.highlight.column-highlight:hover .yayrev-highlight-status {
				opacity: 1;
				visibility: visible;
			}
			.yayrev-highlight-status:not(.yayrev-highlight-status--highlighted) svg {
				fill: #cdcdcd;
			}
		</style>
		<?php
	}

	/**
	 * Handle single review highlight request
	 *
	 * @return void
	 */
	public function handle_single_review_highlight_request() {
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( $_GET['_wpnonce'] ) : '';
		if ( ! wp_verify_nonce( $nonce, 'yayrev-highlight-reviews' ) ) {
			return;
		}

		if ( isset( $_GET['highlight'] ) && yayrev_is_wc_review( $_GET['highlight'] ) && ! yayrev_is_review_reply( $_GET['highlight'] ) ) {
			update_comment_meta( $_GET['highlight'], self::HIGHLIGHT_META_KEY, true );
		}
		if ( isset( $_GET['unhighlight'] ) && yayrev_is_wc_review( $_GET['unhighlight'] ) && ! yayrev_is_review_reply( $_GET['unhighlight'] ) ) {
			update_comment_meta( $_GET['unhighlight'], self::HIGHLIGHT_META_KEY, false );
		}

		$redir = wp_get_referer();
		wp_safe_redirect( $redir );
		die;
	}

	/**
	 * Handle bulk highlight request
	 *
	 * @return void
	 */
	public function handle_bulk_highlight_request() {

		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( $_GET['_wpnonce'] ) : '';
		if ( ! wp_verify_nonce( $nonce, 'bulk-product-reviews' ) ) {
			return;
		}

		if ( ! isset( $_GET['action2'] ) || ! isset( $_GET['delete_comments'] ) ) {
			return;
		}

		if ( 'highlight' !== $_GET['action2'] && 'unhighlight' !== $_GET['action2'] ) {
			return;
		}

		$ids = isset( $_GET['delete_comments'] ) ? array_map( 'intval', $_GET['delete_comments'] ) : array();
		foreach ( $ids as $id ) {
			if ( ! yayrev_is_wc_review( $id ) || yayrev_is_review_reply( $id ) ) {
				continue;
			}
			update_comment_meta( $id, self::HIGHLIGHT_META_KEY, 'highlight' === $_GET['action2'] ? true : false );
		}
	}

	/**
	 * Remove highlight params from query
	 *
	 * @param array $args The query args.
	 * @return array The query args.
	 */
	public function remove_highlight_params_from_query( $args ) {
		$args[] = 'highlight';
		$args[] = 'unhighlight';
		$args[] = '_wpnonce';
		return $args;
	}

	/**
	 * Add highlight to single review misc actions
	 *
	 * @param array $actions The actions.
	 * @param WP_Comment $comment The comment.
	 * @return array The actions.
	 */
	public function add_highlight_to_single_review_misc_actions( $actions, $comment ) {
		if ( ! yayrev_is_wc_review( $comment ) ) {
			return $actions;
		}
		$html           = '';
		$is_highlighted = self::get_highlight_status( $comment->comment_ID );
		ob_start();
		?>
		<div class="misc-pub-section misc-pub-highlight-status">
			<div style="display: flex; align-items: center; gap: 6px;">
				<svg xmlns="http://www.w3.org/2000/svg " width="20" height="20" viewBox="0 0 24 24" fill="#8c8f94">
					<g clip-path="url(#clip0_2826_105455)">
					<path d="M19.1292 15.9501H12.7892V22.0601H11.2892V15.9501H4.94922L6.43924 9.77005H9.09924L9.82922 5.39008L8.04922 4.06006L7.65924 2.82007L8.70923 2.06006H15.3792L16.4292 2.82007L16.0392 4.06006L14.2592 5.39008L14.9892 9.77005H17.6392L19.1292 15.9501Z" fill="white" style="fill: var(--fillg);"></path>
					</g>
					<defs>
					<clipPath id="clip0_2826_105455">
					<rect width="24" height="24" fill="white"></rect>
					</clipPath>
					</defs>
				</svg>
				<span>
				<?php esc_html_e( 'Highlight status:', 'yay-customer-reviews-woocommerce' ); ?>
					<strong><?php echo $is_highlighted ? esc_html__( 'Highlighted', 'yay-customer-reviews-woocommerce' ) : esc_html__( 'None', 'yay-customer-reviews-woocommerce' ); ?></strong>
				</span>
			</div>
			<fieldset id="comment-status-radio">
				<legend class="screen-reader-text"><?php esc_html_e( 'Highlight status', 'yay-customer-reviews-woocommerce' ); ?></legend>
				<label><input type="radio" <?php checked( $is_highlighted, '1' ); ?> name="comment_meta[highlight]" value="1"><?php esc_html_e( 'Highlight', 'yay-customer-reviews-woocommerce' ); ?></label><br>
				<label><input type="radio" <?php checked( $is_highlighted, '0' ); ?> name="comment_meta[highlight]" value="0"><?php esc_html_e( 'None', 'yay-customer-reviews-woocommerce' ); ?></label><br>
			</fieldset>
			<i><?php esc_html_e( 'Highlight won\'t be shown when the review is not approved.', 'yay-customer-reviews-woocommerce' ); ?></i>
		</div>
		<?php
		$html     = ob_get_clean();
		$actions .= $html;
		return $actions;
	}

	/**
	 * Add class to define highlight review
	 *
	 * @param array $classes The classes.
	 * @param string $_, The _.
	 * @param int $comment_ID The comment ID.
	 * @return array The classes.
	 */
	public function add_class_to_define_highlight_review( $classes, $_, $comment_ID ) {
		$comment = get_comment( $comment_ID );
		if ( ! yayrev_is_wc_review( $comment ) ) {
			return $classes;
		}
		$is_highlighted = self::get_highlight_status( $comment->comment_ID );
		if ( $is_highlighted ) {
			$classes[] = 'highlighted';
		}
		return $classes;
	}

	/**
	 * Add highlight icon to review item
	 *
	 * @return void
	 */
	public function add_highlight_icon_to_review_item() {
		?>
		<style>
			.review.highlighted {
				position: relative;
			}
			.review.highlighted .yayrev-highlight-icon {
				position: absolute;
				left: -35px;
				top: 0;
			}
		</style>
		<script>
			jQuery(document).ready(function($) {
				$('.review.highlighted').each(function() {
					$(this).prepend(`<div class="yayrev-highlight-icon"><svg xmlns="http://www.w3.org/2000/svg " width="24" height="24" viewBox="0 0 24 24" fill="#ffa80f">
				<g clip-path="url(#clip0_2826_105455)">
				<path d="M19.1292 15.9501H12.7892V22.0601H11.2892V15.9501H4.94922L6.43924 9.77005H9.09924L9.82922 5.39008L8.04922 4.06006L7.65924 2.82007L8.70923 2.06006H15.3792L16.4292 2.82007L16.0392 4.06006L14.2592 5.39008L14.9892 9.77005H17.6392L19.1292 15.9501Z" fill="#ffa80f"></path>
				</g>
				<defs>
				<clipPath id="clip0_2826_105455">
				<rect width="24" height="24" fill="#ffa80f"></rect>
				</clipPath>
				</defs>
				</svg></div>`);
				});
			});
		</script>
		<?php
	}

	/**
	 * Render highlight icon in media modal
	 *
	 * @param WP_Comment $comment The comment.
	 * @return void
	 */
	public function render_highlight_icon_in_media_modal( $comment ) {
		$is_highlighted = self::get_highlight_status( $comment->comment_ID );
		if ( $is_highlighted ) {
			?>
			<svg xmlns="http://www.w3.org/2000/svg " width="24" height="24" viewBox="0 0 24 24" fill="#ffa80f">
				<g clip-path="url(#clip0_2826_105455)">
				<path d="M19.1292 15.9501H12.7892V22.0601H11.2892V15.9501H4.94922L6.43924 9.77005H9.09924L9.82922 5.39008L8.04922 4.06006L7.65924 2.82007L8.70923 2.06006H15.3792L16.4292 2.82007L16.0392 4.06006L14.2592 5.39008L14.9892 9.77005H17.6392L19.1292 15.9501Z" fill="#ffa80f"></path>
				</g>
				<defs>
				<clipPath id="clip0_2826_105455">
				<rect width="24" height="24" fill="#ffa80f"></rect>
				</clipPath>
				</defs>
				</svg>
			<?php
		}
	}

	/**
	 * Alter the query to order reviews by highlight
	 *
	 * @param array $clauses The clauses.
	 * @param WP_Comment_Query $comment_query The comment query.
	 * @return array The clauses.
	 */
	public function alter_query_to_order_reviews_by_highlight( $clauses, $comment_query ) {
		if ( ! \is_product() ) {
			return $clauses;
		}

		global $wpdb;
		if ( ! empty( $comment_query->query_vars['post_id'] ) ) {
			$clauses['join'] .= " LEFT JOIN {$wpdb->commentmeta} AS highlightmeta ON ( {$wpdb->comments}.comment_ID = highlightmeta.comment_id AND highlightmeta.meta_key = 'highlight' ) ";
			/**
			 * Order by highlight first
			 */

			$orderby = ' COALESCE(CAST(highlightmeta.meta_value AS UNSIGNED), 0) DESC';
			if ( ! empty( $clauses['orderby'] ) ) {
				$clauses['orderby'] = $orderby . ', ' . $clauses['orderby'];
			} else {
				$clauses['orderby'] = $orderby;
			}
		}

		return $clauses;
	}
}
