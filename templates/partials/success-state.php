<?php
/**
 * Shared success ("thank you") card.
 *
 * Single source of truth for the `.yayrev-success-state` block, echoed via
 * yayrev_success_state(). Its JS mirror is assets/js/frontend/success-state.js
 * (client-rendered cards): keep the two identical. Styles live in
 * assets/css/frontend/success-state.css (handle `yayrev-success-state`).
 *
 * This template can be overridden by copying it to:
 * yourtheme/yay-customer-reviews-woocommerce/partials/success-state.php
 *
 * @var string $title        Heading text (optional).
 * @var string $title_tag    h2 | h3 | h4 (default h4).
 * @var string $text         Body text (optional).
 * @var string $action_url   Link URL for the action (optional; needs $action_label).
 * @var string $action_label Action link text (optional).
 * @var string $action_class Extra classes for the action link (optional).
 * @var string $extra_class  Extra classes for the wrapper (optional).
 *
 * @package YayReviews
 */

defined('ABSPATH') || exit;

$title        = $title        ?? '';
$title_tag    = in_array($title_tag ?? '', ['h2', 'h3', 'h4'], true) ? $title_tag : 'h4';
$text         = $text         ?? '';
$action_url   = $action_url   ?? '';
$action_label = $action_label ?? '';
$action_class = $action_class ?? '';
$extra_class  = $extra_class  ?? '';
?>
<div class="<?php echo esc_attr(trim('yayrev-success-state ' . $extra_class)); ?>">
    <span class="yayrev-success-state__icon"><svg width="60" height="60" viewBox="0 0 60 60" fill="none" aria-hidden="true"><path class="yayrev-success-state__tint" d="M3.12109 22.0233L23.9303 6.06957C24.6538 5.52103 25.5369 5.22412 26.4448 5.22412C27.3527 5.22412 28.2358 5.52103 28.9592 6.06957L49.2483 22.0233V43.873C49.2483 44.7929 48.8829 45.675 48.2324 46.3254C47.582 46.9758 46.6999 47.3412 45.7801 47.3412H6.5893C5.66948 47.3412 4.78732 46.9758 4.13691 46.3254C3.48649 45.675 3.12109 44.7929 3.12109 43.873V22.0233Z" stroke="currentColor" stroke-width="1.10983" stroke-linecap="round" stroke-linejoin="round"/><path d="M39.8835 10.2314H12.4847C10.7608 10.2314 9.36328 11.6289 9.36328 13.3528V36.243C9.36328 37.9669 10.7608 39.3644 12.4847 39.3644H39.8835C41.6074 39.3644 43.0049 37.9669 43.0049 36.243V13.3528C43.0049 11.6289 41.6074 10.2314 39.8835 10.2314Z" fill="#fff" stroke="currentColor" stroke-width="1.10983" stroke-linecap="round" stroke-linejoin="round"/><path class="yayrev-success-state__lines" d="M15.9531 17.5146H35.7219M15.9531 22.0233H31.5601M15.9531 26.532H25.6641" stroke-width="1.10983" stroke-linecap="round" stroke-linejoin="round"/><path d="M3.12109 22.0234L23.5835 36.5899C24.3444 37.1274 25.2531 37.4159 26.1847 37.4159C27.1162 37.4159 28.0249 37.1274 28.7858 36.5899L49.2483 22.0234V43.8731C49.2483 44.793 48.8829 45.6751 48.2324 46.3255C47.582 46.976 46.6999 47.3414 45.7801 47.3414H6.5893C5.66948 47.3414 4.78732 46.976 4.13691 46.3255C3.48649 45.6751 3.12109 44.793 3.12109 43.8731V22.0234Z" fill="#fff" stroke="currentColor" stroke-width="1.10983" stroke-linecap="round" stroke-linejoin="round"/><path d="M4.5 46L20.668 35M47.5 46L31.332 35" stroke="currentColor" stroke-width="1.10983" stroke-linecap="round" stroke-linejoin="round"/><path class="yayrev-success-state__tint" d="M47.1672 53.9305C52.7219 53.9305 57.225 49.4275 57.225 43.8727C57.225 38.318 52.7219 33.8149 47.1672 33.8149C41.6124 33.8149 37.1094 38.318 37.1094 43.8727C37.1094 49.4275 41.6124 53.9305 47.1672 53.9305Z" stroke="currentColor" stroke-width="1.10983" stroke-linecap="round" stroke-linejoin="round"/><path d="M42.6582 43.8729L45.7796 46.9942L51.6755 40.7515" stroke="currentColor" stroke-width="1.56069" stroke-linecap="round" stroke-linejoin="round"/></svg></span>
    <?php if ($title !== '') : ?>
        <<?php echo $title_tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- whitelisted above ?> class="yayrev-success-state__title" tabindex="-1"><?php echo esc_html($title); ?></<?php echo $title_tag; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- whitelisted above ?>>
    <?php endif; ?>
    <?php if ($text !== '') : ?>
        <p class="yayrev-success-state__text"><?php echo esc_html($text); ?></p>
    <?php endif; ?>
    <?php if ($action_url !== '' && $action_label !== '') : ?>
        <a href="<?php echo esc_url($action_url); ?>" class="<?php echo esc_attr(trim('yayrev-success-state__action ' . $action_class)); ?>"><?php echo esc_html($action_label); ?></a>
    <?php endif; ?>
</div>
