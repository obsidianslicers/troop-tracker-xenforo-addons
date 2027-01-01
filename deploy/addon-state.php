<?php

declare(strict_types=1);

// Prints what XenForo needs to do with the add-on files now in place:
// install, upgrade or rebuild. Fails when the files are older than what is installed.
// Usage: php addon-state.php <forum dir> <add-on id>

if ($argc !== 3) {
    fwrite(STDERR, "Usage: php addon-state.php <forum dir> <add-on id>\n");
    exit(2);
}

[, $forum_dir, $addon_id] = $argv;

require $forum_dir . '/src/XF.php';

\XF::start($forum_dir);
$app = \XF::setupApp('XF\Cli\App');

$addon = $app->addOnManager()->getById($addon_id);

if (!$addon) {
    fwrite(STDERR, "XenForo can't find the add-on $addon_id in src/addons.\n");
    exit(1);
}

if (!$addon->isInstalled()) {
    echo 'install';
} elseif ($addon->canUpgrade()) {
    echo 'upgrade';
} elseif ($addon->canRebuild()) {
    echo 'rebuild';
} else {
    fwrite(
        STDERR,
        "The add-on files are older than the installed version; bump version_id in addon.json.\n"
    );
    exit(1);
}
