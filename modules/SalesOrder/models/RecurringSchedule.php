<?php
/** Shared date calculation for the recurring-invoice service and its revenue forecast. */
class SalesOrder_RecurringSchedule_Model {
    /**
     * Parse a real ISO calendar date without accepting rollover or zero dates.
     * @param mixed $value Database date value.
     * @return DateTime|null Date at midnight, or null when invalid.
     */
    public static function date($value) {
        if (!is_string($value) || !preg_match('/^[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}$/D', $value)) { return null; }
        $date = DateTime::createFromFormat('!Y-m-d', $value);
        return $date && $date->format('Y-m-d') === $value ? $date : null;
    }

    /**
     * Calculate the next expected invoice date using the existing service's rules.
     * Supported values are Daily, Weekly, Monthly, Quarterly, every 4 months and Yearly.
     * The original start date anchors weekday, day-of-month and yearly anniversary.
     * @param string $start Recurrence start date (Y-m-d).
     * @param string|null $last Last actual invoice run, or an empty legacy value.
     * @param string $frequency Stored recurring_frequency picklist value.
     * @return DateTime|null Next expected date, or null for invalid schedules.
     */
    public static function nextDate($start, $last, $frequency) {
        $sDate = self::date($start);
        $lDate = self::date(empty($last) || $last === '0000-00-00' ? '1970-01-01' : $last);
        $definitions = array('daily' => array('P1D', 'd'), 'weekly' => array('P7D', 'N'),
            'monthly' => array('P1M', 'j'), 'quarterly' => array('P3M', 'j'),
            'every 4 months' => array('P4M', 'j'), 'yearly' => array('P1Y', 'Y'));
        $definition = $definitions[strtolower(trim((string)$frequency))] ?? null;
        if (!$sDate || !$lDate || !$definition) { return null; }
        list($interval, $format) = $definition;
        $expectedDate = clone $lDate;
        $expectedDate->add(new DateInterval($interval));
        $sDoW = $sDate->format($format);
        $eDoW = $expectedDate->format($format);
        $ssDoM = $sDate->format('t');
        $slDoM = $expectedDate->format('t');
        $diff = 0;
        if ($format === 'j' && $sDoW === $ssDoM) {
            $tmpDate = clone $expectedDate;
            $diff = $slDoM - $eDoW;
            if ($lDate != $tmpDate->sub(new DateInterval($interval))) { $diff = -$eDoW; }
        } elseif ($format === 'Y') {
            $expectedDate->setDate((int)$expectedDate->format('Y'), (int)$sDate->format('m'), (int)$sDate->format('d'));
        } elseif ($format !== 'd') {
            $diff = $sDoW - $eDoW;
        }
        $expectedDate->{($diff < 0 ? 'sub' : 'add')}(new DateInterval('P'.abs($diff).'D'));
        return $expectedDate;
    }

    /**
     * Simulate future daily cron execution, including a single outstanding billing run.
     * The service persists each actual execution date and does not create historical
     * catch-up invoices in one run. Both recurrence and forecast end dates are inclusive.
     * @param string $start Recurrence start date.
     * @param string $end Inclusive recurrence end date.
     * @param string|null $last Last actual execution date.
     * @param string $frequency Supported frequency picklist value.
     * @param string $from Inclusive forecast start date.
     * @param string $through Inclusive forecast end date.
     * @param string $today Earliest day on which a pending invoice can be generated.
     * @return string[] Expected future invoice dates in ascending order (Y-m-d).
     * @throws InvalidArgumentException On invalid dates, frequency or excessive iterations.
     */
    public static function dates($start, $end, $last, $frequency, $from, $through, $today) {
        foreach (array($start, $end, $from, $through, $today) as $value) {
            if (!self::date($value)) { throw new InvalidArgumentException('Invalid recurring schedule date'); }
        }
        if ($start > $end) { throw new InvalidArgumentException('Invalid recurring schedule range'); }
        $next = self::nextDate($start, $last, $frequency);
        if (!$next) { throw new InvalidArgumentException('Unsupported recurring frequency or last run date'); }
        $dates = array();
        // The service sets last_recurring_date to the actual execution date and creates at most one invoice per run.
        $day = max($today, $start, $next->format('Y-m-d'));
        $limit = min($end, $through);
        for ($runs = 0; $day <= $limit; ++$runs) {
            if ($runs > 4000) { throw new InvalidArgumentException('Recurring schedule exceeds forecast limit'); }
            if ($day >= $from) { $dates[] = $day; }
            $next = self::nextDate($start, $day, $frequency);
            if (!$next) { throw new InvalidArgumentException('Invalid recurring schedule'); }
            // Even unusual legacy month-end rules cannot schedule two invoices on the same day.
            $tomorrow = self::date($day)->modify('+1 day')->format('Y-m-d');
            $day = max($tomorrow, $next->format('Y-m-d'));
        }
        return $dates;
    }
}
