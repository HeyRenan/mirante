<?php

declare(strict_types=1);

namespace Mirante;

use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

if (!defined('ABSPATH')) {
    exit;
}

final class HtmlToMarkdown
{
    private const NOISE_TAGS = [
        'script',
        'style',
        'noscript',
        'template',
        'iframe',
        'svg',
        'canvas',
        'nav',
        'header',
        'footer',
        'aside',
        'form',
        'button',
    ];

    /**
     * Convert an HTML fragment into clean, LLM-friendly Markdown.
     *
     * @param array{base_url?: string, strip_hidden?: bool} $args
     */
    public static function convert(string $html, array $args = []): string
    {
        $trimmed = trim($html);
        if ($trimmed === '') {
            return '';
        }

        $baseUrl = isset($args['base_url']) && is_string($args['base_url']) ? $args['base_url'] : '';
        $stripHidden = array_key_exists('strip_hidden', $args) ? (bool) $args['strip_hidden'] : true;

        $doc = new DOMDocument('1.0', 'UTF-8');
        $prevErrors = libxml_use_internal_errors(true);

        // Explicit UTF-8 meta avoids deprecated HTML-ENTITIES conversion while preserving multibyte chars.
        $wrapped = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>'
            . $trimmed
            . '</body></html>';
        $doc->loadHTML($wrapped, LIBXML_NOWARNING | LIBXML_NOERROR | LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($prevErrors);

        $body = $doc->getElementsByTagName('body')->item(0);
        if (!$body instanceof DOMElement) {
            return '';
        }

        self::pruneTree($body, $stripHidden);

        $markdown = self::renderChildren($body, [
            'base_url' => $baseUrl,
            'list_depth' => 0,
            'in_pre' => false,
        ]);

        return self::normalizeWhitespace($markdown);
    }

    /**
     * Build YAML frontmatter with safe value escaping.
     *
     * @param array<string, mixed> $metadata
     */
    public static function buildFrontmatter(array $metadata): string
    {
        $lines = ['---'];

        foreach ($metadata as $key => $value) {
            $safeKey = preg_replace('/[^a-zA-Z0-9_\-]/', '_', (string) $key);
            if ($safeKey === '' || $value === null || $value === '' || $value === []) {
                continue;
            }

            if (is_array($value)) {
                $items = [];
                foreach ($value as $item) {
                    if (is_scalar($item) && trim((string) $item) !== '') {
                        $items[] = self::yamlScalar((string) $item);
                    }
                }
                if ($items !== []) {
                    $lines[] = $safeKey . ':';
                    foreach ($items as $item) {
                        $lines[] = '  - ' . $item;
                    }
                }
                continue;
            }

            if (is_bool($value)) {
                $lines[] = $safeKey . ': ' . ($value ? 'true' : 'false');
                continue;
            }

            if (is_int($value) || is_float($value)) {
                $lines[] = $safeKey . ': ' . (string) $value;
                continue;
            }

            if (is_scalar($value)) {
                $lines[] = $safeKey . ': ' . self::yamlScalar((string) $value);
            }
        }

        $lines[] = '---';

        return implode("\n", $lines) . "\n\n";
    }

    /**
     * Estimate LLM token count (~4 chars/token heuristic).
     */
    public static function estimateTokens(string $markdown): int
    {
        $tokens = max(1, (int) ceil(mb_strlen($markdown) / 4));
        $filtered = apply_filters('mirante_token_estimate', $tokens, $markdown);

        return is_int($filtered) && $filtered > 0 ? $filtered : $tokens;
    }

    /**
     * Remove noise tags, HTML comments, and CSS-hidden elements before traversal.
     */
    private static function pruneTree(DOMElement $root, bool $stripHidden): void
    {
        $toRemove = [];
        self::collectPrunableNodes($root, $stripHidden, $toRemove);

        foreach ($toRemove as $node) {
            if ($node->parentNode !== null) {
                $node->parentNode->removeChild($node);
            }
        }
    }

    /**
     * @param array<int, DOMNode> $toRemove
     */
    private static function collectPrunableNodes(DOMNode $node, bool $stripHidden, array &$toRemove): void
    {
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMComment) {
                $toRemove[] = $child;
                continue;
            }

            if (!$child instanceof DOMElement) {
                continue;
            }

            $tag = strtolower($child->tagName);
            if (in_array($tag, self::NOISE_TAGS, true)) {
                $toRemove[] = $child;
                continue;
            }

            if ($stripHidden && self::isHiddenElement($child)) {
                $toRemove[] = $child;
                continue;
            }

            self::collectPrunableNodes($child, $stripHidden, $toRemove);
        }
    }

    private static function isHiddenElement(DOMElement $el): bool
    {
        if ($el->hasAttribute('hidden')) {
            return true;
        }

        if (strtolower(trim($el->getAttribute('aria-hidden'))) === 'true') {
            return true;
        }

        $style = strtolower($el->getAttribute('style'));
        if ($style !== '') {
            if (preg_match('/(?:display\s*:\s*none|visibility\s*:\s*hidden|opacity\s*:\s*0(?:\.0+)?(?:\s*;|$)|font-size\s*:\s*0(?:px|em|rem|%)?(?:\s*;|$))/', $style)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array{base_url: string, list_depth: int, in_pre: bool} $ctx
     */
    private static function renderChildren(DOMNode $node, array $ctx): string
    {
        $out = '';
        foreach ($node->childNodes as $child) {
            $out .= self::renderNode($child, $ctx);
        }

        return $out;
    }

    /**
     * @param array{base_url: string, list_depth: int, in_pre: bool} $ctx
     */
    private static function renderNode(DOMNode $node, array $ctx): string
    {
        if ($node instanceof DOMText) {
            $text = $node->wholeText;
            if ($ctx['in_pre']) {
                return $text;
            }
            $collapsed = preg_replace('/\s+/u', ' ', $text) ?? $text;
            return $collapsed;
        }

        if (!$node instanceof DOMElement) {
            return '';
        }

        $tag = strtolower($node->tagName);

        if (preg_match('/^h([1-6])$/', $tag, $m)) {
            $level = (int) $m[1];
            $text = trim(self::renderChildren($node, $ctx));
            return $text === '' ? '' : "\n\n" . str_repeat('#', $level) . ' ' . $text . "\n\n";
        }

        switch ($tag) {
            case 'p':
            case 'section':
            case 'article':
            case 'main':
            case 'figure':
            case 'details':
                $inner = trim(self::renderChildren($node, $ctx));
                return $inner === '' ? '' : "\n\n" . $inner . "\n\n";

            case 'summary':
                $inner = trim(self::renderChildren($node, $ctx));
                return $inner === '' ? '' : "\n\n**" . $inner . "**\n\n";

            case 'figcaption':
                $inner = trim(self::renderChildren($node, $ctx));
                return $inner === '' ? '' : "\n\n*" . $inner . "*\n\n";

            case 'div':
                $inner = self::renderChildren($node, $ctx);
                if (trim($inner) === '') {
                    return '';
                }
                return "\n" . trim($inner) . "\n";

            case 'br':
                return "  \n";

            case 'hr':
                return "\n\n---\n\n";

            case 'strong':
            case 'b':
                return self::renderInlineWrap($node, '**', $ctx);

            case 'em':
            case 'i':
                return self::renderInlineWrap($node, '*', $ctx);

            case 'del':
            case 's':
                return self::renderInlineWrap($node, '~~', $ctx);

            case 'code':
                if ($ctx['in_pre']) {
                    return self::renderChildren($node, $ctx);
                }
                $code = trim($node->textContent);
                if ($code === '') {
                    return '';
                }
                $fence = str_contains($code, '`') ? '`` ' . $code . ' ``' : '`' . $code . '`';
                return $fence;

            case 'pre':
                $lang = self::detectCodeLanguage($node);
                $codeCtx = $ctx;
                $codeCtx['in_pre'] = true;
                $rawCode = rtrim(str_replace("\r\n", "\n", self::renderChildren($node, $codeCtx)), "\n");
                $rawCode = ltrim($rawCode, "\n");
                if ($rawCode === '') {
                    return '';
                }
                $fence = str_contains($rawCode, '```') ? '````' : '```';
                return "\n\n{$fence}{$lang}\n{$rawCode}\n{$fence}\n\n";

            case 'a':
                $label = trim(preg_replace('/\s+/u', ' ', self::renderChildren($node, $ctx)) ?? '');
                $href = self::resolveSafeUrl($node->getAttribute('href'), $ctx['base_url']);
                if ($href === '') {
                    return $label;
                }
                if ($label === '') {
                    $label = $href;
                }
                return '[' . $label . '](' . $href . ')';

            case 'img':
                $src = self::resolveSafeUrl($node->getAttribute('src'), $ctx['base_url']);
                if ($src === '') {
                    return '';
                }
                $alt = trim(preg_replace('/\s+/u', ' ', $node->getAttribute('alt')) ?? '');
                if ($alt === '') {
                    return '';
                }
                return '![' . self::escapeBracketText($alt) . '](' . $src . ')';

            case 'blockquote':
                $inner = trim(self::renderChildren($node, $ctx));
                if ($inner === '') {
                    return '';
                }
                $lines = preg_split('/\R/', $inner) ?: [];
                $quoted = array_map(static fn (string $line): string => $line === '' ? '>' : '> ' . $line, $lines);
                return "\n\n" . implode("\n", $quoted) . "\n\n";

            case 'ul':
            case 'ol':
                return self::renderList($node, $tag === 'ol', $ctx);

            case 'dl':
                return self::renderDefinitionList($node, $ctx);

            case 'table':
                return self::renderTable($node, $ctx);

            default:
                return self::renderChildren($node, $ctx);
        }
    }

    /**
     * Wrap inline formatting markers while keeping boundary spaces outside the markers.
     *
     * @param array{base_url: string, list_depth: int, in_pre: bool} $ctx
     */
    private static function renderInlineWrap(DOMElement $node, string $marker, array $ctx): string
    {
        $raw = self::renderChildren($node, $ctx);
        $trimmed = trim($raw);
        if ($trimmed === '') {
            return '';
        }

        $lead = preg_match('/^\s/u', $raw) ? ' ' : '';
        $trail = preg_match('/\s$/u', $raw) ? ' ' : '';

        return $lead . $marker . $trimmed . $marker . $trail;
    }

    /**
     * @param array{base_url: string, list_depth: int, in_pre: bool} $ctx
     */
    private static function renderList(DOMElement $list, bool $ordered, array $ctx): string
    {
        $items = [];
        $index = 1;
        $depth = $ctx['list_depth'];
        $indent = str_repeat('  ', $depth);

        foreach ($list->childNodes as $child) {
            if (!$child instanceof DOMElement || strtolower($child->tagName) !== 'li') {
                continue;
            }

            $liCtx = $ctx;
            $liCtx['list_depth'] = $depth + 1;

            $inlineParts = [];
            $nestedBlocks = [];

            foreach ($child->childNodes as $liChild) {
                if ($liChild instanceof DOMElement && in_array(strtolower($liChild->tagName), ['ul', 'ol'], true)) {
                    $nested = trim(self::renderNode($liChild, $liCtx), "\n");
                    if ($nested !== '') {
                        $nestedBlocks[] = $nested;
                    }
                    continue;
                }
                $inlineParts[] = self::renderNode($liChild, $liCtx);
            }

            $text = trim(preg_replace('/[ \t]+/', ' ', implode('', $inlineParts)) ?? '');
            $text = preg_replace('/\n{2,}/', "\n{$indent}  ", $text) ?? $text;
            $bullet = $ordered ? $index . '. ' : '- ';
            $index++;

            $line = $indent . $bullet . $text;
            if ($nestedBlocks !== []) {
                $line .= "\n" . implode("\n", $nestedBlocks);
            }
            if (trim($line) !== trim($indent . $bullet)) {
                $items[] = $line;
            }
        }

        if ($items === []) {
            return '';
        }

        $joined = implode("\n", $items);

        return $depth === 0 ? "\n\n" . $joined . "\n\n" : "\n" . $joined;
    }

    /**
     * @param array{base_url: string, list_depth: int, in_pre: bool} $ctx
     */
    private static function renderDefinitionList(DOMElement $dl, array $ctx): string
    {
        $lines = [];
        foreach ($dl->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            $text = trim(self::renderChildren($child, $ctx));
            if ($text === '') {
                continue;
            }
            if ($tag === 'dt') {
                $lines[] = '**' . $text . '**';
            } elseif ($tag === 'dd') {
                $lines[] = ': ' . $text;
            }
        }

        return $lines === [] ? '' : "\n\n" . implode("\n", $lines) . "\n\n";
    }

    /**
     * @param array{base_url: string, list_depth: int, in_pre: bool} $ctx
     */
    private static function renderTable(DOMElement $table, array $ctx): string
    {
        $rows = [];
        self::collectTableRows($table, $rows);
        if ($rows === []) {
            return '';
        }

        $grid = [];
        $colCount = 0;

        foreach ($rows as $rowEl) {
            $cells = [];
            foreach ($rowEl->childNodes as $cell) {
                if (!$cell instanceof DOMElement) {
                    continue;
                }
                $tag = strtolower($cell->tagName);
                if ($tag !== 'th' && $tag !== 'td') {
                    continue;
                }
                $content = trim(preg_replace('/\s+/u', ' ', self::renderChildren($cell, $ctx)) ?? '');
                $cells[] = str_replace('|', '\\|', $content);
            }
            if ($cells !== []) {
                $colCount = max($colCount, count($cells));
                $grid[] = $cells;
            }
        }

        if ($grid === [] || $colCount === 0) {
            return '';
        }

        $lines = [];
        foreach ($grid as $rowIndex => $cells) {
            while (count($cells) < $colCount) {
                $cells[] = '';
            }
            $lines[] = '| ' . implode(' | ', $cells) . ' |';
            if ($rowIndex === 0) {
                $lines[] = '| ' . implode(' | ', array_fill(0, $colCount, '---')) . ' |';
            }
        }

        return "\n\n" . implode("\n", $lines) . "\n\n";
    }

    /**
     * @param array<int, DOMElement> $rows
     */
    private static function collectTableRows(DOMElement $node, array &$rows): void
    {
        foreach ($node->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->tagName);
            if ($tag === 'tr') {
                $rows[] = $child;
            } elseif (in_array($tag, ['thead', 'tbody', 'tfoot'], true)) {
                self::collectTableRows($child, $rows);
            }
        }
    }

    private static function detectCodeLanguage(DOMElement $pre): string
    {
        $candidates = [$pre->getAttribute('class')];
        foreach ($pre->childNodes as $child) {
            if ($child instanceof DOMElement && strtolower($child->tagName) === 'code') {
                $candidates[] = $child->getAttribute('class');
            }
        }

        foreach ($candidates as $classList) {
            if (preg_match('/(?:^|\s)(?:language|lang)-([a-zA-Z0-9_+-]+)/', $classList, $m)) {
                return strtolower($m[1]);
            }
        }

        return '';
    }

    private static function resolveSafeUrl(string $rawUrl, string $baseUrl): string
    {
        $url = trim($rawUrl);
        if ($url === '') {
            return '';
        }

        if (preg_match('/^(javascript|vbscript|data):/i', $url)) {
            return '';
        }

        if (str_starts_with($url, '#') || str_starts_with($url, 'mailto:') || str_starts_with($url, 'tel:')) {
            return $url;
        }

        if (preg_match('#^https?://#i', $url)) {
            return $url;
        }

        if ($baseUrl === '') {
            return $url;
        }

        $parsedBase = wp_parse_url($baseUrl);
        if (!is_array($parsedBase) || empty($parsedBase['scheme']) || empty($parsedBase['host'])) {
            return $url;
        }

        $origin = $parsedBase['scheme'] . '://' . $parsedBase['host'];
        if (!empty($parsedBase['port'])) {
            $origin .= ':' . (int) $parsedBase['port'];
        }

        if (str_starts_with($url, '//')) {
            return $parsedBase['scheme'] . ':' . $url;
        }

        if (str_starts_with($url, '/')) {
            return $origin . $url;
        }

        $basePath = (string) ($parsedBase['path'] ?? '/');
        $dir = str_ends_with($basePath, '/') ? $basePath : dirname($basePath) . '/';
        if ($dir === '//') {
            $dir = '/';
        }

        return $origin . $dir . ltrim($url, './');
    }

    private static function escapeBracketText(string $text): string
    {
        return str_replace(['[', ']'], ['\\[', '\\]'], $text);
    }

    private static function yamlScalar(string $value): string
    {
        $clean = str_replace(["\r\n", "\r", "\n"], ' ', trim($value));
        $escaped = str_replace(['\\', '"'], ['\\\\', '\\"'], $clean);

        return '"' . $escaped . '"';
    }

    private static function normalizeWhitespace(string $markdown): string
    {
        $lines = preg_split('/\R/', $markdown) ?: [];
        $cleaned = [];
        $inCode = false;

        foreach ($lines as $line) {
            if (preg_match('/^```/', ltrim($line))) {
                $inCode = !$inCode;
                $cleaned[] = rtrim($line);
                continue;
            }
            if ($inCode) {
                $cleaned[] = rtrim($line);
                continue;
            }
            // Preserve intentional Markdown hard break (two trailing spaces).
            $hasHardBreak = str_ends_with($line, '  ') && trim($line) !== '';
            $line = rtrim($line);
            $cleaned[] = $hasHardBreak ? $line . '  ' : $line;
        }

        $joined = implode("\n", $cleaned);
        $joined = preg_replace('/\n{3,}/', "\n\n", $joined) ?? $joined;

        return trim($joined);
    }
}
