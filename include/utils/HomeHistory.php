<?php
/** Index preparation for the Home history reader. Existing data is retained. */
class BerliCRM_HomeHistory_Installer {
    /** Same console detection as vtigercron.php, including direct php-cgi execution. */
    public static function isConsoleRuntime() {
        $environment=array();
        foreach (array('REQUEST_METHOD','GATEWAY_INTERFACE','FCGI_ROLE','REMOTE_ADDR') as $key) { $environment[$key]=getenv($key); }
        return self::isConsoleEnvironment(PHP_SAPI,defined('STDIN'),$environment);
    }
    /** Pure predicate for regression checks; the updater always uses the actual runtime. */
    public static function isConsoleEnvironment($sapi,$stdin,$environment) {
        if ($sapi==='cli' || $sapi==='phpdbg') { return true; }
        if (!$stdin && $sapi!=='cgi-fcgi') { return false; }
        foreach (array('REQUEST_METHOD','GATEWAY_INTERFACE','FCGI_ROLE','REMOTE_ADDR') as $key) {
            if (($environment[$key] ?? false)!==false) { return false; }
        }
        return true;
    }
    public static function definitions() {
        return array(
            'time'=>array('vtiger_modtracker_basic','home_history_time_idx',array('changedon','id')),
            'module'=>array('vtiger_modtracker_basic','home_history_module_idx',array('module','changedon','id')),
            'actor'=>array('vtiger_modtracker_basic','home_history_actor_idx',array('whodid','changedon','id')),
            'details'=>array('vtiger_modtracker_detail','home_history_detail_idx',array('id')),
            'comments'=>array('vtiger_crmentity','home_history_comments_idx',array('setype','createdtime','crmid')),
            'commentactor'=>array('vtiger_crmentity','home_history_commentactor_idx',array('setype','smownerid','createdtime','crmid')),
        );
    }
    /** Reuse equivalent existing indexes, irrespective of their names. */
    public static function inspect($db) {
        $tables=array(); $found=array();
        foreach (self::definitions() as $key=>$definition) {
            list($table,$name,$columns)=$definition;
            if (!isset($tables[$table])) {
                $result=$db->pquery('SHOW INDEX FROM `'.$table.'`',array());
                if (!$result) { throw new RuntimeException('Cannot inspect Home history indexes.'); }
                $tables[$table]=array();
                while ($row=$db->fetchByAssoc($result,-1,false)) {
                    $row=array_change_key_case($row,CASE_LOWER);
                    $tables[$table][$row['key_name']][(int)$row['seq_in_index']]=$row['column_name'];
                }
            }
            foreach ($tables[$table] as $index=>$parts) {
                ksort($parts);
                if (array_slice(array_values($parts),0,count($columns))===$columns && preg_match('/\A[A-Za-z0-9_]+\z/D',$index)) { $found[$key]=$index; break; }
            }
        }
        return $found;
    }
    /** Shared by the trusted CRM updater and console tool; this file is not an endpoint. */
    public static function install($db, $progress=null) {
        $found=self::inspect($db); $pending=array();
        foreach (self::definitions() as $key=>$definition) {
            if (isset($found[$key])) { if ($progress) { $progress($key.' already indexed'); } continue; }
            list($table,$name,$columns)=$definition;
            $pending[$table][]='ADD INDEX `'.$name.'` (`'.implode('`,`',$columns).'`)';
        }
        if ($pending) {
            if (function_exists('set_time_limit')) { set_time_limit(0); }
            foreach (array('SET SESSION lock_wait_timeout=30','SET SESSION innodb_lock_wait_timeout=30') as $sql) {
                if (!$db->pquery($sql,array())) { throw new RuntimeException('Cannot bound database lock waits.'); }
            }
        }
        foreach ($pending as $table=>$operations) {
            if ($progress) { $progress('Adding '.count($operations).' missing indexes on '.$table.' (combined online index build)'); }
            $sql='ALTER TABLE `'.$table.'` '.implode(', ',$operations).', ALGORITHM=INPLACE, LOCK=NONE';
            if (!$db->pquery($sql,array())) { throw new RuntimeException('Online index build failed for '.$table.'. No blocking fallback was attempted. Check the database error log and ask your DBA to prepare the equivalent indexes.'); }
        }
        if (count(self::inspect($db))!==count(self::definitions())) { throw new RuntimeException('Home history indexes are incomplete.'); }
    }
}
