<?php

namespace ObsidianSlicers\TroopTracker\Service\Post;

/**
 * Troop Tracker rewrites an event thread's short first post, through the API with its super user
 * key and silent set, only when the event's name or address changes. XenForo's silent flag hides
 * "last edited" but still counts the edit and saves an edit history entry; this skips all three
 * for those requests. setMessage() calls setupEditHistory() before the API controller returns the
 * editor, so it has to happen here.
 */
class EditorService extends XFCP_EditorService
{
    protected function setupEditHistory($oldMessage)
    {
        $key = \XF::apiKey();

        if ($key && $key->key_type === 'super' && \XF::app()->request()->filter('silent', 'bool')) {
            return;
        }

        parent::setupEditHistory($oldMessage);
    }
}
