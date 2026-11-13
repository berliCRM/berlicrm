<?php

require_once dirname(__DIR__, 2) . '/include/utils/UpdatePage.php';

$outcome = isset($_GET['outcome']) && $_GET['outcome'] === 'error' ? 'error' : 'success';
$statuses = $outcome === 'error'
    ? array(
        array('title' => 'Composer dependencies', 'state' => 'error', 'message' => 'Dependency installation failed before database changes were made.'),
        array('title' => 'PBXManager cleanup', 'state' => 'pending', 'message' => 'Cleanup was not started.'),
        array('title' => 'CRM update', 'state' => 'skipped', 'message' => 'CRM changes were not started.'),
    )
    : array(
        array('title' => 'Composer dependencies', 'state' => 'success', 'message' => 'Dependencies installed with php composer.phar.'),
        array('title' => 'PBXManager cleanup', 'state' => 'success', 'message' => 'PBXManager cleanup completed.'),
        array('title' => 'CRM update', 'state' => 'success', 'message' => 'Database, module, and integration updates completed.'),
    );

BerliCRM_Update_Page::render(
    'berlicrm-1.1.2',
    'berlicrm-1.1.3',
    $statuses,
    "Composer version 2.x\nUpdater maintenance preview\nNo database changes were executed.",
    $outcome === 'error' ? 'Composer dependencies could not be installed.' : 'berliCRM was updated successfully.',
    $outcome
);
