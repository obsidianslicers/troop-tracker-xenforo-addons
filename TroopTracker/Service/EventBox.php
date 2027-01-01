<?php

namespace ObsidianSlicers\TroopTracker\Service;

/**
 * Builds the live event box (status, shifts with spots left, Sign up) shared by the
 * [TROOPTRACKER] BB code and the event box widget.
 */
class EventBox
{
    public static function render(?array $event): string
    {
        if (!$event) {
            return '';
        }

        $path = (string) ($event['path'] ?? '');

        return \XF::app()->templater()->renderTemplate('public:tt_event_box', [
            'event' => $event,
            'eventUrl' => TrackerApi::goUrl($path),
        ]);
    }

    /**
     * A plain link to the event, for when the tracker can't be read or the box can't be shown
     * (emails, previews).
     */
    public static function link(int $event_id): string
    {
        if (trim((string) \XF::options()->ttTrackerUrl) === '') {
            return '';
        }

        return sprintf(
            '<div class="ttEventBox-link"><a href="%s" class="link link--external">%s</a></div>',
            htmlspecialchars(TrackerApi::goUrl('/events/details/' . $event_id)),
            htmlspecialchars((string) \XF::phrase('tt_view_this_troop_on_the_tracker'))
        );
    }
}
