/**
 * YayReviews - Shared frontend reviewer-avatar renderer.
 *
 * SINGLE JS MIRROR of PHP `YayRev\Services\AvatarService::render_html()`.
 * This is the ONE place the frontend builds avatar markup from an avatar data
 * payload. qna-display.js and media-gallery.js delegate here — do NOT
 * reintroduce inline avatar spans/imgs.
 *
 * IMPORTANT: if you change the markup here, keep it consistent with the PHP
 * renderer (AvatarService::render_html) so server-rendered and client-rendered
 * avatars stay identical. See the plan:
 * plans/260709-1053-reviewer-avatar-shared-render/.
 *
 * @param {object|null} data  Payload from AvatarService::build_data():
 *                            {type:'gravatar', url} | {type:'initials', initial}
 *                            | {type:'none'}.
 * @param {number} size       Avatar size in px (consumer-controlled).
 * @param {string} [extraClass]  Optional surface class appended to yayrev-avatar.
 * @returns {string} HTML string (caller injects via innerHTML / jQuery .html()).
 *
 * @package YayReviews
 */
(function (root) {
    'use strict';

    function render(data, size, extraClass) {
        if (!data || data.type === 'none') {
            return '';
        }

        // size <= 0 (or omitted) → no inline dimensions; the consumer's CSS
        // controls sizing (e.g. responsive surfaces like the media lightbox).
        size = parseInt(size, 10) || 0;
        const extra = extraClass ? ' ' + extraClass : '';

        if (data.type === 'initials') {
            const style =
                size > 0
                    ? ' style="width:' + size + 'px;height:' + size + 'px;font-size:' +
                      Math.round(size * 0.4) + 'px;"'
                    : '';
            return (
                '<span class="yayrev-avatar yayrev-avatar--initials' + extra + '"' + style + '>' +
                (data.initial || '?') +
                '</span>'
            );
        }

        // gravatar — inline style (not just width/height attrs) so theme `img`
        // rules can't override the intended size.
        const imgStyle =
            size > 0 ? ' width="' + size + '" height="' + size + '" style="width:' + size + 'px;height:' + size + 'px;"' : '';
        return (
            '<img class="yayrev-avatar' + extra + '" src="' + (data.url || '') + '"' + imgStyle + ' alt="" />'
        );
    }

    root.YayRevAvatarRender = { render: render };
})(typeof window !== 'undefined' ? window : globalThis);
