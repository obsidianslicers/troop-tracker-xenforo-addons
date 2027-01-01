<?php

namespace ObsidianSlicers\TroopTracker\Template;

use ObsidianSlicers\TroopTracker\Service\TrackerApi;

/**
 * Trooper cards under each poster on a thread page. The thread page loads every poster's card in
 * one request (XF\Pub\Controller\Thread); a poster not loaded shows no card, so other pages never
 * call the tracker once per post.
 */
class TrooperCard
{
    /** @var array<int, array> */
    private static $cards = [];

    /**
     * @param int[] $tracker_ids
     */
    public static function load(array $tracker_ids): void
    {
        if (!\XF::options()->ttShowTrooperCards || !TrackerApi::isConfigured()) {
            return;
        }

        self::$cards = (new TrackerApi())->troopers($tracker_ids) + self::$cards;
    }

    public static function renderCard($contents, array $params, \XF\Template\Templater $templater): string
    {
        $user = $params[0] ?? null;
        $card = $user instanceof \XF\Entity\User ? (self::$cards[self::trackerIdOf($user)] ?? null) : null;

        if (!$card) {
            return '';
        }

        return $templater->renderTemplate('public:tt_trooper_card', [
            'card' => $card,
            'url' => TrackerApi::goUrl((string) ($card['path'] ?? '/')),
        ]);
    }

    public static function trackerIdOf(?\XF\Entity\User $user): int
    {
        return $user && $user->Profile
            ? (int) $user->Profile->custom_fields->getFieldValue('trackerid')
            : 0;
    }
}
