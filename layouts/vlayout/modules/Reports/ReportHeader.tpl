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
    <div class="container-fluid">
        <div class="row-fluid reportsDetailHeader">
			<input type="hidden" name="date_filters" data-value='{json_encode($DATE_FILTERS)}' />
            <form id="detailView" onSubmit="return false;">
            <input type="hidden" name="date_filters" data-value='{Vtiger_Util_Helper::toSafeHTML(json_encode($DATE_FILTERS))}' />
            <br>
            <div class="reportHeader row-fluid">
                <div class="span3">
                    <div class="btn-toolbar">
 						{if $PRIMARY_MODULE eq 'Contacts' || $PRIMARY_MODULE eq 'Leads'}
							<div class="btn-group">
						        <span class="btn-group">
									<button class="btn dropdown-toggle" data-toggle="dropdown">
										<strong>{vtranslate('LBL_SPECIAL_EXPORTS',$MODULE)}</strong>
										<i class="caret"></i>
									</button>
									<ul class="dropdown-menu pull-right">
										<li>
											<a href="javascript:callMailChimpList.showlist('{$RECORD_ID}','{$PRIMARY_MODULE}');">{vtranslate('LBL_EXPORT_TO_MC',$MODULE)}</a>
										</li>
										<li>
											<a href="javascript:callCampaignList.showlist('{$RECORD_ID}','{$PRIMARY_MODULE}');">{vtranslate('LBL_EXPORT_TO_CAMP',$MODULE)}</a>
										</li>
										<li>
											<a href="javascript:callCleverReachList.showlist('{$RECORD_ID}','{$PRIMARY_MODULE}');">{vtranslate('LBL_EXPORT_TO_CR',$MODULE)}</a>
										</li>
										{if $PRIMARY_MODULE eq 'Contacts'}
											<li>
												<a href="javascript:callVerteilerList.showlist('{$RECORD_ID}','{$PRIMARY_MODULE}');">{vtranslate('LBL_EXPORT_TO_VERTEILER',$MODULE)}</a>
											</li>
										{/if}
									<ul>
								</span>
							</div>
						{/if}
                        {if $REPORT_MODEL->isEditable() eq true}
                            <div class="btn-group">
                                <button onclick='window.location.href="{$REPORT_MODEL->getEditViewUrl()}"' type="button" class="cursorPointer btn">
                                    <strong>{vtranslate('LBL_CUSTOMIZE',$MODULE)}</strong>&nbsp;
                                    <i class="icon-pencil"></i>
                                </button>
                            </div>
                        {/if}
                        {if $PRIMARY_MODULE eq 'Invoice'}
                            <div class="btn-group">
                                <button onclick='window.location.href="index.php?module=Reports&view=DatevExport&record={$RECORD_ID}"' type="button" class="cursorPointer btn btn-info">
                                    <strong>{vtranslate('LBL_DATEV_EXPORT',$MODULE)}</strong>
                                </button>
                            </div>
                        {/if}
                        <div class="btn-group">
                            <button onclick='window.location.href="{$REPORT_MODEL->getDuplicateRecordUrl()}"' type="button" class="cursorPointer btn">
                                <strong>{vtranslate('LBL_DUPLICATE',$MODULE)}</strong>
                            </button>
                        </div>
                    </div>
                </div>
                <div class='span5 textAlignCenter'>
                    <h3>{vtranslate($REPORT_MODEL->getName(),$MODULE)}</h3>
                    <div id="noOfRecords">{vtranslate('LBL_NO_OF_RECORDS',$MODULE)} <span id="countValue">{$COUNT}</span>
						{if $COUNT > $DISPLAYLIMIT}
							<span class="redColor" id="moreRecordsText"> ({vtranslate('LBL_MORE_RECORDS_TXT1',$MODULE)}&nbsp;{$DISPLAYLIMIT}&nbsp;{vtranslate('LBL_MORE_RECORDS_TXT2',$MODULE)})</span>
						{else}
							<span class="redColor hide" id="moreRecordsText">  ({vtranslate('LBL_MORE_RECORDS_TXT1',$MODULE)}&nbsp;{$DISPLAYLIMIT}&nbsp;{vtranslate('LBL_MORE_RECORDS_TXT2',$MODULE)})</span>
                    {/if}
                    </div>
                </div>
                <div class='span4'>
                    <span class="pull-right">
                        <div class="btn-toolbar">
                            {foreach item=DETAILVIEW_LINK from=$DETAILVIEW_LINKS}
                                {assign var=LINKNAME value=$DETAILVIEW_LINK->getLabel()}
                                <div class="btn-group">
                                    <button class="btn reportActions" name="{$LINKNAME}" data-href="{$DETAILVIEW_LINK->getUrl()}">
                                        <strong>{$LINKNAME}</strong>
                                    </button>
                                </div>
                            {/foreach}
                        </div>
                    </span>
                </div>
            </div>
			<br>
            <div class="row-fluid">
                <input type="hidden" id="recordId" value="{$RECORD_ID}" />
                {assign var=RECORD_STRUCTURE value=array()}
                {assign var=PRIMARY_MODULE_LABEL value=vtranslate($PRIMARY_MODULE, $PRIMARY_MODULE)}
                {foreach key=BLOCK_LABEL item=BLOCK_FIELDS from=$PRIMARY_MODULE_RECORD_STRUCTURE}
                    {assign var=PRIMARY_MODULE_BLOCK_LABEL value=vtranslate($BLOCK_LABEL, $PRIMARY_MODULE)}
                    {assign var=key value="$PRIMARY_MODULE_LABEL $PRIMARY_MODULE_BLOCK_LABEL"}
                    {if $LINEITEM_FIELD_IN_CALCULATION eq false && $BLOCK_LABEL eq 'LBL_ITEM_DETAILS'}
                        {* dont show the line item fields block when Inventory fields are selected for calculations *}
                    {else}
                        {$RECORD_STRUCTURE[$key] = $BLOCK_FIELDS}
                    {/if}
                {/foreach}
                {foreach key=MODULE_LABEL item=SECONDARY_MODULE_RECORD_STRUCTURE from=$SECONDARY_MODULE_RECORD_STRUCTURES}
                    {assign var=SECONDARY_MODULE_LABEL value=vtranslate($MODULE_LABEL, $MODULE_LABEL)}
                    {foreach key=BLOCK_LABEL item=BLOCK_FIELDS from=$SECONDARY_MODULE_RECORD_STRUCTURE}
                        {assign var=SECONDARY_MODULE_BLOCK_LABEL value=vtranslate($BLOCK_LABEL, $MODULE_LABEL)}
                        {assign var=key value="$SECONDARY_MODULE_LABEL $SECONDARY_MODULE_BLOCK_LABEL"}
                        {$RECORD_STRUCTURE[$key] = $BLOCK_FIELDS}
                    {/foreach}
                {/foreach}
                {include file='AdvanceFilter.tpl'|@vtemplate_path RECORD_STRUCTURE=$RECORD_STRUCTURE ADVANCE_CRITERIA=$SELECTED_ADVANCED_FILTER_FIELDS COLUMNNAME_API=getReportFilterColumnName}
                <div class="row-fluid">
                    <div class="textAlignCenter">
                        <button class="btn generateReport" data-mode="generate" value="{vtranslate('LBL_GENERATE_NOW',$MODULE)}"/>
                            <strong>{vtranslate('LBL_GENERATE_NOW',$MODULE)}</strong>
                        </button>&nbsp;
                        <button class="btn btn-success generateReport" data-mode="save" value="{vtranslate('LBL_SAVE',$MODULE)}"/>
                            <strong>{vtranslate('LBL_SAVE',$MODULE)}</strong>
                        </button>
                    </div>
                </div>
				<br>
            </div>
           </form>
        </div>
	<div id="reportContentsDiv">
{/strip}
