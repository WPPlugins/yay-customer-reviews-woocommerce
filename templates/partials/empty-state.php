<?php
/**
 * Shared empty-state block ("nothing here yet" / "nothing matches").
 *
 * Single source of truth for the `.yayrev-empty-state` block, echoed via
 * yayrev_empty_state(). Its JS mirror is assets/js/frontend/empty-state.js
 * (client-rendered lists): keep the two identical. Styles live in
 * assets/css/frontend/empty-state.css (handle `yayrev-empty-state`).
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/partials/empty-state.php
 *
 * @var string $icon         Glyph in the front bubble: star (default, review lists) | question (Q&A) | gift (rewards).
 * @var string $title        Heading text (optional).
 * @var string $text         Description text (optional).
 * @var string $action_label Action text (optional). Renders a <button> unless $action_url is set.
 * @var string $action_url   Link URL for the action (optional; needs $action_label).
 * @var string $action_class Extra classes for the action, e.g. a JS hook (optional).
 * @var string $extra_class  Extra classes for the wrapper (optional).
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

$icon         = in_array($icon ?? '', ['question', 'gift'], true) ? $icon : 'star';
$title        = $title        ?? '';
$text         = $text         ?? '';
$action_label = $action_label ?? '';
$action_url   = $action_url   ?? '';
$action_class = trim('yayrev-empty-state__action ' . ($action_class ?? ''));
$extra_class  = $extra_class  ?? '';
?>
<div class="<?php echo esc_attr(trim('yayrev-empty-state ' . $extra_class)); ?>">
    <svg class="yayrev-empty-state__art" width="96" height="76" viewBox="0 0 96 76" fill="none" aria-hidden="true"><ellipse cx="50" cy="40" rx="30" ry="32" fill="currentColor" fill-opacity="0.08"></ellipse><rect x="14" y="14" width="38" height="30" rx="6" fill="#fff" stroke="currentColor" stroke-width="1.5"></rect><path d="M22 44v8l8-8" fill="#fff" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"></path><?php if ($icon === 'question') : ?><path d="M29 24a4 4 0 1 1 5.5 3.7c-1 .4-1.5 1.2-1.5 2.3v1" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"></path><circle cx="33" cy="36" r="1" fill="currentColor"></circle><?php elseif ($icon === 'gift') : ?><rect x="26" y="28" width="14" height="9" rx="1" fill="currentColor" fill-opacity="0.15" stroke="currentColor" stroke-width="1.5"></rect><rect x="25" y="24.5" width="16" height="3.5" rx="1" fill="#fff" stroke="currentColor" stroke-width="1.5"></rect><path d="M33 24.5V37M33 24.5c-1.5-3-5-3-4.5-.5.3 1.2 2.5.5 4.5.5zm0 0c1.5-3 5-3 4.5-.5-.3 1.2-2.5.5-4.5.5z" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"></path><?php else : ?><path d="M33 21.6l2 5.2 5.6.3-4.4 3.6 1.5 5.4-4.7-3.1-4.7 3.1 1.5-5.4-4.4-3.6 5.6-.3z" fill="currentColor" fill-opacity="0.15" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"></path><?php endif; ?><rect x="46" y="32" width="32" height="26" rx="6" fill="currentColor" fill-opacity="0.08" stroke="currentColor" stroke-width="1.5"></rect><path d="M70 58v7l-7-7" fill="currentColor" fill-opacity="0.08" stroke="currentColor" stroke-width="1.5" stroke-linejoin="round"></path><circle cx="56" cy="43" r="1.2" fill="currentColor"></circle><circle cx="68" cy="43" r="1.2" fill="currentColor"></circle><path d="M57 49c2.5 2.5 7.5 2.5 10 0" stroke="currentColor" stroke-width="1.5" stroke-linecap="round"></path><path d="M8 50h6M11 47v6M82 20h6M85 17v6" stroke="currentColor" stroke-opacity="0.45" stroke-width="1.2" stroke-linecap="round"></path><circle cx="74" cy="12" r="1.5" fill="currentColor" fill-opacity="0.45"></circle><circle cx="90" cy="34" r="1.5" fill="currentColor" fill-opacity="0.45"></circle></svg>
    <?php if ($title !== '') : ?>
        <p class="yayrev-empty-state__title"><?php echo esc_html($title); ?></p>
    <?php endif; ?>
    <?php if ($text !== '') : ?>
        <p class="yayrev-empty-state__text"><?php echo esc_html($text); ?></p>
    <?php endif; ?>
    <?php if ($action_label !== '' && $action_url !== '') : ?>
        <a href="<?php echo esc_url($action_url); ?>" class="<?php echo esc_attr($action_class); ?>"><?php echo esc_html($action_label); ?></a>
    <?php elseif ($action_label !== '') : ?>
        <button type="button" class="<?php echo esc_attr($action_class); ?>"><?php echo esc_html($action_label); ?></button>
    <?php endif; ?>
</div>
