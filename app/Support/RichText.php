<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

/**
 * Product descriptions are stored as a small, safe subset of HTML (bold,
 * italic, lists, headings, links). Anything else is stripped on save and
 * again before it is shown, so a pasted page or an old plain-text
 * description can never inject markup into the shop.
 */
class RichText
{
    /**
     * Tags kept => attributes kept on them.
     */
    private const ALLOWED = [
        'p' => [],
        'br' => [],
        'strong' => [],
        'em' => [],
        'u' => [],
        's' => [],
        'h3' => [],
        'h4' => [],
        'ul' => [],
        'ol' => [],
        'li' => [],
        'blockquote' => [],
        'a' => ['href'],
    ];

    /**
     * Same meaning, our tag (what browsers' editors and pasted pages produce).
     */
    private const RENAME = [
        'b' => 'strong',
        'i' => 'em',
        'strike' => 's',
        'del' => 's',
        'h1' => 'h3',
        'h2' => 'h3',
        'h5' => 'h4',
        'h6' => 'h4',
        'div' => 'p',
    ];

    /**
     * Dropped along with everything inside them.
     */
    private const DROP_WITH_CONTENT = ['script', 'style', 'template', 'iframe', 'object', 'embed', 'noscript', 'svg', 'math', 'head', 'title', 'select', 'textarea', 'button'];

    /**
     * True when the text holds any HTML tag (as opposed to plain text).
     */
    public static function isHtml(?string $text): bool
    {
        return $text !== null && preg_match('/<\s*\/?\s*[a-z][a-z0-9]*[\s>\/]/i', $text) === 1;
    }

    /**
     * Safe HTML for showing a description, whether it was saved as rich text
     * or is older plain text (blank lines become paragraphs, line breaks stay).
     */
    public static function toHtml(?string $text): string
    {
        $text = trim((string) $text);
        if ($text === '') {
            return '';
        }

        if (! self::isHtml($text)) {
            $paragraphs = preg_split('/\R{2,}/', $text);

            return implode('', array_map(
                fn (string $p) => '<p>'.nl2br(e(trim($p)), false).'</p>',
                array_filter($paragraphs, fn ($p) => trim($p) !== ''),
            ));
        }

        return self::clean($text);
    }

    /**
     * Strips HTML down to the allowed tags. Returns '' when nothing visible is left.
     * Plain text (no tags) is returned as it is; toHtml() escapes it when shown.
     */
    public static function clean(?string $html): string
    {
        $html = trim((string) $html);
        if ($html === '' || ! self::isHtml($html)) {
            return $html;
        }

        $doc = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);
        // The charset hint makes DOMDocument read UTF-8 (peso signs, accents) correctly.
        $doc->loadHTML('<?xml encoding="UTF-8"><div id="rt-root">'.$html.'</div>', LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $root = $doc->getElementById('rt-root');
        if (! $root) {
            return '';
        }

        $out = new DOMDocument('1.0', 'UTF-8');
        $container = $out->createElement('div');
        $out->appendChild($container);
        self::copyChildren($root, $container, $out);

        $result = '';
        foreach ($container->childNodes as $child) {
            $result .= $out->saveHTML($child);
        }

        $result = self::tidy($result);

        return trim(strip_tags($result)) === '' && ! str_contains($result, '<li') ? '' : $result;
    }

    /**
     * Readable plain text (for link previews, search snippets and alt text).
     */
    public static function toPlain(?string $text): string
    {
        $text = (string) $text;
        if (self::isHtml($text)) {
            $text = preg_replace('/<\s*(br|\/p|\/li|\/h[1-6]|\/blockquote|\/div)\b[^>]*>/i', "$0 ", $text);
            $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }

        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    private static function copyChildren(DOMNode $from, DOMNode $to, DOMDocument $out): void
    {
        foreach (iterator_to_array($from->childNodes) as $node) {
            if ($node->nodeType === XML_TEXT_NODE || $node->nodeType === XML_CDATA_SECTION_NODE) {
                $to->appendChild($out->createTextNode($node->textContent));

                continue;
            }

            if (! $node instanceof DOMElement) {
                continue; // comments, processing instructions
            }

            $tag = strtolower($node->tagName);
            if (in_array($tag, self::DROP_WITH_CONTENT, true)) {
                continue;
            }

            $tag = self::RENAME[$tag] ?? $tag;

            // Bold/italic written as inline styles (what some editors paste).
            if ($tag === 'span') {
                $style = strtolower((string) $node->getAttribute('style'));
                if (preg_match('/font-weight\s*:\s*(bold|[6-9]00)/', $style)) {
                    $tag = 'strong';
                } elseif (str_contains($style, 'font-style: italic') || str_contains($style, 'font-style:italic')) {
                    $tag = 'em';
                }
            }

            if (! array_key_exists($tag, self::ALLOWED)) {
                // Unknown wrapper: keep what is inside it, lose the tag.
                self::copyChildren($node, $to, $out);

                continue;
            }

            $element = $out->createElement($tag);

            if ($tag === 'a') {
                $href = trim((string) $node->getAttribute('href'));
                if (! preg_match('#^(https?://|mailto:|/(?!/))#i', $href)) {
                    // Not a safe link (javascript:, data:, relative tricks): keep the words only.
                    self::copyChildren($node, $to, $out);

                    continue;
                }
                $element->setAttribute('href', $href);
                if (preg_match('#^https?://#i', $href)) {
                    $element->setAttribute('target', '_blank');
                    $element->setAttribute('rel', 'noopener nofollow ugc');
                }
            }

            self::copyChildren($node, $element, $out);
            $to->appendChild($element);
        }
    }

    /**
     * Drops empty paragraphs and trailing breaks that editors leave behind.
     */
    private static function tidy(string $html): string
    {
        $html = preg_replace('#<(p|h3|h4|strong|em|u|s|blockquote)>(\s|&nbsp;|<br>)*</\1>#i', '', $html);
        $html = preg_replace('#(<br>\s*)+</(p|li|h3|h4)>#i', '</$2>', $html);

        return trim($html);
    }
}
