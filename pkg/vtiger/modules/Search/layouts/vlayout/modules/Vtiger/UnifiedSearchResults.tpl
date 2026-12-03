{*<!--
/*********************************************************************************
  ** The contents of this file are subject to the vtiger CRM Public License Version 1.0
   * ("License"); You may not use this file except in compliance with the License
   * The Original Code is:  vtiger CRM Open Source
   * The Initial Developer of the Original Code is vtiger.
   * Portions created by vtiger are Copyright (C) vtiger.
   * All Rights Reserved.
  *
 ********************************************************************************/
-->*}
{strip}
{assign var="totalCount" value=0}
{assign var="totalAllSearched" value=($ALL_RESULT_COUNT)}
{assign var="rowsLimit" value=($ROWS_LIMIT)}
{assign var="totalModulesSearched" value=count($MATCHING_RECORDS)}
{foreach key=module item=searchRecords from=$MATCHING_RECORDS}
    {assign var=modulesCount value=count($searchRecords)}
    {assign var="totalCount" value=$totalCount+$modulesCount}
{/foreach}
<div class="globalSearchResults">
	<div class="row-fluid">
		<div class="header highlightedHeader padding1per" style="position:relative;padding-right:30px;box-sizing:border-box;">
			<button type="button" class="close global-search-popup-close" data-dismiss="modal" title="{vtranslate('LBL_CLOSE','Vtiger')|escape:'html'}" aria-label="{vtranslate('LBL_CLOSE','Vtiger')|escape:'html'}" style="position:absolute;right:8px;top:4px;">&times;</button>
			{if $IS_ADVANCE_SEARCH }
				<div>
					<strong>
						{vtranslate('All',$MODULE)} {vtranslate('LBL_SEARCH_RESULTS',$MODULE)}:&nbsp;({$totalAllSearched})
					</strong>
				</div>
			{/if}
			<div class="row-fluid">
				<span class="span6"><strong>{vtranslate('LBL_SEARCH_RESULTS',$MODULE)}&nbsp;({$totalCount})</strong></span>
				{if $IS_ADVANCE_SEARCH }
				<span class="span6">
					<span class="pull-right">
						<a href="javascript:void(0);" id="showFilter">{vtranslate('LBL_SAVE_MODIFY_FILTER',$MODULE)}</a>
					</span>
				</span>
				{/if}
			</div>
		</div>
		<div class="contents">
			{if !empty($DETAILED_SEARCH_URL)}
				<div class="padding1per" style="padding:8px;border-bottom:1px solid #ddd;">
					<a class="btn btn-small" href="{$DETAILED_SEARCH_URL|escape:'html'}" target="_blank" rel="noopener noreferrer"><i class="icon-list-alt"></i> {vtranslate('LBL_GLOBAL_SEARCH_OPEN_DETAILED','Search')}</a>
				</div>
			{/if}
			{if !empty($SEARCH_SKIPPED_MODULES)}
				<div class="alert alert-warning" role="status">
					{vtranslate('LBL_GLOBAL_SEARCH_MODULES_UNAVAILABLE','Vtiger')}&nbsp;
					{foreach $SEARCH_SKIPPED_MODULES as $SKIPPED_MODULE name=skippedModules}{if !$smarty.foreach.skippedModules.first}, {/if}{vtranslate($SKIPPED_MODULE,$SKIPPED_MODULE)|escape:'html'}{/foreach}
				</div>
			{/if}
			{if !empty($SEARCH_LIMIT_REACHED) || ($IS_ADVANCE_SEARCH && $rowsLimit gt 0 && $totalCount eq $rowsLimit)}
				<div class='alert alert-block'>
					<button type=button class="close" data-dismiss="alert">&times;</button>
					{if $IS_ADVANCE_SEARCH}
						{vtranslate('LBL_GLOBAL_SEARCH_ADVANCED_LIMIT', 'Search')|sprintf:$rowsLimit}
					{elseif $SEARCH_MODULE}
						{vtranslate('LBL_GLOBAL_SEARCH_MODULE_LIMIT', 'Search')|sprintf:$rowsLimit}
					{else}
						{vtranslate('LBL_GLOBAL_SEARCH_POPUP_LIMIT', 'Search')|sprintf:$rowsLimit}
					{/if}
				</div>
			{/if}
		{foreach key=module item=searchRecords from=$MATCHING_RECORDS name=matchingRecords}
			{assign var="modulesCount" value=count($searchRecords)}
			<label class="clearfix">
				<strong>{vtranslate($module)}&nbsp;(
					{if !empty($SEARCH_MODULE_PREVIEWS[$module].more_than)}
						{assign var="previewMinimum" value=$SEARCH_MODULE_PREVIEWS[$module].more_than|cat:'+'}
						{vtranslate('LBL_GLOBAL_SEARCH_PREVIEW_OF','Search')|sprintf:$modulesCount:$previewMinimum}
					{elseif !empty($SEARCH_MODULE_PREVIEWS[$module]) && $SEARCH_MODULE_PREVIEWS[$module].total !== null && $SEARCH_MODULE_PREVIEWS[$module].total gt $modulesCount}
						{vtranslate('LBL_GLOBAL_SEARCH_PREVIEW_OF','Search')|sprintf:$modulesCount:$SEARCH_MODULE_PREVIEWS[$module].total}
					{else}{$modulesCount}{if !empty($SEARCH_MODULE_PREVIEWS[$module].has_more)}+{/if}{/if}
				)</strong>
				{if !empty($SEARCH_MODULE_PREVIEWS[$module].has_more) || !empty($SEARCH_MODULE_PREVIEWS[$module].may_have_more)}
					{assign var="moreLabel" value='LBL_GLOBAL_SEARCH_MORE_POSSIBLE'}
					{if !empty($SEARCH_MODULE_PREVIEWS[$module].has_more)}{assign var="moreLabel" value='LBL_GLOBAL_SEARCH_MORE_MATCHES'}{/if}
					<span class="global-search-module-more muted">&nbsp;&middot;&nbsp;
						{if !empty($SEARCH_MODULE_PREVIEW_URLS[$module])}<a href="{$SEARCH_MODULE_PREVIEW_URLS[$module]|escape:'html'}" target="_blank" rel="noopener noreferrer" title="{vtranslate('LBL_GLOBAL_SEARCH_OPEN_DETAILED','Search')|escape:'html'}">{/if}
						{vtranslate($moreLabel,'Search')|escape:'html'}
						{if !empty($SEARCH_MODULE_PREVIEW_URLS[$module])}</a>{/if}
					</span>
				{/if}
				{if {$smarty.foreach.matchingRecords.index+1} eq 1}
					<span class="pull-right"><p class="muted">{vtranslate('LBL_CREATED_ON', $MODULE)}</small></p></span>
				{/if}
			</label>
			<ul class="nav">
			{foreach item=recordObject from=$searchRecords name=globalSearch}
				{assign var="ID" value="{$module}_globalSearch_row_{$smarty.foreach.globalSearch.index+1}"}
				{assign var=DETAILVIEW_URL value=$recordObject->getDetailViewUrl()}
				<li id="{$ID}">
					<a id="{$ID}_link" class="cursorPointer" {if stripos($DETAILVIEW_URL, 'javascript:')===0}
							onclick='{$DETAILVIEW_URL|substr:strlen("javascript:")}' {else} href="{$DETAILVIEW_URL|escape:'html'}" target="{$GLOBAL_SEARCH_RESULT_LINK_TARGET}"{if $GLOBAL_SEARCH_RESULT_LINK_TARGET == '_blank'} rel="noopener noreferrer"{/if} {/if}>{$recordObject->getName()}
						<span id="{$ID}_time" class="pull-right" title="{Vtiger_Util_Helper::formatDateTimeIntoDayString($recordObject->get('createdtime'))}">{Vtiger_Util_Helper::formatDateDiffInStrings($recordObject->get('createdtime'))}</span>
					</a>
				</li>
			{foreachelse}
				<li>{vtranslate('LBL_NO_RECORDS', $module)}</li>
			{/foreach}
			</ul>
		{/foreach}
		</div>
	</div>
</div>
{/strip}
