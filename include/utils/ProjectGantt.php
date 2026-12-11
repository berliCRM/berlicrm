<?php
/** Repeatable schema installation for the optional editable project planner. @package berliCRM.Project.Gantt */
class BerliCRM_Project_Gantt_Installer {
    /**
     * Create planning tables without changing CRM records or existing planning data.
     * @param PearDatabase $db Current CRM database connection.
     * @param callable|null $progress Optional observer for each table operation.
     * @return void
     * @throws RuntimeException When any DDL statement fails.
     */
    public static function install($db, $progress=null) {
        $definitions=array(
            'CREATE TABLE IF NOT EXISTS vtiger_project_gantt_plan (projectid INT NOT NULL PRIMARY KEY,
                revision INT NOT NULL DEFAULT 0, weekdays VARCHAR(32) NOT NULL DEFAULT \'1,2,3,4,5\', holidays TEXT,
                auto_schedule INT NOT NULL DEFAULT 0, modifiedby INT, modifiedtime DATETIME)',
            'CREATE TABLE IF NOT EXISTS vtiger_project_gantt_links (linkid VARCHAR(32) NOT NULL PRIMARY KEY,
                projectid INT NOT NULL, sourceid VARCHAR(40) NOT NULL, targetid VARCHAR(40) NOT NULL,
                linktype VARCHAR(1) NOT NULL, lag_days INT NOT NULL DEFAULT 0,
                UNIQUE KEY project_nodes (projectid,sourceid,targetid))',
            'CREATE TABLE IF NOT EXISTS vtiger_project_gantt_effort (taskid INT NOT NULL PRIMARY KEY,
                projectid INT NOT NULL, planned_hours DECIMAL(12,2) NOT NULL DEFAULT 0, sortorder INT NOT NULL DEFAULT 0,
                KEY effort_project (projectid))',
            'CREATE TABLE IF NOT EXISTS vtiger_project_gantt_assignments (taskid INT NOT NULL,
                projectid INT NOT NULL, resourceid VARCHAR(32) NOT NULL, allocated_hours DECIMAL(12,2) NOT NULL DEFAULT 0,
                PRIMARY KEY (taskid,resourceid), KEY assignment_project (projectid),
                KEY assignment_resource (resourceid,projectid,taskid))',
            'CREATE TABLE IF NOT EXISTS vtiger_project_gantt_capacity (resourceid VARCHAR(32) NOT NULL PRIMARY KEY,
                daily_hours DECIMAL(12,2) NOT NULL DEFAULT 8, weekdays VARCHAR(32) NOT NULL DEFAULT \'1,2,3,4,5\',
                modifiedby INT, modifiedtime DATETIME)',
            'CREATE TABLE IF NOT EXISTS vtiger_project_gantt_availability (resourceid VARCHAR(32) NOT NULL,
                workdate DATE NOT NULL, available_hours DECIMAL(12,2) NOT NULL, PRIMARY KEY (resourceid,workdate))',
            'CREATE TABLE IF NOT EXISTS vtiger_project_gantt_history (entryid VARCHAR(32) NOT NULL PRIMARY KEY,
                projectid INT NOT NULL, userid INT NOT NULL, createdtime DATETIME NOT NULL,
                operation VARCHAR(50) NOT NULL, details TEXT NOT NULL, KEY history_project (projectid,createdtime))'
        );
        foreach($definitions as $sql) {
            if(is_callable($progress)) { preg_match('/CREATE TABLE IF NOT EXISTS ([a-z_]+)/',$sql,$table);$progress('Checking/creating table '.$table[1]); }
            if(!$db->pquery($sql.' ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci',array())) { throw new RuntimeException('Project Gantt planning tables could not be installed.'); }
        }
    }
}
