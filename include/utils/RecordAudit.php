<?php
/** Shared availability and verification of regular CRM record-change auditing. @package berliCRM */
class BerliCRM_Record_Audit {
    /**
     * Older inventory saves could record the creation snapshot as an update
     * because the line items had already written their own tracker entry.
     */
    public static function isLegacyCreation($createdTime, $creator, $actor, array $details): bool {
        if (!$createdTime || (int) $creator !== (int) $actor) {
            return false;
        }
        foreach ($details as $detail) {
            if ($detail['fieldname'] === 'createdtime'
                && ($detail['prevalue'] ?? '') === ''
                && ($detail['postvalue'] ?? '') === $createdTime) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param Vtiger_Module_Model $module Entity module.
     * @param PearDatabase|null $db Current CRM connection.
     * @return bool Enabled module tracking and an active final-save audit handler.
     */
    public static function ready($module,$db=null) {
        if(!vtlib_isModuleActive('ModTracker')||!$module->isTrackingEnabled()) { return false; }$db=$db?:PearDatabase::getInstance();
        $result=$db->pquery('SELECT eventhandler_id FROM vtiger_eventhandlers WHERE handler_class=? AND event_name=? AND is_active=?',array('ModTrackerHandler','vtiger.entity.aftersave.final',1));
        return $result&&$db->num_rows($result)>0;
    }

    /**
     * @param PearDatabase $db Current CRM connection.
     * @param string $module Entity module name.
     * @param int $record Existing ID, or zero before creating a record.
     * @return int Last existing audit entry ID.
     */
    public static function checkpoint($db,$module,$record) {
        $result=$db->pquery('SELECT COALESCE(MAX(id),0) AS last_id FROM vtiger_modtracker_basic WHERE crmid=? AND module=?',array($record,$module));
        if(!$result) { throw new RuntimeException('Cannot read the CRM audit checkpoint.'); }return(int)$db->query_result($result,0,'last_id');
    }

    /**
     * Verify the final handler captured every changed field under the current actor.
     * @param PearDatabase $db Current CRM connection.
     * @param string $module Entity module name.
     * @param int $record Saved record ID.
     * @param int $checkpoint Previous audit entry ID.
     * @param array $changes Field names mapped to before/after database values.
     * @param int $actor Current user's ID.
     * @return bool Whether all expected changes were captured after the checkpoint.
     */
    public static function captured($db,$module,$record,$checkpoint,$changes,$actor) {
        if(!$changes) { return true; }
        $result=$db->pquery('SELECT d.fieldname,d.prevalue,d.postvalue FROM vtiger_modtracker_basic b INNER JOIN vtiger_modtracker_detail d ON d.id=b.id WHERE b.crmid=? AND b.module=? AND b.id>? AND b.whodid=?',array($record,$module,$checkpoint,$actor));
        if(!$result) { throw new RuntimeException('Cannot verify the CRM change audit.'); }
        $normalize=static function($value){return html_entity_decode(strip_tags((string)$value),ENT_QUOTES|ENT_HTML5,'UTF-8');};
        while($row=$db->fetchByAssoc($result,-1,false)) {
            $field=$row['fieldname'];if(isset($changes[$field])&&$normalize($row['prevalue'])===$normalize($changes[$field]['before'])&&$normalize($row['postvalue'])===$normalize($changes[$field]['after'])) { unset($changes[$field]); }
        }return !$changes;
    }
}
