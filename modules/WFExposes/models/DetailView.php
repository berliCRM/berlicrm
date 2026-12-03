<?php
/**
 * Exposes the existing preview and document downloads in the native exposé detail header.
 *
 * @package WFPotsdam
 */

/** Adds an accessible entry point to Word and PDF output without changing download validation. */
class WFExposes_DetailView_Model extends Vtiger_DetailView_Model
{
    /**
     * Append the output page after the native header links for an authorized exposé.
     *
     * @param array $linkParams Current module and record link parameters.
     * @return array Native links including the visible Word/PDF preview action.
     */
    public function getDetailViewLinks($linkParams)
    {
        $links = parent::getDetailViewLinks($linkParams);
        $id = (int)$this->getRecord()->getId();
        if (Users_Privileges_Model::isPermitted('WFExposes', 'DetailView', $id)) {
            $links['DETAILVIEWBASIC'][] = Vtiger_Link_Model::getInstanceFromValues([
                'linktype' => 'DETAILVIEWBASIC', 'linklabel' => 'LBL_WF_EXPOSE_OUTPUT',
                'linkurl' => 'index.php?module=WFExposes&view=Preview&record=' . $id, 'linkicon' => '',
            ]);
        }
        return $links;
    }
}
