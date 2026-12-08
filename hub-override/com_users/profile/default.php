<?php
/**
 * Template override for Joomla's profile page (installed by automation/deploy_walkdesk.sh).
 * Super Users go straight to the Walk Desk "My page". Add ?wd=0 to see Joomla's standard profile page.
 * Everyone else sees the standard page, unchanged.
 */
\defined('_JEXEC') or die;

use Joomla\CMS\Factory;

$wdApp  = Factory::getApplication();
$wdUser = $wdApp->getIdentity();

if ($wdUser && !$wdUser->guest && $wdUser->authorise('core.admin') && $wdApp->getInput()->getCmd('wd') !== '0') {
    $wdApp->redirect('/walk-desk/');
}

require JPATH_ROOT . '/components/com_users/tmpl/profile/default.php';
