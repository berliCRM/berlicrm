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
	<div class="well contentsBackground">
		{if !$MODULE_PACKAGE_INSTALLATION_ALLOWED}
			<div class="alert alert-info" role="status">{vtranslate('LBL_MODULE_PACKAGE_INSTALLATION_BLOCKED', 'Settings:ModuleManager')}</div>
		{/if}
		<div class="row-fluid">
			<span class="span12">
					{foreach item=MODULE_MODEL key=MODULE_ID from=$ALL_MODULES}
						{assign var=MODULE_VERSION value=$MODULE_MODEL->get('version')|default:''|regex_replace:'/^\s+|\s+$/':''}
						{$MODULE_MODEL->get('name')}{if $MODULE_VERSION ne ''} ({$MODULE_VERSION|escape:'html'}){/if}  &nbsp;&nbsp;
						{if $MODULE_MODEL->isEntityModule() eq true}
							{$MODULE_MODEL->getSettingLinks()} &nbsp;&nbsp; 
						{/if}<br>
					{/foreach}
			</span>
			
		</div>
		
	</div>
{/strip}