<?php

namespace App\Support;

use DOMDocument;
use DOMElement;
use DOMNode;

class HtmlSanitizer
{
    /**
     * Daftar tag HTML aman yang diperbolehkan dari TipTap editor.
     */
    private const ALLOWED_TAGS = [
        'p', 'br', 'strong', 'b', 'em', 'i', 'u', 's', 'strike',
        'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
        'ul', 'ol', 'li', 'blockquote', 'hr',
        'a', 'img', 'pre', 'code', 'span', 'div',
    ];

    /**
     * Atribut yang diizinkan per tag.
     */
    private const ALLOWED_ATTRS = [
        'a'   => ['href', 'target', 'rel', 'class'],
        'img' => ['src', 'alt', 'title', 'class'],
        '*'   => ['class'],
    ];

    /**
     * Bersihkan HTML dari tag/atribut berbahaya (script, iframe, on*, javascript:, dll).
     */
    public static function clean(?string $html): string
    {
        if ($html === null || trim($html) === '') {
            return '';
        }

        // Jika tidak ada tag HTML, kembalikan teks yang sudah di-escape atau apa adanya
        if (!str_contains($html, '<')) {
            return $html;
        }

        $prev = libxml_use_internal_errors(true);
        $doc = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!DOCTYPE html><html><body><div id="__sanitize_root__">' . $html . '</div></body></html>';
        $doc->loadHTML(mb_convert_encoding($wrapped, 'HTML-ENTITIES', 'UTF-8'), LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $root = $doc->getElementById('__sanitize_root__');
        if (!$root) {
            return strip_tags($html);
        }

        self::sanitizeNode($root);

        $output = '';
        foreach ($root->childNodes as $child) {
            $output .= $doc->saveHTML($child);
        }

        return $output;
    }

    private static function sanitizeNode(DOMNode $node): void
    {
        $children = [];
        foreach ($node->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child instanceof DOMElement) {
                $tag = strtolower($child->tagName);

                if (!in_array($tag, self::ALLOWED_TAGS, true)) {
                    // Hapus total elemen berbahaya beserta isinya untuk tag berisiko eksekusi
                    if (in_array($tag, ['script', 'style', 'iframe', 'object', 'embed', 'svg', 'math', 'form'], true)) {
                        $node->removeChild($child);
                        continue;
                    }
                    // Unwrap tag tidak dikenal lainnya sambil menyaring anaknya
                    self::sanitizeNode($child);
                    while ($child->firstChild) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                    $node->removeChild($child);
                    continue;
                }

                // Saring atribut
                $allowedForTag = array_merge(
                    self::ALLOWED_ATTRS['*'],
                    self::ALLOWED_ATTRS[$tag] ?? []
                );

                $attrsToRemove = [];
                foreach ($child->attributes as $attr) {
                    $attrName = strtolower($attr->nodeName);
                    if (str_starts_with($attrName, 'on') || !in_array($attrName, $allowedForTag, true)) {
                        $attrsToRemove[] = $attr->nodeName;
                        continue;
                    }
                    if (in_array($attrName, ['href', 'src'], true) && !self::isSafeUri($attr->nodeValue, $attrName)) {
                        $attrsToRemove[] = $attr->nodeName;
                    }
                }

                foreach ($attrsToRemove as $attrName) {
                    $child->removeAttribute($attrName);
                }

                if ($tag === 'a' && $child->getAttribute('target') === '_blank') {
                    $child->setAttribute('rel', 'noopener noreferrer');
                }

                self::sanitizeNode($child);
            }
        }
    }

    private static function isSafeUri(string $value, string $attrName): bool
    {
        $trimmed = trim($value);
        if ($trimmed === '') {
            return false;
        }

        // Izinkan relative paths
        if (str_starts_with($trimmed, '/') || str_starts_with($trimmed, '#')) {
            return !str_starts_with($trimmed, '//');
        }

        // Izinkan data:image/* untuk gambar terkompresi dari editor
        if ($attrName === 'src' && preg_match('/^data:image\/(png|jpe?g|webp|gif);base64,/i', $trimmed)) {
            return true;
        }

        $scheme = strtolower((string) parse_url($trimmed, PHP_URL_SCHEME));
        return in_array($scheme, ['http', 'https', 'mailto', 'tel'], true);
    }
}
