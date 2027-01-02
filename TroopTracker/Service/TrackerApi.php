<?php

namespace ObsidianSlicers\TroopTracker\Service;

/**
 * Reads Troop Tracker's forum API (the tracker's XenForo plugin 1.2.0 or newer) with the Tracker
 * read key. Answers are kept in xf_tt_tracker_cache for 5 minutes, so a busy thread costs the
 * tracker one request, and a slow or offline tracker never holds up a forum page for long.
 *
 * Each cached answer about an event is tagged with its event id, and lists that show events
 * (upcoming troops, my next troop) with 0, so the tracker can clear one event when it changes
 * (clearEvent). A cleared or expired answer is kept for a week: while the tracker can't be
 * reached, the last answer is shown, marked stale, to the same viewer it was fetched for.
 */
class TrackerApi
{
    public const CACHE_SECONDS = 300;

    public const MISSING_SECONDS = 1800;

    private const TIMEOUT_SECONDS = 3;

    /** How long to skip the tracker after it couldn't be reached. */
    public const DOWN_SECONDS = 60;

    private const DOWN_KEY = 'tracker-down';

    /** How long an expired answer is kept to show while the tracker can't be reached. */
    public const STALE_SECONDS = 604800;

    /** The event_id of cached lists that show events, cleared along with any event. */
    private const ANY_EVENT = 0;

    /** @var bool whether the last answer was an old one shown because the tracker is down */
    private $stale = false;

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

        return $this->markStale($this->get('events/' . $event_id, $query, $event_id)['event'] ?? null);
    }

    public function threadEvent(int $thread_id, ?int $tracker_id): ?array
    {
        $query = $tracker_id ? ['trackerid' => $tracker_id] : [];

        // the event's id is known only from the answer, so remember() tags the row with it
        return $this->markStale($this->get('threads/' . $thread_id, $query, null, true)['event'] ?? null);
    }

    public function nextTroop(int $tracker_id): ?array
    {
        return $this->get('next-troop', ['trackerid' => $tracker_id], self::ANY_EVENT)['next_troop'] ?? null;
    }

    /**
     * Expires every cached answer about one event (every viewer's copy, by event or by thread)
     * and the lists that show events, so the next page view asks the tracker again. The rows
     * stay, to show while the tracker can't be reached.
     */
    public static function clearEvent(int $event_id): int
    {
        if ($event_id <= 0) {
            return 0;
        }

        // expired a second ago rather than deleted, so the hourly prune keeps them for a week
        return \XF::db()->update(
            'xf_tt_tracker_cache',
            ['expires_at' => \XF::$time - 1],
            'event_id IN (?, ?) AND expires_at >= ?',
            [$event_id, self::ANY_EVENT, \XF::$time]
        );
    }

    /**
     * Tells the tracker a member picked the Troop Tracker style for this theme. Logged and
     * otherwise ignored when it fails: the member keeps their forum style either way.
     */
    public static function setTrooperTheme(int $trackerId, string $theme): bool
    {
        if (!self::isConfigured() || $trackerId <= 0) {
            return false;
        }

        $url = rtrim((string) \XF::options()->ttTrackerUrl, '/') . '/webhooks/xenforo/trooper-theme';

        try {
            $response = \XF::app()->http()->client()->post($url, [
                'headers' => ['X-Tracker-Key' => (string) \XF::options()->ttTrackerKey, 'Accept' => 'application/json'],
                'form_params' => ['trackerid' => $trackerId, 'theme' => $theme],
                'timeout' => self::TIMEOUT_SECONDS,
                'connect_timeout' => self::TIMEOUT_SECONDS,
                'http_errors' => false,
            ]);
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'Troop Tracker theme could not be set: ');

            return false;
        }

        $status = $response->getStatusCode();

        if ($status < 200 || $status >= 300) {
            \XF::logError("Troop Tracker answered HTTP $status when setting trooper $trackerId's theme");

            return false;
        }

        return true;
    }

    /**
     * Asks the tracker for its themes, past the cache, for the dashboard's Test connection.
     *
     * @return array{ok: bool, message: string}
     */
    public static function testConnection(): array
    {
        if (!self::isConfigured()) {
            return ['ok' => false, 'message' => (string) \XF::phrase('tt_connection_needs_url_and_key')];
        }

        $url = rtrim((string) \XF::options()->ttTrackerUrl, '/') . '/plugins/xenforo/forum-api/themes';

        try {
            $response = \XF::app()->http()->client()->get($url, [
                'headers' => ['X-Tracker-Key' => (string) \XF::options()->ttTrackerKey, 'Accept' => 'application/json'],
                'timeout' => self::TIMEOUT_SECONDS,
                'connect_timeout' => self::TIMEOUT_SECONDS,
                'http_errors' => false,
            ]);
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => (string) \XF::phrase('tt_connection_unreachable_x', ['error' => $e->getMessage()])];
        }

        $status = $response->getStatusCode();

        if ($status === 200) {
            return ['ok' => true, 'message' => (string) \XF::phrase('tt_connection_ok')];
        }

        // the tracker answers 404 for a wrong or missing read key, so it gives nothing away
        return ['ok' => false, 'message' => (string) \XF::phrase(
            $status === 404 ? 'tt_connection_bad_key' : 'tt_connection_http_x',
            ['status' => $status]
        )];
    }

    /**
     * @return array{total: int, fresh: int, down: bool}
     */
    public static function cacheStats(): array
    {
        $db = \XF::db();

        return [
            'total' => (int) $db->fetchOne('SELECT COUNT(*) FROM xf_tt_tracker_cache WHERE cache_key <> ?', self::DOWN_KEY),
            'fresh' => (int) $db->fetchOne(
                'SELECT COUNT(*) FROM xf_tt_tracker_cache WHERE cache_key <> ? AND expires_at >= ?',
                [self::DOWN_KEY, \XF::$time]
            ),
            'down' => (bool) $db->fetchOne(
                'SELECT 1 FROM xf_tt_tracker_cache WHERE cache_key = ? AND expires_at >= ?',
                [self::DOWN_KEY, \XF::$time]
            ),
        ];
    }

    /**
     * Empties the cache, from the dashboard: every page asks the tracker again.
     */
    public static function clearAll(): void
    {
        \XF::db()->emptyTable('xf_tt_tracker_cache');
    }

    private function markStale(?array $event): ?array
    {
        if ($event !== null && $this->stale) {
            $event['stale'] = true;
        }

        return $event;
    }

    public function themes(): array
    {
        return $this->get('themes', [])['themes'] ?? [];
    }

    public function upcomingEvents(int $limit): array
    {
        return $this->get('events', ['limit' => max(1, min(10, $limit))], self::ANY_EVENT)['events'] ?? [];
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
    /**
     * Each trooper's tracker theme, keyed by tracker id, asked past the cache (Build's member
     * sync). Null when the tracker can't be reached or doesn't know the question.
     *
     * @param array<int, int> $tracker_ids
     * @return array<int, string>|null
     */
    public function trooperThemes(array $tracker_ids): ?array
    {
        $themes = [];

        foreach (array_chunk(array_values(array_unique($tracker_ids)), 500) as $chunk) {
            $url = rtrim((string) \XF::options()->ttTrackerUrl, '/')
                . '/plugins/xenforo/forum-api/trooper-themes?' . http_build_query(['ids' => implode(',', $chunk)]);
            [$data, $seconds] = $this->fetch($url);

            if (!is_array($data) || !isset($data['themes']) || !is_array($data['themes'])) {
                return null;
            }

            foreach ($data['themes'] as $id => $theme) {
                $themes[(int) $id] = (string) $theme;
            }
        }

        return $themes;
    }

    /**
     * Today's Galactic Holidays day on the tracker (the tracker's galactic-holidays plugin 1.1.0
     * or newer), with every day's colours. It's public there, so it needs only the Tracker URL.
     * Null when the plugin is off or the tracker can't be reached.
     */
    public function holidays(): ?array
    {
        $this->stale = false;
        $base = rtrim(trim((string) \XF::options()->ttTrackerUrl), '/');

        return $base === '' ? null : $this->getUrl($base . '/plugins/galactic-holidays/forum');
    }

    private function get(string $path, array $query, ?int $event_id = null, bool $tag_by_answer = false): ?array
    {
        $this->stale = false;

        if (!self::isConfigured()) {
            return null;
        }

        ksort($query);
        $url = rtrim((string) \XF::options()->ttTrackerUrl, '/')
            . '/plugins/xenforo/forum-api/' . $path
            . ($query ? '?' . http_build_query($query) : '');

        return $this->getUrl($url, $event_id, $tag_by_answer);
    }

    private function getUrl(string $url, ?int $event_id = null, bool $tag_by_answer = false): ?array
    {
        $key = hash('sha256', $url);

        $cached = $this->cached($key);

        if ($cached !== false) {
            return $cached;
        }

        if (!$this->isDown()) {
            [$data, $seconds] = $this->fetch($url);

            if ($seconds > 0) {
                if ($tag_by_answer && isset($data['event']['id'])) {
                    $event_id = (int) $data['event']['id'];
                }

                $this->remember($key, $data, $seconds, $event_id);

                return $data;
            }
        }

        // the tracker can't be reached: the last answer this same URL (and so this same viewer) got
        $old = $this->cached($key, true);

        if ($old === false || $old === null) {
            return null;
        }

        $this->stale = true;

        return $old;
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
     * @return array|null|false false when nothing fresh (or, with $stale_too, nothing at all) is cached
     */
    private function cached(string $key, bool $stale_too = false)
    {
        $row = \XF::db()->fetchRow(
            'SELECT data, expires_at FROM xf_tt_tracker_cache WHERE cache_key = ?',
            $key
        );

        if (!$row || (!$stale_too && $row['expires_at'] < \XF::$time)) {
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

    private function remember(string $key, ?array $data, int $seconds, ?int $event_id = null): void
    {
        if ($seconds <= 0) {
            return;
        }

        \XF::db()->query(
            'INSERT INTO xf_tt_tracker_cache (cache_key, data, expires_at, event_id) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE data = VALUES(data), expires_at = VALUES(expires_at),
                event_id = VALUES(event_id)',
            [$key, $data === null ? '' : json_encode($data), \XF::$time + $seconds, $event_id]
        );
    }
}
