<?php
/**
 * Supplies recycle-bin links, restore/delete operations and deletion logging.
 * @package RecycleBin
 */
/* +***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 * *********************************************************************************** */

/** Supplies recycle-bin links, restore/delete operations and deletion logging. */
require_once __DIR__.'/Search.php';
class RecycleBin_Module_Model extends Vtiger_Module_Model {
	
    /** @var string|false Relative CSV audit-log path, or false to disable deletion logging. */
    public $deletionLogFile = "logs/deletions.csv";

    /**
     * Return the default list URL for the RecycleBin module.
     *
     * @return string Relative CRM URL.
     */
	public function getDefaultUrl() {
		return 'index.php?module='.$this->get('name').'&view='.$this->getListViewName();
	}
	
    /**
     * Offer the global empty-bin action only to administrators.
     *
     * @return array<string,array<int,Vtiger_Link_Model>> Native list action groups.
     */
	public function getListViewLinks() {
		$currentUserModel = Users_Record_Model::getCurrentUserModel();
		$privileges = Users_Privileges_Model::getCurrentUserPrivilegesModel();
		$basicLinks = array();
		$links = array('LISTVIEWBASIC'=>array());
		if($currentUserModel->isAdminUser()) {
			$basicLinks = array(
					array(
						'linktype' => 'LISTVIEWBASIC',
						'linklabel' => 'LBL_EMPTY_RECYCLEBIN',
						'linkurl' => 'javascript:RecycleBin_List_Js.emptyRecycleBin("index.php?module='.$this->get('name').'&action=RecycleBinAjax")',
						'linkicon' => ''
					)
				);
		} 

		foreach($basicLinks as $basicLink) {
			$links['LISTVIEWBASIC'][] = Vtiger_Link_Model::getInstanceFromValues($basicLink);
		}

		return $links;
	}

    /**
     * Offer restoration and, for administrators, permanent deletion.
     *
     * The view additionally checks the selected source module's Delete permission.
     *
     * @return Vtiger_Link_Model[] Native bulk-action links.
     */
	public function getListViewMassActions() {
		$currentUserModel = Users_Privileges_Model::getCurrentUserPrivilegesModel();

		$massActionLinks = array();
		if($currentUserModel->isAdminUser()) {
			$massActionLinks[] = array(
					'linktype' => 'LISTVIEWMASSACTION',
					'linklabel' => 'LBL_DELETE',
					'linkurl' => 'javascript:RecycleBin_List_Js.deleteRecords("index.php?module='.$this->get('name').'&action=RecycleBinAjax")',
					'linkicon' => ''
			);
		}

			$massActionLinks[] = array(
					'linktype' => 'LISTVIEWMASSACTION',
					'linklabel' => 'LBL_RESTORE',
					'linkurl' => 'javascript:RecycleBin_List_Js.restoreRecords("index.php?module='.$this->get('name').'&action=RecycleBinAjax")',
					'linkicon' => ''
			);
		

		foreach($massActionLinks as $massActionLink) {
			$links[] = Vtiger_Link_Model::getInstanceFromValues($massActionLink);
		}
		
		return $links;
	}

    /**
     * Combine registered sidebar links with the recycle-bin list shortcut.
     *
     * @param array<string,mixed> $linkParams Native module/view context.
     * @return array<string,array> Sidebar link groups.
     */
	public function getSideBarLinks($linkParams) {
		$linkTypes = array('SIDEBARLINK', 'SIDEBARWIDGET');
		$links = Vtiger_Link_Model::getAllByType($this->getId(), $linkTypes, $linkParams);

		$quickLinks = array(
			array(
				'linktype' => 'SIDEBARLINK',
				'linklabel' => 'LBL_RECORDS_LIST',
				'linkurl' => $this->getDefaultUrl(),
				'linkicon' => '',
			),
		);
		foreach($quickLinks as $quickLink) {
			$links['SIDEBARLINK'][] = Vtiger_Link_Model::getInstanceFromValues($quickLink);
		}
		return $links;
	}
	
    /**
     * Return active supported entity modules with current module and DetailView access.
     *
     * @return Vtiger_Module_Model[] Authorized source module models with their native keys.
     */
	public function getAllModuleList(){
		$moduleModels = parent::getEntityModules();
		$restrictedModules = array('Emails', 'Events', 'ProjectMilestone', 'ModComments', 'Rss', 'Portal', 'Integration', 'PBXManager', 'Dashboard', 'Home');
		$privileges = Users_Privileges_Model::getCurrentUserPrivilegesModel();
		foreach($moduleModels as $key => $moduleModel){
			if(in_array($moduleModel->getName(),$restrictedModules) || $moduleModel->get('isentitytype') != 1 || !$moduleModel->isActive()
                    || !$privileges->hasModulePermission($moduleModel->getId()) || !$privileges->hasModuleActionPermission($moduleModel->getId(), 'DetailView')){
				unset($moduleModels[$key]);
			}
		}
		return $moduleModels;
	}
	
    /**
     * Delete a snapshot of all currently deleted CRM IDs as an administrator.
     *
     * The operation is global and ignores module/search filters. Each batch
     * revalidates deletion state before attachment cleanup and audit logging;
     * a failure may follow already completed batches.
     *
     * @return bool True after the selected batches have been processed.
     * @throws AppException If the current user or selection is not permitted.
     */
	public function emptyRecycleBin(){
		RecycleBin_Search_Model::assertAdmin();
		$db = PearDatabase::getInstance(); 
		$getIdsQuery='SELECT crmid from vtiger_crmentity WHERE deleted=?';
		$resultIds=$db->pquery($getIdsQuery,array(1));
		$recordIds=array();
		if($db->num_rows($resultIds)){
			for($i=0;$i<$db->num_rows($resultIds);$i++){
				$recordIds[$i]=$db->query_result($resultIds,$i,'crmid');
			}
		}

		$chunkedRecordIds= array_chunk($recordIds, 500);
		foreach($chunkedRecordIds as $singleChunk) {
			$this->deleteRecords($singleChunk);
		}
		
		return true;
	}
	
    /**
     * Permanently delete administrator-authorized IDs after checking they are still deleted.
     *
     * Active or missing IDs are rejected before attachment cleanup. The caller
     * must already have validated source-module scope and the filtered selection.
     *
     * @param int[] $recordIds Validated CRM IDs to delete, processed in batches of 500.
     * @return void
     * @throws AppException If the current user or selection is not permitted.
     */
	public function deleteRecords($recordIds){
	    RecycleBin_Search_Model::assertAdmin();
	    $recordIds = RecycleBin_Search_Model::ids($recordIds);
	    if (!$recordIds) { return; }
	    $db = PearDatabase::getInstance(); 
	    $check = $db->pquery('SELECT crmid FROM vtiger_crmentity WHERE deleted = 1 AND crmid IN ('.generateQuestionMarks($recordIds).')', $recordIds);
	    if (!$check || $db->num_rows($check) !== count($recordIds)) { RecycleBin_Search_Model::denied(); }
		
		// chunk over all given id's, so that the SQL statement does not get too long ...
		$chunkedRecordIds= array_chunk($recordIds, 500);

		foreach($chunkedRecordIds as $singleChunk) {

			// Delete entries of attachments from vtiger_attachments and vtiger_seattachmentsrel
			$this->deleteFiles($singleChunk);
			$this->logDeletions($singleChunk);

			//Delete the records in vtiger crmentity and relatedlists.
			$query = 'DELETE FROM vtiger_crmentity WHERE deleted = ? and crmid in('.generateQuestionMarks($singleChunk).')';
			$db->pquery($query, array(1, $singleChunk));

			$query = 'DELETE FROM vtiger_relatedlists_rb WHERE entityid in('.generateQuestionMarks($singleChunk).')';
			$db->pquery($query, array($singleChunk));
		}
	}

    /**
     * Remove attachment files and attachment relations for the supplied CRM IDs.
     *
     * This low-level helper does not authorize requests. Callers must validate
     * administrator access and deletion state before invoking it.
     *
     * @param int[] $recordIds Previously authorized deleted-record IDs.
     * @return void
     */
	public function deleteFiles($recordIds){
		$db = PearDatabase::getInstance(); 
		$getAttachmentsIdQuery='SELECT * FROM vtiger_seattachmentsrel WHERE crmid in('.generateQuestionMarks($recordIds).')';
		$result=$db->pquery($getAttachmentsIdQuery,array($recordIds));
		$attachmentsIds=array();
		if($db->num_rows($result)){
			for($i=0;$i<($db->num_rows($result));$i++){
			$attachmentsIds[$i]=$db->query_result($result,$i,'attachmentsid');
			}
		}
		if(!empty($attachmentsIds)) {
			$deleteRelQuery='DELETE FROM vtiger_seattachmentsrel WHERE crmid in('.generateQuestionMarks($recordIds).')';
			$db->pquery($deleteRelQuery,array($recordIds));
			$attachmentsLocation=array();
			$getPathQuery='SELECT * FROM vtiger_attachments WHERE attachmentsid in ('.generateQuestionMarks($attachmentsIds).')';
			$pathResult=$db->pquery($getPathQuery,array($attachmentsIds));
			if($db->num_rows($pathResult)){
				for($i=0;$i<($db->num_rows($pathResult));$i++){
					$attachmentsLocation[$i]=$db->query_result($pathResult,$i,'path');
					$attachmentName=$db->query_result($pathResult,$i,'name');
					$attachmentId=$db->query_result($pathResult,$i,'attachmentsid');
					$fileName=$attachmentsLocation[$i].$attachmentId.'_'.$attachmentName;
					if(file_exists($fileName)){
							chmod($fileName,0750);
							unlink($fileName);
					}
				}
			}
			$deleteAttachmentQuery='DELETE FROM vtiger_attachments WHERE attachmentsid in ('.generateQuestionMarks($attachmentsIds).')';
			$db->pquery($deleteAttachmentQuery,array($attachmentsIds));
		}
	}

    /**
     * Restore source-module IDs already authorized by the request action.
     *
     * @param string $sourceModule Authorized source module name.
     * @param int[] $recordIds IDs validated against current filters and access controls.
     * @return void
     */
	public function restore($sourceModule, $recordIds){
		$focus = CRMEntity::getInstance($sourceModule);
		for($i=0;$i<count($recordIds);$i++) {
			if(!empty($recordIds[$i])) {
				$focus->restore($sourceModule, $recordIds[$i]);
			}
		}
	}
        
    /**
     * Return the legacy unfiltered count of deleted CRM records.
     *
     * This is a global administrative helper, not a permission-filtered count.
     * The current list uses its filtered count and hasDeletedRecords() instead.
     *
     * @return int|string Database count scalar.
     */
    public function getDeletedRecordsTotalCount() {  
        $db = PearDatabase::getInstance();  
        $totalCount = $db->pquery('select count(*) as count from vtiger_crmentity where deleted=1',array());  
        return $db->query_result($totalCount, 0, 'count');  
    }

    /**
     * Check whether the administrator's global empty-bin button has any work.
     *
     * Uses a one-row existence query; non-administrators receive false without
     * a global database read.
     *
     * @return bool Whether a deleted CRM record exists for the global action.
     */
    public function hasDeletedRecords() {
        if (!Users_Record_Model::getCurrentUserModel()->isAdminUser()) { return false; }
        $db=PearDatabase::getInstance();
        $result=$db->pquery('SELECT crmid FROM vtiger_crmentity WHERE deleted = 1 LIMIT 1',array());
        return $result && $db->num_rows($result)>0;
    }
    
    /**
     * Append the timestamp, current user and permanently deleted IDs to the configured CSV.
     *
     * Logging is skipped when deletionLogFile is false. This helper records IDs,
     * not record content, and assumes its caller has authorized the deletion.
     *
     * @param int[] $recordIds Authorized permanently deleted-record IDs.
     * @return void
     */
    private function logDeletions($recordIds) {
        if ($this->deletionLogFile !== false) {
            global $current_user;
            if (!file_exists($this->deletionLogFile)) {
                // create file and write csv header
                file_put_contents($this->deletionLogFile,"crmid;deletiondate;deletedbyuserid");
            }
            $handle = fopen($this->deletionLogFile,"a");
            foreach ($recordIds as $recordId) {
                fwrite($handle,"\n$recordId;");
                fwrite($handle,date("c;")); // datetime in ISO 8601
                fwrite($handle,$current_user->id);
            }
            fclose($handle);
        }
    }
}
