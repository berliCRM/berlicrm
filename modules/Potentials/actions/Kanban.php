<?php
/** Opportunity board extends shared endpoints with the revenue forecast. */
class Potentials_Kanban_Action extends Vtiger_Kanban_Action {
    protected $moduleName = 'Potentials';

    /** @param Vtiger_Request $request Request. @return array Revenue forecast. */
    protected function processExtra(Vtiger_Request $request) {
        if ($request->get('mode') !== 'recurring') { return parent::processExtra($request); }
        return (new SalesOrder_RecurringRevenue_Model())->getForecast($request);
    }
}
