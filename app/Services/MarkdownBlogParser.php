<?php

namespace App\Services;

use Illuminate\Support\Str;

class MarkdownBlogParser
{
    /**
     * Parse raw Markdown or HTML blog content (with optional YAML or bold-key metadata)
     * into structured fields and clean article body HTML.
     *
     * @param  string       $rawInput
     * @param  array        $overrides
     * @param  string|null  $fallbackFilename
     * @return array<string, mixed>
     */
    public function parse(string $rawInput, array $overrides = [], ?string $fallbackFilename = null): array
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", trim($rawInput));
        $meta = [];
        $working = $normalized;

        // 1. Parse YAML frontmatter if present at top
        if (preg_match('/^---\n(.*?)\n---\n+(.*)$/s', $normalized, $ym)) {
            $meta = $this->parseYamlFrontmatter($ym[1]);
            $working = trim($ym[2]);
        } else {
            // 2. Parse bold/bullet metadata preamble before first --- or # H1
            [$preambleMeta, $afterPreamble] = $this->extractPreambleMetadata($normalized);
            $meta = array_merge($meta, $preambleMeta);
            $working = $afterPreamble;
        }

        // Also harvest keywords if placed in trailing SEO notes before stripping them
        $bottomMeta = $this->extractBottomMetadata($working);
        $meta = array_merge($bottomMeta, $meta);

        // 3. Strip trailing editorial / publishing notes / FAQPage JSON-LD reference blocks
        $working = $this->stripTrailingEditorialNotes($working);

        // 4. Detect HTML vs Markdown and extract leading H1 title (prevent duplicate H1)
        $isHtml = $this->looksLikeHtml($working);
        $headingFromBody = '';

        if ($isHtml) {
            if (preg_match('/<h1\b[^>]*>(.*?)<\/h1>/is', $working, $hm)) {
                $headingFromBody = trim(html_entity_decode(strip_tags($hm[1]), ENT_QUOTES, 'UTF-8'));
                $working = trim(preg_replace('/<h1\b[^>]*>.*?<\/h1>\s*/is', '', $working, 1));
            }
            // Remove pasted JSON-LD script blocks since blog_detail already generates schema
            $contentHtml = trim(preg_replace('/<script\b[^>]*type=["\']application\/ld\+json["\'][^>]*>.*?<\/script>/is', '', $working));
        } else {
            if (preg_match('/^#\s+(.+?)(?:\n+|$)/', $working, $hm)) {
                $headingFromBody = $this->stripInlineMarkdown(trim($hm[1]));
                $working = trim(substr($working, strlen($hm[0])));
            }
            $contentHtml = $this->markdownToHtml($working);
        }

        // 5. Resolve final metadata with explicit overrides taking priority
        $heading = $this->firstNonEmpty([
            $overrides['heading'] ?? null,
            $meta['title'] ?? null,
            $headingFromBody,
            $this->titleFromFilename($fallbackFilename),
            'Untitled Career Article',
        ]);

        $rawSlug = $this->firstNonEmpty([
            $overrides['slug'] ?? null,
            $meta['slug'] ?? null,
            $heading,
        ]);
        $slug = $this->normalizeSlug($rawSlug, $heading);

        $plainText = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags($contentHtml), ENT_QUOTES, 'UTF-8')));
        $wordCount = $plainText === '' ? 0 : count(preg_split('/\s+/', $plainText));

        $metaTitle = $this->firstNonEmpty([
            $overrides['meta_title'] ?? null,
            $meta['meta_title'] ?? null,
            Str::limit($heading, 60, ''),
        ]);

        $metaDesc = $this->firstNonEmpty([
            $overrides['meta_descriptions'] ?? null,
            $overrides['meta_description'] ?? null,
            $meta['meta_description'] ?? null,
            $meta['meta_descriptions'] ?? null,
            Str::limit($plainText, 155, ''),
        ]);

        $focusKeyword = $this->firstNonEmpty([
            $overrides['focus_keyword'] ?? null,
            $meta['focus_keyword'] ?? null,
            '',
        ]);

        $metaKeywords = $this->firstNonEmpty([
            $overrides['meta_keywords'] ?? null,
            $meta['meta_keywords'] ?? null,
            $focusKeyword,
        ]);

        return [
            'heading' => $heading,
            'slug' => $slug,
            'focus_keyword' => $focusKeyword,
            'meta_title' => $metaTitle,
            'meta_descriptions' => $metaDesc,
            'meta_keywords' => $metaKeywords,
            'author_name' => $this->firstNonEmpty([$overrides['author_name'] ?? null, $meta['author_name'] ?? null, 'Abhishek Sharma']),
            'author_title' => $this->firstNonEmpty([$overrides['author_title'] ?? null, $meta['author_title'] ?? null, 'Career Consultant & Lead Editor']),
            'author_bio' => $this->firstNonEmpty([
                $overrides['author_bio'] ?? null,
                $meta['author_bio'] ?? null,
                'Passionate career counselor and recruitment specialist sharing expert job search strategies, interview preparation techniques, and hiring insights across India.',
            ]),
            'content' => $contentHtml,
            'word_count' => $wordCount,
            'format' => $isHtml ? 'html' : 'markdown',
        ];
    }

    /**
     * Inject an uploaded infographic image cleanly at a requested article location.
     */
    public function injectInfographic(
        string $html,
        string $filename,
        string $altText = '',
        string $placement = 'after_intro',
        ?int $width = null,
        ?int $height = null
    ): string {
        $safeSrc = htmlspecialchars('/uploads/blogs/' . ltrim($filename, '/'), ENT_QUOTES, 'UTF-8');
        $safeAlt = htmlspecialchars($altText, ENT_QUOTES, 'UTF-8');
        $dimAttrs = ($width && $height) ? " width=\"{$width}\" height=\"{$height}\"" : '';

        $figure = '<figure style="margin: 24px 0; text-align: center;">'
            . '<img src="' . $safeSrc . '" alt="' . $safeAlt . '"' . $dimAttrs
            . ' loading="lazy" decoding="async"'
            . ' style="width: 100%; height: auto; border-radius: 10px; border: 1px solid #E2E8F0;" />'
            . '</figure>';

        if ($placement === 'end') {
            return trim($html) . "\n\n" . $figure;
        }

        if ($placement === 'before_faq') {
            if (preg_match('/(<h2\b[^>]*>[^<]*(?:faq|frequently\s+asked)[^<]*<\/h2>)/i', $html)) {
                return preg_replace('/(<h2\b[^>]*>[^<]*(?:faq|frequently\s+asked)[^<]*<\/h2>)/i', $figure . "\n\n$1", $html, 1);
            }
        }

        if ($placement === 'before_second_h2') {
            if (preg_match_all('/<h2\b[^>]*>.*?<\/h2>/i', $html, $matches, PREG_OFFSET_CAPTURE) && count($matches[0]) >= 2) {
                $offset = $matches[0][1][1];
                return substr($html, 0, $offset) . $figure . "\n\n" . substr($html, $offset);
            }
        }

        // Default: after intro (right before the first H2, or after the 2nd paragraph)
        if (preg_match('/(<h2\b[^>]*>)/i', $html)) {
            return preg_replace('/(<h2\b[^>]*>)/i', $figure . "\n\n$1", $html, 1);
        }
        if (preg_match_all('/<\/p>/i', $html, $pm, PREG_OFFSET_CAPTURE) && count($pm[0]) >= 2) {
            $offset = $pm[0][1][1] + strlen($pm[0][1][0]);
            return substr($html, 0, $offset) . "\n\n" . $figure . substr($html, $offset);
        }

        return trim($html) . "\n\n" . $figure;
    }

    /**
     * Parse YAML frontmatter keys, inline arrays, and multi-line lists.
     *
     * @return array<string, string>
     */
    private function parseYamlFrontmatter(string $yaml): array
    {
        $meta = [];
        $secondary = [];
        $lines = explode("\n", $yaml);
        $currentListKey = null;

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || strpos($trimmed, '#') === 0) {
                continue;
            }

            if ($currentListKey !== null && preg_match('/^-\s+(.+)$/', $trimmed, $lm)) {
                $secondary[] = $this->unquote($lm[1]);
                continue;
            }
            $currentListKey = null;

            if (!preg_match('/^([a-zA-Z0-9_]+)\s*:\s*(.*)$/', $trimmed, $km)) {
                continue;
            }

            $key = strtolower($km[1]);
            $val = trim($km[2]);

            if ($val === '' && in_array($key, ['secondary_keywords', 'keywords', 'supporting_keywords'], true)) {
                $currentListKey = $key;
                continue;
            }

            // Inline JSON array like ["a", "b"]
            if (strpos($val, '[') === 0 && substr($val, -1) === ']') {
                $decoded = json_decode($val, true);
                if (is_array($decoded)) {
                    $secondary = array_merge($secondary, array_map('trim', $decoded));
                    continue;
                }
            }

            $clean = $this->unquote($val);
            if (in_array($key, ['secondary_keywords', 'keywords', 'supporting_keywords'], true)) {
                foreach (explode(',', $clean) as $part) {
                    $part = trim($part);
                    if ($part !== '') {
                        $secondary[] = $part;
                    }
                }
            } else {
                $meta[$key] = $clean;
            }
        }

        $allKw = [];
        if (!empty($meta['focus_keyword'])) {
            $allKw[] = $meta['focus_keyword'];
        }
        $allKw = array_values(array_unique(array_merge($allKw, $secondary)));
        if (!empty($allKw)) {
            $meta['meta_keywords'] = implode(', ', $allKw);
        }

        return $meta;
    }

    /**
     * Extract bold/bullet key-value metadata lines placed before the article body.
     *
     * @return array{0: array<string, string>, 1: string}
     */
    private function extractPreambleMetadata(string $text): array
    {
        $meta = [];
        $body = $text;

        // Check header block before the first standalone --- separator when top block looks like metadata
        if (preg_match('/^(.*?)\n---\n+(.*)$/s', $text, $parts)) {
            $headerBlock = $parts[1];
            if (preg_match('/(Meta\s*title|Focus\s*keyword|Suggested\s*(?:SEO\s*)?slug|Title\s*\/\s*H1)\s*:/i', $headerBlock)) {
                $meta = $this->parseKeyValueLines($headerBlock);
                $body = trim($parts[2]);
            }
        }

        return [$meta, $body];
    }

    /**
     * Parse lines like `**Meta title:** ...` or `- **Focus keyword:** ...`.
     *
     * @return array<string, string>
     */
    private function parseKeyValueLines(string $block): array
    {
        $meta = [];
        $extraKeywords = [];

        foreach (explode("\n", $block) as $line) {
            $clean = trim($line);
            $clean = preg_replace('/^<!--.*?-->$/', '', $clean);
            if ($clean === '') {
                continue;
            }

            if (preg_match('/^(?:[-*]\s*)?\*\*([^*]+?):\*\*\s*(.+)$/', $clean, $m)
                || preg_match('/^(?:[-*]\s*)?\*\*([^*]+?)\*\*\s*:\s*(.+)$/', $clean, $m)
            ) {
                $label = strtolower(trim($m[1]));
                $val = $this->unquote(trim($m[2]));

                if (strpos($label, 'title / h1') !== false || $label === 'title' || $label === 'h1') {
                    $meta['title'] = $val;
                } elseif (strpos($label, 'meta title') !== false) {
                    $meta['meta_title'] = $val;
                } elseif (strpos($label, 'meta description') !== false) {
                    $meta['meta_description'] = $val;
                } elseif (strpos($label, 'slug') !== false) {
                    $meta['slug'] = $val;
                } elseif (strpos($label, 'focus keyword') !== false) {
                    $meta['focus_keyword'] = $val;
                } elseif (strpos($label, 'keyword') !== false) {
                    foreach (preg_split('/[;,]/', $val) as $kw) {
                        $kw = trim($kw);
                        if ($kw !== '') {
                            $extraKeywords[] = $kw;
                        }
                    }
                } elseif (strpos($label, 'author name') !== false || $label === 'author') {
                    $meta['author_name'] = $val;
                }
            }
        }

        $allKw = [];
        if (!empty($meta['focus_keyword'])) {
            $allKw[] = $meta['focus_keyword'];
        }
        $allKw = array_values(array_unique(array_merge($allKw, $extraKeywords)));
        if (!empty($allKw)) {
            $meta['meta_keywords'] = implode(', ', $allKw);
        }

        return $meta;
    }

    /**
     * Extract focus/related keywords if placed inside trailing publishing notes.
     *
     * @return array<string, string>
     */
    private function extractBottomMetadata(string $text): array
    {
        $meta = [];
        $kwList = [];

        if (preg_match('/\*\*(?:Rank Math\/Yoast )?focus keyword:\*\*\s*(.+)$/im', $text, $m)) {
            $meta['focus_keyword'] = trim($m[1]);
            $kwList[] = $meta['focus_keyword'];
        }
        if (preg_match('/\*\*(?:Related|Supporting|Secondary) keywords:\*\*\s*(.+)$/im', $text, $m)) {
            foreach (preg_split('/[;,]/', trim($m[1])) as $part) {
                $part = trim($part);
                if ($part !== '') {
                    $kwList[] = $part;
                }
            }
        }

        $kwList = array_values(array_unique($kwList));
        if (!empty($kwList)) {
            $meta['meta_keywords'] = implode(', ', $kwList);
        }

        return $meta;
    }

    /**
     * Remove non-article editorial/publishing sections, schema code blocks, and HTML comments at bottom.
     */
    private function stripTrailingEditorialNotes(string $text): string
    {
        $patterns = [
            '/\n##\s+(?:Publishing notes|SEO publishing notes|Publisher notes|FAQPage JSON-LD|Suggested internal links|Suggested image (?:placements|alt)|Editorial evidence)\b.*$/is',
            '/\n<!--\s*Editorial implementation:.*$/is',
        ];

        $result = $text;
        foreach ($patterns as $pattern) {
            $result = preg_replace($pattern, '', $result);
        }

        // Remove trailing standalone JSON-LD fenced block if left behind
        $result = preg_replace('/\n```json\s*\{[^`]*"FAQPage"[^`]*\}\s*```\s*$/is', '', $result);
        $result = rtrim($result);
        if (substr($result, -3) === '---') {
            $result = rtrim(substr($result, 0, -3));
        }

        return $result;
    }

    private function looksLikeHtml(string $text): bool
    {
        $hasMdSyntax = preg_match('/^#{1,4}\s+/m', $text) || preg_match('/^\|.+\|\s*\n\|[\s:\-\|]+\|/m', $text);
        if ($hasMdSyntax) {
            return false;
        }

        return preg_match('/^\s*<(?:p|div|h[1-6]|section|article|ul|ol|table|figure|blockquote)\b/i', $text) === 1
            || substr_count($text, '</p>') >= 2;
    }

    /**
     * Convert Markdown article text to clean semantic HTML (H2-H4, tables, lists, blockquotes, links).
     */
    public function markdownToHtml(string $md): string
    {
        $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $md));
        $out = [];
        $n = count($lines);
        $i = 0;

        while ($i < $n) {
            $line = $lines[$i];
            $stripped = trim($line);

            if ($stripped === '') {
                $i++;
                continue;
            }

            if ($stripped === '---' || $stripped === '***') {
                $out[] = '<hr />';
                $i++;
                continue;
            }

            // Skip any unexpected HTML comments cleanly
            if (preg_match('/^<!--.*-->$/', $stripped)) {
                $i++;
                continue;
            }

            // Headings (clamp single # to H2 so article body never duplicates H1)
            if (preg_match('/^(#{1,4})\s+(.+)$/', $stripped, $hm)) {
                $level = max(2, min(4, strlen($hm[1])));
                $out[] = "<h{$level}>" . $this->inlineMarkdown(trim($hm[2])) . "</h{$level}>";
                $i++;
                continue;
            }

            // Blockquote
            if (strpos($stripped, '> ') === 0 || $stripped === '>') {
                $qLines = [];
                while ($i < $n && (strpos(trim($lines[$i]), '> ') === 0 || trim($lines[$i]) === '>')) {
                    $qText = preg_replace('/^>\s?/', '', trim($lines[$i]));
                    $qLines[] = $this->inlineMarkdown($qText);
                    $i++;
                }
                $inner = implode("<br />\n", $qLines);
                $out[] = '<blockquote style="border-left: 4px solid #2563EB; background: #F8FAFC; padding: 12px 16px; margin: 16px 0; border-radius: 0 8px 8px 0;">' . $inner . '</blockquote>';
                continue;
            }

            // Markdown table
            if (strpos($stripped, '|') === 0 && ($i + 1) < $n && preg_match('/^\|[\s:\-\|]+\|$/', trim($lines[$i + 1]))) {
                $headers = $this->splitTableRow($stripped);
                $i += 2;
                $rows = [];
                while ($i < $n && strpos(trim($lines[$i]), '|') === 0) {
                    $rows[] = $this->splitTableRow(trim($lines[$i]));
                    $i++;
                }
                $out[] = $this->renderTable($headers, $rows);
                continue;
            }

            // Unordered list
            if (preg_match('/^[-*]\s+(.+)$/', $stripped)) {
                $items = [];
                while ($i < $n && preg_match('/^[-*]\s+(.+)$/', trim($lines[$i]), $lm)) {
                    $items[] = '<li>' . $this->inlineMarkdown($lm[1]) . '</li>';
                    $i++;
                }
                $out[] = "<ul>\n" . implode("\n", $items) . "\n</ul>";
                continue;
            }

            // Ordered list
            if (preg_match('/^\d+\.\s+(.+)$/', $stripped)) {
                $items = [];
                while ($i < $n && preg_match('/^\d+\.\s+(.+)$/', trim($lines[$i]), $lm)) {
                    $items[] = '<li>' . $this->inlineMarkdown($lm[1]) . '</li>';
                    $i++;
                }
                $out[] = "<ol>\n" . implode("\n", $items) . "\n</ol>";
                continue;
            }

            // Paragraph
            $pLines = [];
            while ($i < $n) {
                $cur = $lines[$i];
                $curTrim = trim($cur);
                if (
                    $curTrim === ''
                    || $curTrim === '---'
                    || $curTrim === '***'
                    || preg_match('/^#{1,4}\s+/', $curTrim)
                    || strpos($curTrim, '> ') === 0
                    || preg_match('/^[-*]\s+/', $curTrim)
                    || preg_match('/^\d+\.\s+/', $curTrim)
                    || (strpos($curTrim, '|') === 0 && ($i + 1) < $n && preg_match('/^\|[\s:\-\|]+\|$/', trim($lines[$i + 1])))
                ) {
                    break;
                }

                $formatted = $this->inlineMarkdown($curTrim);
                if (substr($cur, -2) === '  ') {
                    $pLines[] = $formatted . '<br />';
                } else {
                    $pLines[] = $formatted;
                }
                $i++;
            }
            $out[] = '<p>' . implode("\n", $pLines) . '</p>';
        }

        return implode("\n\n", $out);
    }

    private function splitTableRow(string $line): array
    {
        $trimmed = trim($line, " \t|");
        return array_map('trim', explode('|', $trimmed));
    }

    private function renderTable(array $headers, array $rows): string
    {
        $html = '<div style="overflow-x: auto; margin: 18px 0;">'
            . '<table style="width: 100%; border-collapse: collapse; border: 1px solid #CBD5E1; font-size: 14.5px;">'
            . '<thead><tr style="background: #F1F5F9;">';

        foreach ($headers as $h) {
            $html .= '<th style="border: 1px solid #CBD5E1; padding: 10px 12px; text-align: left; font-weight: 700; color: #0F172A;">'
                . $this->inlineMarkdown($h) . '</th>';
        }
        $html .= '</tr></thead><tbody>';

        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($row as $cell) {
                $html .= '<td style="border: 1px solid #CBD5E1; padding: 10px 12px; vertical-align: top;">'
                    . $this->inlineMarkdown($cell) . '</td>';
            }
            $html .= '</tr>';
        }

        $html .= '</tbody></table></div>';
        return $html;
    }

    private function inlineMarkdown(string $text): string
    {
        $tokens = [];
        $stash = function (string $html) use (&$tokens): string {
            $idx = count($tokens);
            $tokens[] = $html;
            return "\x00TOK{$idx}\x00";
        };

        // Markdown links [label](url)
        $text = preg_replace_callback('/\[([^\]]+)\]\((https?:\/\/[^)\s]+|\/[^)\s]*)\)/', function ($m) use ($stash) {
            $label = htmlspecialchars($m[1], ENT_NOQUOTES, 'UTF-8');
            $url = trim($m[2]);
            $safeUrl = htmlspecialchars($url, ENT_QUOTES, 'UTF-8');
            if (strpos($url, 'https://jobnbiz.com') === 0 || strpos($url, '/') === 0) {
                return $stash('<a href="' . $safeUrl . '">' . $label . '</a>');
            }
            return $stash('<a href="' . $safeUrl . '" target="_blank" rel="noopener noreferrer">' . $label . '</a>');
        }, $text);

        // Inline code `code`
        $text = preg_replace_callback('/`([^`]+)`/', function ($m) use ($stash) {
            return $stash('<code>' . htmlspecialchars($m[1], ENT_NOQUOTES, 'UTF-8') . '</code>');
        }, $text);

        // Escape remaining text outside stashed tokens, then format bold/italic
        $parts = preg_split('/(\x00TOK\d+\x00)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $rendered = '';
        foreach ($parts as $p) {
            if (preg_match('/^\x00TOK(\d+)\x00$/', $p, $tm)) {
                $rendered .= $tokens[(int) $tm[1]];
                continue;
            }
            $escaped = htmlspecialchars($p, ENT_NOQUOTES, 'UTF-8');
            $escaped = preg_replace('/\*\*([^*]+)\*\*/', '<strong>$1</strong>', $escaped);
            $escaped = preg_replace('/(?<!\*)\*([^*]+)\*(?!\*)/', '<em>$1</em>', $escaped);
            $rendered .= $escaped;
        }

        return $rendered;
    }

    private function stripInlineMarkdown(string $text): string
    {
        return trim(preg_replace('/[*_`]/', '', $text));
    }

    private function unquote(string $value): string
    {
        $value = trim($value);
        if ((substr($value, 0, 1) === '"' && substr($value, -1) === '"')
            || (substr($value, 0, 1) === "'" && substr($value, -1) === "'")
        ) {
            return substr($value, 1, -1);
        }
        return $value;
    }

    private function normalizeSlug(string $raw, string $fallbackTitle): string
    {
        $clean = trim($raw);
        $clean = preg_replace('#^https?://[^/]+#i', '', $clean);
        $clean = preg_replace('#^/?blog/#i', '', $clean);
        $clean = trim($clean, '/ ');
        $slug = Str::slug($clean !== '' ? $clean : $fallbackTitle);

        return $slug !== '' ? $slug : 'post-' . time();
    }

    private function titleFromFilename(?string $filename): string
    {
        if (empty($filename)) {
            return '';
        }
        $name = pathinfo($filename, PATHINFO_FILENAME);
        $name = preg_replace('/[-_]+/', ' ', $name);
        return trim(ucwords($name));
    }

    private function firstNonEmpty(array $candidates): string
    {
        foreach ($candidates as $val) {
            if (is_string($val) && trim($val) !== '') {
                return trim($val);
            }
        }
        return '';
    }
}
