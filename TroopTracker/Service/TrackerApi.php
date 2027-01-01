<?php

namespace ObsidianSlicers\TroopTracker\Service;

/**
 * Reads Troop Tracker's forum API (the tracker's XenForo plugin 1.2.0 or newer) with the Tracker
 * read key. Answers are kept in xf_tt_tracker_cache for a few minutes, so a busy thread costs
 * the tracker one request, and a slow or offline tracker never holds up a forum page for long.
 */
class TrackerApi
{
    public const CACHE_SECONDS = 300;

    public const MISSING_SECONDS = 1800;

    private const TIMEOUT_SECONDS = 3;

    /** How long to skip the tracker after it couldn't be reached. */
    public const DOWN_SECONDS = 60;

    private const DOWN_KEY = 'tracker-down';

    /** @var bool set once the tracker fails in this request, so a page waits on it only once */
    private static $down = false;

    public static function isConfigured(): bool
    {
        $options = \XF::options();

        return trim((string) $options->ttTrackerUrl) !== ''
            && trim((string) $options->ttTrackerKey) !== '';
    }

    /**
     * A tracker page's address through /go, which signs a forum member in first.
     */
    public static function goUrl(string $path): string
    {
        return rtrim((string) \XF::options()->ttTrackerUrl, '/') . '/go?to=' . rawurlencode($path);
    }

    /**
     * The visitor's tracker id (the trackerid custom field the tracker keeps up to date), or null.
     */
    public static function visitorTrackerId(): ?int
    {
        $visitor = \XF::visitor();

        if (!$visitor->user_id || !$visitor->Profile) {
            return null;
        }

        $value = (int) $visitor->Profile->custom_fields->getFieldValue('trackerid');

        return $value > 0 ? $value : null;
    }

    public function event(int $event_id, ?int $tracker_id): ?array
    {
        $query = $tracker_id ? ['trackerid' => $tracker_id] : [];

        return $this->get('events/' . $event_id, $query)['event'] ?? null;
    }

    public function threadEvent(int $thread_id, ?int $tracker_id): ?array
    {
        $query = $tracker_id ? ['trackerid' => $tracker_id] : [];

        return $this->get('threads/' . $thread_id, $query)['event'] ?? null;
    }

    public function nextTroop(int $tracker_id): ?array
    {
        return $this->get('next-troop', ['trackerid' => $tracker_id])['next_troop'] ?? null;
    }

    public function themes(): array
    {
        return $this->get('themes', [])['themes'] ?? [];
    }

    public function upcomingEvents(int $limit): array
    {
        return $this->get('events', ['limit' => max(1, min(10, $limit))])['events'] ?? [];
    }

    /**
     * @param int[] $tracker_ids
     * @return array<int, array> keyed by tracker id
     */
    public function troopers(array $tracker_ids): array
    {
        $tracker_ids = array_values(array_unique(array_filter(array_map('intval', $tracker_ids))));
        sort($tracker_ids);

        if (!$tracker_ids) {
            return [];
        }

        $troopers = [];

        foreach (array_chunk($tracker_ids, 100) as $chunk) {
            $answer = $this->get('troopers', ['ids' => implode(',', $chunk)]);

            foreach ($answer['troopers'] ?? [] as $id => $trooper) {
                $troopers[(int) $id] = $trooper;
            }
        }

        return $troopers;
    }

    /**
     * The tracker's JSON answer, or null when it isn't set up, is unreachable, or has nothing
     * there (a 404 is remembered longer, so threads without an event stay cheap).
     */
    private function get(string $path, array $query): ?array
    {
        if (!self::isConfigured()) {
            return null;
        }

        ksort($query);
        $url = rtrim((string) \XF::options()->ttTrackerUrl, '/')
            . '/plugins/xenforo/forum-api/' . $path
            . ($query ? '?' . http_build_query($query) : '');
        $key = hash('sha256', $url);

        $cached = $this->cached($key);

        if ($cached !== false) {
            return $cached;
        }

        if ($this->isDown()) {
            return null;
        }

        [$data, $seconds] = $this->fetch($url);
        $this->remember($key, $data, $seconds);

        return $data;
    }

    /**
     * @return array{0: ?array, 1: int}
     */
    private function fetch(string $url): array
    {
        try {
            $response = \XF::app()->http()->client()->get($url, [
                'headers' => [
                    'X-Tracker-Key' => (string) \XF::options()->ttTrackerKey,
                    'Accept' => 'application/json',
                ],
                'timeout' => self::TIMEOUT_SECONDS,
                'connect_timeout' => self::TIMEOUT_SECONDS,
                'http_errors' => false,
            ]);
        } catch (\Throwable $e) {
            $this->markDown($e);

            return [null, 0];
        }

        $status = $response->getStatusCode();

        if ($status === 404) {
            return [null, self::MISSING_SECONDS];
        }

        $data = json_decode((string) $response->getBody(), true);

        if ($status !== 200 || !is_array($data)) {
            $this->markDown(new \RuntimeException("the forum API answered HTTP $status for $url"));

            return [null, 0];
        }

        return [$data, self::CACHE_SECONDS];
    }

    /**
     * @return array|null|false false when nothing fresh is cached
     */
    private function cached(string $key)
    {
        $row = \XF::db()->fetchRow(
            'SELECT data, expires_at FROM xf_tt_tracker_cache WHERE cache_key = ?',
            $key
        );

        if (!$row || $row['expires_at'] < \XF::$time) {
            return false;
        }

        return $row['data'] === '' ? null : json_decode($row['data'], true);
    }

    private function isDown(): bool
    {
        return self::$down || $this->cached(self::DOWN_KEY) !== false;
    }

    /**
     * Skips the tracker for a minute, for this page and every other, and logs the outage once
     * rather than on every call.
     */
    private function markDown(\Throwable $e): void
    {
        $was_down = $this->cached(self::DOWN_KEY) !== false;
        self::$down = true;
        $this->remember(self::DOWN_KEY, null, self::DOWN_SECONDS);

        if (!$was_down) {
            \XF::logException($e, false, 'Troop Tracker could not be read; trying again in a minute: ');
        }
    }

    private function remember(string $key, ?array $data, int $seconds): void
    {
        if ($seconds <= 0) {
            return;
        }

        \XF::db()->query(
            'INSERT INTO xf_tt_tracker_cache (cache_key, data, expires_at) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE data = VALUES(data), expires_at = VALUES(expires_at)',
            [$key, $data === null ? '' : json_encode($data), \XF::$time + $seconds]
        );
    }
}
