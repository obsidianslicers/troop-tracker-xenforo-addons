<?php

namespace ObsidianSlicers\TroopTracker\Cron;

/**
 * Hourly: drops expired Troop Tracker answers from xf_tt_tracker_cache, and keeps the forum's
 * default style in step with the tracker's default theme when an admin asked for that.
 */
class PruneTrackerCache
{
    public static function run(): void
    {
        \XF::db()->delete('xf_tt_tracker_cache', 'expires_at < ?', \XF::$time);

        \ObsidianSlicers\TroopTracker\Service\StyleBuilder::followTrackerDefault();
    }
}
