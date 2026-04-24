<?php
namespace YayRev\Support;

defined('ABSPATH') || exit;

/**
 * Sanitize - Content sanitization utilities
 */
class Sanitize {

    private const ALLOWED_ELEMENTS = array(
        'svg', 'g', 'path', 'circle', 'ellipse', 'rect', 'line',
        'polyline', 'polygon', 'text', 'tspan', 'defs', 'clippath',
        'mask', 'symbol', 'use', 'title', 'desc',
        'lineargradient', 'radialgradient', 'stop',
        'pattern', 'filter', 'fegaussianblur', 'feoffset', 'feblend',
        'fecolormatrix', 'fecomposite', 'feflood', 'femerge', 'femergenode',
        'marker',
    );

    private const ALLOWED_ATTRIBUTES = array(
        'id', 'class', 'style',
        'fill', 'fill-opacity', 'fill-rule',
        'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin',
        'stroke-dasharray', 'stroke-dashoffset', 'stroke-opacity', 'stroke-miterlimit',
        'opacity', 'transform',
        'x', 'y', 'x1', 'y1', 'x2', 'y2',
        'cx', 'cy', 'r', 'rx', 'ry', 'dx', 'dy',
        'width', 'height', 'd', 'points',
        'viewbox', 'xmlns', 'xmlns:xlink', 'preserveaspectratio',
        'clip-path', 'clip-rule', 'color', 'display', 'visibility', 'overflow',
        'text-anchor', 'font-family', 'font-size', 'font-weight', 'font-style',
        'text-decoration', 'dominant-baseline', 'alignment-baseline',
        'gradientunits', 'gradienttransform', 'spreadmethod',
        'offset', 'stop-color', 'stop-opacity',
        'patternunits', 'patterntransform',
        'filterunits', 'stddeviation', 'result', 'in', 'in2', 'mode', 'values', 'type',
        'markerwidth', 'markerheight', 'refx', 'refy', 'orient', 'markerunits',
    );

    private const DANGEROUS_ELEMENTS = array(
        'script', 'foreignobject', 'iframe', 'embed', 'object',
        'applet', 'form', 'input', 'textarea', 'select', 'button',
    );

    /**
     * Sanitize SVG content.
     *
     * @param string $svg Raw SVG string.
     * @return string|null Sanitized SVG, or null on failure.
     */
    public static function svg(string $svg): ?string {
        $svg = trim($svg);

        if (empty($svg)) {
            return null;
        }

        $svg = preg_replace('/<\?xml[^>]*\?>/i', '', $svg);
        $svg = preg_replace('/<!DOCTYPE[^>]*>/i', '', $svg);
        $svg = trim($svg);

        if (false === stripos($svg, '<svg')) {
            return null;
        }

        $svg = self::sanitize_with_dom($svg);

        if (null === $svg) {
            return null;
        }

        return self::sanitize_with_kses($svg);
    }

    /**
     * DOMDocument — validate XML structure, strip dangerous nodes, remove event-handler attributes, neutralize dangerous URIs.
     */
    private static function sanitize_with_dom(string $svg): ?string {
        $use_errors = libxml_use_internal_errors(true);

        $dom = new \DOMDocument();
        $dom->formatOutput       = false;
        $dom->preserveWhiteSpace = true;

        $loaded = $dom->loadXML($svg, LIBXML_NONET);

        libxml_clear_errors();
        libxml_use_internal_errors($use_errors);

        if (!$loaded) {
            return null;
        }

        self::walk_dom($dom->documentElement);

        $output = trim($dom->saveXML($dom->documentElement));

        return !empty($output) ? $output : null;
    }

    /**
     * Recursively walk the DOM tree: remove disallowed elements, dangerous attributes, and neutralize risky URI values.
     */
    private static function walk_dom(\DOMNode $node): void {
        if (XML_ELEMENT_NODE !== $node->nodeType) {
            return;
        }

        $remove_queue = array();

        foreach ($node->childNodes as $child) {
            if (XML_ELEMENT_NODE !== $child->nodeType) {
                continue;
            }

            $tag = strtolower($child->localName);

            if (in_array($tag, self::DANGEROUS_ELEMENTS, true)) {
                $remove_queue[] = $child;
                continue;
            }

            if (!in_array($tag, self::ALLOWED_ELEMENTS, true)) {
                $remove_queue[] = $child;
                continue;
            }

            self::sanitize_element_attrs($child);
            self::walk_dom($child);
        }

        foreach ($remove_queue as $child) {
            $node->removeChild($child);
        }
    }

    /**
     * Remove dangerous attributes: event handlers (on*), attributes not in the allowlist, href / xlink:href with javascript: or data: URIs
     */
    private static function sanitize_element_attrs(\DOMElement $element): void {
        $remove = array();

        /** @var \DOMAttr $attr */
        foreach ($element->attributes as $attr) {
            $name  = strtolower($attr->localName);
            $value = $attr->value;

            if (str_starts_with($name, 'on')) {
                $remove[] = $attr->nodeName;
                continue;
            }

            if ('href' === $name || 'xlink:href' === strtolower($attr->nodeName)) {
                $scheme = strtolower(trim($value));
                if (preg_match('/^\s*(javascript|data|vbscript)\s*:/i', $scheme)) {
                    $remove[] = $attr->nodeName;
                    continue;
                }
            }

            if (!in_array($name, self::ALLOWED_ATTRIBUTES, true)
                && 'href' !== $name
                && 'xlink:href' !== strtolower($attr->nodeName)
            ) {
                $remove[] = $attr->nodeName;
            }
        }

        foreach ($remove as $attr_name) {
            $element->removeAttribute($attr_name);
        }

        if ($element->hasAttribute('style')) {
            $style = self::sanitize_css($element->getAttribute('style'));
            if (empty($style)) {
                $element->removeAttribute('style');
            } else {
                $element->setAttribute('style', $style);
            }
        }
    }

    /**
     * Sanitize inline CSS: strip url(), expression(), -moz-binding, and @import.
     */
    private static function sanitize_css(string $css): string {
        $css = preg_replace('/expression\s*\(/i', '', $css);
        $css = preg_replace('/-moz-binding\s*:/i', '', $css);
        $css = preg_replace('/url\s*\(\s*[\'"]?\s*(javascript|data|vbscript)\s*:/i', 'url(blocked:', $css);
        $css = preg_replace('/@import/i', '', $css);

        return trim($css);
    }

    /**
     * wp_kses — secondary attribute-level sanitization as a safety net.
     */
    private static function sanitize_with_kses(string $svg): ?string {
        $attr_map = array_fill_keys(self::ALLOWED_ATTRIBUTES, true);
        $allowed_tags = array_fill_keys(self::ALLOWED_ELEMENTS, $attr_map);

        $sanitized = wp_kses($svg, $allowed_tags);
        $sanitized = trim($sanitized);

        if (empty($sanitized) || false === stripos($sanitized, '<svg')) {
            return null;
        }

        return $sanitized;
    }
}
