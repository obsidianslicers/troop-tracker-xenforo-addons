<?php

namespace ObsidianSlicers\TroopTracker\Widget;

use ObsidianSlicers\TroopTracker\Service\EventBox as EventBoxService;
use ObsidianSlicers\TroopTracker\Service\TrackerApi;
use XF\Widget\AbstractWidget;

/**
 * The live event box for a troop's forum thread, in the thread sidebar. Shows nothing on a thread
 * no tracker event links to, or whose first post already has the box.
 */
class EventBox extends AbstractWidget
{
    public function render()
    {
        $thread = $this->contextParams['thread'] ?? null;

        if (
            !\XF::options()->ttShowWidgets
            || !$thread instanceof \XF\Entity\Thread
            || !TrackerApi::isConfigured()
        ) {
            return '';
        }

        $firstPost = $thread->FirstPost;

        if ($firstPost && stripos((string) $firstPost->message, '[TROOPTRACKER') !== false) {
            return '';
        }

        $event = (new TrackerApi())->threadEvent($thread->thread_id, TrackerApi::visitorTrackerId());

        if (!$event) {
            return '';
        }

        return $this->renderer('tt_widget_event_box', [
            'title' => $this->getTitle(),
            'box' => EventBoxService::render($event, false),
        ]);
    }

    public function getOptionsTemplate()
    {
        return null;
    }
}
