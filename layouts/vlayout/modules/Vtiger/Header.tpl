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
-->*}{strip}
<!DOCTYPE html>
<html>
	<head>
		<title>
			{if !empty($RECORD)}
				{assign var=SEQUENCE_NO_VALUE value=$RECORD->getSequenceNumberValue()}
			{/if}
			{vtranslate($PAGETITLE, $MODULE_NAME)}{if !empty($SEQUENCE_NO_VALUE)} ({$SEQUENCE_NO_VALUE}){/if} : {$smarty.server.HTTP_HOST|regex_replace:"/\..*/":""} 
		</title>
		<link id="favicon" REL="SHORTCUT ICON" HREF="layouts/vlayout/skins/images/favicon.ico">
		<meta name="viewport" content="width=device-width, initial-scale=0.7">
		<meta http-equiv="Content-Type" content="text/html; charset=UTF-8">
		<link rel="stylesheet" href="libraries/jquery/chosen/chosen.css" media="screen">
		<link rel="stylesheet" href="libraries/jquery/jquery-ui/css/custom-theme/jquery-ui-1.8.16.custom.css" media="screen">
		<link rel="stylesheet" href="libraries/jquery/select2/select2.css" media="screen">
		<link rel="stylesheet" href="libraries/bootstrap/css/bootstrap.css" media="screen">
		<link rel="stylesheet" href="resources/styles.css" type="text/css" media="screen">
		<link rel="stylesheet" href="libraries/jquery/posabsolute-jQuery-Validation-Engine/css/validationEngine.jquery.css">
		<link rel="stylesheet" href="libraries/jquery/select2/select2.css">
		<link rel="stylesheet" href="libraries/guidersjs/guiders-1.2.6.css">
		<link rel="stylesheet" href="libraries/jquery/pnotify/jquery.pnotify.default.css">
		<link rel="stylesheet" href="libraries/jquery/pnotify/use%20for%20pines%20style%20icons/jquery.pnotify.default.icons.css">
		<link rel="stylesheet" href="libraries/jquery/datepicker/css/datepicker.css" media="screen">
		{foreach key=index item=cssModel from=$STYLES}
            {if $cssModel->getHref() neq 'layouts/vlayout/skins/components.css'}
            <link rel="{$cssModel->getRel()}" href="{vresource_url($cssModel->getHref())}" type="{$cssModel->getType()}" media="{$cssModel->getMedia()}">
            {/if}
		{/foreach}
		{* Shared styles stay available when only the module content is replaced. *}
		<link rel="stylesheet" href="layouts/vlayout/skins/components.css?v=2" type="text/css" media="all">

		{* For making pages - print friendly *}
		<style type="text/css">
		@media print {
		.noprint { display:none; }
		}
		</style>

		{* This is needed as in some of the tpl we are using jQuery.ready *}
		<script type="text/javascript" src="libraries/jquery/jquery.min.js"></script>
		<!--[if IE]>
		<script type="text/javascript" src="libraries/html5shim/html5.js"></script>
		<script type="text/javascript" src="libraries/html5shim/respond.js"></script>
		<![endif]-->
		{* ends *}

		{* ADD <script> INCLUDES in JSResources.tpl - for better performance *}
	</head>

	<body data-skinpath="{$SKIN_PATH}" data-language="{$LANGUAGE}">
		<div id="js_strings" class="hide noprint">{$LANGUAGE_STRINGS|@json_encode:JSON_UNESCAPED_UNICODE}</div>
		{assign var=CURRENT_USER_MODEL value=Users_Record_Model::getCurrentUserModel()}
		<input type="hidden" id="start_day" value="{$CURRENT_USER_MODEL->get('dayoftheweek')}">
		<input type="hidden" id="row_type" value="{$CURRENT_USER_MODEL->get('rowheight')}">
		<input type="hidden" id="current_user_id" value="{$CURRENT_USER_MODEL->get('id')}">
		<input type="hidden" id="signaturetext" name="signaturetext" value="{$SIGNATURETEXT}" />
		<div id="page">
			<!-- container which holds data temporarly for pjax calls -->
			<div id="pjaxContainer" class="hide noprint"></div>
{/strip}
