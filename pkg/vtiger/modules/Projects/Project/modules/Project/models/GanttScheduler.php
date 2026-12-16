<?php
require_once __DIR__.'/GanttCalendar.php';
/** Server-side Community-edition dependency planning; never calls PRO library features. @package berliCRM.Project.Gantt */
class Project_GanttScheduler_Model {
    /**
     * Validate the entire graph and return a stable topological order.
     * @param array $nodes Records keyed by opaque task/milestone ID.
     * @param array $links Dependencies with source, target, type (0=FS,1=SS,2=FF,3=SF), lag.
     * @return string[] Dependency-safe node order.
     * @throws InvalidArgumentException On malformed links, foreign nodes or cycles.
     */
    public function validate($nodes, $links) {
        if (!is_array($nodes) || count($nodes)>5000 || !is_array($links) || count($links)>20000) { throw new InvalidArgumentException('LBL_GANTT_PLAN_TOO_LARGE'); }
        $degree=array_fill_keys(array_keys($nodes),0);$out=array();$pairs=array();
        foreach($links as $link) {
            if (!is_array($link) || !is_string($link['source']??null) || !is_string($link['target']??null)
                || !isset($nodes[$link['source']],$nodes[$link['target']]) || $link['source']===$link['target']
                || !in_array($link['type']??null,array('0','1','2','3'),true) || !is_int($link['lag']??null) || abs($link['lag'])>365) { throw new InvalidArgumentException('LBL_GANTT_INVALID_LINK'); }
            $pair=$link['source'].'|'.$link['target'];if(isset($pairs[$pair])) { throw new InvalidArgumentException('LBL_GANTT_DUPLICATE_LINK'); }$pairs[$pair]=true;
            ++$degree[$link['target']];$out[$link['source']][]=$link['target'];
        }
        $queue=array();foreach($degree as $id=>$count) { if($count===0) { $queue[]=(string)$id; } }
        $order=array();for($index=0;$index<count($queue);++$index) { $id=$queue[$index];$order[]=$id;foreach($out[$id]??array() as $target) { if(--$degree[$target]===0) { $queue[]=$target; } } }
        if(count($order)!==count($nodes)) { throw new InvalidArgumentException('LBL_GANTT_CYCLE'); }
        return $order;
    }

    /**
     * Read a scheduled CRM interval. Milestones have a single date, tasks inclusive end dates.
     * @param array $node Task/milestone data.
     * @return array|null Start/end dates, or null for an unscheduled item.
     */
    protected function interval($node) {
        $start=$node['start']??'';$end=($node['kind']??'task')==='milestone'?$start:($node['end']??'');
        if($start==='' || $end==='') { return null; }
        Project_GanttCalendar_Model::date($start);Project_GanttCalendar_Model::date($end);
        if($end<$start) { throw new InvalidArgumentException('LBL_GANTT_INVALID_RANGE'); }
        return array($start,$end);
    }

    /**
     * Resolve the target boundary implied by one dependency using inclusive CRM dates.
     * @param array $source Scheduled source interval.
     * @param array $sourceNode Source kind and metadata.
     * @param array $targetNode Target kind and metadata.
     * @param array $link Validated dependency.
     * @param Project_GanttCalendar_Model $calendar Project working calendar.
     * @return array Boundary kind (start/end) and required ISO date.
     */
    protected function boundary($source, $sourceNode, $targetNode, $link, $calendar) {
        $sourceMilestone=($sourceNode['kind']??'task')==='milestone';$targetMilestone=($targetNode['kind']??'task')==='milestone';
        switch($link['type']) {
            case '0':
                $date=$sourceMilestone?$source[0]:Project_GanttCalendar_Model::addDays($source[1],1);
                return array('start',$calendar->shift($calendar->snap($date),$link['lag']));
            case '1': return array('start',$calendar->shift($calendar->snap($source[0]),$link['lag']));
            case '2':
                $date=$sourceMilestone?Project_GanttCalendar_Model::addDays($source[0],-1):$source[1];
                $date=$calendar->shift($date,$link['lag']);
                return array('end',$targetMilestone?Project_GanttCalendar_Model::addDays($date,1):$date);
            default:
                $date=$calendar->shift(Project_GanttCalendar_Model::addDays($source[0],-1),$link['lag']);
                return array('end',$targetMilestone?Project_GanttCalendar_Model::addDays($date,1):$date);
        }
    }

    /**
     * Explain currently violated dependencies without changing any record.
     * @param array $nodes Records keyed by ID.
     * @param array $links Dependencies.
     * @param Project_GanttCalendar_Model $calendar Working calendar.
     * @return array Violations containing a link ID, endpoints and required boundary.
     */
    public function violations($nodes, $links, $calendar) {
        $this->validate($nodes,$links);$result=array();
        foreach($links as $link) {
            $source=$this->interval($nodes[$link['source']]);$target=$this->interval($nodes[$link['target']]);
            if(!$source || !$target) { $result[]=array('id'=>$link['id']??null,'source'=>$link['source'],'target'=>$link['target'],'unscheduled'=>true);continue; }
            list($kind,$date)=$this->boundary($source,$nodes[$link['source']],$nodes[$link['target']],$link,$calendar);
            if($target[$kind==='start'?0:1]<$date) { $result[]=array('id'=>$link['id']??null,'source'=>$link['source'],'target'=>$link['target'],'boundary'=>$kind,'required'=>$date); }
        }
        return $result;
    }

    /**
     * Move successors only where a dependency requires it, preserving working duration and slack.
     * Resource leveling is a separate, explicit planning decision; capacity is reported by the load model.
     * @param array $nodes Records keyed by ID with optional fixed flag.
     * @param array $links Dependencies with signed working-day lag.
     * @param Project_GanttCalendar_Model $calendar Project working calendar.
     * @return array Updated node map, suitable for preview before normal audited CRM saves.
     * @throws InvalidArgumentException On cycles, unscheduled linked records or fixed-node conflicts.
     */
    public function schedule($nodes, $links, $calendar) {
        $order=$this->validate($nodes,$links);$incoming=array();
        foreach($links as $link) { $incoming[$link['target']][]=$link; }
        foreach($order as $id) {
            if(empty($incoming[$id])) { continue; }
            $node=$nodes[$id];$interval=$this->interval($node);
            if(!$interval) { throw new InvalidArgumentException('LBL_GANTT_SCHEDULE_DATES_REQUIRED'); }
            $minimumStart=$interval[0];$minimumEnd='';$changed=false;
            foreach($incoming[$id] as $link) {
                $source=$this->interval($nodes[$link['source']]);if(!$source) { throw new InvalidArgumentException('LBL_GANTT_SCHEDULE_DATES_REQUIRED'); }
                list($kind,$date)=$this->boundary($source,$nodes[$link['source']],$node,$link,$calendar);
                if($interval[$kind==='start'?0:1]<$date) { $changed=true; }
                if($kind==='start') { $minimumStart=max($minimumStart,$date); }else { $minimumEnd=max($minimumEnd,$date); }
            }
            if(!$changed) { continue; }
            if(!empty($node['fixed'])) { throw new InvalidArgumentException('LBL_GANTT_FIXED_CONFLICT'); }
            if(($node['kind']??'task')==='milestone') { $nodes[$id]['start']=$nodes[$id]['end']=max($minimumStart,$minimumEnd);continue; }
            $duration=count($calendar->workingDates($interval[0],$interval[1]));
            if($duration<1) { throw new InvalidArgumentException('LBL_GANTT_NO_WORKING_DAYS'); }
            if($minimumEnd!=='') { $minimumStart=max($minimumStart,$calendar->shift($calendar->snap($minimumEnd,-1),1-$duration)); }
            $nodes[$id]['start']=$calendar->snap($minimumStart);
            $nodes[$id]['end']=max($minimumEnd,$calendar->shift($nodes[$id]['start'],$duration-1));
        }
        if($this->violations($nodes,$links,$calendar)) { throw new InvalidArgumentException('LBL_GANTT_SCHEDULE_CONFLICT'); }
        return $nodes;
    }
}
