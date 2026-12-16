<?php
/**
 * Repeatable repair of standard lists lost by the former bidirectional package updater.
 * Existing rows (including disabled or renamed lists) are never changed.
 * @package berliCRM
 */
class BerliCRM_Related_List_Repair
{
    private $adb;

    public function __construct($adb)
    {
        $this->adb = $adb;
    }

    /**
     * Lists registered only by shipped module.postinstall hooks, absent from manifests.
     * Source: pkg/vtiger/modules/<target>/modules/<target>/<target>.php;
     * Project is shipped inside the Projects bundle. Keep handler, label and actions
     * identical to those hooks. Do not execute postinstall again (it has other effects).
     * @return array Each row: source module, target module, label, handler, actions.
     */
    public static function hookRelations(): array
    {
        return [
            ['Contacts', 'Verteiler', 'Verteiler', 'get_related_verteiler_list', 'SELECT'],
            ['Accounts', 'Assets', 'Assets', 'get_dependents_list', 'ADD'],
            ['Products', 'Assets', 'Assets', 'get_dependents_list', 'ADD'],
            ['Invoice', 'Assets', 'Assets', 'get_dependents_list', 'ADD'],
            ['HelpDesk', 'Services', 'Services', 'get_related_list', 'SELECT'],
            ['Leads', 'Services', 'Services', 'get_related_list', 'SELECT'],
            ['Accounts', 'Services', 'Services', 'get_related_list', 'SELECT'],
            ['Contacts', 'Services', 'Services', 'get_related_list', 'SELECT'],
            ['Potentials', 'Services', 'Services', 'get_related_list', 'SELECT'],
            ['PriceBooks', 'Services', 'Services', 'get_pricebook_services', 'SELECT'],
            ['Accounts', 'ServiceContracts', 'Service Contracts', 'get_dependents_list', 'ADD'],
            ['Contacts', 'ServiceContracts', 'Service Contracts', 'get_dependents_list', 'ADD'],
            ['HelpDesk', 'ServiceContracts', 'Service Contracts', 'get_related_list', 'ADD,SELECT'],
            ['Accounts', 'Project', 'Projects', 'get_dependents_list', 'ADD'],
            ['Contacts', 'Project', 'Projects', 'get_dependents_list', 'ADD'],
            ['HelpDesk', 'Project', 'Projects', 'get_related_list', 'SELECT'],
            ['Contacts', 'Mailchimp', 'Mailchimp', 'get_related_list', 'SELECT'],
            ['Leads', 'Mailchimp', 'Mailchimp', 'get_related_list', 'SELECT'],
            ['Contacts', 'berliCleverReach', 'berliCleverReach', 'get_related_list', 'SELECT'],
            ['Leads', 'berliCleverReach', 'berliCleverReach', 'get_related_list', 'SELECT'],
            ['Contacts', 'gdpr', 'gdpr', 'get_dependents_list', 'ADD'],
            ['Leads', 'gdpr', 'gdpr', 'get_dependents_list', 'ADD'],
        ];
    }

    /**
     * Reconcile trusted manifest definitions and the audited hook-only lists after
     * ALL packages have finished, independent of their installed version or CRM tag.
     * Query registrations directly: vtlib's per-request module cache may be stale.
     * @param array $packages Parsed Vtiger_Package instances keyed by module name.
     * @return array Changed flag and messages for the regular updater result page.
     */
    public function run(array $packages): array
    {
        $relations = [];
        foreach ($packages as $source => $package) {
            foreach ($package->xpath('relatedlists/relatedlist') ?: [] as $node) {
                $actions = [];
                foreach ($node->actions->action ?? [] as $action) { $actions[] = (string)$action; }
                $relations[] = [$source, (string)$node->relatedmodule, (string)$node->label,
                    (string)$node->function, $actions ? strtoupper(implode(',', $actions)) : 'ADD'];
            }
        }
        foreach (self::hookRelations() as $relation) {
            if (isset($packages[$relation[1]])) { $relations[] = $relation; }
        }

        $report = ['changed' => false, 'messages' => []];
        foreach ($relations as $relation) {
            if ($this->restore($relation)) {
                $report['changed'] = true;
                $report['messages'][] = 'Related list restored: ' . $relation[0] . ' -> ' . $relation[1] . ' (' . $relation[3] . ').';
            }
        }
        if (!$report['changed']) { $report['messages'][] = 'Standard related lists verified; no repair required.'; }
        return $report;
    }

    private function query(string $sql, array $params)
    {
        $result = $this->adb->pquery($sql, $params);
        if ($result === false) { throw new RuntimeException('Standard related-list repair failed: ' . $sql); }
        return $result;
    }

    private function moduleId(string $name): ?int
    {
        $result = $this->query('SELECT tabid FROM vtiger_tab WHERE name = ?', [$name]);
        return $this->adb->num_rows($result) ? (int)$this->adb->query_result($result, 0, 'tabid') : null;
    }

    private function restore(array $relation): bool
    {
        [$source, $target, $label, $handler, $actions] = $relation;
        $sourceId = $this->moduleId($source);
        $targetId = $this->moduleId($target);
        if ($sourceId === null || $targetId === null) { return false; }

        // Label and presence are intentionally not predicates: customized labels
        // and deliberately disabled standard lists already satisfy this repair.
        $existing = $this->query('SELECT relation_id FROM vtiger_relatedlists WHERE tabid = ? AND related_tabid = ? AND name = ?',
            [$sourceId, $targetId, $handler]);
        if ($this->adb->num_rows($existing)) { return false; }

        $result = $this->query('SELECT MAX(sequence) AS maxsequence FROM vtiger_relatedlists WHERE tabid = ?', [$sourceId]);
        $sequence = (int)$this->adb->query_result($result, 0, 'maxsequence') + 1;
        $this->query('INSERT INTO vtiger_relatedlists (relation_id, tabid, related_tabid, name, sequence, label, presence, actions) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
            [$this->adb->getUniqueID('vtiger_relatedlists'), $sourceId, $targetId, $handler, $sequence, $label ?: $target, 0, $actions]);
        return true;
    }
}
