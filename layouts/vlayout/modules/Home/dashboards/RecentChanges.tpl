<div class="activity-history ah-widget" data-state="{$HISTORY_STATE}" data-labels="{$HISTORY_LABELS}">
    <div class="dashboardWidgetHeader ah-widget-header">
        <div class="ah-widget-title"><strong class="dashboardTitle" title="{vtranslate('LBL_HISTORY_RECENT','Home')|escape:'html'}">{vtranslate('LBL_HISTORY_RECENT','Home')}</strong><span class="widgeticons">{include file="dashboards/DashboardHeaderIcons.tpl"|vtemplate_path:$MODULE_NAME}</span></div>
        <label class="crm-filter-field"><span class="ah-scope-label">{vtranslate('LBL_HISTORY_SCOPE','Home')}</span><select name="scope"><option value="all">{vtranslate('LBL_HISTORY_ALL','Home')}</option><option value="actor">{vtranslate('LBL_HISTORY_ACTOR','Home')}</option><option value="owner">{vtranslate('LBL_HISTORY_OWNER','Home')}</option></select></label>
    </div>
    <div class="dashboardWidgetContent"><div class="ah-status" role="status" aria-live="polite"></div><div class="ah-feed" aria-busy="false"></div></div>
    <div class="ah-widget-footer"><span>{vtranslate('LBL_HISTORY_WEEK','Home')}</span><a href="index.php?module=Home&amp;view=ActivityHistory">{vtranslate('LBL_HISTORY_MORE','Home')} →</a></div>
</div>
