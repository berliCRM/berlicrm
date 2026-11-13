{literal}
<style>
#inactiveUserData { padding-top: 14px; }
#inactiveUserData .iu-heading { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; }
#inactiveUserData .iu-heading h3 { margin: 0; }
#inactiveUserData .iu-badge { background: #edf0f3; color: #4d5a69; border-radius: 12px; padding: 4px 10px; font-size: 12px; }
#inactiveUserData .iu-intro { max-width: 1100px; line-height: 1.7; margin-bottom: 20px; color: #647180; }
#inactiveUserData .iu-page-selection { color: #647180; }
#inactiveUserData .iu-card { background: #fff; border: 1px solid #dfe3e8; border-radius: 6px; margin-bottom: 18px; box-sizing: border-box; }
#inactiveUserData .iu-controls { display: flex; align-items: flex-end; flex-wrap: wrap; gap: 14px 20px; padding: 18px 20px; }
#inactiveUserData .iu-filters { background: #f7f8fa; }
#inactiveUserData .iu-controls label { margin: 0; color: #526170; font-weight: 600; line-height: 1.6; }
#inactiveUserData .iu-controls select { display: block; width: 280px; max-width: 100%; margin: 5px 0 0; font-weight: normal; }
#inactiveUserData .iu-controls .btn { margin: 0; min-height: 30px; }
#inactiveUserData .iu-transfer { border-left: 4px solid #8b98a7; }
#inactiveUserData .iu-selected { padding: 5px 10px; border-radius: 12px; background: #edf0f3; color: #526170; white-space: nowrap; }
#inactiveUserData .iu-page-info { display: flex; justify-content: space-between; flex-wrap: wrap; gap: 8px; margin: 16px 0; color: #647180; }
#inactiveUserData .iu-module-heading { display: flex; justify-content: space-between; align-items: center; padding: 13px 16px; border-bottom: 1px solid #dfe3e8; background: #f7f8fa; border-radius: 6px 6px 0 0; }
#inactiveUserData .iu-module-heading h4 { margin: 0; }
#inactiveUserData .iu-table-scroll { overflow-x: auto; }
#inactiveUserData .iu-module-card table { margin: 0; border: 0; width: 100%; min-width: 760px; table-layout: fixed; }
#inactiveUserData .iu-module-card th { background: #fff; color: #647180; font-size: 12px; }
#inactiveUserData .iu-module-card th, #inactiveUserData .iu-module-card td { padding: 11px 14px; vertical-align: middle; }
#inactiveUserData .iu-module-card td { border-top: 1px solid #edf0f3; }
#inactiveUserData .iu-module-card tbody tr:hover { background: #f7f9fb; }
#inactiveUserData .iu-module-card input[type=checkbox] { margin: 0; }
#inactiveUserData .iu-record-label { display: inline-block; max-width: calc(100% - 80px); vertical-align: middle; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
#inactiveUserData .iu-record-label + small { margin-left: 8px; }
#inactiveUserData .iu-owner { overflow-wrap: anywhere; }
#inactiveUserData .iu-modified { white-space: nowrap; color: #647180; }
#inactiveUserData .iu-empty { padding: 30px; text-align: center; color: #647180; }
@media (max-width: 900px) {
    #inactiveUserData .iu-controls label { width: 100%; }
    #inactiveUserData .iu-controls select { width: 100%; }
}
</style>
{/literal}
{strip}
<div class="container-fluid" id="inactiveUserData">
    <div class="iu-heading"><h3>{vtranslate('LBL_INACTIVE_USER_DATA',$QUALIFIED_MODULE)}</h3><span class="iu-badge">{$IU_DATA.total|escape:'html'} {vtranslate('LBL_IU_RESULTS',$QUALIFIED_MODULE)}</span></div>
    <hr>
    <p class="iu-intro muted">{vtranslate('LBL_IU_HELP',$QUALIFIED_MODULE)}</p>
    <form class="iu-card iu-controls iu-filters" method="get" action="index.php">
        <input type="hidden" name="parent" value="Settings">
        <input type="hidden" name="module" value="Vtiger">
        <input type="hidden" name="view" value="inactiveUserData">
        <label>{vtranslate('LBL_IU_OWNER',$QUALIFIED_MODULE)}
            <select name="owner"><option value="">{vtranslate('LBL_ALL',$QUALIFIED_MODULE)}</option>
                {foreach $IU_INACTIVE_USERS as $ID=>$NAME}<option value="{$ID|escape:'html'}"{if $IU_OWNER == $ID} selected{/if}>{$NAME|escape:'html'}</option>{/foreach}
            </select>
        </label>
        <label>{vtranslate('LBL_MODULE',$QUALIFIED_MODULE)}
            <select name="source_module"><option value="">{vtranslate('LBL_ALL',$QUALIFIED_MODULE)}</option>
                {foreach $IU_DATA.modules as $NAME}<option value="{$NAME|escape:'html'}"{if $IU_MODULE == $NAME} selected{/if}>{vtranslate($NAME,$NAME)|escape:'html'}</option>{/foreach}
            </select>
        </label>
        <button class="btn" type="submit"><i class="icon-filter" aria-hidden="true"></i> {vtranslate('LBL_IU_FILTER',$QUALIFIED_MODULE)}</button>
    </form>
    <div class="iu-card iu-controls iu-transfer">
        <label>{vtranslate('LBL_IU_TARGET',$QUALIFIED_MODULE)}
            <select class="iu-target"><option value="">{vtranslate('LBL_SELECT_OPTION',$QUALIFIED_MODULE)}</option>
                {foreach $IU_ACTIVE_USERS as $ID=>$NAME}<option value="{$ID|escape:'html'}">{$NAME|escape:'html'}</option>{/foreach}
            </select>
        </label>
        <button class="btn btn-success iu-submit" type="button" disabled><i class="icon-share-alt icon-white" aria-hidden="true"></i> {vtranslate('LBL_IU_TRANSFER',$QUALIFIED_MODULE)}</button>
        <span class="iu-selected" aria-live="polite"></span>
    </div>
    <p class="iu-page-selection">{vtranslate('LBL_IU_PAGE_SELECTION',$QUALIFIED_MODULE)}</p>
    <div class="iu-page-info"><span>{vtranslate('LBL_IU_RESULTS',$QUALIFIED_MODULE)} {$IU_DATA.first|escape:'html'}–{$IU_DATA.last|escape:'html'} / {$IU_DATA.total|escape:'html'}</span>
        <span>{vtranslate('LBL_IU_PAGE',$QUALIFIED_MODULE)} {$IU_DATA.page|escape:'html'} / {$IU_DATA.pages|escape:'html'}</span>
    </div>
    {foreach $IU_GROUPS as $SOURCE_MODULE=>$ROWS}
        <section class="iu-card iu-module-card">
        <div class="iu-module-heading"><h4 class="themeTextColor">{vtranslate($SOURCE_MODULE,$SOURCE_MODULE)|escape:'html'}</h4><span class="iu-badge">{$ROWS|@count}</span></div>
        <div class="iu-table-scroll">
            <table class="table">
                <colgroup><col style="width:44px;"><col style="width:46%;"><col style="width:30%;"><col></colgroup>
                <thead><tr>
                    <th style="width:24px;"><input type="checkbox" class="iu-select-all" aria-label="{vtranslate('LBL_IU_SELECT_MODULE',$QUALIFIED_MODULE)|escape:'html'}"></th>
                    <th>{vtranslate('LBL_IU_RECORD',$QUALIFIED_MODULE)}</th>
                    <th>{vtranslate('LBL_IU_OWNER',$QUALIFIED_MODULE)}</th>
                    <th>{vtranslate('LBL_IU_MODIFIED',$QUALIFIED_MODULE)}</th>
                </tr></thead>
                <tbody>{foreach $ROWS as $ROW}<tr>
                    <td><input type="checkbox" class="iu-record" value="{$ROW.crmid|escape:'html'}" data-owner="{$ROW.smownerid|escape:'html'}" aria-label="#{$ROW.crmid|escape:'html'}"></td>
                    <td><span class="iu-record-label" title="{$ROW.label|escape:'html'}">{if $ROW.detail_url}<a href="{$ROW.detail_url|escape:'html'}" target="_blank" rel="noopener noreferrer">{/if}
                        {if $ROW.label}{$ROW.label|escape:'html'}{else}#{$ROW.crmid|escape:'html'}{/if}
                        {if $ROW.detail_url}</a>{/if}</span> <small class="muted">#{$ROW.crmid|escape:'html'}</small>
                    </td>
                    <td><a href="#" class="iu-owner" data-owner="{$ROW.smownerid|escape:'html'}" title="{vtranslate('LBL_IU_SELECT_OWNER',$QUALIFIED_MODULE)|escape:'html'}">{$ROW.owner_name|escape:'html'}</a></td>
                    <td class="iu-modified">{$ROW.modified_display|escape:'html'}</td>
                </tr>{/foreach}</tbody>
            </table>
        </div>
        </section>
    {foreachelse}<div class="iu-card iu-empty"><i class="icon-ok" aria-hidden="true"></i> {vtranslate('LBL_IU_EMPTY',$QUALIFIED_MODULE)}</div>{/foreach}
    <div class="row-fluid" style="margin:16px 0;">
        {if $IU_DATA.page > 1}<a class="btn" href="{$IU_PREVIOUS|escape:'html'}">{vtranslate('LBL_IU_PREVIOUS',$QUALIFIED_MODULE)}</a>{/if}
        {if $IU_DATA.page < $IU_DATA.pages}<a class="btn pull-right" href="{$IU_NEXT|escape:'html'}">{vtranslate('LBL_IU_NEXT',$QUALIFIED_MODULE)}</a>{/if}
    </div>
</div>
{/strip}
