{*+***********************************************************************************
* The contents of this file are subject to the vtiger CRM Public License Version 1.0
* ("License"); You may not use this file except in compliance with the License
* The Original Code is:  vtiger CRM Open Source
* The Initial Developer of the Original Code is vtiger.
* Portions created by vtiger are Copyright (C) vtiger.
* All Rights Reserved.
*************************************************************************************}
{strip}
    <div class="span9 addMailBoxBlock">
	<form class="form-horizontal" id="mailBoxEditView" name="step1">
	    {assign var=FIELDS value=$MODULE_MODEL->getFields()}
	    {assign var=RECORD_EXISTS value=!empty($RECORD_ID)}
	    {assign var=USE_OAUTH value=$RECORD_MODEL->get('oauth_type')|lower eq 'office 365'}
		<input type="hidden" id="oauthId" name="oauthDraft" value="{$OAUTH_ID}">
		{if $RECORD_EXISTS}
			<input type="hidden" name="record" value="{$RECORD_MODEL->getId()}" />
			<input type="hidden" name="scannerOldName" value="{$RECORD_MODEL->getName()}" />
		{/if}
		<div class="addMailBoxStep">
			<div class="control-group" role="group" aria-labelledby="mailboxAuthMethodLabel">
				<div class="control-label" id="mailboxAuthMethodLabel">{vtranslate('LBL_MAILBOX_AUTH_METHOD', $QUALIFIED_MODULE)}</div>
				<div class="controls">
					<label class="radio">
						<input type="radio" name="oauth_type" value=""{if !$USE_OAUTH} checked{/if} />
						{vtranslate('LBL_MAILBOX_AUTH_PASSWORD', $QUALIFIED_MODULE)}
					</label>
					<label class="radio">
						<input type="radio" name="oauth_type" value="Office 365"{if $USE_OAUTH} checked{/if} />
						{vtranslate('LBL_MAILBOX_AUTH_MICROSOFT', $QUALIFIED_MODULE)}
					</label>
				</div>
			</div>
	    {foreach key=FIELD_NAME item=FIELD_MODEL from=$FIELDS}
                {if $FIELD_NAME eq 'oauth_type' || !$RECORD_MODEL->isFieldEditable($FIELD_MODEL)}
                    {continue}
                {/if}
                {assign var=OAUTH_FIELD value=$FIELD_NAME eq 'tenant_id' || $FIELD_NAME eq 'client_id' || $FIELD_NAME eq 'client_secret'}
                {assign var=FIELD_HIDDEN value=($FIELD_NAME eq 'password' && $USE_OAUTH) || ($OAUTH_FIELD && !$USE_OAUTH)}
                <div class="control-group"{if $FIELD_NAME eq 'password'} data-mailbox-auth="password"{elseif $OAUTH_FIELD} data-mailbox-auth="oauth"{/if}{if $FIELD_HIDDEN} hidden{/if}>
		    <div class="control-label">
                        <label{if $FIELD_MODEL->getFieldDataType() eq 'password' || $FIELD_MODEL->getFieldDataType() eq 'string'} for="{$FIELD_NAME}"{/if}>
                            {if $FIELD_MODEL->isMandatory() || $OAUTH_FIELD}<span class="redColor">*</span>&nbsp;{/if}
                            {vtranslate($FIELD_MODEL->get('label'),$QUALIFIED_MODULE)}
		    </label>
		</div>
		<div class="controls">
		    {assign var=FIELD_DATA_TYPE value=$FIELD_MODEL->getFieldDataType()}
		    {if $FIELD_DATA_TYPE eq 'password'}
                        <input type="password" name="{$FIELD_MODEL->getName()}" id="{$FIELD_MODEL->getName()}"{if $RECORD_EXISTS} value="{$RECORD_MODEL->get($FIELD_NAME)|escape:'html'}"{/if}
			{if $FIELD_MODEL->isMandatory()} data-validation-engine="validate[required]"{/if}{if $FIELD_HIDDEN} disabled{/if} />
		{elseif $FIELD_DATA_TYPE eq 'boolean'}
		    <input type="hidden" name="{$FIELD_MODEL->getName()}" value="0" />
		    <input type="checkbox" name="{$FIELD_MODEL->getName()}" 
			   {assign var=RECORD_ID value=$RECORD_MODEL->getId()}
		    {if ($RECORD_MODEL->get($FIELD_MODEL->getName()) eq '1') || (empty($RECORD_ID))}checked{/if} />
	    {elseif $FIELD_DATA_TYPE eq 'picklist'}
		{assign var=PICKLIST_VALUES value=$FIELD_MODEL->getPickListValues()}
		{assign var=FIELD_VALUE value=$RECORD_MODEL->get($FIELD_NAME)}
		{if $FIELD_MODEL->getName() eq 'time_zone' && empty($FIELD_VALUE)}
		    {assign var=FIELD_VALUE value=" "}
		{/if}
		<select name="{$FIELD_MODEL->getName()}" class="select2" style="min-width:220px"
			{* to show dropdown above *}
			{if $FIELD_MODEL->getName() eq 'time_zone'}
			    data-dropdownCssClass="select2-drop-above"
			{/if}
			>
		    {if $FIELD_MODEL->getName() eq 'time_zone'}
			{* since in time zone its array of value and key, since there will mutiple areas with same time_zone *}
			{foreach item=PICKLIST_VALUE key=PICKLIST_KEY from=$PICKLIST_VALUES}
			    <option value="{$PICKLIST_KEY}" {if $FIELD_VALUE eq $PICKLIST_KEY} selected {/if} >{vtranslate($PICKLIST_VALUE,$QUALIFIED_MODULE)}</option>
			{/foreach}
		    {else}
			{foreach key=PICKLIST_KEY item=PICKLIST_VALUE from=$PICKLIST_VALUES}
			    <option value="{$PICKLIST_KEY}" {if $RECORD_MODEL->get($FIELD_NAME) eq $PICKLIST_KEY} selected {/if} >{$PICKLIST_VALUE}</option>
			{/foreach}
		    {/if}
		</select>
	    {elseif $FIELD_DATA_TYPE eq 'radio'}
		{assign var=RADIO_OPTIONS value=$FIELD_MODEL->getRadioOptions()}
		{foreach key=RADIO_NAME item=RADIO_VALUE from=$RADIO_OPTIONS}
		    <label class="radio inline">
			<input class="radio" type="radio" name="{$FIELD_MODEL->getName()}" id="{$FIELD_MODEL->getName()}" value="{$RADIO_NAME}" 
			{if $RECORD_EXISTS} {if $RECORD_MODEL->get($FIELD_NAME) eq $RADIO_NAME} checked {/if}
			{else}
			{if $RADIO_NAME eq 'imap4' || $RADIO_NAME eq 'ssl' || $RADIO_NAME eq 'novalidate-cert'} checked {/if} 
		    {/if} />
		{$RADIO_VALUE}
	    </label>
	{/foreach}
    {else}
	<input type="text" name="{$FIELD_MODEL->getName()}" id="{$FIELD_NAME}"
	{if $FIELD_MODEL->isMandatory()}data-validation-engine="validate[required]"{/if} value="{$RECORD_MODEL->get($FIELD_NAME)}"/>
{/if}
</div>
</div>
{/foreach}
</div>
<div class="pull-left" data-mailbox-auth="oauth"{if !$USE_OAUTH} hidden{/if} style="margin:20px 0;">
	<button class="btn" type="button" id="refresh_token_button"{if !$USE_OAUTH} disabled{/if}>
		{vtranslate('LBL_MAILBOX_CONNECT_MICROSOFT', $QUALIFIED_MODULE)}
	</button>
</div>
<div class="pull-right" style="margin:20px 0;">
    <button class="btn btn-success" type="submit"><strong>{vtranslate('LBL_NEXT', $QUALIFIED_MODULE)}</strong></button>
    <a class="cancelLink" type="reset" onclick="javascript:window.history.back();">{vtranslate('LBL_CANCEL', $QUALIFIED_MODULE)}</a>
</div>
</form>
</div>
{/strip}
