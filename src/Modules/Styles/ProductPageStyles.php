<?php

namespace YayRev\Modules\Styles;

use YayRev\Interfaces\ModuleSettingsInterface;
use YayRev\SingletonTrait;

class ProductPageStyles implements ModuleSettingsInterface {

	use SingletonTrait;

	protected function __construct() {
		add_filter( 'yayrev_default_settings', array( $this, 'add_default_settings' ) );

		/** Frontend */
		add_filter( 'comments_template', array( $this, 'alter_product_reviews_template' ), PHP_INT_MAX );
		add_filter( 'wc_get_template', array( $this, 'alter_single_product_review_template' ), PHP_INT_MAX, 2 );
	}

	public function add_default_settings( array $settings ): array {
		$settings['styles']['product_page'] = array(
			'layout' => 'layout_1',
		);
		return $settings;
	}

	public function alter_product_reviews_template( $template ) {

		if ( get_post_type() !== 'product' ) {
			return $template;
		}

		$template = __DIR__ . '/views/single-product-reviews.php';

		return $template;
	}

	public function alter_single_product_review_template( $template, $template_name ) {

		if ( 'single-product/review.php' !== $template_name ) {
			return $template;
		}

		$template = __DIR__ . '/views/single-review.php';

		return $template;

	}

}
