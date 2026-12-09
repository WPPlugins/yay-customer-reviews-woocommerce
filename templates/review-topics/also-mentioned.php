<?php
/**
 * "Topics in this review" Template
 *
 * Lists the topics assigned to a single review, right after its content/media.
 * When $product_url is set (clickable topics), each topic links to the
 * product's reviews filtered by that topic.
 *
 * @var string[] $topic_names Topic names assigned to this review
 * @var array<int, array{id: int, name: string}> $topics Topics with IDs (only with $product_url)
 * @var string   $product_url Product permalink to link topics to, '' for plain text
 * @var string   $label       Optional label; defaults to "Topics in this review"
 *
 * Each topic is its own element, styled as a chip by
 * assets/css/frontend/review-topics-also-mentioned.css.
 */

defined('ABSPATH') || exit;

if (empty($topic_names)) {
    return;
}

if (!empty($product_url) && !empty($topics)) {
    $topics_html = implode('', array_map(static function ($topic) use ($product_url) {
        return sprintf(
            '<a class="yayrev-also-mentioned__topic" href="%s">%s</a>',
            esc_url(add_query_arg('topic_ids', (int) $topic['id'], $product_url) . '#reviews'),
            esc_html($topic['name'])
        );
    }, $topics));
} else {
    $topics_html = implode('', array_map(static function ($name) {
        return '<span class="yayrev-also-mentioned__topic">' . esc_html($name) . '</span>';
    }, $topic_names));
}
$label = !empty($label) ? $label : __('Topics in this review', 'yay-customer-reviews-woocommerce');
?>
<p class="yayrev-also-mentioned">
    <span class="yayrev-also-mentioned__label"><?php echo esc_html($label); ?></span>
    <?php echo $topics_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above. ?>
</p>
