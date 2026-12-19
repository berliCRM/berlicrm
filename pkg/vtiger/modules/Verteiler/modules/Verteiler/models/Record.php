<?php
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.1
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

class Verteiler_Record_Model extends Vtiger_Record_Model {

    /**
	 * Function to get selected ids list of related module for send email
	 * @param <String> $relatedModuleName
	 * @param <array> $excludedIds
	 * @return <array> List of selected ids
	 */
	public function getSelectedIdsList($relatedModuleName = 'Contacts', $excludedIds = false) {
		$adb = PearDatabase::getInstance();

		$query = "SELECT DISTINCT contactid FROM vtiger_verteilercontrel INNER JOIN vtiger_crmentity ON crmid=contactid WHERE verteilerid = ? AND deleted =0";
		$result = $adb->pquery($query, array($this->getId()));

		$selectedIdsList = array();
        while ($row = $adb->fetchByAssoc($result,-1,false)) {
            $selectedIdsList[] = $row["contactid"];
        }

		return $selectedIdsList;
	}
	
	/**
	 * Function to count the number of related contacts
	 * @param <String> Verteiler ID
	 * @return <String> number of Contacts
	 */
	public function getNumVerteiler ($recordId ) {
		$db = PearDatabase::getInstance();
        $query = "SELECT COUNT(*) as totalrel from vtiger_verteilercontrel
				INNER JOIN vtiger_crmentity ON vtiger_crmentity.crmid = vtiger_verteilercontrel.contactid WHERE verteilerid = ? AND deleted = 0 ";
        $res=$db->pquery($query,array($recordId));
		$totalrel = $db->query_result($res, 0, "totalrel");
		return $totalrel;
	}

    public function getDuplicateGroups(bool $lockForDeletion = false): array {
        $db = PearDatabase::getInstance();
        $query = 'SELECT relation.contactid AS crmid, relation.addedbyuserid AS added_by_user_id,
                contact.firstname, contact.lastname, contact.email, account.accountname,
                addedBy.user_name AS added_by_user_name, relation.parent
            FROM vtiger_verteilercontrel relation
            INNER JOIN vtiger_contactdetails contact ON contact.contactid = relation.contactid
            INNER JOIN vtiger_crmentity entity ON entity.crmid = relation.contactid AND entity.deleted = 0
            LEFT JOIN vtiger_account account ON account.accountid = contact.accountid
            LEFT JOIN vtiger_users addedBy ON addedBy.id = relation.addedbyuserid
            WHERE relation.verteilerid = ?
            ORDER BY relation.addedon DESC, relation.contactid, relation.addedbyuserid';
        if ($lockForDeletion) {
            $query .= ' FOR UPDATE';
        }

        $result = $db->pquery($query, [$this->getId()]);
        if (!$result) {
            throw new AppException(vtranslate('LBL_DUPLICATES_FAILED', 'Verteiler'));
        }

        $groups = [];
        while ($row = $db->fetchByAssoc($result, -1, false)) {
            $email = mb_strtolower(trim((string) $row['email']), 'UTF-8');
            $key = $email === '' ? 'contact:' . $row['crmid'] : 'email:' . $email;
            $groups[$key][] = $row;
        }

        return array_values(array_filter($groups, static fn(array $group): bool => count($group) > 1));
    }

    public function removeDuplicates(bool $automatic, array $selected): int {
        $db = PearDatabase::getInstance();
        $db->startTransaction();
        try {
            $toRemove = [];
            foreach ($this->getDuplicateGroups(true) as $group) {
                if ($automatic) {
                    array_push($toRemove, ...array_slice($group, 1));
                    continue;
                }

                $selectedRows = array_filter($group, static function (array $row) use ($selected): bool {
                    return isset($selected[$row['crmid']][$row['added_by_user_id']]);
                });
                if (count($selectedRows) === count($group)) {
                    throw new AppException(vtranslate('LBL_DUPLICATES_KEEP_ONE', 'Verteiler'));
                }
                array_push($toRemove, ...array_values($selectedRows));
            }

            foreach ($toRemove as $row) {
                $result = $db->pquery(
                    'DELETE FROM vtiger_verteilercontrel WHERE verteilerid = ? AND contactid = ? AND addedbyuserid = ?',
                    [$this->getId(), $row['crmid'], $row['added_by_user_id']]
                );
                if (!$result) {
                    throw new AppException(vtranslate('LBL_DUPLICATES_FAILED', 'Verteiler'));
                }
            }
        } catch (Throwable $error) {
            $db->database->FailTrans();
            $db->completeTransaction();
            throw $error;
        }

        if (!$db->database->CompleteTrans()) {
            throw new AppException(vtranslate('LBL_DUPLICATES_FAILED', 'Verteiler'));
        }
        return count($toRemove);
    }
}
