<?php
/**
 * Appends supplementary import and document-generation events to the audit journal.
 *
 * @package WFPotsdam
 */
/**
 * Provides the Audit component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

final class WFAudit
{
    /**
     * Appends a timestamped supplementary event and fails if logging is unavailable.
     *
     * @param string $module Validated CRM module name.
     * @param int $id CRM record identifier.
     * @param string $event Event used by this operation.
     * @param array $details Details used by this operation.
     * @return void No return value.
     */
    public static function append(string $module, int $id, string $event, array $details = []): void
    {
        global $current_user;
        $db = PearDatabase::getInstance();
        $result = $db->pquery('INSERT INTO wf_audit (module_name,record_id,user_id,event_name,event_time,details) VALUES (?,?,?,?,UTC_TIMESTAMP(),?)',
            [$module, $id, $current_user->id, $event, json_encode($details, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)]);
        if (!$result) {
            throw new RuntimeException('Protokollierung fehlgeschlagen.');
        }
    }
}
