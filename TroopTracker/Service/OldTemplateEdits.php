<?php

namespace ObsidianSlicers\TroopTracker\Service;

/**
 * The TKID template edits that garrisons used to make by hand (docs: XenForo Template
 * Modifications), which the add-on now does itself. Left in place they would show the TKID twice.
 */
class OldTemplateEdits
{
    public const TEMPLATES = ['message_macros', 'member_view', 'member_tooltip'];

    private const BLOCK = '#\s*<xf:if is="\{\$user\.Profile\.custom_fields\.trackerid\}[^"]*">.*?</xf:if>#s';

    /**
     * @return \XF\Mvc\Entity\ArrayCollection<\XF\Entity\Template>
     */
    public function find()
    {
        return \XF::finder('XF:Template')
            ->where('type', 'public')
            ->where('title', self::TEMPLATES)
            ->where('style_id', '>', 0)
            ->where('template', 'LIKE', '%custom_fields.trackerid%')
            ->with('Style')
            ->fetch();
    }

    /**
     * Cuts the hand-made blocks out of each style's copy, leaving any other customisation.
     *
     * @return int how many templates changed
     */
    public function remove(): int
    {
        $changed = 0;

        foreach ($this->find() as $template) {
            $cleaned = preg_replace(self::BLOCK, '', $template->template);

            if (!is_string($cleaned) || $cleaned === $template->template) {
                continue;
            }

            // Nothing else customised: revert to the parent's copy, so XenForo upgrades don't
            // flag a stale copy of the stock template
            if (trim($cleaned) === trim((string) $this->parentTemplate($template))) {
                $template->delete();
            } else {
                $template->template = $cleaned;
                $template->save();
            }

            $changed++;
        }

        return $changed;
    }

    private function parentTemplate(\XF\Entity\Template $template): ?string
    {
        $parent = \XF::finder('XF:Template')
            ->where(['style_id' => 0, 'type' => $template->type, 'title' => $template->title])
            ->fetchOne();

        return $parent ? $parent->template : null;
    }
}
