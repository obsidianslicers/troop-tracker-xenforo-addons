<?php

namespace ObsidianSlicers\TroopTracker\Pub\Controller;

use ObsidianSlicers\TroopTracker\Template\TrooperCard;
use XF\Mvc\ParameterBag;

/**
 * Kept out of an XF/ folder: the 1.2.1 upgrade notes tell garrisons to delete that one.
 *
 * Loads the trooper cards for every poster on the page in one tracker request.
 */
class Thread extends XFCP_Thread
{
    public function actionIndex(ParameterBag $params)
    {
        $reply = parent::actionIndex($params);

        if ($reply instanceof \XF\Mvc\Reply\View && $reply->getParam('posts')) {
            $ids = [];

            foreach ($reply->getParam('posts') as $post) {
                $ids[] = TrooperCard::trackerIdOf($post->User);
            }

            TrooperCard::load($ids);
        }

        return $reply;
    }
}
