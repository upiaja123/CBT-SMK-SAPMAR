<?php

namespace App\Support;

use Dom\Element;
use Dom\HTMLDocument;
use Dom\Node;

class HtmlSanitizer
{
    /**
     * Elements whose entire subtree (including text content) must be dropped.
     */
    private const DROP_WITH_CONTENT = [
        'script', 'style', 'iframe', 'frame', 'frameset', 'object', 'embed',
        'applet', 'form', 'input', 'button', 'select', 'textarea', 'option',
        'meta', 'link', 'base', 'head', 'title', 'noscript', 'template',
        'portal', 'foreignobject', 'animate', 'animatemotion', 'animatetransform',
        'set', 'use', 'malignmark', 'mglyph', 'audio', 'video', 'source', 'track',
    ];

    /**
     * Allowed HTML, KaTeX MathML, and KaTeX SVG elements.
     */
    private const ALLOWED_TAGS = [
        // Standard rich text & formatting
        'p', 'div', 'span', 'br', 'hr', 'b', 'strong', 'i', 'em', 'u', 's',
        'strike', 'del', 'ins', 'mark', 'small', 'sub', 'sup', 'code', 'pre',
        'blockquote', 'ul', 'ol', 'li', 'dl', 'dt', 'dd',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        // Tables
        'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td', 'colgroup', 'col', 'caption',
        // Links & images (strictly protocol-checked)
        'a', 'img',
        // KaTeX MathML elements
        'math', 'semantics', 'mrow', 'mi', 'mo', 'mn', 'ms', 'mtext', 'mspace',
        'msqrt', 'mroot', 'mfrac', 'msup', 'msub', 'msubsup', 'munder', 'mover',
        'munderover', 'mmultiscripts', 'mprescripts', 'none', 'mtable', 'mtr',
        'mtd', 'menclose', 'mpadded', 'mphantom', 'mstyle', 'merror',
        'annotation', 'annotation-xml',
        // KaTeX inline SVG elements (radicals, stretchy arrows, delimiters)
        'svg', 'path', 'line', 'rect', 'circle', 'ellipse', 'polygon', 'polyline', 'g',
    ];

    /**
     * Globally allowed safe attributes.
     */
    private const GLOBAL_ATTRS = [
        'class', 'title', 'dir', 'lang', 'align', 'aria-hidden', 'aria-label', 'role',
    ];

    /**
     * Tag-specific allowed attributes.
     */
    private const TAG_ATTRS = [
        'span' => ['data-formula', 'data-value', 'contenteditable', 'style'],
        'div' => ['data-formula', 'data-value', 'style'],
        'p' => ['style'],
        'td' => ['colspan', 'rowspan', 'width', 'style'],
        'th' => ['colspan', 'rowspan', 'scope', 'width', 'style'],
        'table' => ['width', 'style'],
        'col' => ['span', 'width'],
        'colgroup' => ['span'],
        'img' => ['src', 'alt', 'width', 'height', 'style'],
        'a' => ['href', 'target', 'rel'],
        'math' => ['xmlns', 'display'],
        'annotation' => ['encoding'],
        'annotation-xml' => ['encoding'],
        'mo' => ['stretchy', 'fence', 'separator', 'accent', 'minsize', 'maxsize', 'lspace', 'rspace', 'mathvariant'],
        'mi' => ['mathvariant'],
        'mn' => ['mathvariant'],
        'mtext' => ['mathvariant'],
        'mspace' => ['width', 'height', 'depth'],
        'mfrac' => ['linethickness'],
        'munder' => ['accentunder'],
        'mover' => ['accent'],
        'munderover' => ['accent', 'accentunder'],
        'mtable' => ['columnalign', 'rowalign', 'columnspacing', 'rowspacing', 'columnlines', 'rowlines', 'frame', 'framespacing', 'equalrows', 'equalcolumns', 'displaystyle'],
        'mtr' => ['columnalign', 'rowalign'],
        'mtd' => ['columnalign', 'rowalign', 'columnspan', 'rowspan'],
        'mpadded' => ['width', 'height', 'depth', 'lspace', 'voffset'],
        'mstyle' => ['displaystyle', 'scriptlevel', 'mathvariant'],
        'menclose' => ['notation'],
        'svg' => ['xmlns', 'width', 'height', 'viewbox', 'preserveaspectratio', 'style'],
        'path' => ['d', 'fill', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-linejoin', 'stroke-dasharray', 'transform'],
        'line' => ['x1', 'y1', 'x2', 'y2', 'stroke', 'stroke-width', 'stroke-linecap', 'stroke-dasharray'],
        'rect' => ['x', 'y', 'width', 'height', 'rx', 'ry', 'fill', 'stroke', 'stroke-width'],
        'circle' => ['cx', 'cy', 'r', 'fill', 'stroke', 'stroke-width'],
        'ellipse' => ['cx', 'cy', 'rx', 'ry', 'fill', 'stroke', 'stroke-width'],
        'polygon' => ['points', 'fill', 'stroke', 'stroke-width'],
        'polyline' => ['points', 'fill', 'stroke', 'stroke-width'],
        'g' => ['fill', 'stroke', 'stroke-width', 'transform'],
    ];

    /**
     * Allowed safe CSS properties (needed for KaTeX layout & basic text alignment).
     */
    private const ALLOWED_CSS_PROPS = [
        'top', 'left', 'right', 'bottom',
        'height', 'width', 'min-width', 'max-width', 'min-height',
        'margin', 'margin-top', 'margin-right', 'margin-bottom', 'margin-left',
        'padding', 'padding-top', 'padding-right', 'padding-bottom', 'padding-left',
        'vertical-align', 'text-align', 'text-decoration',
        'border-bottom-width', 'border-top-width', 'border-bottom-style', 'border-top-style', 'border-color',
        'color', 'background-color',
        'font-size', 'font-weight', 'font-style', 'line-height',
        'display', 'position',
    ];

    /**
     * Sanitize untrusted HTML while preserving safe formatting and KaTeX/MathQuill markup.
     */
    public static function clean(?string $html): string
    {
        if ($html === null || $html === '') {
            return '';
        }

        // Preserve bare '<' followed by whitespace/digits (e.g. "Jika x < 5") so math inequalities are not lost
        $prepared = preg_replace('/<(?=[\s\d=])/', '&lt;', $html) ?? $html;

        $wrapped = '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body><div id="__cbt_sanitize_root__">'
            . $prepared
            . '</div></body></html>';

        $doc = HTMLDocument::createFromString($wrapped, LIBXML_NOERROR);
        $root = $doc->getElementById('__cbt_sanitize_root__');

        if (!$root) {
            return htmlspecialchars($html, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        }

        self::sanitizeChildren($root);

        return $root->innerHTML;
    }

    private static function sanitizeChildren(Node $parent): void
    {
        $children = [];
        foreach ($parent->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $node) {
            if ($node->nodeType === XML_COMMENT_NODE) {
                $parent->removeChild($node);
                continue;
            }

            if ($node->nodeType === XML_TEXT_NODE) {
                continue;
            }

            if ($node instanceof Element) {
                $tag = strtolower($node->localName);

                if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                    $parent->removeChild($node);
                    continue;
                }

                if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                    // Unwrap unknown element: sanitize its children first, move them up, then remove wrapper
                    self::sanitizeChildren($node);
                    while ($node->firstChild) {
                        $parent->insertBefore($node->firstChild, $node);
                    }
                    $parent->removeChild($node);
                    continue;
                }

                self::sanitizeAttributes($node, $tag);
                self::sanitizeChildren($node);
            } else {
                $parent->removeChild($node);
            }
        }
    }

    private static function sanitizeAttributes(Element $el, string $tag): void
    {
        $allowedForTag = array_merge(self::GLOBAL_ATTRS, self::TAG_ATTRS[$tag] ?? []);

        $attrNames = [];
        foreach ($el->attributes as $attr) {
            $attrNames[] = $attr->name;
        }

        foreach ($attrNames as $rawName) {
            $lowerName = strtolower($rawName);

            // Strip any event handler or namespaced xlink/xmlns attribute immediately
            if (str_starts_with($lowerName, 'on') || str_contains($lowerName, ':')) {
                $el->removeAttribute($rawName);
                continue;
            }

            if (!in_array($lowerName, $allowedForTag, true)) {
                $el->removeAttribute($rawName);
                continue;
            }

            $value = $el->getAttribute($rawName) ?? '';

            if ($lowerName === 'contenteditable') {
                if (strtolower(trim($value)) !== 'false') {
                    $el->removeAttribute($rawName);
                }
                continue;
            }

            if ($lowerName === 'xmlns') {
                $trimmed = trim($value);
                if (!in_array($trimmed, ['http://www.w3.org/1998/Math/MathML', 'http://www.w3.org/2000/svg'], true)) {
                    $el->removeAttribute($rawName);
                }
                continue;
            }

            if ($lowerName === 'src' || $lowerName === 'href') {
                if (!self::isSafeUrl($value, $lowerName === 'href')) {
                    $el->removeAttribute($rawName);
                }
                continue;
            }

            if ($lowerName === 'target') {
                if (!in_array(strtolower(trim($value)), ['_blank', '_self'], true)) {
                    $el->removeAttribute($rawName);
                }
                continue;
            }

            if ($lowerName === 'style') {
                $cleanStyle = self::sanitizeStyle($value);
                if ($cleanStyle === '') {
                    $el->removeAttribute($rawName);
                } else {
                    $el->setAttribute('style', $cleanStyle);
                }
            }
        }

        if ($tag === 'a' && $el->hasAttribute('href')) {
            $el->setAttribute('rel', 'noopener noreferrer');
        }
    }

    private static function isSafeUrl(string $url, bool $allowMailto): bool
    {
        // Strip ASCII control characters and whitespace obfuscation
        $normalized = preg_replace('/[\x00-\x20\x7f]+/', '', $url) ?? '';
        if ($normalized === '') {
            return false;
        }

        // Reject protocol-relative URLs (//evil.example)
        if (str_starts_with($normalized, '//')) {
            return false;
        }

        // Allow root-relative paths (/media/123, /storage/...)
        if (str_starts_with($normalized, '/')) {
            return true;
        }

        $lower = strtolower($normalized);
        if (str_starts_with($lower, 'https://') || str_starts_with($lower, 'http://')) {
            return true;
        }

        if ($allowMailto && str_starts_with($lower, 'mailto:')) {
            return true;
        }

        return false;
    }

    private static function sanitizeStyle(string $style): string
    {
        $declarations = explode(';', $style);
        $safe = [];

        foreach ($declarations as $decl) {
            if (!str_contains($decl, ':')) {
                continue;
            }

            [$prop, $val] = explode(':', $decl, 2);
            $prop = strtolower(trim($prop));
            $val = trim($val);

            if ($prop === '' || $val === '' || !in_array($prop, self::ALLOWED_CSS_PROPS, true)) {
                continue;
            }

            // Block dangerous CSS constructs (url(), expression(), imports, escapes, comments)
            if (preg_match('/(url\s*\(|expression\s*\(|javascript|vbscript|@import|behavior|-moz-binding|\\\\|\/\*)/i', $val)) {
                continue;
            }

            // Prevent UI redressing via position:fixed / position:absolute
            if ($prop === 'position' && strtolower($val) !== 'relative') {
                continue;
            }

            // Allow only clean CSS value characters
            if (!preg_match('/^[a-zA-Z0-9\s#%.,+\-()]+$/', $val)) {
                continue;
            }

            $safe[] = "{$prop}: {$val}";
        }

        return implode('; ', $safe);
    }
}
