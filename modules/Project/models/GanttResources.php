<?php
require_once __DIR__.'/GanttCalendar.php';
/** Own resource capacity/load computation, independent of commercial DHTMLX resource components. @package berliCRM.Project.Gantt */
class Project_GanttResources_Model {
    /**
     * Calculate planned daily effort, shared visible-project load and available capacity.
     * Hours are distributed over the task's complete working interval, not just the visible window.
     * @param array $tasks Permitted tasks with start, end, calendar, assignments and inProject flag.
     * @param array $resources Resource profiles keyed by permitted user/group ID.
     * @param string $from Inclusive first visible date.
     * @param string $to Inclusive last visible date, at most 93 days after from.
     * @return array Resource rows, daily values, totals and unscheduled-assignment count.
     */
    public function summarize($tasks, $resources, $from, $to) {
        $first=Project_GanttCalendar_Model::date($from);$last=Project_GanttCalendar_Model::date($to);
        if($first>$last || $first->diff($last)->days>92 || count($tasks)>10000 || count($resources)>2000) { throw new InvalidArgumentException('LBL_GANTT_INVALID_RANGE'); }
        $dates=array();for($date=$from;;$date=Project_GanttCalendar_Model::addDays($date,1)) { $dates[]=$date;if($date===$to) { break; } }
        $rows=array();$unscheduled=0;
        foreach($tasks as $task) {
            if(!empty($task['closed']) || empty($task['assignments'])) { continue; }
            if(empty($task['start']) || empty($task['end'])) { if(!empty($task['inProject'])) { ++$unscheduled; }continue; }
            if($task['end']<$from || $task['start']>$to) { continue; }
            $calendar=$task['calendar']??new Project_GanttCalendar_Model();
            $workdays=$calendar->workingDates($task['start'],$task['end']);
            if(!$workdays) { ++$unscheduled;continue; }
            foreach($task['assignments'] as $key=>$hours) {
                if(!isset($resources[$key]) || !is_numeric($hours) || !is_finite((float)$hours) || $hours<0 || $hours>1000000) { throw new InvalidArgumentException('LBL_GANTT_INVALID_ASSIGNMENT'); }
                if((float)$hours===0.0) { continue; }
                if(!isset($rows[$key])) { $rows[$key]=$this->row($key,$resources[$key],$dates); }
                $share=(float)$hours/count($workdays);
                foreach($workdays as $date) {
                    if(!isset($rows[$key]['days'][$date])) { continue; }
                    $field=!empty($task['inProject'])?'project':'other';$rows[$key]['days'][$date][$field]+=$share;
                }
            }
        }
        foreach($rows as &$row) {
            $row['project']=$row['other']=$row['capacity']=$row['overload']=0.0;
            foreach($row['days'] as &$day) {
                $day['load']=$day['project']+$day['other'];$day['overload']=max(0,$day['load']-$day['capacity']);
                foreach(array('project','other','capacity','overload') as $field) { $row[$field]+=$day[$field]; }
                foreach($day as &$value) { $value=round($value,2); }unset($value);
            }unset($day);
            foreach(array('project','other','capacity','overload') as $field) { $row[$field]=round($row[$field],2); }
        }unset($row);
        uasort($rows,static function($left,$right){return strnatcasecmp($left['label'],$right['label']);});
        return array('dates'=>$dates,'rows'=>array_values($rows),'unscheduled'=>$unscheduled);
    }

    /**
     * Initialize a resource row from its capacity calendar and day-specific overrides.
     * @param string $key Resource identifier.
     * @param array $resource Label, daily hours, weekdays and exceptions.
     * @param string[] $dates Visible dates.
     * @return array Initialized daily capacity row.
     */
    private function row($key, $resource, $dates) {
        $hours=$resource['daily_hours']??8;
        if(!is_numeric($hours)||!is_finite((float)$hours)||$hours<0||$hours>10000) { throw new InvalidArgumentException('LBL_GANTT_INVALID_CAPACITY'); }
        $calendar=new Project_GanttCalendar_Model($resource['weekdays']??array(1,2,3,4,5));
        $row=array('id'=>(string)$key,'label'=>$resource['label'],'days'=>array());
        foreach($dates as $date) {
            $capacity=$resource['exceptions'][$date]??($calendar->isWorking($date)?(float)$hours:0.0);
            if(!is_numeric($capacity)||!is_finite((float)$capacity)||$capacity<0||$capacity>10000) { throw new InvalidArgumentException('LBL_GANTT_INVALID_CAPACITY'); }
            $row['days'][$date]=array('project'=>0.0,'other'=>0.0,'capacity'=>(float)$capacity);
        }
        return $row;
    }
}
