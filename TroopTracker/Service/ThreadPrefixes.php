<?php

namespace ObsidianSlicers\TroopTracker\Service;

/**
 * The four thread prefixes Troop Tracker puts on event threads (Open, Full, Cancelled,
 * Completed). The add-on makes them once and remembers their ids, so a forum needs no prefix
 * setup; the tracker asks for them with the forums it posts event threads in, and they're
 * allowed there. A prefix an admin deleted is made again; one they renamed or recoloured is kept.
 */
class ThreadPrefixes
{
    private const REGISTRY_KEY = 'ttThreadPrefixes';

    private const PREFIXES = [
        'open' => ['Open', 'label label--green', 10],
        'full' => ['Full', 'label label--orange', 20],
        'cancelled' => ['Cancelled', 'label label--red', 30],
        'completed' => ['Completed', 'label label--silver', 40],
    ];

    /**
     * @param array<int, int> $nodeIds forums the tracker posts event threads in
     * @return array<string, int> prefix id per key
     */
    public static function ensure(array $nodeIds): array
    {
        $stored = (array) \XF::registry()->get(self::REGISTRY_KEY);
        $ids = [];

        foreach (self::PREFIXES as $key => [$title, $cssClass, $order]) {
            $prefix = isset($stored[$key]) ? \XF::em()->find('XF:ThreadPrefix', (int) $stored[$key]) : null;
            $ids[$key] = $prefix ? (int) $prefix->prefix_id : self::create($title, $cssClass, $order);
        }

        \XF::registry()->set(self::REGISTRY_KEY, $ids);

        $nodeIds = self::forumIds($nodeIds);

        if ($nodeIds) {
            /** @var \XF\Repository\ForumPrefix $map */
            $map = \XF::repository('XF:ForumPrefix');

            foreach ($ids as $prefixId) {
                /** @var \XF\Entity\ThreadPrefix $prefix */
                $prefix = \XF::em()->find('XF:ThreadPrefix', $prefixId);
                $current = \XF::db()->fetchAllColumn(
                    'SELECT node_id FROM xf_forum_prefix WHERE prefix_id = ?',
                    $prefixId
                );
                $map->updatePrefixAssociations($prefix, array_values(array_unique(array_merge(
                    array_map('intval', $current),
                    $nodeIds
                ))));
            }
        }

        return $ids;
    }

    private static function create(string $title, string $cssClass, int $order): int
    {
        /** @var \XF\Entity\ThreadPrefix $prefix */
        $prefix = \XF::em()->create('XF:ThreadPrefix');
        $prefix->prefix_group_id = 0;
        $prefix->display_order = $order;
        $prefix->css_class = $cssClass;
        $prefix->allowed_user_group_ids = [-1];

        $phrase = $prefix->getMasterPhrase();
        $phrase->phrase_text = $title;
        $prefix->addCascadedSave($phrase);
        $prefix->save();

        return (int) $prefix->prefix_id;
    }

    /**
     * @param array<int, int> $nodeIds
     * @return array<int, int> only ids of forums that exist
     */
    private static function forumIds(array $nodeIds): array
    {
        $nodeIds = array_values(array_unique(array_filter(array_map('intval', $nodeIds))));

        if (!$nodeIds) {
            return [];
        }

        return array_map('intval', \XF::db()->fetchAllColumn(
            'SELECT node_id FROM xf_forum WHERE node_id IN (' . \XF::db()->quote($nodeIds) . ')'
        ));
    }
}
