<?php

namespace ObsidianSlicers\TroopTracker\Service;

/**
 * Builds one XenForo style per Troop Tracker theme from the tracker's theme colours, as children
 * of the default style, and rebuilds them in place when run again. The styles it made are
 * remembered in the data registry, which outlives an uninstall (XenForo deletes the add-on's
 * simple cache then, but the styles stay), so renaming one or reinstalling doesn't make a second.
 */
class StyleBuilder
{
    private const CACHE_KEY = 'trackerStyles';

    private const REGISTRY_KEY = 'ttTrackerStyles';

    private const FOLLOW_KEY = 'followTrackerDefault';

    private const HOLIDAY_REGISTRY_KEY = 'ttHolidayStyles';

    /**
     * @return array<string, int> theme key => style id
     */
    public static function builtStyles(): array
    {
        $built = \XF::registry()->get(self::REGISTRY_KEY);

        if (is_array($built)) {
            return $built;
        }

        // 1.3.0 kept them in the simple cache
        $cache = \XF::app()->simpleCache()->getSet('ObsidianSlicers/TroopTracker');
        $built = (array) $cache->getValue(self::CACHE_KEY);

        if ($built) {
            \XF::registry()->set(self::REGISTRY_KEY, $built);
        }

        return $built;
    }

    /**
     * @param array<int, array> $themes the tracker's /forum-api/themes answer
     * @return array<string, int> theme key => style id
     */
    public function build(array $themes, bool $setDefault = false): array
    {
        $built = self::builtStyles();
        $parent_id = $this->parentStyleId();

        foreach ($themes as $theme) {
            $key = (string) ($theme['key'] ?? '');

            if ($key === '' || empty($theme['colors'])) {
                continue;
            }

            $title = \XF::phrase('tt_troop_tracker_x_style', ['name' => (string) $theme['name']])->render('raw');
            $style = $this->styleFor($built[$key] ?? null, $parent_id, $title, true);
            $built[$key] = $style->style_id;
            $this->paint($style, $theme['colors']);
        }

        \XF::registry()->set(self::REGISTRY_KEY, $built);

        \XF::app()->simpleCache()->getSet('ObsidianSlicers/TroopTracker')->setValue(self::FOLLOW_KEY, $setDefault);

        if ($setDefault) {
            $this->makeDefault($themes, $built);
        }

        return $built;
    }

    /**
     * @return array<string, array{style_id: int, hash: string}> holiday key => its style
     */
    public static function holidayStyles(): array
    {
        $built = \XF::registry()->get(self::HOLIDAY_REGISTRY_KEY);

        return is_array($built) ? $built : [];
    }

    /**
     * One hidden style per Galactic Holidays day that has colours, built like the theme styles.
     * Members can't pick them: the forum switches to one only on its day (Service\Holidays). A
     * day whose colours haven't changed since its last build is left alone, so this can run
     * every hour.
     *
     * @param array<int, array> $holidays the tracker's holidays, each {key, name, colors}
     * @return int how many styles were built
     */
    public function buildHolidays(array $holidays): int
    {
        $built = self::holidayStyles();
        $parent_id = $this->parentStyleId();
        $count = 0;

        foreach ($holidays as $holiday) {
            $key = (string) ($holiday['key'] ?? '');
            $colors = (array) ($holiday['colors'] ?? []);

            if ($key === '' || !$colors) {
                continue;
            }

            $hash = hash('sha256', json_encode([$colors, $holiday['name'] ?? '']));
            $known = $built[$key] ?? null;

            if ($known && $known['hash'] === $hash && \XF::em()->find('XF:Style', $known['style_id'])) {
                continue;
            }

            $title = \XF::phrase('tt_troop_tracker_holiday_x_style', ['name' => (string) ($holiday['name'] ?? $key)])
                ->render('raw');
            $style = $this->styleFor($known['style_id'] ?? null, $parent_id, $title, false);
            $this->paint($style, $colors);
            $built[$key] = ['style_id' => (int) $style->style_id, 'hash' => $hash];
            $count++;
        }

        \XF::registry()->set(self::HOLIDAY_REGISTRY_KEY, $built);

        // A new style's templates are compiled by a rebuild XenForo leaves for an admin to run;
        // run it in the background so the day's style is ready (Holidays waits for it).
        if ($count > 0) {
            \XF::app()->jobManager()->enqueueUnique('ttHolidayStyleRebuild', 'XF:TemplateRebuild', [], false);
        }

        return $count;
    }

    /**
     * New styles go under the forum's default style, or under the style one of ours came from
     * once one of ours is the default.
     */
    private function parentStyleId(): int
    {
        $parent_id = (int) \XF::options()->defaultStyleId ?: 1;
        $ours = array_merge(
            array_values(self::builtStyles()),
            array_column(self::holidayStyles(), 'style_id')
        );

        if (in_array($parent_id, array_map('intval', $ours), true)) {
            $own = \XF::em()->find('XF:Style', $parent_id);
            $parent_id = $own ? (int) $own->parent_id : 1;
        }

        return $parent_id ?: 1;
    }

    /**
     * @param array<string, string> $colors
     */
    private function paint(\XF\Entity\Style $style, array $colors): void
    {
        $repo = \XF::repository('XF:StyleProperty');
        $repo->updatePropertyValues($style, $this->withVariations($style, $this->properties($colors)));
        $this->writeExtraLess($style, $colors);
    }

    /**
     * Whether the last build made the forum's default style follow the tracker. Ticked before
     * the first build.
     */
    public static function followsTrackerDefault(): bool
    {
        $value = \XF::app()->simpleCache()->getSet('ObsidianSlicers/TroopTracker')->getValue(self::FOLLOW_KEY);

        return $value === null ? true : (bool) $value;
    }

    /**
     * Hourly: when the last build made the tracker's default theme the forum's default, follow
     * the tracker if its default theme has changed since.
     */
    public static function followTrackerDefault(): void
    {
        $cache = \XF::app()->simpleCache()->getSet('ObsidianSlicers/TroopTracker');

        if (!$cache->getValue(self::FOLLOW_KEY) || !TrackerApi::isConfigured()) {
            return;
        }

        $themes = (new TrackerApi())->themes();

        if ($themes) {
            (new self())->makeDefault($themes, self::builtStyles());
        }
    }

    /**
     * The forum's default style becomes the style of the tracker's default theme (the one guests
     * and new troopers see there), so both sites open with the same look.
     *
     * @param array<string, int> $built
     */
    private function makeDefault(array $themes, array $built): void
    {
        foreach ($themes as $theme) {
            $styleId = $built[(string) ($theme['key'] ?? '')] ?? null;

            if (!empty($theme['is_default']) && $styleId) {
                if ((int) \XF::options()->defaultStyleId !== (int) $styleId) {
                    \XF::repository('XF:Option')->updateOption('defaultStyleId', $styleId);
                }

                return;
            }
        }
    }

    private function styleFor(?int $style_id, int $parent_id, string $title, bool $selectable): \XF\Entity\Style
    {
        /** @var \XF\Entity\Style|null $style */
        $style = $style_id ? \XF::em()->find('XF:Style', $style_id) : null;

        // Not remembered (an install from before the registry was used): reuse the style made
        // for this theme before rather than make a second.
        if (!$style) {
            $style = \XF::finder('XF:Style')->where('title', $title)->order('style_id')->fetchOne();
        }

        if (!$style) {
            /** @var \XF\Entity\Style $style */
            $style = \XF::em()->create('XF:Style');
            $style->parent_id = $parent_id;
            $style->title = $title;
            $style->description = \XF::phrase(
                $selectable ? 'tt_style_built_from_tracker_theme' : 'tt_style_built_from_tracker_holiday'
            )->render('raw');
            $style->user_selectable = $selectable;

            // One look per tracker theme: no light/dark switch inside the style.
            if ($style->isValidColumn('enable_variations')) {
                $style->enable_variations = false;
            }

            $style->save();

            // A new style has no property map until it is rebuilt, and property values
            // written before then are dropped.
            $this->rebuildPropertyMap();
        }

        return $style;
    }

    /**
     * Text XenForo colours from its own darker shades (inactive tabs, the staff bar, plain
     * buttons, links inside posts, the phone menu) would nearly vanish on a dark tracker theme,
     * and plain buttons (New posts) took their fill from the parent style, so the style's
     * extra.less sets them from the theme, below the CSS the style inherits. The styles are the
     * builder's own, so it rewrites extra.less each time.
     *
     * @param array<string, string> $c
     */
    private function writeExtraLess(\XF\Entity\Style $style, array $c): void
    {
        $text = $c['body_color'] ?? '#ffffff';
        $navbar = $c['navbar_bg'] ?? ($c['body_bg'] ?? '#101010');
        $primary = $c['primary'] ?? '#2577b1';
        $surfaces = array_values(array_filter([
            $c['body_bg'] ?? null, $c['content_bg'] ?? null, $c['card_bg'] ?? null,
            $c['card_cap_bg'] ?? null, $navbar,
        ]));
        $link = self::onBoxes($primary, $surfaces);
        // Block headers (forum categories, sidebar boxes) get the theme's own colours, so a parent
        // style that paints them in its accent colour can't leave the title the same colour
        $header = $c['card_cap_bg'] ?? ($c['card_bg'] ?? ($c['content_bg'] ?? $navbar));
        $headerLink = self::legible($primary, [$header], '#ffffff');
        // Styles whose primary colour can carry white text keep it at 4.5:1, resting and hovered.
        $buttonBg = self::legible($primary, ['#ffffff'], '#000000');
        $buttonHover = self::mix($buttonBg, '#000000', 10);
        $buttonRule = (self::contrast('#ffffff', $primary) ?? 0) >= 3.5
            ? ".button.button--primary:not(.is-disabled), a.button.button--primary,"
                . " .button.button--cta:not(.is-disabled), a.button.button--cta"
                . " { background: {$buttonBg}; color: #ffffff; }\n"
                . ".button.button--primary:not(.is-disabled):hover, a.button.button--primary:hover,"
                . " .button.button--cta:not(.is-disabled):hover, a.button.button--cta:hover"
                . " { background: {$buttonHover}; color: #ffffff; }"
            : '';
        // Text drawn on the accent colour itself (the current page number) in black or white,
        // whichever reads
        $onPrimary = (self::contrast('#ffffff', $primary) ?? 0) >= (self::contrast('#000000', $primary) ?? 0)
            ? '#ffffff'
            : '#000000';
        // Plain buttons (New posts) sit on the theme's box colour rather than on a parent style's
        // colours, which made them dark on dark on one forum and white on white on another
        $border = $c['border'] ?? '#444444';
        $buttonHoverBg = self::mix($header, $text, 10);
        // XenForo draws placeholders as the input's text at 40%, too faint on dark boxes
        $inputText = $c['input_color'] ?? $text;

        $less = <<<LESS
// Written by Troop Tracker's style builder; building again replaces it.
.p-staffBar { background: {$navbar}; color: {$text}; }
.p-staffBar-link, .p-staffBar .p-navgroup-link { color: {$text}; }
.p-nav .p-nav-list .p-navEl .p-navEl-link, .p-nav .p-navgroup-link { color: fade({$text}, 85%); }
.p-nav .p-nav-list .p-navEl .p-navEl-link:hover, .p-nav .p-nav-list .p-navEl.is-selected .p-navEl-link { color: {$text}; }
.p-nav .p-nav-list .p-navEl .p-navEl-splitTrigger { color: fade({$text}, 85%); }
.p-footer { background: {$navbar}; color: fade({$text}, 80%); }
.p-footer a, .p-footer-linkList a, .p-footer-copyright a, .p-footer .button { color: {$text}; }
.p-footer-copyright, .p-footer-debug { color: fade({$text}, 70%); }
.node:not(.node--unread) .node-icon i { color: fade({$text}, 55%); }
.button--plain, a.button--plain, .button--link, a.button--link { color: {$text}; }
.button:not(.button--primary):not(.button--cta):not(.button--plain):not(.button--link), a.button:not(.button--primary):not(.button--cta):not(.button--plain):not(.button--link) { background: {$header}; color: {$text}; border-color: {$border}; }
.button:not(.button--primary):not(.button--cta):not(.button--plain):not(.button--link):hover, a.button:not(.button--primary):not(.button--cta):not(.button--plain):not(.button--link):hover { background: {$buttonHoverBg}; color: {$text}; }
.p-nav .p-nav-inner .p-nav-menuTrigger, .p-nav .p-nav-menuTrigger { color: {$text}; }
.offCanvasMenu--nav .offCanvasMenu-header { background: {$navbar}; color: {$text}; }
.offCanvasMenu--nav .offCanvasMenu-content { color: fade({$text}, 85%); }
.offCanvasMenu--nav .offCanvasMenu-linkHolder:hover { color: {$text}; }
.offCanvasMenu--nav .offCanvasMenu-installBanner { color: {$text}; }
.bbWrapper a, .bbWrapper a.link { color: {$link}; }
.block-tabHeader .tabs-tab, .tabs--standalone .tabs-tab { color: fade({$text}, 80%); }
.block-tabHeader .tabs-tab.is-active, .tabs--standalone .tabs-tab.is-active { color: {$link}; border-color: {$link}; }
.block-tabHeader .tabs-tab:not(.is-readonly):hover, .tabs--standalone .tabs-tab:not(.is-readonly):hover { color: {$text}; background: fade({$text}, 10%); }
.block-filterBar .filterBar-filterToggle:hover, .block-filterBar .filterBar-menuTrigger:hover { color: {$text}; background: fade({$text}, 10%); }
.block-header { background: {$header}; color: {$text}; }
.block-header a, .block-header a:hover { color: {$headerLink}; }
.block-filterBar { background: {$header}; color: {$text}; }
.block-filterBar a, .block-filterBar .filterBar-menuTrigger, .block-filterBar .filterBar-filterToggle { color: {$headerLink}; }
.pageNav-page.pageNav-page--current, .pageNav-page.pageNav-page--current a { background: {$primary}; color: {$onPrimary}; }
.fr-toolbar .fr-command.fr-btn, .fr-toolbar .fr-command.fr-btn i, .fr-toolbar .fr-command.fr-btn svg { color: {$text}; fill: {$text}; }
.fr-toolbar .fr-command.fr-btn.fr-disabled { color: fade({$text}, 40%); }
.input::placeholder, .fr-box .fr-placeholder { color: fade({$inputText}, 65%); }
.notice.notice--accent, .notice.notice--accent a { color: {$text}; }
{$buttonRule}
LESS;

        $template = \XF::finder('XF:Template')
            ->where(['style_id' => $style->style_id, 'type' => 'public', 'title' => 'extra.less'])
            ->fetchOne();

        if (!$template) {
            /** @var \XF\Entity\Template $template */
            $template = \XF::em()->create('XF:Template');
            $template->style_id = $style->style_id;
            $template->type = 'public';
            $template->title = 'extra.less';
        }

        // Built on the extra.less the style would otherwise inherit, so a garrison's own CSS in
        // the parent style still applies, and marked with its version so XenForo doesn't list
        // the style's copy as outdated
        $inherited = $this->inheritedExtraLess($style);
        $base = $inherited ? trim((string) $inherited->template) : '';

        $template->template = $base === '' ? $less : $base . "\n\n" . $less;
        $template->addon_id = $inherited ? $inherited->addon_id : 'XF';
        $template->version_id = $inherited ? $inherited->version_id : 0;
        $template->version_string = $inherited ? $inherited->version_string : '';
        $template->last_edit_date = \XF::$time;
        $template->save();
    }

    /**
     * The nearest parent style's extra.less, or the master one.
     */
    private function inheritedExtraLess(\XF\Entity\Style $style): ?\XF\Entity\Template
    {
        $seen = [];
        $parentId = (int) $style->parent_id;

        while ($parentId > 0 && !isset($seen[$parentId])) {
            $seen[$parentId] = true;
            $template = \XF::finder('XF:Template')
                ->where(['style_id' => $parentId, 'type' => 'public', 'title' => 'extra.less'])
                ->fetchOne();

            if ($template) {
                return $template;
            }

            $parent = \XF::em()->find('XF:Style', $parentId);
            $parentId = $parent ? (int) $parent->parent_id : 0;
        }

        return \XF::finder('XF:Template')
            ->where(['style_id' => 0, 'type' => 'public', 'title' => 'extra.less'])
            ->fetchOne();
    }

    /**
     * The colour, or the fallback when it is too dark or light to read on the background
     * (a contrast ratio under 3, WCAG's minimum for large text and UI parts). The Sith theme's
     * success colour is a dark red, which vanished on its dark red page.
     */
    public static function readable(string $color, string $background, string $fallback): string
    {
        $ratio = self::contrast($color, $background);

        return $ratio === null || $ratio >= 3 ? $color : $fallback;
    }

    /**
     * A colour that reads at 4.5:1 on each box and on its own 15% tint of it (badges and pills
     * are drawn as the colour on a faint wash of itself).
     *
     * @param array<int, string> $boxes
     */
    public static function onBoxes(string $color, array $boxes): string
    {
        $backgrounds = $boxes;
        foreach ($boxes as $box) {
            $backgrounds[] = self::mix($box, $color, 15);
        }

        return self::legible($color, array_values(array_unique($backgrounds)), '#ffffff');
    }

    /**
     * Moves a colour towards white (or black) until it reads at the given contrast on every
     * background, so a hover colour that is darker than its link can't sink into the page.
     *
     * @param array<int, string> $backgrounds
     */
    public static function legible(string $color, array $backgrounds, string $towards, float $min = 4.5): string
    {
        $current = $color;

        for ($step = 0; $step <= 20; $step++) {
            $ratios = array_map(fn (string $bg): ?float => self::contrast($current, $bg), $backgrounds);

            if (in_array(null, $ratios, true) || min($ratios) >= $min) {
                return $current;
            }

            $current = self::mix($color, $towards, ($step + 1) * 5);
        }

        return $towards;
    }

    public static function contrast(string $a, string $b): ?float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        if ($la === null || $lb === null) {
            return null;
        }

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    private static function luminance(string $hex): ?float
    {
        $rgb = self::rgb($hex);

        if ($rgb === null) {
            return null;
        }

        $channels = array_map(function (int $c): float {
            $v = $c / 255;

            return $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
        }, $rgb);

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }

    /**
     * @return array<int, int>|null
     */
    private static function rgb(string $hex): ?array
    {
        if (!preg_match('/^#?([0-9a-f]{6}|[0-9a-f]{3})$/i', trim($hex), $m)) {
            return null;
        }

        $h = strlen($m[1]) === 3 ? preg_replace('/(.)/', '$1$1', $m[1]) : $m[1];

        return array_map('hexdec', str_split($h, 2));
    }

    private static function mix(string $color, string $towards, int $percent): string
    {
        $a = self::rgb($color);
        $b = self::rgb($towards);

        if ($a === null || $b === null) {
            return $color;
        }

        $out = '#';
        foreach ([0, 1, 2] as $i) {
            $out .= sprintf('%02x', (int) round($a[$i] + ($b[$i] - $a[$i]) * $percent / 100));
        }

        return $out;
    }

    private function rebuildPropertyMap(): void
    {
        /** @var \XF\Service\StyleProperty\RebuildService $rebuild */
        $rebuild = \XF::service('XF:StyleProperty\Rebuild');
        $rebuild->rebuildFullPropertyMap();
        $rebuild->rebuildPropertyStyleCache();
    }

    /**
     * XenForo 2.3 stores colour properties per style variation, as ['default' => value].
     * A plain string there is saved as empty, so wrap it for properties that have variations.
     *
     * @param array<string, string> $values
     * @return array<string, mixed>
     */
    private function withVariations(\XF\Entity\Style $style, array $values): array
    {
        $properties = \XF::finder('XF:StyleProperty')
            ->where('property_name', array_keys($values))
            ->where('style_id', 0)
            ->fetch();

        foreach ($properties as $property) {
            $name = $property->property_name;

            if ($property->isValidColumn('has_variations') && $property->has_variations && is_string($values[$name])) {
                $values[$name] = ['default' => $values[$name]];
            }
        }

        return $values;
    }

    /**
     * XenForo style properties from the tracker's colours. Properties a XenForo version lacks
     * are skipped by XenForo itself.
     *
     * @param array<string, string> $c
     * @return array<string, string>
     */
    private function properties(array $c): array
    {
        $get = fn (string $key, string $fallback): string => $c[$key] ?? $fallback;

        $primary = $get('primary', '#2577b1');
        $body = $get('body_bg', '#101010');
        $text = $get('body_color', '#ffffff');
        $border = $get('border', '#444444');
        $navbar = $get('navbar_bg', $body);
        $content = $get('content_bg', $body);
        $card = $get('card_bg', $content);
        $cardCap = $get('card_cap_bg', $card);
        $surfaces = array_values(array_unique([$body, $content, $card, $cardCap, $navbar]));
        // Links also colour badges and pills drawn on a wash of the link colour
        $link = self::onBoxes($primary, $surfaces);
        $linkHover = self::onBoxes($get('primary_hover', $primary), $surfaces);

        return [
            'styleType' => 'dark',
            'paletteColor1' => $cardCap,
            'paletteColor2' => $card,
            'paletteColor3' => $primary,
            'paletteColor4' => $cardCap,
            'paletteColor5' => $navbar,
            'paletteAccent1' => $primary,
            'paletteAccent2' => $primary,
            'paletteAccent3' => $get('primary_hover', $primary),
            'paletteNeutral1' => $body,
            'paletteNeutral2' => $border,
            'paletteNeutral3' => $text,
            'pageBg' => $body,
            'contentBg' => $content,
            'contentAltBg' => $card,
            'contentHighlightBg' => $get('input_bg', $cardCap),
            'contentAccentBg' => $cardCap,
            'textColor' => $text,
            'textColorDimmed' => "fade($text, 80%)",
            'textColorMuted' => "fade($text, 70%)",
            'textColorEmphasized' => $get('heading_color', $text),
            'textColorAttention' => $get('warning', '#f1c40f'),
            'linkColor' => $link,
            'linkHoverColor' => $linkHover,
            'borderColor' => $border,
            'borderColorFaint' => "fade($border, 40%)",
            'borderColorLight' => "fade($border, 60%)",
            'borderColorHeavy' => $border,
            'borderColorAttention' => $primary,
            // 4.5:1 on the boxes the status pills sit on, pill tint included
            'successColor' => self::onBoxes(self::readable($get('success', '#2ecc71'), $content, '#2ecc71'), [$content, $card, $cardCap]),
            'errorColor' => $get('danger', '#e74c3c'),
            'warningColor' => $get('warning', '#f1c40f'),
        ];
    }
}
