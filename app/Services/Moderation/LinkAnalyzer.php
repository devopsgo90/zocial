<?php

namespace App\Services\Moderation;

/**
 * URL/link heuristics: shorteners and owner blocklisted domains are strong
 * spam signals; a high link count alone is weaker and may be legitimate.
 */
final class LinkAnalyzer
{
    private const SHORTENERS = [
        'bit.ly', 't.co', 'tinyurl.com', 'is.gd', 'buff.ly', 'ow.ly', 'cutt.ly',
        'shorturl.at', 'rebrand.ly', 't.ly', 'u.to', 'tiny.cc', 'bit.do', 'lnkd.in',
        'rb.gy', 'short.link',
    ];

    public function analyze(ModerationInput $input, ModerationSettings $settings): ModerationResult
    {
        $scores = [];
        $hosts = array_map(fn (string $url): string => $this->host($url), $input->urls);

        foreach ($hosts as $host) {
            if (in_array($host, self::SHORTENERS, true) || in_array($host, $settings->blockedDomains, true)) {
                $scores['spam'] = max($scores['spam'] ?? 0.0, 0.9);
                break;
            }
        }

        if (! isset($scores['spam']) && $input->linkCount >= 2) {
            $scores['spam'] = 0.6;
        }

        return new ModerationResult($scores, 'local-links');
    }

    private function host(string $url): string
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            $host = $url;
        }

        $host = strtolower($host);
        $host = ltrim($host, 'www.');

        return $host;
    }
}
