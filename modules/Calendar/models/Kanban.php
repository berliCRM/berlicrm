<?php
require_once __DIR__.'/../../Vtiger/models/TaskKanban.php';
/** Configurable board restricted to calendar tasks; events remain in the calendar. @package berliCRM.Kanban */
class Calendar_Kanban_Model extends Vtiger_TaskKanban_Model {
    protected $moduleName = 'Calendar';
    protected $titleField = 'subject';
    protected $statusField = 'taskstatus';
    protected $table = 'vtiger_activity';
    protected $idColumn = 'activityid';
    protected $deadlineField = 'due_date';
    protected $priorityField = 'taskpriority';
    protected $closedStages = array('Completed');
    protected $scopeStages = array('completed' => 'Completed');
    protected $cardFields = array('taskpriority', 'date_start', 'due_date', 'createdtime', 'assigned_user_id');

    /** @return array Mandatory task restriction and bound activity type. */
    protected function getTaskRestriction() { return array('p.activitytype=?', array('Task')); }

    /** @return array Common controls with explicit task-mode edit/create URLs. */
    public function getMetadata() { return parent::getMetadata() + array('editMode' => 'Calendar'); }

    /**
     * Reject crafted moves targeting events before any record changes are made.
     * @param Vtiger_Record_Model $record Locked activity record.
     * @return void
     * @throws AppException When the activity is not a task.
     */
    protected function validateMoveRecord($record) {
        if ($record->get('activitytype') !== 'Task') { throw new AppException('LBL_PERMISSION_DENIED'); }
    }

    /**
     * Mark an internal field-only save and preserve the request expected by Calendar_Record_Model.
     * @param Vtiger_Record_Model $record Task record in user format with the target field set.
     * @param string $fieldName Authorized status or owner field.
     * @return void
     * @throws Throwable On a standard CRM save failure.
     */
    protected function saveMoveRecord($record, $fieldName) {
        $previousRequest = $_REQUEST;
        try {
            $_REQUEST['time_start'] = $record->get('time_start');
            $_REQUEST['time_end'] = $record->get('time_end');
            $record->set('kanban_field_update', $fieldName);
            parent::saveMoveRecord($record, $fieldName);
        } finally { $_REQUEST = $previousRequest; }
    }
}
