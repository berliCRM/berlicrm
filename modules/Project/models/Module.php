<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 * ************************************************************************************/

/** Project navigation including the editable planning view. @package berliCRM.Project */
class Project_Module_Model extends Vtiger_Module_Model {

	/**
	 * Preserve project shortcuts and expose the planner to users with read access.
	 * @param array $linkParams Current sidebar context.
	 * @return array Sidebar link models grouped by type.
	 */
	public function getSideBarLinks($linkParams) {
		$linkTypes = array('SIDEBARLINK', 'SIDEBARWIDGET');
		$links = parent::getSideBarLinks($linkParams);

		$quickLinks = array(
			array(
				'linktype' => 'SIDEBARLINK',
				'linklabel' => 'LBL_TASKS_LIST',
				'linkurl' => $this->getTasksListUrl(),
				'linkicon' => '',
			),
		);

		if(vtlib_isModuleActive('ProjectMilestone') === true) {
			$quickLinks[] = array(
					'linktype' => 'SIDEBARLINK',
					'linklabel' => 'LBL_MILESTONES_LIST',
					'linkurl' => $this->getMilestonesListUrl(),
					'linkicon' => '',
					);
			}
		if (Users_Privileges_Model::isPermitted('Project', 'DetailView')) {
			$quickLinks[] = array(
				'linktype' => 'SIDEBARLINK',
				'linklabel' => vtranslate('LBL_GANTT_TITLE', 'Project'),
				'linkurl' => 'index.php?module=Project&view=Gantt',
				'linkicon' => '',
			);
		}
		foreach($quickLinks as $quickLink) {
			$links['SIDEBARLINK'][] = Vtiger_Link_Model::getInstanceFromValues($quickLink);
		}

		return $links;
	}

	/** @return string Native project task list URL. */
	public function getTasksListUrl() {
		$taskModel = Vtiger_Module_Model::getInstance('ProjectTask');
		return $taskModel->getListViewUrl();
	}
    /** @return string Native milestone list URL. */
    public function getMilestonesListUrl() {
		$milestoneModel = Vtiger_Module_Model::getInstance('ProjectMilestone');
		return $milestoneModel->getListViewUrl();
	}
}
