<?php
require_once __DIR__.'/GanttScheduler.php';
/** Read-only critical-path analysis sharing the planner's exact dependency/calendar rules. @package berliCRM.Project.Gantt */
class Project_GanttAnalysis_Model extends Project_GanttScheduler_Model {
    /**
     * Calculate an unconstrained network from project start, using recorded working durations.
     * Recorded task dates supply durations, not release dates; resources/fixed actual dates are not leveled.
     * Total/free float and latest dates refer to the minimum network finish, independently of target end.
     * @param array $nodes Fully readable task/milestone map with inclusive ISO dates.
     * @param array $links Readable dependencies; all four types and signed working-day lag are supported.
     * @param Project_GanttCalendar_Model $calendar Shared project calendar.
     * @param string|null $start Readable project start, otherwise earliest recorded node start.
     * @param string|null $target Readable target end; shown separately as project deadline reserve.
     * @return array Analysis status, theoretical dates, critical nodes/links and working-day float.
     */
    public function analyze($nodes,$links,$calendar,$start=null,$target=null) {
        $order=$this->validate($nodes,$links);if(!$nodes) { return array('status'=>'empty'); }
        $durations=array();$recorded=array();
        foreach($nodes as $id=>$node) {
            $interval=$this->interval($node);if(!$interval) { return array('status'=>'incomplete'); }
            $recorded[]=$interval[0];$durations[$id]=($node['kind']??'task')==='milestone'?0:count($calendar->workingDates($interval[0],$interval[1]));
            if($durations[$id]===0&&($node['kind']??'task')!=='milestone') { return array('status'=>'no_work'); }
        }
        $anchor=$calendar->snap($start?:min($recorded));$early=array();$outgoing=array();$incoming=array();
        foreach($links as $link) { $incoming[$link['target']][]=$link;$outgoing[$link['source']][]=$link; }
        foreach($order as $id) {
            $first=$anchor;
            foreach($incoming[$id]??array() as $link) { $first=max($first,$this->requiredStart($early[$link['source']],$nodes[$link['source']],$nodes[$id],$durations[$id],$link,$calendar)); }
            $early[$id]=$this->dates($first,$durations[$id],$calendar);
            if(Project_GanttCalendar_Model::date($anchor)->diff(Project_GanttCalendar_Model::date($early[$id][1]))->days>3660) { return array('status'=>'range'); }
        }
        $finish=max(array_column($early,1));$days=$calendar->workingDates($anchor,$finish);$indices=array_flip($days);$late=array();$result=array();$duration=0;
        foreach(array_reverse($order) as $id) {
            $earlyIndex=$indices[$early[$id][0]];$upper=count($days)-max(1,$durations[$id]);
            $latestIndex=$this->latestIndex($id,$earlyIndex,$upper,$outgoing[$id]??array(),$late,$nodes,$durations,$days,$calendar);
            $late[$id]=array($days[$latestIndex],$days[$latestIndex+max(0,$durations[$id]-1)]);
            $freeIndex=$this->latestIndex($id,$earlyIndex,$upper,$outgoing[$id]??array(),$early,$nodes,$durations,$days,$calendar);
            $total=$latestIndex-$earlyIndex;$free=min($total,$freeIndex-$earlyIndex);
            $result[$id]=array('early_start'=>$early[$id][0],'early_end'=>$early[$id][1],'late_start'=>$late[$id][0],'late_end'=>$late[$id][1],
                'duration'=>$durations[$id],'total_float'=>$total,'free_float'=>$free,'critical'=>$total===0);
            $duration=max($duration,$earlyIndex+$durations[$id]);
        }
        $criticalLinks=array();foreach($links as $link) {
            if($result[$link['source']]['critical']&&$result[$link['target']]['critical']
                &&$this->requiredStart($early[$link['source']],$nodes[$link['source']],$nodes[$link['target']],$durations[$link['target']],$link,$calendar)===$early[$link['target']][0]) {
                $criticalLinks[]=$link['id']??($link['source'].'|'.$link['target']);
            }
        }
        $reserve=null;if($target) {
            $count=count($calendar->workingDates(min($finish,$target),max($finish,$target)));
            $count-=$calendar->isWorking(min($finish,$target))?1:0;$reserve=($target<$finish?-1:1)*$count;
        }
        return array('status'=>'ready','start'=>$anchor,'finish'=>$finish,'duration'=>$duration,'target'=>$target,'target_reserve'=>$reserve,'nodes'=>$result,'critical_links'=>$criticalLinks);
    }

    /**
     * @param string $start Working start date.
     * @param int $duration Working duration; zero denotes a milestone.
     * @param Project_GanttCalendar_Model $calendar Shared calendar.
     * @return array Inclusive CRM interval.
     */
    private function dates($start,$duration,$calendar) { return array($start,$duration>0?$calendar->shift($start,$duration-1):$start); }

    /**
     * Convert the existing scheduler's endpoint rule into the target's earliest working start.
     * @param array $source Source interval.
     * @param array $sourceNode Source kind.
     * @param array $targetNode Target kind.
     * @param int $duration Target working duration.
     * @param array $link Dependency type and signed lag.
     * @param Project_GanttCalendar_Model $calendar Shared calendar.
     * @return string Earliest target working start.
     */
    private function requiredStart($source,$sourceNode,$targetNode,$duration,$link,$calendar) {
        list($kind,$date)=$this->boundary($source,$sourceNode,$targetNode,$link,$calendar);
        $date=$calendar->snap($date);
        return $kind==='end'&&$duration>0?$calendar->shift($date,1-$duration):$date;
    }

    /**
     * Binary-search a source's last feasible working start while successor dates stay fixed.
     * Reusing boundary() prevents forward/backward disagreement for milestone and holiday rules.
     * @param string $id Source node ID.
     * @param int $lower Known feasible earliest index.
     * @param int $upper Last start that still finishes within minimum project finish.
     * @param array $links Outgoing dependencies.
     * @param array $successors Successors' earliest or latest intervals.
     * @param array $nodes Shared node kinds.
     * @param array $durations Working durations.
     * @param string[] $days Project working dates indexed from zero.
     * @param Project_GanttCalendar_Model $calendar Shared calendar.
     * @return int Last feasible index.
     */
    private function latestIndex($id,$lower,$upper,$links,$successors,$nodes,$durations,$days,$calendar) {
        while($lower<$upper) {
            $middle=(int)ceil(($lower+$upper)/2);$source=array($days[$middle],$days[$middle+max(0,$durations[$id]-1)]);$valid=true;
            foreach($links as $link) {
                list($kind,$required)=$this->boundary($source,$nodes[$id],$nodes[$link['target']],$link,$calendar);
                if($required>$successors[$link['target']][$kind==='start'?0:1]) { $valid=false;break; }
            }
            if($valid) { $lower=$middle; }else { $upper=$middle-1; }
        }
        return $lower;
    }
}
