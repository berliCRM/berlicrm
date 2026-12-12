{* Graphical reports on Home. All names are text; state JSON is escaped by the controller. *}
<div class="report-widget" data-state="{$REPORT_WIDGET_STATE}">
    <div class="dashboardWidgetHeader" style="padding:8px">
        <div style="display:flex;align-items:center;justify-content:space-between;gap:8px">
            <strong class="dashboardTitle" title="{vtranslate('LBL_REPORT_GRAPH', 'Vtiger')|escape:'html'}">{vtranslate('LBL_REPORT_GRAPH', 'Vtiger')}</strong>
            <span class="widgeticons">{include file="dashboards/DashboardHeaderIcons.tpl"|vtemplate_path:$MODULE_NAME}</span>
        </div>
        <label style="display:block;margin:6px 0 0">
            <span class="hide">{vtranslate('LBL_REPORT_WIDGET_SELECT', 'Vtiger')}</span>
            <select class="report-widget-select" style="width:100%;margin:0" aria-label="{vtranslate('LBL_REPORT_WIDGET_SELECT', 'Vtiger')|escape:'html'}">
                <option value="0">{vtranslate('LBL_REPORT_WIDGET_SELECT', 'Vtiger')}</option>
                {foreach from=$REPORTS key=REPORT_ID item=REPORT_NAME}
                    <option value="{$REPORT_ID}">{$REPORT_NAME|escape:'html'}</option>
                {/foreach}
            </select>
        </label>
    </div>
    <div class="dashboardWidgetContent" style="padding:8px;box-sizing:border-box">
        <p class="report-widget-message" role="status" aria-live="polite"></p>
        <div class="report-widget-chart" style="height:200px;width:100%"></div>
        <a class="report-widget-open" style="display:none">{vtranslate('LBL_REPORT_WIDGET_OPEN', 'Vtiger')}</a>
    </div>
    <span class="report-widget-labels hide"
        data-empty="{vtranslate('LBL_REPORT_WIDGET_EMPTY', 'Vtiger')|escape:'html'}"
        data-none="{vtranslate('LBL_REPORT_WIDGET_NONE', 'Vtiger')|escape:'html'}"
        data-no-data="{vtranslate('LBL_REPORT_WIDGET_NO_DATA', 'Vtiger')|escape:'html'}"
        data-unavailable="{vtranslate('LBL_REPORT_WIDGET_UNAVAILABLE', 'Vtiger')|escape:'html'}"
        data-error="{vtranslate('LBL_REPORT_WIDGET_ERROR', 'Vtiger')|escape:'html'}"
        data-loading="{vtranslate('LBL_LOADING', 'Vtiger')|escape:'html'}"></span>
</div>
