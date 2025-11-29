<?php

namespace YayRev;

use YayRev\Modules\AccountReview\AccountReviewConstructor;
use YayRev\Modules\HighlightReviews\HighlightReviewsConstructor;
use YayRev\Modules\ListReview\ListReviewConstructor;
use YayRev\Modules\Reminder\ReminderConstructor;
use YayRev\Modules\ReviewerGravatar\ReviewerGravatarConstructor;
use YayRev\Modules\ReviewForm\ReviewFormConstructor;
use YayRev\Modules\ReviewOverview\ReviewOverviewConstructor;
use YayRev\Modules\Styles\StylesConstructor;
use YayRev\SingletonTrait;

/**
 * Modules register
 *
 * @method static ModulesRegister get_instance()
 */
class ModulesRegister {

	use SingletonTrait;

	/**
	 * Constructor
	 */
	protected function __construct() {
		ListReviewConstructor::get_instance();
		ReviewOverviewConstructor::get_instance();
		ReminderConstructor::get_instance();
		HighlightReviewsConstructor::get_instance();
		ReviewerGravatarConstructor::get_instance();
		ReviewFormConstructor::get_instance();
		AccountReviewConstructor::get_instance();
		StylesConstructor::get_instance();
	}
}
