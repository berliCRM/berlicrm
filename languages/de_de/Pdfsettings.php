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
	'Pdfsettings' => 'PDF Einstellungen',
	'LBL_MODULE_NAME' => 'PDF Einstellungen',
	'LBL_SETTINGS' => 'Einstellungen',
	'LBL_PDF_CONFIGURATOR'=>'PDF Einstellungen',

	'LBL_PDFCONFIGURATOR' =>'PDF Einstellungen',
	'LBL_PDFCONFIGURATOR_SHORT' =>'PDF Einstellungen',
	'LBL_PDFCONFIGURATOR_DESCRIPTION' =>'formatieren Sie PDF Ausgaben für Angebote, Bestellungen und Rechnungen',
	'LBL_PDFCONFIGURATOR_ENABLE' =>'für Nutzer sperren',
	'LBL_PDFCONFIGURATOR_NET_PRICE' => 'Nettopreis anzeigen',
	'LBL_PDFCONFIGURATOR_HIDE_EMPTY_DISCOUNT' => 'Rabattspalte ohne Positionsrabatt ausblenden',
	'LBL_PDFCONFIGURATOR_QUOTES' =>'Einstellungen für Angebote',
	'LBL_PDFCONFIGURATOR_INVOICES' =>'Einstellungen Ffür Rechnungen',
	'LBL_PDFCONFIGURATOR_SO' =>'Einstellungen für Bestellbestätigungen',
	'LBL_PDFCONFIGURATOR_PO' =>'Einstellungen für Einkaufsbestellungen',
	'LBL_GLOBAL_LETTERHEAD' => 'Globaler Briefbogen',
	'LBL_FIRST_PAGE_LETTERHEAD' => 'Briefbogen für die erste Seite',
	'LBL_CONTINUATION_PAGE_LETTERHEAD' => 'Briefbogen ab der zweiten Seite',
	'LBL_NO_LETTERHEAD' => 'Kein Briefbogen',
	'LBL_LETTERHEAD_HELP' => 'Es können aktive, intern gespeicherte Einseiten-PDFs aus dem Dokumenten-Modul verwendet werden. Logo und Fußzeile werden nicht automatisch deaktiviert.',
	'LBL_LETTERHEAD_INVALID' => 'Das aktuell konfigurierte Dokument ist nicht verwendbar:',
	'LBL_SAVE_LETTERHEAD' => 'Briefbogen speichern',
	'LBL_SELECT_DOCUMENT' => 'Dokument auswählen',
	'LBL_PREVIEW' => 'Vorschau',
	'LBL_PDF_TAB_GENERAL' => 'Allgemein',
	'LBL_PDF_TAB_GROUP' => 'Gruppen-MwSt.',
	'LBL_PDF_TAB_INDIVIDUAL' => 'Individuelle MwSt.',
	'LBL_PDF_APPEARANCE' => 'Format und Schrift',
	'LBL_PDF_CONTENT' => 'Inhalt und Darstellung',
	'LBL_LETTERHEAD_HELP_SHORT_FILES' => 'Einseitige PDF-Dokumente als globale Briefbögen verwenden.',
	'LBL_LETTERHEAD_HELP_SHORT_PAGES' => 'Erste Vorlage: nur Seite 1. Zweite Vorlage: alle Seiten ab Seite 2.',
	'LBL_LETTERHEAD_TOP_MARGIN' => 'Oberer Rand (mm)',
	'LBL_LETTERHEAD_TOP_MARGIN_DEFAULT' => 'Standard',
	'LBL_LETTERHEAD_TOP_MARGIN_HELP' => 'Geben Sie den Mindestabstand von der oberen Blattkante an. Auf der ersten Seite gilt er für den rechten Belegblock, auf Folgeseiten für den Beleginhalt. Das Anschriftenfeld mit Absender und Empfänger behält seine Position. Ein leeres Feld verwendet den Standard.',
	'LBL_LETTERHEAD_TOP_MARGIN_INVALID' => 'Der obere Rand muss eine ganze Zahl zwischen 0 und 100 mm sein oder leer bleiben.',
	'LBL_LETTERHEAD_FOOTER_HEIGHT' => 'Höhe der Fußzone (mm)',
	'LBL_LETTERHEAD_FOOTER_DEFAULT' => 'Standard',
	'LBL_LETTERHEAD_FOOTER_HELP' => 'Messen Sie von der unteren Blattkante bis zum Beginn der Briefbogen-Fußzeile. Das CRM hält darüber mindestens 5 mm frei. Ein leeres Feld verwendet den unteren CRM-Rand, mindestens 30 mm, als Höhe der Fußzone.',
	'LBL_LETTERHEAD_FOOTER_HEIGHT_INVALID' => 'Die Höhe der Fußzone muss eine ganze Zahl zwischen 0 und 100 mm sein oder leer bleiben.',
	'LBL_LETTERHEAD_HELP_SHORT_EMPTY' => 'Ohne zweite Vorlage erscheint ab Seite 2 kein Briefbogen; die erste wird nicht wiederholt.',
	'LBL_LETTERHEAD_MORE_HELP' => 'Weitere Hinweise',
	'LBL_LETTERHEAD_HELP_REUSE' => 'Soll derselbe Briefbogen auf allen Seiten erscheinen, wählen Sie in beiden Feldern dasselbe Dokument aus. Ohne Vorlage für die erste Seite bleibt diese ohne globalen Briefbogen. Beleginhalt, Logo, Fußzeile und Seitennummern richten sich weiterhin nach den jeweiligen PDF-Einstellungen.',
	'LBL_LETTERHEAD_HELP_PREVIEW' => 'Die gemeinsame Vorschau zeigt zwei Seiten mit der aktuellen Auswahl, auch vor dem Speichern. Fehlende Briefbögen werden auf der betreffenden Vorschauseite gekennzeichnet. Die Vorschau enthält keine Rechnungsdaten und speichert keine Einstellungen. Die Dokumente müssen zum Papierformat der späteren PDF-Ausgabe passen.',
	'LBL_LETTERHEAD_PREVIEW_TITLE' => 'Gemeinsame Briefbogen-Vorschau',
	'LBL_LETTERHEAD_PREVIEW_FIRST_EMPTY' => 'Erste Seite: kein Briefbogen ausgewählt.',
	'LBL_LETTERHEAD_PREVIEW_CONTINUATION_EMPTY' => 'Ab Seite 2: kein Briefbogen ausgewählt. Der Briefbogen der ersten Seite wird nicht wiederholt.',
	'LBL_LETTERHEAD_PREVIEW_SELECT' => 'Bitte wählen Sie mindestens einen Briefbogen aus.',
	'LBL_LETTERHEAD_PREVIEW_INVALID_ID' => 'Die Auswahl des Briefbogen-Dokuments ist ungültig.',

);
$jsLanguageStrings = array(
	'ITEM_INDIVIDUAL_REQUIRED_QUOTES' => 'Zu den Angebotsangaben müssen Sie für die Anzeige von Artikeln unter dem Tab der individuellen Mwst. mindestens einen Eintrag auswählen.',
	'ITEM_GROUP_REQUIRED_QUOTES' => 'Zu den Angebotsangaben müssen Sie für die Anzeige von Artikeln unter dem Tab der Gruppen Mwst. mindestens einen Eintrag auswählen.',
	'ITEM_INDIVIDUAL_REQUIRED_PO' => 'Zu den Angaben unter Einkaufsbestellungen müssen Sie für die Anzeige von Artikeln unter dem Tab der individuellen Mwst. mindestens einen Eintrag auswählen.',
	'ITEM_GROUP_REQUIRED_PO' => 'Zu den Angaben unter Einkaufsbestellungen müssen Sie für die Anzeige von Artikeln unter dem Tab der Gruppen Mwst. mindestens einen Eintrag auswählen.',
	'ITEM_INDIVIDUAL_REQUIRED_SO' => 'Zu den Angaben unter Verkaufsbestellungen müssen Sie für die Anzeige von Artikeln unter dem Tab der individuellen Mwst. mindestens einen Eintrag auswählen.',
	'ITEM_GROUP_REQUIRED_SO' => 'Zu den Angaben unter Verkaufsbestellungen müssen Sie für die Anzeige von Artikeln unter dem Tab der Gruppen Mwst. mindestens einen Eintrag auswählen.',
	'ITEM_INDIVIDUAL_REQUIRED_INV' => 'Zu den Rechnungsangaben müssen Sie für die Anzeige von Artikeln unter dem Tab der individuellen Mwst. mindestens einen Eintrag auswählen.',
	'ITEM_GROUP_REQUIRED_INV' => 'Zu den Rechnungsangaben müssen Sie für die Anzeige von Artikeln unter dem Tab der Gruppen Mwst. mindestens einen Eintrag auswählen.',
	'TAB_GENERAL' => 'Allgemein',
	'TAB_GROUP' => 'Gruppen Mwst.',
	'TAB_INDIVIDUAL' => 'Individuelle Mwst.',
  	'LBL_SUCCESS' => 'Ihre PDF Einstellungen wurden gespeichert.',
	'LBL_LETTERHEAD_SUCCESS' => 'Die globalen Briefbögen wurden gespeichert.',
	'LBL_LETTERHEAD_PREVIEW_LOADING' => 'Die gemeinsame Briefbogen-Vorschau wird erstellt …',
	'LBL_LETTERHEAD_PREVIEW_FAILED' => 'Die Briefbogen-Vorschau konnte nicht erstellt werden.',
	'LBL_LETTERHEAD_PREVIEW_POPUP_BLOCKED' => 'Bitte erlauben Sie das Öffnen eines neuen Tabs für die Briefbogen-Vorschau.',
  
);

?>
