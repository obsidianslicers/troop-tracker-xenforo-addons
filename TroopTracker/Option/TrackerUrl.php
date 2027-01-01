<?php

namespace ObsidianSlicers\TroopTracker\Option;

use XF\Entity\Option;
use XF\Option\AbstractOption;

/**
 * The Tracker URL option: empty, or an http(s) address saved without a trailing slash, so the
 * Tracker tab can add "/go" to it.
 */
class TrackerUrl extends AbstractOption
{
    public static function verifyOption(&$value, Option $option): bool
    {
        $value = rtrim(trim((string) $value), '/');

        if ($value === '') {
            return true;
        }

        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));

        if (!in_array($scheme, ['http', 'https'], true) || !parse_url($value, PHP_URL_HOST)) {
            $option->error(\XF::phrase('ttTrackerUrl_invalid'), $option->option_id);

            return false;
        }

        return true;
    }
}
