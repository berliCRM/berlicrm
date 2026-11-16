<?php
/** Optional full-width view of the configured global search. */
class Vtiger_GlobalSearch_View extends Vtiger_Basic_View {
    /**
     * Allow the search page; its queries and tables enforce module and record access.
     * @param Vtiger_Request $request Current request.
     * @return bool Whether the page itself is available.
     */
    public function checkPermission(Vtiger_Request $request) {
        return true;
    }

    /**
     * Use the standard CRM header with a full-width results area.
     * @param Vtiger_Request $request Current request.
     * @return string Header template.
     */
    protected function preProcessTplName(Vtiger_Request $request): string {
        return 'GlobalSearchPreProcess.tpl';
    }

    /**
     * Name the browser tab after the search view.
     * @param Vtiger_Request $request Current request.
     * @return string Translated title.
     */
    public function getPageTitle(Vtiger_Request $request): string {
        return vtranslate('LBL_GLOBAL_SEARCH_DETAILED', 'Search');
    }

    /**
     * Reuse configured search fields, module ordering, limits and diagnostics.
     * The optional form button reruns the search in the opposite record-ID order.
     * A selected module is loaded ten records at a time using stable server pages.
     * Overview continuations retain their initial slice length and global search scope.
     * Explicit Ajax paging requests render only the results fragment, without chrome.
     * @param Vtiger_Request $request Current request.
     * @return void
     */
    public function process(Vtiger_Request $request) {
        $value = $request->get('value');
        $value = is_scalar($value) ? trim((string)$value) : '';
        $module = $request->get('searchModule');
        $module = is_string($module) && $module !== '' ? $module : false;
        $recordOrder = Vtiger_GlobalSearch_Model::normalizeRecordOrder($request->get('recordOrder'));
        $modulePage = $module ? Vtiger_GlobalSearch_Model::normalizePage($request->get('page')) : null;
        $overviewFlag = $request->get('overviewPaging');
        $overviewPaging = $module && ($overviewFlag === '1' || $overviewFlag === 1);
        $overviewSize = $overviewPaging ? Vtiger_GlobalSearch_Model::normalizeFirstPageSize($request->get('firstPageSize')) : null;
        $pagingOptions = array('first_page_size'=>$overviewSize ?? 10,'global_scope'=>$overviewPaging);
        $reverseOrder = $request->get('reverseRecordOrder');
        if ($reverseOrder === '1' || $reverseOrder === 1) {
            $recordOrder = $recordOrder === 'DESC' ? 'ASC' : 'DESC';
            $modulePage = $module ? 1 : null;
        }
        // Overview slices and their Ajax continuations must use the same stable order.
        $queryOrder = $recordOrder === '' ? 'ASC' : $recordOrder;
        $result = Vtiger_Record_Model::getSearchResultWithDiagnostics($value, $module, true, $queryOrder, $modulePage, $pagingOptions);
        if ($module && $modulePage > 1) {
            $total = $result['module_counts'][$module] ?? null;
            $lastPage = $total === null ? null : 1 + (int)ceil(max(0,$total - $result['first_page_size']) / 10);
            $retryPage = $lastPage !== null && $modulePage > $lastPage ? $lastPage : null;
            if ($retryPage === null && empty($result['records']) && $total === null) {
                $retryPage = 1;
            }
            if ($retryPage !== null) {
                $result = Vtiger_Record_Model::getSearchResultWithDiagnostics($value, $module, true, $queryOrder, $retryPage, $pagingOptions);
            }
        }
        $groups = Vtiger_GlobalSearch_Model::getGroups($result['records'], $value, $result['module_counts'], $recordOrder);
        $groups = Vtiger_GlobalSearch_Model::addServerPaging($groups, $result, $value, $queryOrder, $overviewSize);
        $viewer = $this->getViewer($request);
        $viewer->assign('SEARCH_KEY', $value);
        $viewer->assign('SEARCH_MODULE', $module);
        $viewer->assign('SEARCH_RECORD_ORDER', $recordOrder);
        $viewer->assign('SEARCH_PAGE_URL', Vtiger_GlobalSearch_Model::getUrl($value, $module, $queryOrder, $result['page'], $overviewSize));
        $viewer->assign('SEARCH_GROUPS', $groups);
        $viewer->assign('SEARCH_SKIPPED_MODULES', $result['skipped_modules']);
        $viewer->assign('SEARCH_COUNT_FAILED_MODULES', $result['count_failed_modules']);
        $viewer->assign('SEARCH_LIMIT_REACHED', $result['limit_reached']);
        $viewer->assign('ROWS_LIMIT', $result['limit']);
        $viewer->assign('SEARCH_TOTAL', array_sum(array_map(function ($group) { return count($group['rows']); }, $groups)));
        $viewer->assign('GLOBAL_SEARCH_RESULT_LINK_TARGET',
            ($GLOBALS['global_search_result_link_target'] ?? '_blank') === '_self' ? '_self' : '_blank');
        $pagingOnly = $request->get('pagingOnly');
        $partial = $module && $request->isAjax() && ($pagingOnly === '1' || $pagingOnly === 1);
        $viewer->view($partial ? 'GlobalSearchResults.tpl' : 'GlobalSearch.tpl', 'Vtiger');
    }

    /**
     * Load independent pagination for the result tables.
     * @param Vtiger_Request $request Current request.
     * @return array CRM script models.
     */
    public function getHeaderScripts(Vtiger_Request $request): array {
        return array_merge(parent::getHeaderScripts($request),
            $this->checkAndConvertJsScripts(array('modules.Vtiger.resources.Vtiger', 'modules.Vtiger.resources.GlobalSearch')));
    }

    /**
     * Close the full-width results container and render the standard CRM footer.
     * @param Vtiger_Request $request Current request.
     * @return void
     */
    public function postProcess(Vtiger_Request $request): void {
        $this->getViewer($request)->view('IndexPostProcess.tpl', 'Vtiger');
        parent::postProcess($request);
    }

    /**
     * Require a normal authenticated read request; record access is checked per result.
     * @param Vtiger_Request $request Current request.
     * @return bool Read-access validation result.
     */
    public function validateRequest(Vtiger_Request $request): bool {
        return $request->validateReadAccess();
    }
}
