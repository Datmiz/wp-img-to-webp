<?php

namespace WebPOptimizer\Scanner;

final class ReferenceFinder {

    private const ATTRS = [
        'src',
        'srcset',
        'data-src',
        'data-lazy-src',
        'data-original',
        'data-srcset',
        'data-lazy',
        'data-lazy-srcset',
        'data-sizes',
        'poster',
        'href',
        'content',
        'data-bg',
        'data-image',
        'data-thumb',
        'data-background',
    ];

    private const CSS_PROPS = ['background-image', 'background', 'content'];

    public function extractCandidates(string $text): array {
        $candidates = [];

        $this->extractAttributes($text, $candidates);
        $this->extractCssUrls($text, $candidates);
        $this->extractGenericUrls($text, $candidates);

        return $this->dedupe($candidates);
    }

    private function extractAttributes(string $text, array &$candidates): void {
        $attrPattern = implode('|', array_map(static fn (string $a): string => preg_quote($a, '~'), self::ATTRS));

        if (!preg_match_all('~\b(' . $attrPattern . ')\s*=\s*("[^"]*"|\'[^\']*\')~i', $text, $matches, PREG_SET_ORDER)) {
            return;
        }

        foreach ($matches as $match) {
            $attr = strtolower($match[1]);
            $value = $match[2];
            $raw = substr($value, 1, -1);

            if ($attr === 'srcset' || $attr === 'data-srcset' || $attr === 'data-lazy-srcset') {
                $this->extractSrcset($raw, $candidates);
                continue;
            }

            $tokens = preg_split('/[\s,]+/', $raw) ?: [];
            foreach ($tokens as $token) {
                if ($token !== '') {
                    $candidates[] = ['raw' => $token, 'attr' => $attr];
                }
            }
        }
    }

    private function extractSrcset(string $raw, array &$candidates): void {
        $parts = preg_split('/\s*,\s*(?=[^\s]+[\s\S]*$)/', $raw) ?: [$raw];

        foreach ($parts as $part) {
            $bits = preg_split('/\s+/', trim($part)) ?: [];
            if ($bits !== [] && $bits[0] !== '') {
                $candidates[] = ['raw' => $bits[0], 'attr' => 'srcset'];
            }
        }
    }

    private function extractCssUrls(string $text, array &$candidates): void {
        if (!preg_match_all('~url\(\s*(["\']?)([^"\'()]*)\1\s*\)~i', $text, $matches, PREG_SET_ORDER)) {
            return;
        }

        foreach ($matches as $match) {
            $url = trim($match[2]);
            if ($url !== '') {
                $candidates[] = ['raw' => $url, 'attr' => 'css'];
            }
        }
    }

    private function extractGenericUrls(string $text, array &$candidates): void {
        $patterns = [
            '~https?://[^\s"\'<>()\\\\]+~i',
            '~//[^\s"\'<>()\\\\]+~i',
            '~/(?:wp-content|wp-includes)/[^\s"\'<>()\\\\]+~i',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $candidates[] = ['raw' => $match[0], 'attr' => 'generic'];
                }
            }
        }
    }

    public function cleanToken(string $raw): string {
        $raw = html_entity_decode(trim($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $raw = rtrim($raw, '),;');

        return trim($raw);
    }

    private function dedupe(array $candidates): array {
        $seen = [];
        $out = [];

        foreach ($candidates as $candidate) {
            $key = $candidate['attr'] . ':' . $candidate['raw'];
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $out[] = $candidate;
        }

        return $out;
    }
}
