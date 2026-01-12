<?php
namespace YayRev\Hooks;

use YayRev\Contracts\SettingsInterface;
use YayRev\Services\RatingTypeService;

defined('ABSPATH') || exit;

/**
 * RatingDisplayHooks - Replaces star ratings with custom rating types
 */
class RatingDisplayHooks {
    private RatingTypeService $rating_type_service;
    private SettingsInterface $settings;

    public function __construct(RatingTypeService $rating_type_service, SettingsInterface $settings) {
        $this->rating_type_service = $rating_type_service;
        $this->settings = $settings;
    }

    /**
     * Register hooks
     */
    public function register(): void {
        // Replace star rating HTML in individual reviews
        add_filter('woocommerce_product_get_rating_html', [$this, 'replace_rating_html'], 100, 2);

        // Replace average rating stars (product summary)
        add_filter('woocommerce_get_star_rating_html', [$this, 'replace_star_rating_html'], 100, 3);

        // Replace rating field in review form
        add_action('comment_form_before_fields', [$this, 'maybe_replace_rating_field'], 5);
        add_action('comment_form_logged_in_after', [$this, 'maybe_replace_rating_field'], 5);

        // Enqueue assets
        add_action('wp_enqueue_scripts', [$this, 'enqueue_assets']);
    }

    /**
     * Replace individual review rating HTML
     *
     * @param string $html   Rating HTML
     * @param float  $rating Rating value
     * @return string Modified HTML
     */
    public function replace_rating_html(string $html, float $rating): string {
        
        $product = yayrev_get_current_product();

        if (!$product) {
            return $html;
        }

        $type = $this->rating_type_service->get_for_product($product->get_id());

        $rating_int = (int) round($rating);
        $rating_int = max(0, min(5, $rating_int)); // Clamp to 1-5

        return $this->render_rating_icons($rating_int, $type);
    }

    /**
     * Replace average star rating HTML
     *
     * @param string $html   Star rating HTML
     * @param float  $rating Rating value
     * @param int    $count  Review count
     * @return string Modified HTML
     */
    public function replace_star_rating_html(string $html, float $rating, int $count): string {
        $product = yayrev_get_current_product();

        if (!$product) {
            return $html;
        }

        $type = $this->rating_type_service->get_for_product($product->get_id());

        // For average rating, show filled icons up to the rounded rating
        $rating_int = (int) round($rating);
        $rating_int = max(1, min(5, $rating_int));

        return $this->render_average_rating($rating_int, $rating, $type);
    }

    /**
     * Maybe replace the rating field in comment form
     */
    public function maybe_replace_rating_field(): void {
        if (!is_product()) {
            return;
        }

        $product = yayrev_get_current_product();
        if (!$product) {
            return;
        }

        $type = $this->rating_type_service->get_for_product($product->get_id());

        // Hide WooCommerce's default rating field via CSS and add our custom one
        add_action('wp_footer', function() use ($type, $product) {
            $this->render_rating_selector_script($type, $product->get_id());
        }, 100);
    }

    /**
     * Render rating icons for a given rating value
     *
     * @param int   $rating Rating value (1-5 WooCommerce rating)
     * @param array $type   Rating type configuration
     * @return string HTML
     */
    private function render_rating_icons(int $rating, array $type): string {

        if ( $rating <= 0 ) {
            return '';
        }

        $levels = (int) ($type['levels'] ?? 5);
        $levels = in_array($levels, [3, 4, 5], true) ? $levels : 5;
        $display_mode = $type['display_mode'] ?? 'progressive';

        // Convert WC rating to display level
        $display_level = $this->rating_type_service->wc_rating_to_level($rating, $levels);

        // Get the icon and label for this level
        $display_icons = $this->rating_type_service->get_display_icons($type);
        $display_labels = $this->rating_type_service->get_display_labels($type);

        $label = $display_labels[$display_level] ?? '';
        $show_label = $type['show_label'] ?? false;

        $html = '<span class="yayrev-rating yayrev-rating--' . esc_attr($type['id']) . ' yayrev-rating--' . esc_attr($display_mode) . '">';

        if ($display_mode === 'single') {
            // Single mode: show only the selected icon
            $selected_icon = $display_icons[$display_level] ?? '⭐';
            $html .= sprintf(
                '<span class="yayrev-rating-icon yayrev-rating-icon--filled" title="%s" data-value="%s">%s</span>',
                esc_attr($label),
                esc_attr($display_level),
                esc_html($selected_icon)
            );
        } else {
            // Progressive mode: show all icons with filled/empty states
            for ($level = 1; $level <= $levels; $level++) {
                $is_filled = $level <= $display_level;
                $current_icon = $display_icons[$level] ?? '⭐';
                $current_label = $display_labels[$level] ?? '';

                $html .= sprintf(
                    '<span class="yayrev-rating-icon %s" title="%s" data-value="%s">%s</span>',
                    $is_filled ? 'yayrev-rating-icon--filled' : 'yayrev-rating-icon--empty',
                    esc_attr($current_label),
                    esc_attr($level),
                    esc_html($current_icon)
                );
            }
        }

        if ($show_label && $label) {
            $html .= '<span class="yayrev-rating-label">' . esc_html($label) . '</span>';
        }

        $html .= '</span>';

        return $html;
    }

    /**
     * Render average rating with numeric value
     *
     * @param int   $rating_int Rounded rating (1-5 WooCommerce rating)
     * @param float $rating     Actual rating
     * @param array $type       Rating type configuration
     * @return string HTML
     */
    private function render_average_rating(int $rating_int, float $rating, array $type): string {
        $levels = (int) ($type['levels'] ?? 5);
        $levels = in_array($levels, [3, 4, 5], true) ? $levels : 5;
        $display_mode = $type['display_mode'] ?? 'progressive';

        // Convert WC rating to display level
        $display_level = $this->rating_type_service->wc_rating_to_level($rating_int, $levels);

        // Get the icons and labels for display
        $display_icons = $this->rating_type_service->get_display_icons($type);
        $display_labels = $this->rating_type_service->get_display_labels($type);

        $html = '<span class="yayrev-average-rating yayrev-average-rating--' . esc_attr($type['id']) . ' yayrev-average-rating--' . esc_attr($display_mode) . '">';

        if ($display_mode === 'single') {
            // Single mode: show only the icon matching the rounded average
            $selected_icon = $display_icons[$display_level] ?? '⭐';
            $selected_label = $display_labels[$display_level] ?? '';
            $html .= sprintf(
                '<span class="yayrev-rating-icon yayrev-rating-icon--filled" title="%s">%s</span>',
                esc_attr($selected_label),
                esc_html($selected_icon)
            );
        } else {
            // Progressive mode: show all icons with filled/empty states
            for ($level = 1; $level <= $levels; $level++) {
                $is_filled = $level <= $display_level;
                $current_icon = $display_icons[$level] ?? '⭐';
                $current_label = $display_labels[$level] ?? '';

                $html .= sprintf(
                    '<span class="yayrev-rating-icon %s" title="%s">%s</span>',
                    $is_filled ? 'yayrev-rating-icon--filled' : 'yayrev-rating-icon--empty',
                    esc_attr($current_label),
                    esc_html($current_icon)
                );
            }
        }

        $html .= '</span>';

        return $html;
    }

    /**
     * Render rating selector script for comment form
     *
     * @param array $type       Rating type configuration
     * @param int   $product_id Product ID
     */
    private function render_rating_selector_script(array $type, int $product_id): void {
        $levels = (int) ($type['levels'] ?? 5);
        $levels = in_array($levels, [3, 4, 5], true) ? $levels : 5;
        $display_mode = $type['display_mode'] ?? 'progressive';

        // Get display icons and labels
        $display_icons = $this->rating_type_service->get_display_icons($type);
        $display_labels = $this->rating_type_service->get_display_labels($type);

        // Build level to WC rating map for this number of levels
        $level_to_wc_map = [];
        for ($level = 1; $level <= $levels; $level++) {
            $level_to_wc_map[$level] = $this->rating_type_service->level_to_wc_rating($level, $levels);
        }
        ?>
        <style>
            /* Hide WooCommerce's default rating */
            .comment-form-rating select#rating,
            .comment-form-rating p.stars {
                display: none !important;
            }

            /* Custom rating selector */
            .yayrev-rating-selector {
                display: flex;
                gap: 0.5rem;
                margin: 0.5rem 0;
            }

            .yayrev-rating-option {
                cursor: pointer;
                padding: 0.5rem;
                border-radius: 0.375rem;
                transition: all 0.2s;
                text-align: center;
                border: 2px solid transparent;
                display: inline-flex !important;
                align-items: center;
                justify-content: center;
            }

            .yayrev-rating-option input {
                display: none !important;
            }

            .yayrev-rating-option:focus {
                outline: none;
                box-shadow: none;
            }

            .yayrev-rating-selector--single .yayrev-rating-option[aria-checked="true"] {
                background: rgba(99, 102, 241, 0.1);
                border-color: #6366f1;
            }

            .yayrev-rating-option .yayrev-rating-icon {
                font-size: 1.5rem;
                display: block;
                transition: opacity 0.15s, transform 0.15s;
            }

            .yayrev-rating-option .yayrev-rating-label {
                display: block;
                font-size: 0.75rem;
                color: #666;
                margin-top: 0.25rem;
            }

            .yayrev-rating-option input {
                position: absolute;
                opacity: 0;
                pointer-events: none;
            }

            /* Progressive mode: dimmed state for unselected/unhovered */
            .yayrev-rating-selector--progressive .yayrev-rating-option .yayrev-rating-icon {
                opacity: 0.3;
            }

            /* Progressive mode: filled state (selected or hovered) */
            .yayrev-rating-selector--progressive .yayrev-rating-option.yayrev-rating-option--filled .yayrev-rating-icon {
                opacity: 1;
                transform: scale(1.1);
            }

            /* Single mode: hide non-selected options after selection */
            .yayrev-rating-selector--single.yayrev-rating-selector--has-selection .yayrev-rating-option:not([aria-checked="true"]) {
                display: none !important;
            }

            /* Single mode: show change button after selection */
            .yayrev-rating-selector--single .yayrev-rating-change {
                display: none;
                cursor: pointer;
                padding: 0.25rem 0.5rem;
                font-size: 0.75rem;
                color: #6366f1;
                background: none;
                border: none;
                text-decoration: underline;
            }

            .yayrev-rating-selector--single.yayrev-rating-selector--has-selection .yayrev-rating-change {
                display: inline-block;
            }
        </style>

        <script>
        (function() {
            const levels = <?php echo (int) $levels; ?>;
            const displayMode = <?php echo wp_json_encode($display_mode); ?>;
            const displayIcons = <?php echo wp_json_encode($display_icons); ?>;
            const displayLabels = <?php echo wp_json_encode($display_labels); ?>;
            const levelToWcMap = <?php echo wp_json_encode($level_to_wc_map); ?>;
            const showLabel = <?php echo $type['show_label'] ? 'true' : 'false'; ?>;
            const ratingsRequired = <?php echo $this->settings->get('review_form.ratings_required', true) ? 'true' : 'false'; ?>;

            const ratingWrapper = document.querySelector('.comment-form-rating');
            if (!ratingWrapper) return;

            let selectedLevel = 0; // Track current selection for progressive mode

            // Create custom rating selector
            const selector = document.createElement('div');
            selector.className = 'yayrev-rating-selector';
            if (displayMode === 'single') {
                selector.classList.add('yayrev-rating-selector--single');
            } else {
                selector.classList.add('yayrev-rating-selector--progressive');
            }
            selector.setAttribute('role', 'radiogroup');
            selector.setAttribute('aria-label', '<?php esc_attr_e('Rating', 'yay-customer-reviews-woocommerce'); ?>');

            for (let level = 1; level <= levels; level++) {
                const option = document.createElement('label');
                option.className = 'yayrev-rating-option';
                option.setAttribute('data-level', level);
                option.setAttribute('role', 'radio');
                option.setAttribute('tabindex', '0');
                option.setAttribute('aria-checked', 'false');

                // Use the WC rating value for the form submission
                const wcRating = levelToWcMap[level];
                const input = document.createElement('input');
                input.type = 'radio';
                input.name = 'rating';
                input.value = wcRating;
                input.required = ratingsRequired;

                const icon = document.createElement('span');
                icon.className = 'yayrev-rating-icon';
                icon.textContent = displayIcons[level] || '⭐';

                option.appendChild(input);
                option.appendChild(icon);

                if (showLabel && displayLabels[level]) {
                    const label = document.createElement('span');
                    label.className = 'yayrev-rating-label';
                    label.textContent = displayLabels[level];
                    option.appendChild(label);
                }

                option.addEventListener('click', function() {
                    selectRating(selector, option);
                });

                option.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter' || e.key === ' ') {
                        e.preventDefault();
                        selectRating(selector, option);
                    }
                    if (e.key === 'ArrowRight' || e.key === 'ArrowLeft') {
                        navigateRating(selector, option, e.key);
                    }
                });

                // Progressive mode: hover fills 1 to hovered level
                if (displayMode === 'progressive') {
                    option.addEventListener('mouseenter', function() {
                        const hoverLevel = parseInt(option.getAttribute('data-level'), 10);
                        updateFilledState(selector, hoverLevel);
                    });
                }

                selector.appendChild(option);
            }

            // Progressive mode: restore to selected state on mouse leave
            if (displayMode === 'progressive') {
                selector.addEventListener('mouseleave', function() {
                    updateFilledState(selector, selectedLevel);
                });
            }

            // For single mode, add "Change" button
            if (displayMode === 'single') {
                const changeBtn = document.createElement('button');
                changeBtn.type = 'button';
                changeBtn.className = 'yayrev-rating-change';
                changeBtn.textContent = '<?php esc_attr_e('Change', 'yay-customer-reviews-woocommerce'); ?>';
                changeBtn.addEventListener('click', function() {
                    // Remove has-selection class to show all options again
                    selector.classList.remove('yayrev-rating-selector--has-selection');
                });
                selector.appendChild(changeBtn);
            }

            // Insert after the label
            const label = ratingWrapper.querySelector('label');
            const hasSelectorInLabel = label.querySelector('.yayrev-rating-selector');
            const hasSelectorInWrapper = ratingWrapper.querySelector('.yayrev-rating-selector');
            if (label && !hasSelectorInLabel) {
                label.after(selector);
            } else if (!hasSelectorInWrapper) {
                ratingWrapper.prepend(selector);
            }

            function selectRating(selector, option) {
                const level = parseInt(option.getAttribute('data-level'), 10);
                selectedLevel = level;

                selector.querySelectorAll('.yayrev-rating-option').forEach(opt => {
                    opt.setAttribute('aria-checked', 'false');
                    opt.querySelector('input').checked = false;
                });
                option.setAttribute('aria-checked', 'true');
                option.querySelector('input').checked = true;

                // For single mode, add class to hide other options
                if (displayMode === 'single') {
                    selector.classList.add('yayrev-rating-selector--has-selection');
                }

                // For progressive mode, update filled state
                if (displayMode === 'progressive') {
                    updateFilledState(selector, level);
                }

                // Update hidden WooCommerce select for validation
                const wcRating = option.querySelector('input').value;
                const hiddenSelect = document.querySelector('select#rating');
                if (hiddenSelect) {
                    hiddenSelect.value = wcRating;
                }
            }

            function updateFilledState(selector, upToLevel) {
                const options = selector.querySelectorAll('.yayrev-rating-option');
                options.forEach(opt => {
                    const optLevel = parseInt(opt.getAttribute('data-level'), 10);
                    if (optLevel <= upToLevel) {
                        opt.classList.add('yayrev-rating-option--filled');
                    } else {
                        opt.classList.remove('yayrev-rating-option--filled');
                    }
                });
            }

            function navigateRating(selector, option, key) {
                const options = Array.from(selector.querySelectorAll('.yayrev-rating-option'));
                const currentIndex = options.indexOf(option);
                let nextIndex;

                if (key === 'ArrowRight') {
                    nextIndex = (currentIndex + 1) % options.length;
                } else {
                    nextIndex = (currentIndex - 1 + options.length) % options.length;
                }

                options[nextIndex].focus();
            }
        })();
        </script>
        <?php
    }

    /**
     * Enqueue rating display assets
     */
    public function enqueue_assets(): void {

        if ( ! wp_style_is('woocommerce-general', 'registered') ) {
            wp_register_style('woocommerce-general', false, [], YAYREV_VERSION);
        }
        if ( ! wp_style_is('woocommerce-general', 'enqueued') ) {
            wp_enqueue_style('woocommerce-general');
        }

        // Add inline styles for custom rating display
        wp_add_inline_style('woocommerce-general', '

            /* Custom WooCommerce rating display styles */
            .yayrev-average-rating {
                display: flex;
                align-items: center;
                justify-content: center;
                width: fit-content;
                gap: 0.125rem;
            }

            .yayrev-rating-icon {
                font-size: 1rem;
                line-height: 1;
            }

            .yayrev-rating-icon--empty {
                opacity: 0.3;
            }

            .yayrev-rating-label {
                margin-left: 0.5rem;
                font-size: 0.875rem;
                color: #666;
            }
        ');
    }
}
