<?php
/** Map labels and area-search messages. @package berlimap */
$languageStrings = Array (
	'berlimap' => 'Kartenansicht',
	'SINGLE_berlimap' => 'Kartenansicht',
	'Mapname' => 'Ansichtenname',
	'Map' => 'Kartenansicht',
	'GOOGLEINAVTIVE_ERROR' => 'Die Kartenansicht kann nicht aktiviert werden, da das Google Modul in Ihrem CRM entwerder nicht installiert oder deaktiviert wurde.',
	'GOOGLEKEY_ERROR' => 'Eine Ermittlung der Geo Daten ist mit dem eingegebenen Google Schlüssel nicht möglich. Bitte einen korrekten Schlüssel eingeben, oder den Schlüssel entfernen. Ohne Schlüssel,ist die Anzahl der möglichen Geo Daten Ermittlungen entsprechend der Google Richtlinien pro Tag begrenzt.',
	'LBL_VIEW_MAP' => 'Karte anzeigen',

);
$jsLanguageStrings = array(
	'JS_SEARCH_GEODATA' => 'GeoDaten Suche',
	'JS_SEARCH_GEODATA_TXT' => 'Es wird jetzt nach Geo Daten für Ihre Adressen gesucht. Wenn diese erst ermittelt werden müssen, kann das eine Weile dauern.',
	'JS_GEODATA_RESULT_NUMBER' => 'Anzahl der Einträge',
	'JS_GEODATA_RESULT_NUMBER_TXT1' => 'Es wurden Geo Kordinaten von ',
	'JS_GEODATA_RESULT_NUMBER_TXT2' => ' Standorten gefunden.',
	'JS_GEODATA_MY_LOCATION' => 'mein Standort',
	'JS_GEODATA_NO_LOCATION'=> 'keine Standortdaten vorhanden',
	'JS_LOCALDATA_GEODATA'=> 'Suche nach eigenem Standort',
	'JS_BROWSERERROR_TXT'=> 'Ihr Browser untertützt diese Funktion nicht.',
	'JS_LOCALDATA_INFORMATION'=> 'Koordinaten des eigenen Standorts',
	'Permission denied'=> 'die Funktion zur Ermittlung des eingenen Standortes über den Browser haben Sie abgeschaltet',
	'Permission unavailable'=> 'die Funktion zur Ermittlung des eingenen Standortes steht zur Zeit nicht zur Verfügung',
	'Permission request timeout'=> 'die Funktion zur Ermittlung des eingenen Standortes antwortet zur Zeit nicht',
	'JS_GEODATA_LIMIT' => 'Google API Schlüssel',
	'JS_GEODATA_LIMIT_INFO' => 'Ihr CRM Administrator hat keinen Google Schlüssel angegeben.',
	'JS_OVER_24H_LIMIT' => 'Geo Daten konnten nicht ermittelt werden!',
	'JS_OVER_24H_MESSAGE1' => 'Sie haben das von Google gesetzte 24h Limit erreicht. Es konnten die Geo Daten für mindestens ',
	'JS_OVER_24H_MESSAGE2' => ' Adressen nicht ermittelt werden.',

);


// BERLIMAP_SPATIAL_LABELS
$languageStrings += [
    'LBL_MAP_WORKSPACE' => 'Standorte entdecken',
    'LBL_MAP_INTRO' => 'CRM-Listen auf der Karte anzeigen und passende Standorte im gewünschten Bereich finden.',
    'LBL_MAP_LIST' => 'Modul und Liste',
    'LBL_MAP_SHOW_LIST' => 'Liste anzeigen',
    'LBL_MAP_MY_LOCATION' => 'Mein Standort',
    'LBL_MAP_AREA_SEARCH' => 'Bereichssuche',
    'LBL_MAP_STORED_ONLY' => 'Sucht in gespeicherten Positionen der gewählten Liste',
    'LBL_MAP_RECTANGLE' => 'Rechteck aufziehen',
    'LBL_MAP_RADIUS' => 'Umkreis suchen',
    'LBL_MAP_VIEWPORT' => 'Kartenausschnitt übernehmen',
    'LBL_MAP_RESET' => 'Bereich zurücksetzen',
    'LBL_MAP_CENTER_ADDRESS' => 'Adresse als Mittelpunkt',
    'LBL_MAP_ADDRESS_PLACEHOLDER' => 'z. B. Friedrich-Ebert-Straße 79, Potsdam',
    'LBL_MAP_FIND_CENTER' => 'Mittelpunkt ermitteln',
    'LBL_MAP_RADIUS_KM' => 'Radius (km)',
    'LBL_MAP_DRAW_HINT' => 'Rechteck oder Umkreis auswählen und den Suchbereich auf der Karte festlegen.',
    'LBL_MAP_SEARCH' => 'Suchen',
    'LBL_MAP_INITIAL_HINT' => 'Eine CRM-Liste auswählen und anzeigen oder einen Suchbereich festlegen.',
    'LBL_MAP_POINT_HINT' => 'Positionen basieren auf den gespeicherten CRM-Adressen.',
    'LBL_MAP_FIT' => 'Alle Treffer zeigen',
    'LBL_MAP_RESULTS' => 'Trefferliste',
    'LBL_MAP_RESULTS_PDF' => 'Route als PDF',
    'LBL_MAP_RESULTS_GPX' => 'Navi-Daten (GPX)',
    'LBL_MAP_EXPORT_HINT' => 'Zum Export zuerst eine Liste oder Bereichssuche laden.',
    'LBL_MAP_EXPORT_PROGRESS' => 'Export wird erstellt …',
    'LBL_MAP_EXPORT_FAILED' => 'Die Trefferliste konnte nicht exportiert werden. Bitte aktualisieren Sie die Trefferliste und versuchen Sie es erneut.',
    'LBL_MAP_PDF_ADDRESS' => 'Adresse',
    'LBL_MAP_PDF_CENTER_DISTANCE' => 'Luftlinie',
    'LBL_MAP_ROUTE_ORDER' => 'Bemerkung: Die Reihenfolge der Stopps basiert auf den Luftlinien zwischen den gespeicherten Standorten. Bei größeren Trefferlisten wird sie näherungsweise optimiert. Das Navi berechnet die Fahrstrecke anhand des Straßennetzes.',
    'LBL_MAP_CENTER_DISTANCE_NOTE' => 'Die Tabelle zeigt die Luftlinie vom Mittelpunkt des gewählten Suchkreises zu jedem Standort.',
    'LBL_MAP_PDF_SEARCH_CENTER' => 'Suchmittelpunkt %1$s° Breite, %2$s° Länge · Radius %3$s km',
    'LBL_MAP_PDF_CREATED' => 'Erstellt am %1$s um %2$s (%3$s)',
    'LBL_MAP_PDF_PAGE' => 'Seite',
    'LBL_MAP_PDF_ROUTE_NOTE' => 'Die Stopp-Reihenfolge basiert auf Luftlinien. Bei größeren Trefferlisten wird sie näherungsweise optimiert. Das Navi berechnet die Fahrstrecke auf dem Straßennetz.',
    'LBL_MAP_NAME' => 'Bezeichnung',
    'LBL_MAP_CITY' => 'Ort',
    'LBL_MAP_STREET' => 'Straße',
    'LBL_MAP_ZIP' => 'PLZ',
    'LBL_MAP_DISTANCE' => 'Entfernung',
    'LBL_MAP_POSITION' => 'Kartenposition',
    'LBL_MAP_CLOSE' => 'Schließen',
    'LBL_MAP_INVALID_AREA' => 'Bitte einen gültigen Suchbereich oder einen Radius zwischen 0,1 und 1.000 km festlegen.',
    'LBL_MAP_ADDRESS_REQUIRED' => 'Bitte eine Adresse für den Suchmittelpunkt eingeben.',
    'LBL_MAP_CENTER_FAILED' => 'Der Mittelpunkt konnte nicht ermittelt werden. Bitte Adresse, Google-Konfiguration und Abfragelimit prüfen.',
    'LBL_MAP_FIELD_ACCESS' => 'Für die Bereichssuche fehlen Leserechte auf die Koordinaten beziehungsweise Adressfelder.',
];
$jsLanguageStrings += [
    'JS_MAP_EXPORT_FAILED' => $languageStrings['LBL_MAP_EXPORT_FAILED'],
    'JS_MAP_LIST_CHANGED' => 'Liste geändert. „Liste anzeigen“ oder „Suchen“ wählen.',
    'JS_MAP_VIEWPORT_READY' => 'Der aktuelle Kartenausschnitt ist als Suchbereich ausgewählt. Jetzt „Suchen“ wählen.',
    'JS_MAP_AREA_READY' => 'Suchbereich ausgewählt. Jetzt „Suchen“ wählen.',
    'JS_MAP_DRAW_HINT' => 'Rechteck oder Umkreis auswählen und den Suchbereich auf der Karte festlegen.',
    'JS_MAP_RECTANGLE_HINT' => 'Zwei gegenüberliegende Ecken anklicken oder das Rechteck mit gedrückter Maustaste aufziehen. Escape beendet die Auswahl.',
    'JS_MAP_RADIUS_HINT' => 'Mittelpunkt auf der Karte anklicken oder eine Adresse ermitteln. Anschließend den Radius einstellen und suchen.',
    'JS_MAP_INVALID_RADIUS' => 'Bitte einen Radius zwischen 0,1 und 1.000 km eingeben.',
    'JS_MAP_CENTER_READY' => 'Mittelpunkt: {latitude}, {longitude} · Radius: {radius} km. Jetzt „Suchen“ wählen.',
    'JS_MAP_ADDRESS_REQUIRED' => 'Bitte eine Adresse für den Suchmittelpunkt eingeben.',
    'JS_MAP_FINDING_CENTER' => 'Mittelpunkt wird mit der vorhandenen Google-Geokodierung ermittelt …',
    'JS_MAP_CENTER_APPROX' => 'Ungefährer Mittelpunkt ermittelt. Bitte die Position auf der Karte prüfen.',
    'JS_MAP_CENTER_FOUND' => 'Mittelpunkt ermittelt. Jetzt Radius prüfen und „Suchen“ wählen.',
    'JS_MAP_PERMISSION_DENIED' => 'Sie haben dafür keine Berechtigung!',
    'JS_MAP_REQUEST_FAILED' => 'Die Anfrage konnte nicht abgeschlossen werden. Bitte erneut versuchen.',
    'JS_MAP_LOCATION_FAILED' => 'Der eigene Standort ist nicht verfügbar. Bitte Kartenklick oder Adresssuche verwenden.',
    'JS_MAP_LOCATION_SECURE_CONTEXT' => 'Für die Standortabfrage ist eine sichere Verbindung (HTTPS) nötig.',
    'JS_MAP_LOCATION_DENIED' => 'Der Browser hat den Standortzugriff nicht erlaubt. Sie können ihn in den Website-Einstellungen Ihres Browsers ändern.',
    'JS_MAP_ZOOM_IN' => 'Karte vergrößern',
    'JS_MAP_ZOOM_OUT' => 'Karte verkleinern',
    'JS_MAP_LOCATING' => 'Der Browser ermittelt den eigenen Standort …',
    'JS_MAP_LOCATION_FOUND' => 'Eigener Standort als Suchmittelpunkt übernommen. Radius prüfen und „Suchen“ wählen.',
    'JS_MAP_SELECT_LIST' => 'Bitte zuerst eine zugängliche CRM-Liste auswählen.',
    'JS_MAP_SEARCHING' => 'Gespeicherte Positionen werden im gewählten Bereich gesucht …',
    'JS_MAP_LOADING' => 'Standorte der Liste werden geladen …',
    'JS_MAP_SEARCH_RESULT' => '{shown} von {matched} Treffern im Suchbereich · {total} sichtbare Datensätze in der Liste.',
    'JS_MAP_MISSING' => '{count} Datensätze der Liste ohne gültige gespeicherte Position; diese konnten räumlich nicht geprüft werden.',
    'JS_MAP_TRUNCATED' => 'Die Anzeige ist auf 500 Treffer begrenzt. Bitte Suchbereich oder Liste weiter eingrenzen. Bei Umkreisen werden die nächsten Treffer angezeigt.',
    'JS_MAP_LIST_RESULT' => '{shown} Standorte auf der Karte.',
    'JS_MAP_QUOTA' => 'Das Geokodierungslimit wurde erreicht. Bitte Google-Konfiguration und Abfragelimit prüfen.',
    'JS_MAP_SCOPE_AREA' => 'Ausgewählter Suchbereich · gespeicherte Positionen',
    'JS_MAP_SCOPE_LIST' => 'Gewählte CRM-Liste',
    'JS_MAP_NO_RESULTS' => 'Keine Treffer vorhanden. Liste anzeigen oder Suchbereich und Listenfilter prüfen.',
    'JS_MAP_SHOW_POSITION' => 'Auf Karte zeigen',
    'JS_MAP_CENTER_DISTANCE' => 'Entfernung zum Suchmittelpunkt',
    'JS_MAP_APPROXIMATE' => 'Ungefähre Position – bitte prüfen.',
];

$jsLanguageStrings['JS_MAP_AREA_CHANGED'] = 'Suchbereich geändert. Bitte den Bereich fertig auswählen und „Suchen“ wählen.';

$languageStrings += [
    'LBL_MAP_LIST_LIMIT' => 'Bitte die Kartenliste auf höchstens 500 Datensätze eingrenzen oder die Bereichssuche mit gespeicherten Positionen verwenden.',
    'LBL_MAP_REQUEST_FAILED' => 'Die Kartenanfrage konnte nicht verarbeitet werden.',
    'LBL_MAP_INVALID_COORDINATES' => 'Bitte gültige Koordinaten für beide Positionen angeben.',
];
$jsLanguageStrings['JS_MAP_FOCUS_NOTICE'] = 'Startansicht auf den räumlichen Schwerpunkt zentriert. Entfernte Standorte: {count}. Für die Gesamtansicht „Alle Treffer zeigen“ wählen.';

// Bounded SQL-backed map results for all core modules.
$jsLanguageStrings += [
    'JS_MAP_DATA_RESULT' => '{matched} von {total} gespeicherten Standorten in dieser Ansicht · {groups} Kartenelemente · {rows} Detailzeilen.',
    'JS_MAP_DATA_GROUPS' => 'Große Treffermengen werden gruppiert. Hineinzoomen oder eine Gruppe anklicken, um einzelne Standorte zu sehen. Die Tabelle zeigt höchstens 500 Treffer.',
    'JS_MAP_SCOPE_VIEWPORT' => 'Aktueller Kartenausschnitt · gespeicherte Positionen',
    'JS_MAP_LARGE_STORED_ONLY' => 'Listen mit mehr als 500 Datensätzen verwenden ausschließlich gespeicherte Positionen. Fehlende Geodaten bei Bedarf über kleinere CRM-Listen ermitteln.',
];

$jsLanguageStrings += [
    'JS_MAP_VISUAL_GROUPS' => 'Nahe Standorte werden als Zahl zusammengefasst. Zum Auflösen die Gruppe anklicken oder hineinzoomen.',
    'JS_MAP_GROUP_MEMBERS' => '{shown} von {total} Standorten an dieser Position:',
];

$languageStrings += [
    'LBL_MAP_HEIGHT' => 'Kartenhöhe',
    'LBL_MAP_HEIGHT_RESET' => 'Standardhöhe',
    'LBL_MAP_HEIGHT_HINT' => 'Kartenhöhe unten rechts am Rahmen ziehen oder mit dem Regler ändern.',
    'LBL_MAP_FULLSCREEN' => 'Vollbild',
    'LBL_MAP_FULLSCREEN_HINT' => 'Aktuelle Karte im Vollbild öffnen. Mit Esc oder dem Button zurückkehren.',
];
$jsLanguageStrings += [
    'JS_MAP_FULLSCREEN' => 'Vollbild',
    'JS_MAP_EXIT_FULLSCREEN' => 'Vollbild verlassen',
];
