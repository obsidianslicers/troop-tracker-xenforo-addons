<?php

namespace ObsidianSlicers\TroopTracker\Cron;

/**
 * Drops expired Troop Tracker answers from xf_tt_tracker_cache.
 */
class PruneTrackerCache
{
    public static function run(): void
    {
        \XF::db()->delete('xf_tt_tracker_cache', 'expires_at < ?', \XF::$time);
    }
}
