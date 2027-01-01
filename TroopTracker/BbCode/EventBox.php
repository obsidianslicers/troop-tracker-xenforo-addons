<?php

namespace ObsidianSlicers\TroopTracker\BbCode;

use ObsidianSlicers\TroopTracker\Service\EventBox as EventBoxService;
use ObsidianSlicers\TroopTracker\Service\TrackerApi;
use XF\BbCode\Renderer\AbstractRenderer;

/**
 * [TROOPTRACKER=123][/TROOPTRACKER]: the live box for tracker event 123. Falls back to a link
 * when the tracker can't be read, and in emails. Left out of API answers.
 */
class EventBox
{
    public static function renderTag($tagChildren, $tagOption, $tag, array $options, AbstractRenderer $renderer): string
    {
        $event_id = (int) $tagOption;

        if ($event_id <= 0) {
            return '';
        }

        // API answers (the tracker reading a thread) include each post's HTML. Fetching the event
        // there would make the forum call the tracker back in the middle of the tracker's own
        // request, so the box stays out of API answers.
        if (\XF::app() instanceof \XF\Api\App) {
            return '';
        }

        if (!$renderer instanceof \XF\BbCode\Renderer\Html
            || $renderer instanceof \XF\BbCode\Renderer\EmailHtml
        ) {
            return EventBoxService::link($event_id);
        }

        $event = (new TrackerApi())->event($event_id, TrackerApi::visitorTrackerId());

        return $event ? EventBoxService::render($event) : EventBoxService::link($event_id);
    }
}
