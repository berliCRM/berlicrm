<?php
/**
 * Provides the WFGeoData component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once 'modules/WFProperties/lib/Geo.php';

/**
 * Implements the CRM berlimap wfgeo data action component using the shared WFPotsdam services.
 *
 * @package WFPotsdam
 */
class berlimap_WFGeoData_Action extends Vtiger_Action_Controller
{
    /**
     * Applies the CRM request validation and CSRF protection for this operation.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return bool Whether the requested condition is satisfied.
     */
    public function validateRequest(Vtiger_Request $request): bool { return $request->validateWriteAccess(); }
    /**
     * Rejects requests without the required module and record permissions.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function checkPermission(Vtiger_Request $request)
    {
        WFAccess::module('berlimap');
        $module = $request->get('targetModule');
        if (!in_array($module, ['WFProperties', 'WFEstates'], true)) { throw new AppException('LBL_PERMISSION_DENIED'); }
        WFAccess::module($module);
        WFAccess::requireFields($module, WFGeo::REQUIRED_FIELDS);
    }
    /**
     * Executes the authorized CRM operation and produces its response.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return void No return value.
     */
    public function process(Vtiger_Request $request)
    {
        $this->checkPermission($request);
        $module = $request->get('targetModule');
        $viewId = (int)$request->get('vid');
        $db = PearDatabase::getInstance();
        $cv = $db->pquery('SELECT entitytype FROM vtiger_customview WHERE cvid=?', [$viewId]);
        $accessibleViews = array_map(static fn($view) => (int)$view->getId(), CustomView_Record_Model::getAll($module));
        if (!$cv || !$db->num_rows($cv) || $db->query_result($cv, 0, 'entitytype') !== $module || !in_array($viewId, $accessibleViews, true)) {
            throw new AppException('LBL_PERMISSION_DENIED');
        }
        global $current_user;
        $generator = new QueryGenerator($module, $current_user);
        $generator->initForCustomViewById($viewId);
        $generator->setFields(['id', 'wf_name']);
        $result = $db->pquery($generator->getQuery(), []);
        $locations = []; $warnings = 0; $errors = [];
        require_once 'modules/berlimap/lib/GeoCoder.inc.php';
        $coder = new GeoCoder();
        $count = 0;
        while ($row = $db->fetchByAssoc($result)) {
            if (++$count > 500) { throw new AppException('Bitte die Kartenliste auf höchstens 500 Objekte eingrenzen.'); }
            $id = (int)$row[strtolower($module) . 'id'];
            $record = WFAccess::record($module, $id);
            $data = WFAccess::data($record);
            $label = (string)($data['wf_name'] ?? ('Datensatz #' . $id));
            try { $geo = WFGeo::resolve($module, $id, true, $coder); }
            catch (AppException $error) { $geo = ['error' => $error->getMessage()]; }
            if (!empty($geo['limit'])) { ++$warnings; }
            if (isset($geo['error'])) {
                $errors[] = ['id' => $id, 'name' => $label, 'message' => $geo['error']];
                continue;
            }
            $locations[$id] = $geo + [
                'targetModule' => $module,
                // Existing berlimap inserts this label as HTML into the popup.
                'name' => WFRichText::escape(html_entity_decode($label, ENT_QUOTES, 'UTF-8')),
                'targetURL' => 'index.php?module=' . $module . '&view=Detail&record=' . $id,
                'iconpath' => 'modules/berlimap/icons/blueIcon.png',
            ];
        }
        $response = new Vtiger_Response();
        $response->setResult(['locations' => (object)$locations, 'limitwarning' => $warnings, 'wfGeodata' => true, 'total' => $count, 'errors' => $errors]);
        $response->emit();
    }
}
