<?php
/**
 * Keeps picklist references in filters and workflow task objects synchronized after rename or deletion.
 *
 * @package berliCRM.Picklist
 */

/** Updates dependent settings using PHP 8-compatible object and JSON access. */
class PickListHandler extends VTEventHandler {

	/**
	 * Dispatch a picklist rename or deletion to its dependent configuration updates.
	 *
	 * @param string $eventName Picklist event name.
	 * @param array $entityData Field, module and replacement values supplied by the picklist model.
	 * @return void
	 */
	function handleEvent($eventName, $entityData) {
		global $adb;

		if($eventName == 'vtiger.picklist.afterrename') {
			$this->operationsAfterPicklistRename($entityData);
		} elseif($eventName == 'vtiger.picklist.afterdelete') {
			$this->operationsAfterPicklistDelete($entityData);
		}
	}
	
	/**
	 * Function to perform operation after picklist rename
	 * @param array $entityData Field, module and old/new or deleted/replacement values.
	 * @return void
	 */
	function operationsAfterPicklistRename($entityData) {
		
		$db = PearDatabase::getInstance();
		$pickListFieldName = $entityData['fieldname']; 
		$oldValue = $entityData['oldvalue'];
		$newValue = $entityData['newvalue'];
		$moduleName = $entityData['module'];
		
		$moduleModel = Vtiger_Module_Model::getInstance($moduleName);
		$tabId = $moduleModel->getId();
		//update picklist dependency values 
		$query = "SELECT id,targetvalues FROM vtiger_picklist_dependency where targetfield=? and tabid=?";
		$result = $db->pquery($query, array($pickListFieldName, $tabId));
		$num_rows = $db->num_rows($result);
		for($i = 0; $i < $num_rows; $i++) {
			$row = $db->query_result_rowdata($result, $i);
			$value = decode_html($row['targetvalues']);
			$explodedValueArray = json_decode($value);
			$arrayKey = array_search($oldValue, $explodedValueArray);
			if($arrayKey !== false){
				$explodedValueArray[$arrayKey] = $newValue;
			}
			$value = json_encode($explodedValueArray);
			$query = 'UPDATE vtiger_picklist_dependency SET targetvalues=? where id=? AND tabid=?';
			$db->pquery($query, array($value, $row['id'], $tabId));
		}
		$fieldModel = Vtiger_Field_Model::getInstance($pickListFieldName, $moduleModel);
		$advFiltercolumnName = $fieldModel->getCustomViewColumnName();
		$reportFilterColumnName = $fieldModel->getReportFilterColumnName();
		
		//update advancefilter values
		$query= 'SELECT cvid,value,columnindex,groupid FROM vtiger_cvadvfilter where columnname=?';
		$result = $db->pquery($query, array($advFiltercolumnName));
		$num_rows = $db->num_rows($result);
		for ($i = 0; $i < $num_rows; $i++) {
			$row = $db->query_result_rowdata($result, $i);
			$value = $row['value'];
			$explodedValueArray = explode(',', $value);
			$arrayKey = array_search($oldValue, $explodedValueArray);
			if($arrayKey !== false){
				$explodedValueArray[$arrayKey] = $newValue;
			}
			$value = implode(',', $explodedValueArray);
			$query = 'UPDATE vtiger_cvadvfilter SET value=? where columnname=? and cvid=? and columnindex=? and groupid=?';
			$db->pquery($query, array($value, $advFiltercolumnName, $row['cvid'], $row['columnindex'], $row['groupid']));
		}
		
		//update reportsFilter values
		$query= 'SELECT queryid,value,columnindex,groupid FROM vtiger_relcriteria where columnname=?';
		$result = $db->pquery($query, array($reportFilterColumnName));
		$num_rows = $db->num_rows($result);
		for ($i = 0; $i < $num_rows; $i++) {
			$row = $db->query_result_rowdata($result, $i);
			$value = $row['value'];
			$explodedValueArray = explode(',', $value);
			$arrayKey = array_search($oldValue, $explodedValueArray);
			if($arrayKey !== false){
				$explodedValueArray[$arrayKey] = $newValue;
			}
			$value = implode(',', $explodedValueArray);
			$query = 'UPDATE vtiger_relcriteria SET value=? where columnname=? and queryid=? and columnindex=? and groupid=?';
			$db->pquery($query, array($value, $reportFilterColumnName, $row['queryid'], $row['columnindex'], $row['groupid']));
		}
		
		//update Workflows values
		$query= 'SELECT workflow_id,test FROM com_vtiger_workflows where module_name=? AND test != "" AND test IS NOT NULL AND test !="null" AND test LIKE ?';
		$result = $db->pquery($query, array($moduleName, '%' . $oldValue . '%'));
		$num_rows = $db->num_rows($result);
		for($i = 0;$i < $num_rows; $i++) {
			$row = $db->query_result_rowdata($result, $i);
			$condition = decode_html($row['test']);
			$decodedArrayConditions = json_decode($condition, true);
			if(!empty($decodedArrayConditions)){
				foreach($decodedArrayConditions as $key=>$condition) {
					if($condition['fieldname'] == $pickListFieldName){
						$value = $condition['value'];
						$explodedValueArray = explode(',', $value);
						$arrayKey = array_search($oldValue, $explodedValueArray);
						if ($arrayKey !== false) {
							$explodedValueArray[$arrayKey] = $newValue;
						}
						$value = implode(',', $explodedValueArray);
						$condition['value'] = $value;
					}
					$decodedArrayConditions[$key] = $condition;
				}
				$condtion = json_encode($decodedArrayConditions);
				$query= 'UPDATE com_vtiger_workflows SET test=? where workflow_id=?';
				$db->pquery($query, array($condtion, $row['workflow_id']));
			}
		}
		
		//update workflow task
		$query = 'SELECT task,task_id,workflow_id FROM com_vtiger_workflowtasks where task LIKE ?';
		$result = $db->pquery($query, array('%' . $oldValue . '%'));
		$num_rows = $db->num_rows($result);
		
		for ($i = 0; $i < $num_rows; $i++) {
			$row = $db->raw_query_result_rowdata($result, $i);
			$task = $row['task'];
			$taskComponents = explode(':', $task);
			$classNameWithDoubleQuotes = $taskComponents[2];
			$className = str_replace('"', '', $classNameWithDoubleQuotes);
			require_once("modules/com_vtiger_workflow/VTTaskManager.inc");
			require_once 'modules/com_vtiger_workflow/tasks/'.$className.'.inc';
			$unserializeTask = unserialize($task);
			$taskProperties = is_object($unserializeTask) ? get_object_vars($unserializeTask) : array();
			$taskFieldName = $pickListFieldName;
			if(array_key_exists("field_value_mapping",$taskProperties)) {
				$fieldMapping = json_decode($unserializeTask->field_value_mapping, true);
				if (!empty($fieldMapping)) {
					foreach ($fieldMapping as $key => $condition) {
						if ($condition['fieldname'] == $pickListFieldName) {
							$value = $condition['value'];
							$explodedValueArray = explode(',', $value);
							$arrayKey = array_search($oldValue, $explodedValueArray);
							if ($arrayKey !== false) {
								$explodedValueArray[$arrayKey] = $newValue;
							}
							$value = implode(',', $explodedValueArray);
							$condition['value'] = $value;
						}
						$fieldMapping[$key] = $condition;
					}
					$updatedTask = json_encode($fieldMapping);
					$unserializeTask->field_value_mapping = $updatedTask;
					$serializeTask = serialize($unserializeTask);
					$query = 'UPDATE com_vtiger_workflowtasks SET task=? where workflow_id=? AND task_id=?';
					$db->pquery($query, array($serializeTask, $row['workflow_id'], $row['task_id']));
				}
			} else {
				if($className == 'VTCreateEventTask') {
					if($taskFieldName == 'eventstatus') {
						$taskFieldName = 'status';
					} elseif($taskFieldName == 'activitytype') {
						$taskFieldName = 'eventType';
					}
				} elseif($className == 'VTCreateTodoTask'){
					if($taskFieldName == 'taskstatus') {
						$taskFieldName = 'status';
					} elseif($taskFieldName == 'taskpriority') {
						$taskFieldName = 'priority';
					}
				}
				if(array_key_exists($taskFieldName, $taskProperties)){
					$value = $unserializeTask->$taskFieldName;
					$explodedValueArray = explode(',', $value);
					$arrayKey = array_search($oldValue, $explodedValueArray);
					if ($arrayKey !== false) {
						$explodedValueArray[$arrayKey] = $newValue;
					}
					$value = implode(',', $explodedValueArray);
					$unserializeTask->$taskFieldName = $value;
					$serializeTask = serialize($unserializeTask);
					$query = 'UPDATE com_vtiger_workflowtasks SET task=? where workflow_id=? AND task_id=?';
					$db->pquery($query, array($serializeTask, $row['workflow_id'], $row['task_id']));
				}
			}
		}
	}
	
	/**
	 * Function to perform operation after picklist delete
	 * @param array $entityData Field, module and old/new or deleted/replacement values.
	 * @return void
	 */
	function operationsAfterPicklistDelete($entityData) {
		$db = PearDatabase::getInstance();
		$pickListFieldName = $entityData['fieldname']; 
		$valueToDelete = $entityData['valuetodelete'];
		$replaceValue = $entityData['replacevalue'];
		$moduleName = $entityData['module'];
					
		$moduleModel = Vtiger_Module_Model::getInstance($moduleName);
		$fieldModel = Vtiger_Field_Model::getInstance($pickListFieldName, $moduleModel);
		$advFiltercolumnName = $fieldModel->getCustomViewColumnName();
		$reportFilterColumnName = $fieldModel->getReportFilterColumnName();
		
		//update advancefilter values
		$query= 'SELECT cvid,value,columnindex,groupid FROM vtiger_cvadvfilter where columnname=?';
		$result = $db->pquery($query, array($advFiltercolumnName));
		$num_rows = $db->num_rows($result);
		for ($i = 0; $i < $num_rows; $i++) {
			$row = $db->query_result_rowdata($result, $i);
			$value = $row['value'];
			$explodedValueArray = explode(',', $value);
			foreach($valueToDelete as $value) {
				$arrayKey = array_search($value, $explodedValueArray);
				if($arrayKey !== false){
					$explodedValueArray[$arrayKey] = $replaceValue;
				}
			}
			$value = implode(',', $explodedValueArray);
			$query = 'UPDATE vtiger_cvadvfilter SET value=? where columnname=? and cvid=? and columnindex=? and groupid=?';
			$db->pquery($query, array($value, $advFiltercolumnName, $row['cvid'], $row['columnindex'], $row['groupid']));
		}
		
		//update reportsFilter values
		$query= 'SELECT queryid,value,columnindex,groupid FROM vtiger_relcriteria where columnname=?';
		$result = $db->pquery($query, array($reportFilterColumnName));
		$num_rows = $db->num_rows($result);
		for ($i = 0; $i < $num_rows; $i++) {
			$row = $db->query_result_rowdata($result, $i);
			$value = $row['value'];
			$explodedValueArray = explode(',', $value);
			foreach($valueToDelete as $value) {
				$arrayKey = array_search($value, $explodedValueArray);
				if($arrayKey !== false){
					$explodedValueArray[$arrayKey] = $replaceValue;
				}
			}
			$value = implode(',', $explodedValueArray);
			$query = 'UPDATE vtiger_relcriteria SET value=? where columnname=? and queryid=? and columnindex=? and groupid=?';
			$db->pquery($query, array($value, $reportFilterColumnName, $row['queryid'], $row['columnindex'], $row['groupid']));
		}
		
		
		foreach ($valueToDelete as $value) {
			//update Workflows values
			$query = 'SELECT workflow_id,test FROM com_vtiger_workflows where module_name=? AND test != "" AND test IS NOT NULL AND test !="null" AND test LIKE ?';
			$result = $db->pquery($query, array($moduleName, "%{$value}%"));
			$num_rows = $db->num_rows($result);
			for ($i = 0; $i < $num_rows; $i++) {
				$row = $db->query_result_rowdata($result, $i);
				$condition = decode_html($row['test']);
				$decodedArrayConditions = json_decode($condition, true);
				if (!empty($decodedArrayConditions)) {
					foreach ($decodedArrayConditions as $key => $condition) {
						if ($condition['fieldname'] == $pickListFieldName) {
							$value = $condition['value'];
							$explodedValueArray = explode(',', $value);
							foreach ($valueToDelete as $value) {
								$arrayKey = array_search($value, $explodedValueArray);
								if ($arrayKey !== false) {
									$explodedValueArray[$arrayKey] = $replaceValue;
								}
							}
							$value = implode(',', $explodedValueArray);
							$condition['value'] = $value;
						}
						$decodedArrayConditions[$key] = $condition;
					}
					$condtion = json_encode($decodedArrayConditions);
					$query = 'UPDATE com_vtiger_workflows SET test=? where workflow_id=?';
					$db->pquery($query, array($condtion, $row['workflow_id']));
				}
			}
		}
		
		
		foreach ($valueToDelete as $value) {
			//update workflow task
			$query = 'SELECT task,task_id,workflow_id FROM com_vtiger_workflowtasks where task LIKE ?';
			$result = $db->pquery($query, array('%' . $value . '%'));
			$num_rows = $db->num_rows($result);

			for ($i = 0; $i < $num_rows; $i++) {
				$row = $db->raw_query_result_rowdata($result, $i);
				$task = $row['task'];
				$taskComponents = explode(':', $task);
				$classNameWithDoubleQuotes = $taskComponents[2];
				$className = str_replace('"', '', $classNameWithDoubleQuotes);
				require_once("modules/com_vtiger_workflow/VTTaskManager.inc");
				require_once 'modules/com_vtiger_workflow/tasks/' . $className . '.inc';
				$unserializeTask = unserialize($task);
				$taskProperties = is_object($unserializeTask) ? get_object_vars($unserializeTask) : array();
				$taskFieldName = $pickListFieldName;
				if (array_key_exists("field_value_mapping", $taskProperties)) {
					$fieldMapping = json_decode($unserializeTask->field_value_mapping, true);
					if (!empty($fieldMapping)) {
						foreach ($fieldMapping as $key => $condition) {
							if ($condition['fieldname'] == $pickListFieldName) {
								$value = $condition['value'];
								$explodedValueArray = explode(',', $value);
								foreach ($valueToDelete as $value) {
									$arrayKey = array_search($value, $explodedValueArray);
									if ($arrayKey !== false) {
										$explodedValueArray[$arrayKey] = $replaceValue;
									}
								}
								$value = implode(',', $explodedValueArray);
								$condition['value'] = $value;
							}
							$fieldMapping[$key] = $condition;
						}
						$updatedTask = json_encode($fieldMapping);
						$unserializeTask->field_value_mapping = $updatedTask;
						$serializeTask = serialize($unserializeTask);
						$query = 'UPDATE com_vtiger_workflowtasks SET task=? where workflow_id=? AND task_id=?';
						$db->pquery($query, array($serializeTask, $row['workflow_id'], $row['task_id']));
					}
				} else {
					if ($className == 'VTCreateEventTask') {
						if ($taskFieldName == 'eventstatus') {
							$taskFieldName = 'status';
						} elseif ($taskFieldName == 'activitytype') {
							$taskFieldName = 'eventType';
						}
					} elseif ($className == 'VTCreateTodoTask') {
						if ($taskFieldName == 'taskstatus') {
							$taskFieldName = 'status';
						} elseif ($taskFieldName == 'taskpriority') {
							$taskFieldName = 'priority';
						}
					}
					if (array_key_exists($taskFieldName, $taskProperties)) {
						$value = $unserializeTask->$taskFieldName;
						$explodedValueArray = explode(',', $value);
						foreach ($valueToDelete as $value) {
							$arrayKey = array_search($value, $explodedValueArray);
							if ($arrayKey !== false) {
								$explodedValueArray[$arrayKey] = $replaceValue;
							}
						}
						$value = implode(',', $explodedValueArray);
						$unserializeTask->$taskFieldName = $value;
						$serializeTask = serialize($unserializeTask);
						$query = 'UPDATE com_vtiger_workflowtasks SET task=? where workflow_id=? AND task_id=?';
						$db->pquery($query, array($serializeTask, $row['workflow_id'], $row['task_id']));
					}
				}
			}
		}
		
	}
}
?>
