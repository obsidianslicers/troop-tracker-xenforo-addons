<?php

namespace ObsidianSlicers\TroopTracker\Widget;

use ObsidianSlicers\TroopTracker\Service\TrackerApi;
use XF\Widget\AbstractWidget;

/**
 * The next open troops on the tracker, soonest first, each opening on the tracker through /go.
 */
class UpcomingTroops extends AbstractWidget
{
    protected $defaultOptions = [
        'limit' => 5,
    ];

    public function render()
    {
        if (!TrackerApi::isConfigured()) {
            return '';
        }

        $events = (new TrackerApi())->upcomingEvents((int) $this->options['limit']);

        foreach ($events as &$event) {
            $event['url'] = TrackerApi::goUrl((string) ($event['path'] ?? '/'));
        }
        unset($event);

        return $this->renderer('tt_widget_upcoming_troops', [
            'title' => $this->getTitle(),
            'events' => $events,
            'allUrl' => TrackerApi::goUrl('/events'),
        ]);
    }

    public function verifyOptions(\XF\Http\Request $request, array &$options, &$error = null)
    {
        $options = $request->filter(['limit' => 'uint']);
        $options['limit'] = max(1, min(10, $options['limit'] ?: 5));

        return true;
    }
}
