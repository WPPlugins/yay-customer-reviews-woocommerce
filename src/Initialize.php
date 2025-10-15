<?php
namespace YayRev;

use YayRev\SingletonTrait;


/**
 * YayReviews Plugin Initializer
 *
 * @method static Initialize get_instance()
 */
class Initialize {

	use SingletonTrait;

	/**
	 * The Constructor that load the engine classes
	 */
	protected function __construct() {
		\YayRev\Register\RegisterFacade::get_instance();
		\YayRev\RestAPI::get_instance();
		\YayRev\Ajax::get_instance();
		// check queue table exists and create if not exists
		ActDeact::activate();
	}
}
