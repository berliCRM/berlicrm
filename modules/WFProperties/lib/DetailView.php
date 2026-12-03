<?php
/**
 * Adds a visible map/geocoding button to property and estate detail headers.
 *
 * @package WFPotsdam
 */
class WFGeoDetailView extends Vtiger_DetailView_Model
{
    /**
     * Add the map page as a basic header action, independently of ignored legacy detail links.
     *
     * @param array $linkParams Current module and record link parameters.
     * @return array Native detail links including the visible geodata action.
     */
    public function getDetailViewLinks($linkParams)
    {
        $links = parent::getDetailViewLinks($linkParams);
        $module = $this->getModule()->getName();
        $id = (int)$this->getRecord()->getId();
        if (Users_Privileges_Model::isPermitted($module, 'DetailView', $id)) {
            $links['DETAILVIEWBASIC'][] = Vtiger_Link_Model::getInstanceFromValues([
                'linktype' => 'DETAILVIEWBASIC', 'linklabel' => 'LBL_WF_MAP_GEODATA',
                'linkurl' => 'index.php?module=' . $module . '&view=Map&record=' . $id, 'linkicon' => '',
            ]);
        }
        return $links;
    }
}
