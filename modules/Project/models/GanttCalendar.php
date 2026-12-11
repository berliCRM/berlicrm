<?php
/** Date-only working calendar shared by dependency scheduling and resource planning. @package berliCRM.Project.Gantt */
class Project_GanttCalendar_Model {
    /** @var int[] ISO weekdays (1=Monday, 7=Sunday). */
    private $weekdays;
    /** @var array<string,bool> Nonworking dates. */
    private $holidays;

    /**
     * @param int[] $weekdays Working weekdays.
     * @param string[] $holidays Nonworking ISO dates.
     * @throws InvalidArgumentException On an empty/invalid calendar.
     */
    public function __construct($weekdays = array(1,2,3,4,5), $holidays = array()) {
        if (!is_array($weekdays) || !$weekdays || count($weekdays)>7 || !is_array($holidays) || count($holidays)>1000) { throw new InvalidArgumentException('LBL_GANTT_INVALID_CALENDAR'); }
        foreach ($weekdays as $day) { if (!is_int($day) || $day<1 || $day>7) { throw new InvalidArgumentException('LBL_GANTT_INVALID_CALENDAR'); } }
        $this->weekdays = array_values(array_unique($weekdays)); $this->holidays = array();
        foreach ($holidays as $date) { self::date($date); $this->holidays[$date] = true; }
    }

    /**
     * Validate an exact date without timezone-dependent parsing or normalization.
     * @param mixed $value ISO date.
     * @return DateTimeImmutable Date at midnight UTC.
     * @throws InvalidArgumentException On malformed or unsupported dates.
     */
    public static function date($value) {
        if (!is_string($value) || !preg_match('/\A(?:19[7-9][0-9]|20[0-9]{2})-[0-9]{2}-[0-9]{2}\z/D',$value)) { throw new InvalidArgumentException('LBL_GANTT_INVALID_DATE'); }
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));
        if (!$date || $date->format('Y-m-d') !== $value) { throw new InvalidArgumentException('LBL_GANTT_INVALID_DATE'); }
        return $date;
    }

    /** @return int[] Configured ISO weekdays. */
    public function getWeekdays() { return $this->weekdays; }
    /** @return string[] Configured nonworking dates. */
    public function getHolidays() { return array_keys($this->holidays); }

    /**
     * @param string $date ISO date.
     * @return bool Whether work is planned on this date.
     */
    public function isWorking($date) { return in_array((int)self::date($date)->format('N'),$this->weekdays,true) && !isset($this->holidays[$date]); }

    /**
     * @param string $date ISO date.
     * @param int $days Signed calendar-day offset.
     * @return string Resulting ISO date.
     */
    public static function addDays($date, $days) {
        if (!is_int($days) || abs($days)>10000) { throw new InvalidArgumentException('LBL_GANTT_INVALID_DATE'); }
        $result = self::date($date)->modify(($days>=0?'+':'').$days.' days')->format('Y-m-d'); self::date($result); return $result;
    }

    /**
     * Find a working date at or after/before a boundary.
     * @param string $date Starting ISO date.
     * @param int $direction Search direction, 1 or -1.
     * @return string Working ISO date.
     * @throws InvalidArgumentException If a calendar has no reachable working date.
     */
    public function snap($date, $direction = 1) {
        if (!in_array($direction,array(1,-1),true)) { throw new InvalidArgumentException('LBL_GANTT_INVALID_CALENDAR'); }
        for ($i=0;$i<=3660;++$i) { if ($this->isWorking($date)) { return $date; } $date=self::addDays($date,$direction); }
        throw new InvalidArgumentException('LBL_GANTT_INVALID_CALENDAR');
    }

    /**
     * Shift a boundary by signed working days, retaining the original boundary for zero.
     * @param string $date ISO date.
     * @param int $days Signed working-day offset.
     * @return string Shifted ISO date.
     */
    public function shift($date, $days) {
        self::date($date); if (!is_int($days) || abs($days)>3660) { throw new InvalidArgumentException('LBL_GANTT_INVALID_LAG'); }
        $direction=$days<0?-1:1;
        for($i=0;$i<abs($days);++$i) { $date=$this->snap(self::addDays($date,$direction),$direction); }
        return $date;
    }

    /**
     * Enumerate working dates in an inclusive CRM date range.
     * @param string $start First ISO date.
     * @param string $end Last ISO date (inclusive).
     * @return string[] Working dates, capped at ten years.
     */
    public function workingDates($start, $end) {
        $first=self::date($start);$last=self::date($end);
        if($first>$last || $first->diff($last)->days>3660) { throw new InvalidArgumentException('LBL_GANTT_INVALID_RANGE'); }
        $result=array();for($date=$start;;$date=self::addDays($date,1)) { if($this->isWorking($date)) { $result[]=$date; } if($date===$end) { break; } }
        return $result;
    }
}
