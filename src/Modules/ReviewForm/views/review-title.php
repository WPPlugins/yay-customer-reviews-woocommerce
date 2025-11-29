<?php

use YayRev\Models\SettingsModel;
use YayRev\Modules\ReviewForm\ReviewTitle;

defined( 'ABSPATH' ) || exit;

$max_length = SettingsModel::get_settings( 'review.title.max_length' );

?>

<div class="yayrev-review-title">
	<label for="yayrev-title" class="yayrev-review-title__label"><?php echo esc_html__( 'Title (optional)', 'yay-customer-reviews-woocommerce' ); ?></label>
	<input type="text" name="<?php echo esc_attr( ReviewTitle::FORM_FIELD_NAME ); ?>" id="yayrev-title" maxlength="<?php echo esc_attr( $max_length ); ?>">
	<p class="yayrev-review-title__description yayrev-description-text"><?php echo esc_html( sprintf( __( 'Maximum %s characters', 'yay-customer-reviews-woocommerce' ), $max_length ) ); ?></p>
</div>
