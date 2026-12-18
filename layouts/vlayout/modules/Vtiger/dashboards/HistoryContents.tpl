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

{if $PAGE eq 1}
<div style='padding:5px;'>
	{/if}
	{if $HISTORIES neq false}
	{foreach key=INDEX item=HISTORY from=$HISTORIES}
			{assign var=MODELNAME value=get_class($HISTORY)}
			{if $MODELNAME == 'ModTracker_Record_Model'}
				{assign var=USER value=$HISTORY->getModifiedBy()}
				{assign var=TIME value=$HISTORY->getActivityTime()}
				{assign var=PARENT value=$HISTORY->getParent()}
				{assign var=MOD_NAME value=$HISTORY->getParent()->getModule()->getName()}
				{assign var=SINGLE_MODULE_NAME value='SINGLE_'|cat:$MOD_NAME}
				{assign var=TRANSLATED_MODULE_NAME value = vtranslate($SINGLE_MODULE_NAME ,$MOD_NAME)}
				{assign var=PROCEED value= TRUE}
				{if ($HISTORY->isRelationLink()) or ($HISTORY->isRelationUnLink())}
					{assign var=RELATION value=$HISTORY->getRelationInstance()}
					{assign var=LINKED_RECORD value=$RELATION->getLinkedRecord()}
					{if !$LINKED_RECORD}
						{assign var=PROCEED value= FALSE}
					{/if}
				{/if}
				{if $PROCEED}
					<div class="row-fluid">
						<div class='span1'>
							<img width='24px' src="{vimage_path($MOD_NAME|cat:'.png')}" alt="{$TRANSLATED_MODULE_NAME}" title="{$TRANSLATED_MODULE_NAME}" />&nbsp;&nbsp;
						</div>
						<div class="span11">
							<p class="pull-right muted" style="padding-right:5px;"><small title="{Vtiger_Util_Helper::formatDateTimeIntoDayString("$TIME")}">{Vtiger_Util_Helper::formatDateDiffInStrings("$TIME")}</small></p>
							{assign var=DETAILVIEW_URL value=$PARENT->getDetailViewUrl()}
							{if $HISTORY->isUpdate()}
								{assign var=FIELDS value=$HISTORY->getFieldInstances()}
								<div class="">
									<div><b>{$USER->getName()}</b> {vtranslate('LBL_UPDATED')} <a class="cursorPointer" {if stripos($DETAILVIEW_URL, 'javascript:')===0}
											onclick='{$DETAILVIEW_URL|substr:strlen("javascript:")}' {else} onclick='window.location.href="{$DETAILVIEW_URL}"' {/if}>
											{$PARENT->getName()}</a>
									</div>
									{foreach from=$FIELDS key=INDEX item=FIELD}
										{if $INDEX lt 2}
											{assign var=LINEITEM_PRODUCT value=$FIELD->getLineItemProduct()}
											{if $FIELD && $FIELD->getFieldInstance() && $FIELD->getFieldInstance()->isViewableInDetailView()}
												<div class='font-x-small'>
													<i>{if $LINEITEM_PRODUCT}{$LINEITEM_PRODUCT}&nbsp;{/if}{vtranslate($FIELD->getName(), $FIELD->getModuleName())}</i>
													{if $FIELD->get('prevalue') neq '' && $FIELD->get('postvalue') neq '' && !($FIELD->getFieldInstance()->getFieldDataType() eq 'reference' && ($FIELD->get('postvalue') eq '0' || $FIELD->get('prevalue') eq '0'))}
														&nbsp;{vtranslate('LBL_FROM')} <b>{Vtiger_Util_Helper::toVtiger6SafeHTML($FIELD->getDisplayValue(decode_html($FIELD->get('prevalue'))))}</b>
													{else if $FIELD->get('postvalue') eq '' || ($FIELD->getFieldInstance()->getFieldDataType() eq 'reference' && $FIELD->get('postvalue') eq '0')}
														&nbsp; <b> {vtranslate('LBL_DELETED')} </b> ( <del>{Vtiger_Util_Helper::toVtiger6SafeHTML($FIELD->getDisplayValue(decode_html($FIELD->get('prevalue'))))}</del> )
													{else}
														&nbsp;{vtranslate('LBL_CHANGED')}
													{/if}
													{if $FIELD->get('postvalue') neq '' && !($FIELD->getFieldInstance()->getFieldDataType() eq 'reference' && $FIELD->get('postvalue') eq '0')}
														{vtranslate('LBL_TO')} <b>{Vtiger_Util_Helper::toVtiger6SafeHTML($FIELD->getDisplayValue(decode_html($FIELD->get('postvalue'))))}</b>
													{/if}
												</div>
											{/if}
										{else}
											<a href="{$PARENT->getUpdatesUrl()}">{vtranslate('LBL_MORE')}</a>
											{break}
										{/if}
									{/foreach}
								</div>
							{else if $HISTORY->isCreate()}
								<div class=''  style='margin-top:5px'>
									<b>{$USER->getName()}</b> {vtranslate('LBL_ADDED')} <a class="cursorPointer" {if stripos($DETAILVIEW_URL, 'javascript:')===0}
										onclick='{$DETAILVIEW_URL|substr:strlen("javascript:")}' {else} onclick='window.location.href="{$DETAILVIEW_URL}"' {/if}>
										{$PARENT->getName()}</a>
								</div>
							{else if ($HISTORY->isRelationLink() || $HISTORY->isRelationUnLink())}












								{assign var=RELATION_PARENT value=$RELATION->getParent()->getParent()}
								{assign var=LINKED_RECORD_DETAIL_URL value=$LINKED_RECORD->getDetailViewUrl()}
								{assign var=PARENT_DETAIL_URL value=$RELATION_PARENT->getDetailViewUrl()}
								<div class='' style='margin-top:5px'>
									<b>{$USER->getName()}</b>
									{if $HISTORY->isRelationLink()}
										{vtranslate('LBL_ADDED', $MODULE_NAME)}
									{else}
										{vtranslate('LBL_REMOVED', $MODULE_NAME)}
									{/if}
									{if $LINKED_RECORD->getModuleName() eq 'Calendar'}
										{if isPermitted('Calendar', 'DetailView', $LINKED_RECORD->getId()) eq 'yes'}
											<a class="cursorPointer" {if stripos($LINKED_RECORD_DETAIL_URL, 'javascript:')===0} onclick='{$LINKED_RECORD_DETAIL_URL|substr:strlen("javascript:")}'
													{else} onclick='window.location.href="{$LINKED_RECORD_DETAIL_URL}"' {/if}>{$LINKED_RECORD->getName()}</a>
										{else}
											{vtranslate($LINKED_RECORD->getModuleName(), $LINKED_RECORD->getModuleName())}
										{/if}
									{else}
										<a class="cursorPointer" {if stripos($LINKED_RECORD_DETAIL_URL, 'javascript:')===0} onclick='{$LINKED_RECORD_DETAIL_URL|substr:strlen("javascript:")}'
												{else} onclick='window.location.href="{$LINKED_RECORD_DETAIL_URL}"' {/if}>{$LINKED_RECORD->getName()}</a>
									{/if}{vtranslate('LBL_FOR')} <a class="cursorPointer" {if stripos($PARENT_DETAIL_URL, 'javascript:')===0}
										onclick='{$PARENT_DETAIL_URL|substr:strlen("javascript:")}' {else} onclick='window.location.href="{$PARENT_DETAIL_URL}"' {/if}>
										{$RELATION_PARENT->getName()}</a>
								</div>
							{else if $HISTORY->isRestore()}
								<div class=''  style='margin-top:5px'>
									<b>{$USER->getName()}</b> {vtranslate('LBL_RESTORED')} <a class="cursorPointer" {if stripos($DETAILVIEW_URL, 'javascript:')===0}
										onclick='{$DETAILVIEW_URL|substr:strlen("javascript:")}' {else} onclick='window.location.href="{$DETAILVIEW_URL}"' {/if}>
										{$PARENT->getName()}</a>
								</div>
							{else if $HISTORY->isDelete()}
								<div class=''  style='margin-top:5px'>
									<b>{$USER->getName()}</b> {vtranslate('LBL_DELETED')} <a class="cursorPointer" {if stripos($DETAILVIEW_URL, 'javascript:')===0}
										onclick='{$DETAILVIEW_URL|substr:strlen("javascript:")}' {else} onclick='window.location.href="{$DETAILVIEW_URL}"' {/if}>
										{$PARENT->getName()}</a>
								</div>
							{/if}
						</div>
					</div>
				{/if}
			{else if $MODELNAME == 'ModComments_Record_Model'}
				{assign var=COMMENT_PARENT value=$HISTORY->getParentRecordModel()}
				<div class="row-fluid">
					<div class="span1">
						<image width='24px' src="{vimage_path('Comments.png')}"/>&nbsp;&nbsp;
					</div>
					<div class="span11">
						{assign var=COMMENT_TIME value=$HISTORY->getCommentedTime()}
						<p class="pull-right muted" style="padding-right:5px;"><small title="{Vtiger_Util_Helper::formatDateTimeIntoDayString("$COMMENT_TIME")}">{Vtiger_Util_Helper::formatDateDiffInStrings("$COMMENT_TIME")}</small></p>
						<div>
							<b>{$HISTORY->getCommentedByName()|escape:'html'}</b> {vtranslate('LBL_COMMENTED')} {vtranslate('LBL_ON')} <a class="textOverflowEllipsis" href="{$COMMENT_PARENT->getDetailViewUrl()}">{$COMMENT_PARENT->getName()}</a>
						</div>
						<div class='font-x-small'><i>"{nl2br($HISTORY->get('commentcontent'))}"</i></div>
					</div>
				</div>
			{/if}
		{/foreach}

		{if $NEXTPAGE}
			<div class="row-fluid">
				<div class="span12">
					<a href="javascript:;" class="load-more" data-page="{$PAGE}" data-nextpage="{$NEXTPAGE}" data-nextcursor="{$NEXTCURSOR|escape:'html'}">{vtranslate('LBL_MORE')}...</a>
				</div>
			</div>
		{/if}

	{else}
		<span class="noDataMsg">
		{vtranslate('LBL_NO_UPDATES_OR_COMMENTS', $MODULE_NAME)}
	</span>
	{/if}
	{if $PAGE eq 1}
</div>
{/if}
