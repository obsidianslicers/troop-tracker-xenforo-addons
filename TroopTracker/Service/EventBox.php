<?php

namespace ObsidianSlicers\TroopTracker\Service;

/**
 * Builds the live event box (status, shifts with spots left, Sign up, and in the thread's post the
 * event's details) shared by the [TROOPTRACKER] BB code and the event box widget.
 */
class EventBox
{
    /**
     * @param bool $withDetails false for the sidebar box on an older thread, whose post has the details
     */
    public static function render(?array $event, bool $withDetails = true): string
    {
        if (!$event) {
            return '';
        }

        $path = (string) ($event['path'] ?? '');
        $details = $withDetails ? self::visibleDetails($event) : null;

        return \XF::app()->templater()->renderTemplate('public:tt_event_box', [
            'event' => $event,
            'eventUrl' => TrackerApi::goUrl($path),
            // The event page's roster, where each shift's Sign Up is. Inside "to", so it survives
            // the forum sign-in for someone not yet signed in to the tracker.
            'signUpUrl' => TrackerApi::goUrl($path . '#mission-roster'),
            'details' => $details,
            'amenitiesHtml' => $details ? self::bbCodeHtml($details['amenities'] ?? '') : '',
            'commentsHtml' => $details ? self::bbCodeHtml($details['comments'] ?? '') : '',
        ]);
    }

    /**
     * The event's details, only for a visitor who can read the event's forum thread: they were in
     * that thread's post before, so the box shows them to the same people and nobody else, even
     * when someone puts the [TROOPTRACKER] tag in another forum.
     */
    private static function visibleDetails(array $event): ?array
    {
        $threadId = (int) ($event['thread_id'] ?? 0);

        if (empty($event['details']) || $threadId <= 0) {
            return null;
        }

        /** @var \XF\Entity\Thread|null $thread */
        $thread = \XF::em()->find('XF:Thread', $threadId);

        return $thread && $thread->canView() ? $event['details'] : null;
    }

    /**
     * The tracker sends amenities and comments as BB code; XenForo's own renderer escapes it.
     */
    private static function bbCodeHtml(string $bbCode): string
    {
        if (trim($bbCode) === '') {
            return '';
        }

        return \XF::app()->bbCode()->render($bbCode, 'html', 'post', null);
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
