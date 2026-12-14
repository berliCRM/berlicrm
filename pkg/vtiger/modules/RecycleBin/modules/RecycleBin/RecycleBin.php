<?php
/**
 * Registers the RecycleBin module lifecycle hooks.
 * @package RecycleBin
 */
/*+********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *******************************************************************************/
 
/** Registers the RecycleBin module lifecycle hooks. */
class RecycleBin {
 	
    /**
     * Register the standard module and tracking integration after installation.
     *
     * @param string $moduleName Installed module name.
     * @param string $eventType Native vtlib lifecycle event name.
     * @return void
     */
 	function vtlib_handler($moduleName, $eventType) {
 					
		require_once('include/utils/utils.php');			
		global $adb;
 		
 		if($eventType == 'module.postinstall') {			
			// Mark the module as Standard module
			$adb->pquery('UPDATE vtiger_tab SET customized=0 WHERE name=?', array($moduleName));

            // enable ModTracker
            $recycleBinModule  = Vtiger_Module::getInstance('RecycleBin');
            require_once('modules/ModTracker/ModTracker.php'); 
            ModTracker::enableTrackingForModule($recycleBinModule->id);

		} else if($eventType == 'module.disabled') {
		// TODO Handle actions when this module is disabled.
		} else if($eventType == 'module.enabled') {
		// TODO Handle actions when this module is enabled.
		} else if($eventType == 'module.preuninstall') {
		// TODO Handle actions when this module is about to be deleted.
		} else if($eventType == 'module.preupdate') {
		// TODO Handle actions before this module is updated.
		} else if($eventType == 'module.postupdate') {
		// TODO Handle actions after this module is updated.
		}
 	}
}
?>
