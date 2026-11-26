<?php

namespace Neverball;

use InvalidArgumentException;

defined('IN_APP') || exit;

class Releases
{
    private const DEFAULT_REPO = 'Neverball/neverball';
    private const DEFAULT_CACHE_TTL = 3600; // 1 hour
    private const DEFAULT_ERROR_BACKOFF = 900; // 15 minutes before retrying after an API error

    private string $repo;
    private string $cacheDir;
    private string $cacheFile;
    private string $lockFile;
    private int $cacheTtl;
    private int $errorBackoff;

    public function __construct(
        ?string $cacheDir = null,
        string $repo = self::DEFAULT_REPO,
        int $cacheTtl = self::DEFAULT_CACHE_TTL,
        int $errorBackoff = self::DEFAULT_ERROR_BACKOFF
    ) {
        if (!preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo)) {
            throw new InvalidArgumentException("Invalid GitHub repository slug: {$repo}");
        }

        $baseDir = defined('BASE_DIR') ? BASE_DIR : dirname(__DIR__);
        $this->cacheDir = rtrim($cacheDir ?? ($baseDir . '/cache'), '/');
        $this->repo = $repo;
        $this->cacheFile = $this->cacheDir . '/github_releases.json';
        $this->lockFile = $this->cacheDir . '/github_releases.lock';
        $this->cacheTtl = $cacheTtl;
        $this->errorBackoff = $errorBackoff;
    }

    /**
     * Fetch and cache recent GitHub releases.
     *
     * Uses ETag conditional requests (304 responses do not consume GitHub API
     * rate-limit quota) and falls back to stale cache data if GitHub is unreachable.
     *
     * @return array<int, array<string, mixed>>
     */
    public function getAll(): array
    {
        $cache = $this->readCache();
        $now = time();

        if ($cache !== null && ($now - ($cache['fetched_at'] ?? 0)) < $this->cacheTtl) {
            return $cache['releases'] ?? [];
        }

        if (!is_dir($this->cacheDir)) {
            @mkdir($this->cacheDir, 0777, true);
        }

        $lockHandle = @fopen($this->lockFile, 'c');
        $locked = false;
        if ($lockHandle !== false) {
            // If we already have stale data, avoid blocking concurrent visitors.
            $flags = $cache !== null ? (LOCK_EX | LOCK_NB) : LOCK_EX;
            $locked = @flock($lockHandle, $flags);
            if (!$locked) {
                @fclose($lockHandle);
                return $cache['releases'] ?? [];
            }

            // Re-check freshness in case another request just refreshed the cache.
            $cache = $this->readCache();
            if ($cache !== null && (time() - ($cache['fetched_at'] ?? 0)) < $this->cacheTtl) {
                @flock($lockHandle, LOCK_UN);
                @fclose($lockHandle);
                return $cache['releases'] ?? [];
            }
        }

        $etag = $cache['etag'] ?? null;
        $response = $this->fetchApi($etag);

        if ($response['status'] === 304 && $cache !== null) {
            $cache['fetched_at'] = time();
            $this->writeCache($cache);
            $result = $cache['releases'] ?? [];
        } elseif ($response['status'] === 200 && is_array($response['data'])) {
            $newCache = [
                'fetched_at' => time(),
                'etag' => $response['etag'] ?? $etag,
                'releases' => $this->normalizeReleases($response['data']),
            ];
            $this->writeCache($newCache);
            $result = $newCache['releases'];
        } elseif ($cache !== null) {
            // Back off briefly so transient GitHub failures don't stall every request.
            $cache['fetched_at'] = time() - $this->cacheTtl + $this->errorBackoff;
            $this->writeCache($cache);
            $result = $cache['releases'] ?? [];
        } else {
            $result = [];
        }

        if ($lockHandle !== false) {
            if ($locked) {
                @flock($lockHandle, LOCK_UN);
            }
            @fclose($lockHandle);
        }

        return $result;
    }

    /**
     * Select the latest stable release and latest newer prerelease from GitHub.
     *
     * @return array{stable: ?array<string, mixed>, prerelease: ?array<string, mixed>}
     */
    public function getLatest(): array
    {
        $stable = null;
        $prerelease = null;

        foreach ($this->getAll() as $release) {
            if (!empty($release['draft']) || empty($release['assets'])) {
                continue;
            }

            if (empty($release['prerelease'])) {
                if ($stable === null) {
                    $stable = $release;
                }
            } else {
                if ($prerelease === null) {
                    $prerelease = $release;
                }
            }

            if ($stable !== null && $prerelease !== null) {
                break;
            }
        }

        // Fall back to the legacy 1.6.0 release until a newer stable release is published on GitHub.
        if ($stable === null) {
            $stable = $this->getLegacyStableRelease();
        }

        // Hide prerelease once a stable release supersedes it.
        if ($prerelease !== null) {
            $stableTime = strtotime($stable['published_at'] ?? '') ?: 0;
            $preTime = strtotime($prerelease['published_at'] ?? '') ?: 0;
            if ($preTime <= $stableTime) {
                $prerelease = null;
            }
        }

        return [
            'stable' => $stable,
            'prerelease' => $prerelease,
        ];
    }

    /**
     * Group a release's assets into platform categories matching Neverball's CI output.
     *
     * @param array<string, mixed> $release
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function classifyAssets(array $release): array
    {
        $groups = [
            'Microsoft Windows' => [],
            'macOS' => [],
            'Source' => [],
            'Other' => [],
        ];

        foreach ($release['assets'] ?? [] as $asset) {
            $name = $asset['name'] ?? '';
            if ($name === '' || (empty($asset['url']) && empty($asset['note']))) {
                continue;
            }

            $item = $asset + [
                'size_label' => $asset['size_label'] ?? self::formatSize((int) ($asset['size'] ?? 0)),
            ];

            if (!empty($asset['platform']) && isset($groups[$asset['platform']])) {
                $defaultIcon = match ($asset['platform']) {
                    'Source' => '/images/c-src.png',
                    'Microsoft Windows' => '/images/win.png',
                    'macOS' => '/images/finder.png',
                    default => '',
                };
                $groups[$asset['platform']][] = $item + [
                    'label' => $asset['label'] ?? $name,
                    'icon' => $asset['icon'] ?? $defaultIcon,
                ];
            } elseif (preg_match('/\.tar\.gz$/i', $name)) {
                $groups['Source'][] = $item + ['label' => $name, 'icon' => '/images/c-src.png'];
            } elseif (preg_match('/-win64\.zip$/i', $name)) {
                $groups['Microsoft Windows'][] = $item + ['label' => $name . ' (64-bit)', 'icon' => '/images/win.png'];
            } elseif (preg_match('/-win32\.zip$/i', $name)) {
                $groups['Microsoft Windows'][] = $item + ['label' => $name . ' (32-bit)', 'icon' => '/images/win.png'];
            } elseif (preg_match('/\.zip$/i', $name)) {
                $groups['Microsoft Windows'][] = $item + ['label' => $name, 'icon' => '/images/win.png'];
            } elseif (preg_match('/-macos-apple\.dmg$/i', $name)) {
                $groups['macOS'][] = $item + ['label' => $name . ' (Apple Silicon)', 'icon' => '/images/finder.png'];
            } elseif (preg_match('/-macos-intel\.dmg$/i', $name)) {
                $groups['macOS'][] = $item + ['label' => $name . ' (Intel)', 'icon' => '/images/finder.png'];
            } elseif (preg_match('/\.dmg$/i', $name)) {
                $groups['macOS'][] = $item + ['label' => $name, 'icon' => '/images/finder.png'];
            } else {
                $groups['Other'][] = $item + ['label' => $name, 'icon' => ''];
            }
        }

        return array_filter($groups, static fn(array $items): bool => !empty($items));
    }

    /**
     * Resolve the release notes URL for a release.
     *
     * Checks for a neverball.org/blog/<slug> link in the GitHub release body
     * first, then a published blog post matching the normalized release tag
     * (e.g. neverball-2026-1-alpha-1), and finally falls back to the GitHub
     * release page (html_url).
     *
     * @param array<string, mixed> $release
     */
    public function getNotesUrl(array $release, ?Blog $blog = null): ?string
    {
        if (!empty($release['notes_url'])) {
            return (string) $release['notes_url'];
        }

        $tag = (string) ($release['tag_name'] ?? '');
        if ($tag !== '') {
            $slug = trim((string) preg_replace('/[^a-z0-9]+/', '-', strtolower($tag)), '-');
            if ($slug !== '') {
                $blog ??= new Blog();
                $post = $blog->getBySlug($slug);
                if ($post !== null && !empty($post['slug'])) {
                    return '/blog/' . $post['slug'];
                }
            }
        }

        return !empty($release['html_url']) ? (string) $release['html_url'] : null;
    }

    /**
     * Format a byte count into a human-readable file size.
     */
    public static function formatSize(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return round($bytes / 1048576, 1) . ' MB';
        }
        if ($bytes >= 1024) {
            return round($bytes / 1024) . ' KB';
        }
        return $bytes . ' B';
    }

    /**
     * Fallback data for the legacy 1.6.0 release until a newer stable release is on GitHub.
     *
     * @return array<string, mixed>
     */
    private function getLegacyStableRelease(): array
    {
        return [
            'tag_name' => 'neverball-1.6.0',
            'name' => 'Neverball 1.6.0',
            'html_url' => '/release',
            'notes_url' => '/release',
            'prerelease' => false,
            'draft' => false,
            'published_at' => '2014-05-21T12:00:00Z',
            'assets' => [
                [
                    'name' => 'neverball-1.6.0.zip',
                    'size' => 76546048,
                    'size_label' => '73 MB',
                    'url' => 'neverball-1.6.0.zip',
                    'platform' => 'Microsoft Windows',
                ],
                [
                    'name' => 'macos-note',
                    'url' => '',
                    'platform' => 'macOS',
                    'note' => 'Neverball 1.6.0 is currently not available on macOS. Give the <a href="https://play.neverball.org" target="_blank" rel="noopener">web version</a> a try!',
                ],
                [
                    'name' => 'neverball-1.6.0.tar.gz',
                    'size' => 38797312,
                    'size_label' => '37 MB',
                    'url' => 'neverball-1.6.0.tar.gz',
                    'platform' => 'Source',
                ],
            ],
        ];
    }

    /**
     * @return ?array<string, mixed>
     */
    private function readCache(): ?array
    {
        if (!is_file($this->cacheFile)) {
            return null;
        }
        $raw = @file_get_contents($this->cacheFile);
        if ($raw === false) {
            return null;
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function writeCache(array $payload): void
    {
        $tmp = @tempnam($this->cacheDir, 'ghrel_');
        if ($tmp === false) {
            return;
        }
        $encoded = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($encoded === false || @file_put_contents($tmp, $encoded) === false) {
            @unlink($tmp);
            return;
        }
        @chmod($tmp, 0666);
        if (!@rename($tmp, $this->cacheFile)) {
            @unlink($tmp);
        }
    }

    /**
     * @param array<int, array<string, mixed>> $rawReleases
     * @return array<int, array<string, mixed>>
     */
    private function normalizeReleases(array $rawReleases): array
    {
        $normalized = [];

        foreach ($rawReleases as $rel) {
            if (!is_array($rel)) {
                continue;
            }
            $assets = [];
            foreach ($rel['assets'] ?? [] as $asset) {
                if (!is_array($asset)) {
                    continue;
                }
                $assets[] = [
                    'name' => (string) ($asset['name'] ?? ''),
                    'size' => (int) ($asset['size'] ?? 0),
                    'url' => (string) ($asset['browser_download_url'] ?? ''),
                ];
            }

            $notesUrl = null;
            $body = (string) ($rel['body'] ?? '');
            if ($body !== '' && preg_match('#(?:https?://(?:www\.)?neverball\.org)?(/blog/[a-z0-9-]+)#i', $body, $m)) {
                $notesUrl = strtolower($m[1]);
            }

            $normalized[] = [
                'tag_name' => (string) ($rel['tag_name'] ?? ''),
                'name' => (string) ($rel['name'] ?? ''),
                'html_url' => (string) ($rel['html_url'] ?? ''),
                'notes_url' => $notesUrl,
                'prerelease' => !empty($rel['prerelease']),
                'draft' => !empty($rel['draft']),
                'published_at' => (string) ($rel['published_at'] ?? ''),
                'assets' => $assets,
            ];
        }

        return $normalized;
    }

    /**
     * @return array{status: int, etag: ?string, data: ?array<int, mixed>}
     */
    private function fetchApi(?string $etag): array
    {
        $url = "https://api.github.com/repos/{$this->repo}/releases?per_page=10";
        $headers = [
            'User-Agent: neverball-website/1.0',
            'Accept: application/vnd.github+json',
            'X-GitHub-Api-Version: 2022-11-28',
        ];

        $token = $_ENV['GITHUB_TOKEN'] ?? '';
        if ($token !== '') {
            $headers[] = 'Authorization: Bearer ' . $token;
        }
        if ($etag !== null && $etag !== '') {
            $headers[] = 'If-None-Match: ' . $etag;
        }

        if (function_exists('curl_init')) {
            $responseHeaders = [];
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_CONNECTTIMEOUT => 2,
                CURLOPT_TIMEOUT => 3,
                CURLOPT_FOLLOWLOCATION => true,
                CURLOPT_HEADERFUNCTION => static function ($curl, string $headerLine) use (&$responseHeaders): int {
                    $len = strlen($headerLine);
                    $parts = explode(':', $headerLine, 2);
                    if (count($parts) === 2) {
                        $responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                    }
                    return $len;
                },
            ]);

            $body = curl_exec($ch);
            $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            $decoded = ($status === 200 && is_string($body)) ? json_decode($body, true) : null;
            return [
                'status' => $status,
                'etag' => $responseHeaders['etag'] ?? null,
                'data' => is_array($decoded) ? $decoded : null,
            ];
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $headers),
                'timeout' => 3,
                'ignore_errors' => true,
            ],
        ]);

        $body = @file_get_contents($url, false, $context);
        $status = 0;
        $respEtag = null;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1];
            } elseif (stripos($line, 'ETag:') === 0) {
                $respEtag = trim(substr($line, 5));
            }
        }

        $decoded = ($status === 200 && is_string($body)) ? json_decode($body, true) : null;
        return [
            'status' => $status,
            'etag' => $respEtag,
            'data' => is_array($decoded) ? $decoded : null,
        ];
    }
}
