<?php

namespace SamuelReichor\Llmify\Services;

use CraftCms\Cms\Support\Facades\Sites;

/**
 * The plugin's HTTP client may only request the sites' own Base URL hosts and
 * ports, so it cannot be used to reach internal hosts.
 */
class SiteUrlGuard
{
    public function allows(string $url): bool
    {
        $target = self::parse($url);

        return $target !== null && in_array($target['port'], $this->allowedHosts()[$target['host']] ?? [], true);
    }

    public static function isHttpUrl(string $url): bool
    {
        return self::parse($url) !== null;
    }

    /**
     * Why an http(s) URL is refused.
     */
    public static function refusal(string $url): string
    {
        $target = self::parse($url);

        return parse_url($url, PHP_URL_PORT) !== null
            ? "URL host or port is not an allowed site target: {$target['host']}:{$target['port']}"
            : "URL host is not an allowed site host: {$target['host']}";
    }

    /**
     * @return array<string, int[]> Ports per lowercase host.
     */
    private function allowedHosts(): array
    {
        $allowed = [];

        foreach (Sites::getAllSites() as $site) {
            if ($target = self::parse((string) $site->getBaseUrl())) {
                $allowed[$target['host']][] = $target['port'];
            }
        }

        return $allowed;
    }

    /**
     * @return array{host: string, port: int}|null
     */
    private static function parse(string $url): ?array
    {
        $scheme = parse_url($url, PHP_URL_SCHEME);
        $host = parse_url($url, PHP_URL_HOST);

        if (! in_array($scheme, ['http', 'https'], true) || ! is_string($host) || $host === '') {
            return null;
        }

        return [
            'host' => strtolower($host),
            'port' => (int) (parse_url($url, PHP_URL_PORT) ?? ($scheme === 'https' ? 443 : 80)),
        ];
    }
}
