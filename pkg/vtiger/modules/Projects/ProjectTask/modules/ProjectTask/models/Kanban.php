<?php
require_once __DIR__.'/../../Vtiger/models/TaskKanban.php';
/** Configurable project-task board using the shared task/status implementation. @package berliCRM.Kanban */
class ProjectTask_Kanban_Model extends Vtiger_TaskKanban_Model {
    protected $moduleName = 'ProjectTask';
    protected $titleField = 'projecttaskname';
    protected $statusField = 'projecttaskstatus';
    protected $table = 'vtiger_projecttask';
    protected $idColumn = 'projecttaskid';
    protected $deadlineField = 'enddate';
    protected $priorityField = 'projecttaskpriority';
    protected $numberField = 'projecttask_no';
    protected $closedStages = array('Completed', 'Cancelled', 'Canceled');
    protected $scopeStages = array('completed' => 'Completed', 'canceled' => 'Cancelled');
    protected $scopeStageAliases = array('canceled' => array('Canceled'));
    protected $cardFields = array('projecttask_no', 'projectid', 'projecttaskpriority', 'enddate', 'projecttaskprogress', 'assigned_user_id');
}
