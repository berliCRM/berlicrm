<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 * Reviewed by crm-now GmbH
 *************************************************************************************/
$languageStrings = array(
    'SINGLE_Verteiler' => 'Distribution List',
    'LBL_VERTEILER_INFORMATION' => 'Distribution List Information',
	'AddedBy'=>'added by',
    'LBL_SELECT_TO_LOAD_VERTEILER'=>'select Distribution List',
    'LBL_PARENT'=>'from List/Distribution List',
    'LBL_EXCEL_EXPORT' => 'Excel Export',
    'LBL_DELETE_SELECTED' => 'delete selected entries from Distribution List',
    'LBL_ADD_TO_TREE' => 'add to Distribution List',
    'LBL_SELECT_VERTEILER' => 'select Distribution List',
    'LBL_ADD_CONTACTS' => 'add Contact',
	
    'LBL_DISTRIBUTION_NAME' => 'List Name',
    'LBL_DSITRIBUTION_TYPE' => 'List Type',
    'LBL_DISTRIBITON_STATUS' => 'List Status',
    'LBL_DISTRIBUTION_NO' => 'Distribution List No.',
    'LBL_DISTRIBUTION_USAGE' => 'List Usage',
	
	//pick lists
    'Post Distribution' => 'Post Distribution',
    'Mailing' => 'Mailing',
    'other Distribution' => 'other Distribution List',

    'planning' => 'planning',
    'active' => 'active',
    'old' => 'old',
	
    'LBL_ACTIONS' => 'Actions',
    'LBL_FIND_DUPLICATES' => 'find Duplicates',
    'LBL_PLACEHOLDER_SEARCH' => 'search Distribution List',
    'LBL_EMAILS' => 'Emails',
    'LBL_DUPLICATE_SEARCH' => 'Duplicate Search',
    'LBL_NO_DUPLICATES' => 'There are no duplicates in this distribution list.',
    'LBL_DUPLICATES_CRITERIA' => 'The search covers the entire distribution list. Entries match if they have the same primary email address or contain the same contact multiple times. Email comparisons ignore case and spaces around the address. Empty email addresses alone are not considered a match.',
    'LBL_DUPLICATES_COMMENT' => 'Automatic cleanup keeps the most recently added entry in each group. For older entries without a recorded time, the entry that will be kept is also marked.',
    'LBL_DUPLICATES_SAME_CONTACT' => 'Same contact listed multiple times',
    'LBL_DUPLICATES_SAME_EMAIL' => 'Same primary email address',
    'LBL_DUPLICATES_KEEP_MARKER' => 'Kept during automatic cleanup',
    'LBL_DUPLICATES_KEEP_ONE' => 'Clear at least one removal checkbox in each group to keep an entry.',
    'LBL_DUPLICATES_FAILED' => 'The duplicate search or cleanup could not be completed.',
    'LBL_FIRSTNAME' => 'First Name',
    'LBL_LASTNAME' => 'Last Name',
    'LBL_ORG' => 'Organization',
    'LBL_EMAIL' => 'Email',
    'LBL_ADDEDBY' => 'added by',
    'LBL_FROM_LIST' => 'from/List/Distribution List',
    'LBL_DELETE' => 'delete',
    'LBL_CANCEL' => 'Cancel',
	'LBL_MANUAL_DELETE' => 'Delete Selected Duplicates',
	'LBL_AUTOMATIC_DELETE' => 'Delete All Duplicates Automatically',
    'LBL_ENTRIES' => 'Entries',
    'LBL_FILTERED' => 'filtered',

    'LBL_EXPORT_OPTION' => 'Export Options',
    'LBL_EXPORT_DESCRIPTION' => 'Please select a CRM module to which the contacts from this distribution list should be exported.',
    'LBL_EXPORT_BUTTON' => 'Export',

    'LBL_CHECK_E-MAIL_HEADER' => 'Email Validation',
    'LBL_CHECK_E-MAIL_DESCRIPTION' => 'Incorrect email addresses have been found. The mailing list can only be used if the email addresses are correct.',
    'LBL_CHECK_E-MAIL_FALSE' => 'Incorrect email addresses:',
    'LBL_CHECK_E-MAIL_CLOSE' => 'Close',
    'LBL_Check_E-MAIL' => 'Check email',
    'LBL_CHECK_E-MAIL_TRUE' => 'All containing email addresses have no errors.',
    'LBL_CHECK_E-MAIL_ALL-DETAIL' => 'All details',

    'LBL_MODULE_EDIT_PERMISSION_DENIED' => 'You do not have permission to modify data for this CRM module.',
	'LBL_SPECIAL_EXPORT' => 'Special Exports',
	'LBL_EXPORT_STEP1' => '1. Select Module',
	'LBL_EXPORT_STEP2' => '2. Select Module Entry',
	'LBL_TRACKERINFO' => 'Contacs have been exported to: ',
 	'LBL_CHOSEN_MODUL' => 'Select Module',
	'LBL_CHOSEN_ENTRY' => 'Select Module Entry',	
    );
    
$jsLanguageStrings = array(   
    'JS_LBL_ARE_YOU_SURE_YOU_WANT_TO_ADD_THIS_FILTER' => 'Are you sure that you want to add this list? The process cannot be undone.',
    'JS_LBL_ARE_YOU_SURE_YOU_WANT_TO_ADD_THIS_VERTEILER' => 'Are you sure that you want to this Distribution List? The process cannot be undone.',
    'JS_LBL_ARE_YOU_SURE_YOU_WANT_TO_REMOVE_ENTRIES' => 'Are you sure that you want to delete these entries from the Distribution List?',
    'JS_LBL_PLEASE_SELECT_ENTRIES' => 'There are no selected entries to delete.',
    'JS_LBL_NO_RECORDS' => 'The List does not contain any data.',
    'JS_LBL_MODULE_ERROR' => 'Export not possible',
    'JS_LBL_NO_EXPORT' => 'You may export a distribution list to Campaigns, Mailchimp or CleverReach, but none of these modules are activated.',
	'JS_LBL_NO_EXPORT_SELECTION' => 'You have not selected a list.',
	'JS_LBL_EXPORT_TITLE' => 'Export completed',
	'JS_LBL_EXPORT_FINISHED' => 'The data has been exported.',
	'JS_INTERNAL_ERROR' => 'internal error',
	'JS_INTERNAL_ERROR_MESSAGE1' => 'the order could not be processed',
	'JS_INTERNAL_ERROR_MESSAGE2' => 'Internal error, please contact your CRM administrator',
    'JS_LBL_EMAIL_ERROR' => 'No email check possible',
    'JS_DUPLICATES_FAILED' => 'The duplicate search or cleanup could not be completed.',
    'JS_LBL_REMOVE_ENTRIES_FAILED' => 'The selected entries could not be removed from the distribution list.',
    'JS_LBL_NO_EMAIL' => 'There is no email available',
    );