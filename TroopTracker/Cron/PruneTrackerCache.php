<?php

namespace ObsidianSlicers\TroopTracker\Cron;

/**
 * Hourly: drops Troop Tracker answers that expired over a week ago from xf_tt_tracker_cache (the
 * rest stay, to show while the tracker can't be reached), keeps the forum's default style in
 * step with the tracker's default theme when an admin asked for that, and builds the Galactic
 * Holidays styles whose colours changed on the tracker.
 */
class PruneTrackerCache
{
    public static function run(): void
    {
        \XF::db()->delete(
            'xf_tt_tracker_cache',
            'expires_at < ?',
            \XF::$time - \ObsidianSlicers\TroopTracker\Service\TrackerApi::STALE_SECONDS
        );

        \ObsidianSlicers\TroopTracker\Service\StyleBuilder::followTrackerDefault();

        try {
            \ObsidianSlicers\TroopTracker\Service\Holidays::buildStyles();
        } catch (\Throwable $e) {
            \XF::logException($e, false, 'Troop Tracker could not build the Galactic Holidays styles: ');
        }
    }
}
