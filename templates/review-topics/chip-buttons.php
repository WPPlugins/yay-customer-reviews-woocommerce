<?php
/**
 * Review Topics chip buttons; assets/js/frontend/review-filters.js filters the list by their data-filter / data-value.
 *
 * @var array $chips         Topic chip rows (id, name, review_count)
 * @var bool  $in_filter_bar Count in brackets, "Fit (5)", instead of a pill
 */

defined('ABSPATH') || exit;

foreach ($chips as $chip) : ?>
    <button
        type="button"
        class="yayrev-customers-say__chip"
        data-filter="topic_id"
        data-value="<?php echo esc_attr($chip['id']); ?>"
        aria-pressed="false"
    >
        <span class="yayrev-customers-say__chip-name"><?php echo esc_html($chip['name']); ?></span>
        <?php if (!empty($in_filter_bar)) : ?>(<?php endif; ?><span class="yayrev-customers-say__chip-count"><?php echo esc_html($chip['review_count']); ?></span><?php if (!empty($in_filter_bar)) : ?>)<?php endif; ?>
    </button>
<?php endforeach;
