<?php

/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is: vtiger CRM Open Source
 * All Rights Reserved.
 ************************************************************************************/

/**
 * Additional recipients for cron error and timeout notifications.
 *
 * The active administrator is always notified. Optional additional recipients
 * can be saved in Cron settings or added here as email address array entries.
 * Leave this array empty when no recipients are configured through this file.
 */
return array(
	'error_notification_recipients' => array(),
);
