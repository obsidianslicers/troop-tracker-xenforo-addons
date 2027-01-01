<?php

namespace ObsidianSlicers\TroopTracker\Api\Controller;

/**
 * Troop Tracker rewrites an event thread's short first post, through the API with its super user
 * key and silent set, only when the event's name or address changes. XenForo's silent flag hides
 * "last edited" but still saves an edit history entry, so those edits also skip the history.
 */
class Post extends XFCP_Post
{
    protected function setupPostEdit(\XF\Entity\Post $post)
    {
        $editor = parent::setupPostEdit($post);
        $key = \XF::apiKey();

        if ($this->filter('silent', 'bool') && $key && $key->key_type === 'super') {
            $editor->logEdit(false);
            $editor->logHistory(false);
        }

        return $editor;
    }
}
