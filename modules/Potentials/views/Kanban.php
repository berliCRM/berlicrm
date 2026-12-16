<?php
/** Opportunity configuration for the shared Kanban page. */
class Potentials_Kanban_View extends Vtiger_Kanban_View {
    protected $moduleName = 'Potentials';

    /** @return array Availability of the opportunity board's revenue tab. */
    protected function getExtraMetadata() {
        return array('canRecurring' => SalesOrder_RecurringRevenue_Model::isAvailable());
    }
}
