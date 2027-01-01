<?php

namespace ObsidianSlicers\TroopTracker\BbCode;

use ObsidianSlicers\TroopTracker\Service\EventBox as EventBoxService;
use ObsidianSlicers\TroopTracker\Service\TrackerApi;
use XF\BbCode\Renderer\AbstractRenderer;

/**
 * [TROOPTRACKER=123][/TROOPTRACKER]: the live box for tracker event 123. Falls back to a link
 * when the tracker can't be read, and in emails.
 */
class EventBox
{
    public static function renderTag($tagChildren, $tagOption, $tag, array $options, AbstractRenderer $renderer): string
    {
        $event_id = (int) $tagOption;

        if ($event_id <= 0) {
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
