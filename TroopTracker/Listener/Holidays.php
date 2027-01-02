<?php

namespace ObsidianSlicers\TroopTracker\Listener;

use ObsidianSlicers\TroopTracker\Service\Holidays as HolidayService;

class Holidays
{
    /**
     * Forum pages use the day's hidden style while a Galactic Holidays day is on, as the
     * tracker's pages use its colours. A page that already picked its own style keeps it.
     */
    public static function controllerPostDispatch(
        \XF\Mvc\Controller $controller,
        $action,
        \XF\Mvc\ParameterBag $params,
        &$reply
    ): void {
        if (!$controller instanceof \XF\Pub\Controller\AbstractController
            || !$reply instanceof \XF\Mvc\Reply\View
            || !empty($reply->getViewOptions()['style_id'])
        ) {
            return;
        }

        $styleId = HolidayService::styleId();

        if ($styleId) {
            $reply->setViewOption('style_id', $styleId);
        }
    }
}
