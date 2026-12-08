<?php
/** Read-only expected net invoice revenue, grouped by the month of the next recurring billing runs. */
class SalesOrder_RecurringRevenue_Model {
    /**
     * Require SalesOrder access and visibility of the schedule and financial basis.
     * @return bool Whether a recurring forecast may be offered to the current user.
     */
    public static function isAvailable() {
        if (!Users_Privileges_Model::isPermitted('SalesOrder', 'DetailView')) { return false; }
        $fields = Vtiger_Module_Model::getInstance('SalesOrder')->getFields();
        if (isset($fields['pre_tax_total']) && !$fields['pre_tax_total']->isViewable()) { return false; }
        foreach (array('subject', 'enable_recurring', 'recurring_frequency', 'start_period', 'end_period', 'hdnSubTotal') as $name) {
            if (!isset($fields[$name]) || !$fields[$name]->isViewable()) { return false; }
        }
        return true;
    }

    /**
     * Format a base-currency value in the current user's currency.
     * @param float $value Base-currency amount.
     * @return string Localized amount without currency symbol.
     */
    protected function money($value) { return (string)CurrencyField::convertToUserFormat($value); }

    /**
     * Project net invoice revenue into calendar-month buckets without writing records.
     * Enabled sales orders are scoped by QueryGenerator sharing rules. Native order
     * currency amounts are converted through the saved order exchange rate. Invalid
     * schedules or amounts are reported separately instead of silently counted as zero.
     * Invoice generation is assumed to run daily; payment dates and accounting accruals
     * are outside this invoice-based forecast. Opportunity estimates are never added.
     * @param Vtiger_Request $request revenueFrom (Y-m) and revenueMonths (3, 6, 12 or 24).
     * @param string|null $today Reference date for deterministic forecasting, default today.
     * @return array{months:array,summary:array,issues:array,from:string,length:int,today:string} Forecast data.
     * @throws AppException On denied fields, invalid horizons or database failures.
     */
    public function getForecast(Vtiger_Request $request, $today = null) {
        if (!self::isAvailable()) { throw new AppException('LBL_PERMISSION_DENIED'); }
        $today = $today ?? date('Y-m-d');
        $from = $request->get('revenueFrom', substr($today, 0, 7));
        $months = $request->get('revenueMonths', '12');
        if (!is_string($from) || (!is_string($months) && !is_int($months)) || !preg_match('/^[1-9][0-9]{3}-(?:0[1-9]|1[0-2])$/D', $from)
            || !in_array((string)$months, array('3', '6', '12', '24'), true) || !SalesOrder_RecurringSchedule_Model::date($today)) {
            throw new AppException('LBL_KANBAN_INVALID_FILTER');
        }
        $start = SalesOrder_RecurringSchedule_Model::date($from.'-01');
        $end = (clone $start)->modify('+'.(int)$months.' months')->modify('-1 day')->format('Y-m-d');
        $startDate = $start->format('Y-m-d');
        if ($startDate < substr($today, 0, 7).'-01') { throw new AppException('LBL_KANBAN_REVENUE_PAST'); }
        $module = Vtiger_Module_Model::getInstance('SalesOrder');
        $fields = $module->getFields();
        global $current_user;
        $generator = new QueryGenerator('SalesOrder', $current_user);
        $generator->setFields(array('id'));
        $idsQuery = $generator->getQuery();
        $select = 'SELECT s.salesorderid,s.subject,s.pre_tax_total,s.conversion_rate,r.recurring_frequency,r.start_period,r.end_period,r.last_recurring_date';
        foreach (array('salesorder_no', 'sostatus', 'assigned_user_id') as $name) {
            if (isset($fields[$name]) && $fields[$name]->isViewable()) {
                $select .= ','.($name === 'assigned_user_id' ? 'e.smownerid' : 's.'.$fields[$name]->get('column')).' AS '.$name;
            }
        }
        $sql = $select.' FROM vtiger_salesorder s INNER JOIN vtiger_crmentity e ON e.crmid=s.salesorderid'
            .' INNER JOIN vtiger_invoice_recurring_info r ON r.salesorderid=s.salesorderid'
            .' INNER JOIN (SELECT DISTINCT visible.salesorderid FROM ('.$idsQuery.') visible) allowed ON allowed.salesorderid=s.salesorderid'
            .' WHERE e.deleted=0 AND s.enable_recurring=1 AND r.end_period>=? AND r.start_period<=? ORDER BY s.salesorderid';
        $db = PearDatabase::getInstance();
        $result = $db->pquery($sql, array(max($today, $startDate), $end));
        if (!$result) { throw new AppException('LBL_KANBAN_LOAD_ERROR'); }
        $buckets = array();
        $cursor = clone $start;
        for ($i = 0; $i < (int)$months; ++$i) {
            $key = $cursor->format('Y-m');
            $buckets[$key] = array('key' => $key, 'amount' => 0, 'invoices' => 0, 'orders' => array());
            $cursor->modify('+1 month');
        }
        $issues = array();
        $orderCount = 0;
        while ($row = $db->fetchByAssoc($result, -1, false)) {
            $id = (int)$row['salesorderid'];
            $url = 'index.php?module=SalesOrder&view=Detail&record='.$id;
            $title = Potentials_Kanban_Model::text($row['subject']);
            try {
                $dates = SalesOrder_RecurringSchedule_Model::dates($row['start_period'], $row['end_period'], $row['last_recurring_date'], $row['recurring_frequency'], $startDate, $end, $today);
                if ($row['pre_tax_total'] === null || !is_numeric($row['pre_tax_total']) || !is_numeric($row['conversion_rate']) || (float)$row['conversion_rate'] <= 0) {
                    throw new InvalidArgumentException('Missing amount or currency rate');
                }
            } catch (InvalidArgumentException $error) {
                $issues[] = array('title' => $title, 'url' => $url);
                continue;
            }
            if (!$dates) { continue; }
            ++$orderCount;
            $baseAmount = (float)$row['pre_tax_total'] / (float)$row['conversion_rate'];
            $card = array('id' => $id, 'title' => $title, 'url' => $url, 'amountEach' => $this->money($baseAmount),
                'frequency' => Potentials_Kanban_Model::text(vtranslate($row['recurring_frequency'], 'SalesOrder')),
                'start' => $row['start_period'], 'end' => $row['end_period'], 'next' => $dates[0]);
            if (isset($row['assigned_user_id'])) { $card['owner'] = Potentials_Kanban_Model::text(getOwnerName((int)$row['assigned_user_id'])); }
            if (isset($row['salesorder_no'])) { $card['number'] = Potentials_Kanban_Model::text($row['salesorder_no']); }
            if (isset($row['sostatus'])) { $card['status'] = Potentials_Kanban_Model::text(vtranslate($row['sostatus'], 'SalesOrder')); }
            foreach ($dates as $date) {
                $key = substr($date, 0, 7);
                if (!isset($buckets[$key]['orders'][$id])) { $buckets[$key]['orders'][$id] = $card + array('dates' => array(), 'amount' => 0); }
                $buckets[$key]['orders'][$id]['dates'][] = $date;
                $buckets[$key]['orders'][$id]['amount'] += $baseAmount;
                $buckets[$key]['amount'] += $baseAmount;
                ++$buckets[$key]['invoices'];
            }
        }
        $total = 0;
        $invoiceCount = 0;
        foreach ($buckets as &$bucket) {
            $total += $bucket['amount'];
            $invoiceCount += $bucket['invoices'];
            $bucket['chartAmount'] = (float)$bucket['amount'];
            $bucket['amount'] = $this->money($bucket['amount']);
            foreach ($bucket['orders'] as &$order) { $order['amount'] = $this->money($order['amount']); }
            unset($order);
            $bucket['orders'] = array_values($bucket['orders']);
        }
        unset($bucket);
        return array('months' => array_values($buckets), 'summary' => array('amount' => $this->money($total), 'orders' => $orderCount, 'invoices' => $invoiceCount),
            'issues' => $issues, 'from' => $from, 'length' => (int)$months, 'today' => $today);
    }
}
