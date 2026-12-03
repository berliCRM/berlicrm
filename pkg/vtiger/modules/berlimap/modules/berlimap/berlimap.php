<?php
/**
 * Registers the native berlimap Module Manager lifecycle.
 * @package berlimap
 */
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/

include_once 'modules/Vtiger/CRMEntity.php';

/** Integrates the map extension with the native CRM module lifecycle. */
class berlimap extends Vtiger_CRMEntity {

	/**
	* Invoked when special actions are performed on the module.
	* @param string $moduleName Module name
	* @param string $eventType Module Manager lifecycle event.
	* @return void
	*/
	function vtlib_handler($moduleName, $eventType) {
		global $adb;
 		if($eventType == 'module.postinstall') {
			// TODO Handle actions after this module is installed.
		} 
		else if($eventType == 'module.disabled') {
			// TODO Handle actions before this module is being uninstalled.
		} 
		else if($eventType == 'module.preuninstall') {
			// TODO Handle actions when this module is about to be deleted.
		} 
		else if($eventType == 'module.preupdate') {
			// TODO Handle actions before this module is updated.
		} 
		else if($eventType == 'module.postupdate') {
			// TODO Handle actions after this module is updated.
		}
 	}
}