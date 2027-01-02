<?php

namespace ObsidianSlicers\TroopTracker\Service;

/**
 * Galactic Holidays on the forum. The tracker decides which day it is (its galactic-holidays
 * plugin: the same switches, dates and previews), and the forum follows: on the day it switches
 * to that day's hidden style, draws the tracker's background and entrance, and offers the same
 * "Use my own theme" way out. April Fools' words and joke missions stay on the tracker.
 *
 * A forum administrator sees a day a System Owner is previewing on the tracker.
 */
class Holidays
{
    /** The cookie (with XenForo's prefix) a member's "Use my own theme" sets, until midnight. */
    public const OFF_COOKIE = 'tt_holiday_off';

    /** Holiday style ids whose templates have been seen compiled. */
    private const READY_REGISTRY_KEY = 'ttHolidayStylesReady';

    /** @var array|null|false false until asked, in this request */
    private static $day = false;

    /** @var array|null|false */
    private static $answer = false;

    /**
     * The day this visitor sees now, or null: ['holiday' => [...], 'texts' => [...],
     * 'script' => ?string, 'style_id' => ?int, 'is_off' => bool, 'is_preview' => bool].
     */
    public static function current(): ?array
    {
        if (self::$day !== false) {
            return self::$day;
        }

        self::$day = null;
        $answer = self::answer();

        if (!$answer) {
            return null;
        }

        $holiday = $answer['today'] ?? null;
        $isPreview = false;

        if (!$holiday && !empty($answer['preview']) && \XF::visitor()->is_admin) {
            $holiday = $answer['preview'];
            $isPreview = true;
        }

        if (!is_array($holiday) || empty($holiday['key']) || !self::isStillToday($holiday)) {
            return null;
        }

        $key = (string) $holiday['key'];
        $styleId = (int) (StyleBuilder::holidayStyles()[$key]['style_id'] ?? 0);

        if ($styleId && !self::isReady($styleId)) {
            $styleId = 0;
        }

        $off = (string) \XF::app()->request()->getCookie(self::OFF_COOKIE, '');

        self::$day = [
            'holiday' => $holiday,
            'texts' => (array) ($answer['texts'] ?? []),
            'script' => self::safeUrl($answer['script'] ?? null),
            'style_id' => $styleId ?: null,
            'is_off' => $off !== '' && $off === ($holiday['date'] ?? '') . $key,
            'is_preview' => $isPreview,
        ];

        return self::$day;
    }

    /**
     * The day's style for this page, unless the member chose their own theme for today.
     */
    public static function styleId(): ?int
    {
        $day = self::current();

        return $day && !$day['is_off'] ? $day['style_id'] : null;
    }

    /**
     * Hourly: builds a hidden style for each day from the tracker's colours, when they have
     * changed since the last build (a tracker upgrade), so a day's style is ready before it comes.
     */
    public static function buildStyles(): int
    {
        $answer = self::answer();

        if (!$answer || empty($answer['holidays']) || !is_array($answer['holidays'])) {
            return 0;
        }

        return (new StyleBuilder())->buildHolidays($answer['holidays']);
    }

    /**
     * For tests and long-running jobs: forget what this request learned.
     */
    public static function reset(): void
    {
        self::$day = false;
        self::$answer = false;
    }

    /**
     * A new style's templates are compiled by XenForo's style rebuild, which can wait for an
     * admin; a page in a style without them renders blank. So a day's style is used only once
     * its page template is compiled, which is checked until it is, then remembered.
     */
    private static function isReady(int $styleId): bool
    {
        $ready = (array) \XF::registry()->get(self::READY_REGISTRY_KEY);

        if (!empty($ready[$styleId])) {
            return (bool) \XF::em()->find('XF:Style', $styleId);
        }

        $compiled = (bool) \XF::db()->fetchOne(
            "SELECT 1 FROM xf_template_compiled
             WHERE style_id = ? AND type = 'public' AND title = 'PAGE_CONTAINER' LIMIT 1",
            $styleId
        );

        if ($compiled) {
            $ready[$styleId] = true;
            \XF::registry()->set(self::READY_REGISTRY_KEY, $ready);
        }

        return $compiled;
    }

    private static function answer(): ?array
    {
        if (self::$answer !== false) {
            return self::$answer;
        }

        self::$answer = null;

        if (!\XF::options()->ttShowHolidays) {
            return null;
        }

        $answer = (new TrackerApi())->holidays();
        self::$answer = is_array($answer) ? $answer : null;

        return self::$answer;
    }

    /**
     * The tracker's answer is kept a few minutes, so it can outlive the day by that much.
     */
    private static function isStillToday(array $holiday): bool
    {
        $endsAt = (int) ($holiday['ends_at'] ?? 0);

        return $endsAt <= 0 || $endsAt > \XF::$time * 1000;
    }

    private static function safeUrl($url): ?string
    {
        return is_string($url) && preg_match('#^https?://#i', $url) ? $url : null;
    }
}
