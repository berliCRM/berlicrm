<?php
/**
 * Provides the UI component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once __DIR__ . '/RichText.php';

/**
 * Implements the CRM wftext type component using the shared WFPotsdam services.
 *
 * @package WFPotsdam
 */
class WFTextType extends Vtiger_Text_UIType
{
    /**
     * Identifies the formatted body field of the current UI-type instance.
     *
     * @return bool Whether the requested condition is satisfied.
     */
    private function rich(): bool { return $this->get('field')->getName() === 'wf_body'; }
    /**
     * Selects the rich-text editor template only for the formatted body field.
     *
     * @return string Resulting text or file location.
     */
    public function getTemplateName() { return $this->rich() ? 'uitypes/WFRichText.tpl' : parent::getTemplateName(); }
    /**
     * Selects the detail template for rich text or standard text.
     *
     * @return string Resulting text or file location.
     */
    public function getDetailViewTemplateName() { return $this->rich() ? 'uitypes/WFRichTextDetail.tpl' : parent::getDetailViewTemplateName(); }
    /**
     * Escapes sanitized rich text for a textarea or delegates to the native editor.
     *
     * @param mixed $value Value used by this operation.
     * @return string Resulting text or file location.
     */
    public function getEditViewDisplayValue($value)
    {
        return $this->rich() ? WFRichText::escape(WFRichText::clean((string)$value)) : parent::getEditViewDisplayValue($value);
    }
    /**
     * Returns sanitized rich HTML or the native text display value.
     *
     * @param mixed $value Value used by this operation.
     * @param Vtiger_Record_Model $record Record used by this operation.
     * @param mixed $recordInstance Record instance used by this operation.
     * @return string Resulting text or file location.
     */
    public function getDisplayValue($value, $record = false, $recordInstance = false)
    {
        return $this->rich() ? WFRichText::clean((string)$value) : parent::getDisplayValue($value, $record, $recordInstance);
    }
}

/**
 * Implements the CRM wffield model component using the shared WFPotsdam services.
 *
 * @package WFPotsdam
 */
class WFFieldModel extends Vtiger_Field_Model
{
    /**
     * Disables inline editing for formatted descriptions to preserve their markup.
     *
     * @return bool Whether the requested condition is satisfied.
     */
    public function isAjaxEditable()
    {
        return $this->getName() === 'wf_body' ? false : parent::isAjaxEditable();
    }
}

/**
 * Implements the CRM wfedit view component using the shared WFPotsdam services.
 *
 * @package WFPotsdam
 */
class WFEditView extends Vtiger_Edit_View
{
    /**
     * Includes the existing CRM scripts and the rich-text editor adapter.
     *
     * @param Vtiger_Request $request Current authenticated CRM request.
     * @return array Result values keyed by their identifiers.
     */
    public function getHeaderScripts(Vtiger_Request $request): array
    {
        return array_merge(parent::getHeaderScripts($request), $this->checkAndConvertJsScripts([
            'libraries.jquery.ckeditor.ckeditor', 'modules.WFProperties.resources.RichText',
        ]));
    }
}

/**
 * Implements the CRM wfmodule model component using the shared WFPotsdam services.
 *
 * @package WFPotsdam
 */
class WFModuleModel extends Vtiger_Module_Model
{
    /**
     * Selects the standard full detail view for custom entities.
     *
     * @return bool Whether the requested condition is satisfied.
     */
    public function isSummaryViewSupported() { return false; }
    /**
     * Adds Excel, reporting and administrator configuration links to the CRM sidebar.
     *
     * @param array $linkParams Link params used by this operation.
     * @return array Result values keyed by their identifiers.
     */
    public function getSideBarLinks($linkParams)
    {
        $links = parent::getSideBarLinks($linkParams);
        $module = $this->getName();
        $extra = ['Excel' => 'Excel-Austausch'];
        if (in_array($module, ['WFProperties', 'WFEstates'], true)) {
            $extra['Statistics'] = 'Vermittlungsstatistik';
        }
        if (Users_Record_Model::getCurrentUserModel()->isAdminUser()) {
            $extra['Configuration'] = 'Fachverfahren konfigurieren';
        }
        foreach ($extra as $view => $label) {
            $links['SIDEBARLINK'][] = Vtiger_Link_Model::getInstanceFromValues([
                'linktype' => 'SIDEBARLINK', 'linklabel' => $label,
                'linkurl' => 'index.php?module=' . ($view === 'Excel' ? $module : 'WFProperties') . '&view=' . $view . '&target=' . $module, 'linkicon' => '',
            ]);
        }
        return $links;
    }
}
