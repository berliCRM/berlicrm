<?php
/**
 * Localized Module Manager interface and package-operation results.
 * @package Settings.ModuleManager
 */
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
	'LBL_IMPORT_MODULE' => 'Modulimport',
	'LBL_VTIGER_EXTENSION_STORE' => 'Vtiger Extension Store',
	'LBL_PUBLISHER' => 'Publisher',
	'LBL_LICENSE' => 'Lizenz',
	'LBL_PUBLISHED_ON' => 'veröffentlicht am',
	'LBL_INSTALL' => 'Installiere',
	'LBL_UPGRADE' => 'Upgrade',
	'LBL_VERSION' => 'Version',
	'LBL_DECLINE' => 'Ablehnen',
	'LBL_ACCEPT_AND_INSTALL' => 'Akzeptieren und Installieren',
	'LBL_OK' => 'OK',
	'LBL_EXTENSION_NOT_COMPATABLE' => 'Erweiterung ist nicht vtiger CRM kompatibel',
	'LBL_INVALID_FILE' => 'ungültige Datei',
	'LBL_NO_LICENSE_PROVIDED' => 'keine Lizenzangaben vorhanden',
	'LBL_INSTALLATION' => 'Installation',
	'LBL_FAILED' => 'fehlgeschlagen',
	'LBL_SUCCESSFULL' => 'erfolgreich',
	'LBL_INSTALLATION_LOG' => 'Installation Log',
	//Install From file labels
	'LBL_VERIFY_IMPORT_DETAILS' => 'prüfe Import Details',
	'LBL_MODULE_NAME' => 'Modulname',
	'LBL_REQ_VTIGER_VERSION' => 'Vtiger Version',
	'LBL_LICENSE_ACCEPT_AGREEMENT' => 'Ich akzeptieren die Lizenzvereinbarung.',
	'LBL_EXISTS'=>'existiert',
	'LBL_PROCEED_WITH_IMPORT' => 'Wollen Sie mit dem Import fortfahren?',
	'LBL_VERSION_NOT_SUPPORTED' => 'Die Modul Version ist nicht mit der CRM Version kompatibel.',
	'LBL_FINISH' => 'beenden',
	'LBL_IMPORT_ZIP' => 'Installiere aus Datei',
	'LBL_NOT_FOUND' => 'Ggw. gibt es keine Erweiterung für Ihre CRM Version.',
	'LBL_INVALID_IMPORT_TRY_AGAIN' => ' für den Modulimport zur Verfügung gestellt! Bitte nochmal versuchen.',
	'LBL_IMPORTED_MODULE' => ' Module wurde erfolgreich importiert.',
	'LBL__IMPORTING_MODULE' => 'Modul Import',
        'LBL_EXTENSION_STORE' => 'Extension Store',
        'LBL_ACCEPT_WITH_THE_DISCLAIMER' => 'Ich akzeptiere den Haftungsausschluss und möchte fortfahren',
        'LBL_INSTALL_FROM_ZIP' => 'Installiere aus Zip',
        'LBL_DELETE_EXIST_DIRECTORY' => 'Bitte löschen Sie das entsprechende Modulverzeichnis in Vorbereitung für den Import.',
	
	'LBL_UPDATE_MODULE_FROM_FILE' => 'Aktualisiere Modul aus Datei',
	'LBL_UPDATED_MODULE' => ' Modul wurde erfolgreich aktualisiert.',
	'LBL__UPDATING_MODULE' => 'Aktualisiere Modul',
        'LBL_PHP_EXTENSION_LOADER_IS_NOT_AVAIABLE' => 'Bitte den Extention Loader installieren',
        'LBL_IMPORT_MODULE_FROM_ZIP' => 'Import Modul aus Zip',
        'LBL_UPDATE_NOW' => 'Aktualisiere jetzt',
        'LBL_IMPORT_NOW' => 'Importiere jetzt',
        'LBL_DISCLAIMER_FOR_IMPORT_FROM_ZIP' => '<b>Haftungsausschluss - veränderte Dateien könnten Ihr CRM gefährden</b> <br>  
                                                 This functionality has been made available for Developers to test new modules.
                                                    If you are installing from a file provided 3rd party, please proceed only if you trust the publisher. Custom Modules could include security vulnerabilities and overwrite system files putting your CRM at risk. The module you are about to install has not been reviewed by Vtiger.',
  
);
$jsLanguageStrings = array(
  'JS_ON' => 'an',
  'JS_PLEASE_INSTALL_EXTENSION_LOADER_TO_INSTALL_THIS_EXTENSION_FROM_BELOW_LINK' => 'Bitte installieren Sie den Loader für Erweiterungen um die Erweiterung nutzen zu können.',
  'JS_EXTENSION_STORE_IS_NOT_SUPPOTED_WOULD_YOU_LIKE_TO_INSTALL' => 'Für diese Erweiterung gibt es keinen Support. Wollen Sie trotzdem installieren?',
  'JS_PHP_EXTENSION_LOADER_NOT_INSTALLED' => 'PPHP extension loader ist nicht installiert ',
  'JS_CLICK_HERE' => 'Klick hier ',
  'JS_FOR_INSTALLATION' => 'für Installation',
  'JS_IMPORT_SUCCESSFULL' => 'Import erfolgreich',
  'JS_IMPORTED_MODULE' => ' Modul wurde erfolgreich importiert',
  'JS_UPDATE_SUCCESSFULL' => 'Aktualisierung erfolgreich',
  'JS_UPDATED_MODULE' => 'Modul wurde erfolgreich aktualisiert',

 );

$languageStrings += [
    'LBL_MODULE_UPLOAD_FAILED' => 'Die Paketdatei konnte nicht hochgeladen werden. Bitte prüfen Sie das Upload-Limit und die Schreibrechte des Upload-Verzeichnisses und versuchen Sie es erneut.',
    'LBL_MODULE_FILES_WITHOUT_REGISTRATION' => 'Das Modulverzeichnis ist bereits vorhanden, das Modul ist jedoch nicht in der Datenbank registriert. Sie können die Installation mit dem hochgeladenen Paket vervollständigen. Dabei werden enthaltene Moduldateien ersetzt; das Verzeichnis wird nicht gelöscht.',
    'LBL_MODULE_REPAIR_CONFIRM' => 'Ich möchte die vorhandenen Moduldateien mit diesem Paket übernehmen und die Installation vervollständigen.',
    'LBL_MODULE_REPAIR_CONFIRM_REQUIRED' => 'Moduldateien sind bereits vorhanden. Bitte bestätigen Sie im Importdialog, dass die Installation mit diesen Dateien vervollständigt werden soll.',
    'LBL_MODULE_ALREADY_REGISTERED' => 'Das Modul ist bereits registriert. Bitte laden Sie das Paket erneut hoch und verwenden Sie die Aktualisierung.',
    'LBL_MODULE_NOT_REGISTERED' => 'Das Modul ist nicht registriert. Bitte laden Sie das Paket erneut hoch und verwenden Sie den Import.',
    'LBL_MODULE_PACKAGE_INSTALLATION_BLOCKED' => 'Die Installation und Aktualisierung von Paketen über den Modulmanager ist für diese CRM-Installation durch die Serverkonfiguration gesperrt. Bitte wenden Sie sich an den Betreiber.',
    'LBL_MODULE_PACKAGE_INVALID' => 'Die hochgeladene Paketdatei fehlt oder passt nicht zu den bestätigten Moduldetails. Bitte die ZIP-Datei erneut hochladen.',
    'LBL_MODULE_PACKAGE_OPERATION_FAILED' => 'Das Paket konnte nicht importiert oder aktualisiert werden. Bitte Paket und Versionsnummer prüfen; eine Aktualisierung benötigt eine neuere Version.',
    'LBL_MODULE_PACKAGE_CLEANUP_FAILED' => 'Das Paket wurde installiert, die hochgeladene ZIP-Datei konnte anschließend jedoch nicht entfernt werden.',
];

$jsLanguageStrings += [
    'JS_MODULE_UPLOAD_RUNNING' => 'Paket wird hochgeladen und geprüft. Bitte warten …',
    'JS_MODULE_IMPORT_RUNNING' => 'Modul wird installiert. Bitte warten …',
    'JS_MODULE_UPDATE_RUNNING' => 'Modul wird aktualisiert. Bitte warten …',
    'JS_IMPORT_FAILED' => 'Import fehlgeschlagen',
    'JS_UPDATE_FAILED' => 'Aktualisierung fehlgeschlagen',
    'JS_MODULE_OPERATION_FAILED' => 'Das Paket konnte nicht importiert oder aktualisiert werden.',
    'JS_MODULE_RESULT_UNCONFIRMED' => 'Ergebnis nicht verfügbar',
    'JS_MODULE_RESPONSE_FAILED' => 'Es wurde keine gültige Serverantwort empfangen. Bitte den Modulstatus und das Installationsprotokoll prüfen, bevor Sie den Vorgang erneut starten.',
];
