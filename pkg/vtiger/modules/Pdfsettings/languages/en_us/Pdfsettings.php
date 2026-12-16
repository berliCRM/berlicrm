<?php
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/

$languageStrings = Array(
	//common
	'Pdfsettings' => 'PDF Settings',
	'LBL_MODULE_NAME' => 'PDF Settings',
	'LBL_SETTINGS' => 'Settings',
	'LBL_PDF_CONFIGURATOR'=>'PDF Settings',

	'LBL_PDFCONFIGURATOR' =>'PDF Settings',
	'LBL_PDFCONFIGURATOR_SHORT' =>'PDF Settings',
	'LBL_PDFCONFIGURATOR_DESCRIPTION' =>'configure the PDF output for quotes, orders and invoices',
	'LBL_PDFCONFIGURATOR_ENABLE' =>'disable for users',
	'LBL_PDFCONFIGURATOR_NET_PRICE' => 'Show net price',
	'LBL_PDFCONFIGURATOR_HIDE_EMPTY_DISCOUNT' => 'Hide discount column when no line item is discounted',
	'LBL_PDFCONFIGURATOR_QUOTES' =>'Settings For Quotes',
	'LBL_PDFCONFIGURATOR_INVOICES' =>'Settings For Invoices',
	'LBL_PDFCONFIGURATOR_SO' =>'Settings For Sales Order Confirmations',
	'LBL_PDFCONFIGURATOR_PO' =>'Settings For Purchase Orders',
	'LBL_GLOBAL_LETTERHEAD' => 'Global letterhead',
	'LBL_FIRST_PAGE_LETTERHEAD' => 'Letterhead for the first page',
	'LBL_CONTINUATION_PAGE_LETTERHEAD' => 'Letterhead from the second page onward',
	'LBL_NO_LETTERHEAD' => 'No letterhead',
	'LBL_LETTERHEAD_HELP' => 'Active, internally stored, single-page PDFs from Documents can be used. Existing logos and footers are not disabled automatically.',
	'LBL_LETTERHEAD_INVALID' => 'The currently configured Document cannot be used:',
	'LBL_SAVE_LETTERHEAD' => 'Save letterhead',
	'LBL_SELECT_DOCUMENT' => 'Select Document',
	'LBL_PREVIEW' => 'Preview',
	'LBL_PDF_TAB_GENERAL' => 'General',
	'LBL_PDF_TAB_GROUP' => 'Group tax',
	'LBL_PDF_TAB_INDIVIDUAL' => 'Individual tax',
	'LBL_PDF_APPEARANCE' => 'Format and typography',
	'LBL_PDF_CONTENT' => 'Content and display',
	'LBL_LETTERHEAD_HELP_SHORT_FILES' => 'Use single-page PDF Documents as global letterheads.',
	'LBL_LETTERHEAD_HELP_SHORT_PAGES' => 'First template: page 1 only. Second template: every page from page 2 onward.',
	'LBL_LETTERHEAD_TOP_MARGIN' => 'Top margin (mm)',
	'LBL_LETTERHEAD_TOP_MARGIN_DEFAULT' => 'Default',
	'LBL_LETTERHEAD_TOP_MARGIN_HELP' => 'Enter the minimum distance from the top of the page. It applies to the document details on the right of the first page and to the content on following pages. The sender and recipient address block keeps its position. Leave the field blank to use the default.',
	'LBL_LETTERHEAD_TOP_MARGIN_INVALID' => 'Enter a whole number from 0 to 100 mm for the top margin, or leave it blank.',
	'LBL_LETTERHEAD_FOOTER_HEIGHT' => 'Footer area height (mm)',
	'LBL_LETTERHEAD_FOOTER_DEFAULT' => 'Default',
	'LBL_LETTERHEAD_FOOTER_HELP' => 'Measure from the bottom edge of the page to the top of the letterhead footer. The CRM leaves at least 5 mm above it. A blank field uses the CRM bottom margin, at least 30 mm, as the footer area height.',
	'LBL_LETTERHEAD_FOOTER_HEIGHT_INVALID' => 'Enter a whole number from 0 to 100 mm for the footer area height, or leave it blank.',
	'LBL_LETTERHEAD_HELP_SHORT_EMPTY' => 'Without a second template, later pages have no letterhead; the first is not repeated.',
	'LBL_LETTERHEAD_MORE_HELP' => 'More information',
	'LBL_LETTERHEAD_HELP_REUSE' => 'To repeat the same letterhead on every page, select the same Document in both fields. Without a first-page template, page 1 has no global letterhead. Document content, logo, footer and page numbers still follow the respective PDF settings.',
	'LBL_LETTERHEAD_HELP_PREVIEW' => 'The combined preview shows two pages using the current selection, including unsaved changes. Missing letterheads are identified on the corresponding preview page. The preview contains no invoice data and does not save settings. The Documents must match the paper format of the eventual PDF output.',
	'LBL_LETTERHEAD_PREVIEW_TITLE' => 'Combined letterhead preview',
	'LBL_LETTERHEAD_PREVIEW_FIRST_EMPTY' => 'First page: no letterhead selected.',
	'LBL_LETTERHEAD_PREVIEW_CONTINUATION_EMPTY' => 'From page 2 onward: no letterhead selected. The first-page letterhead is not repeated.',
	'LBL_LETTERHEAD_PREVIEW_SELECT' => 'Please select at least one letterhead.',
	'LBL_LETTERHEAD_PREVIEW_INVALID_ID' => 'The selected letterhead Document ID is invalid.',

);

$jsLanguageStrings = array(
	'LBL_PDFCONFIGURATOR_QUOTES' => 'Our Sites',
	'ITEM_INDIVIDUAL_REQUIRED_QUOTES' => 'For the individual tax mode at quotes you need to select at least one item column content.',
	'ITEM_GROUP_REQUIRED_QUOTES' => 'For the group tax mode at quotes you need to select at least one item column content.',
	'ITEM_INDIVIDUAL_REQUIRED_PO' => 'For the individual tax mode at purchase orders you need to select at least one item column content.',
	'ITEM_GROUP_REQUIRED_PO' => 'For the group tax mode at purchase orders you need to select at least one item column content.',
	'ITEM_INDIVIDUAL_REQUIRED_SO' => 'For the individual tax mode at sales orders you need to select at least one item column content.',
	'ITEM_GROUP_REQUIRED_SO' => 'For the group tax mode at sales orders you need to select at least one item column content.',
	'ITEM_INDIVIDUAL_REQUIRED_INV' => 'For the individual tax mode at invoices you need to select at least one item column content .',
	'ITEM_GROUP_REQUIRED_INV' => 'For the group tax mode at invoices you need to select at least one item column content.',
	'TAB_GENERAL' => 'General',
	'TAB_GROUP' => 'group Tax',
	'TAB_INDIVIDUAL' => 'individual Tax',
	'LBL_SUCCESS' => 'Your PDF settings have been saved.',
	'LBL_LETTERHEAD_SUCCESS' => 'The global letterheads have been saved.',
	'LBL_LETTERHEAD_PREVIEW_LOADING' => 'Creating the combined letterhead preview …',
	'LBL_LETTERHEAD_PREVIEW_FAILED' => 'The letterhead preview could not be created.',
	'LBL_LETTERHEAD_PREVIEW_POPUP_BLOCKED' => 'Please allow a new browser tab for the letterhead preview.',

);

?>
