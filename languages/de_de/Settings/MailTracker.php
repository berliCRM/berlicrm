<?php
/**
 * German administrator mail history translations.
 *
 * @package berliCRM.MailTracker
 */
$languageStrings = array(
    'LBL_MAIL_TRACKER'=>'E-Mail-Versandprotokoll',
    'LBL_MT_NOTICE'=>'„An Mailserver übergeben“ bestätigt die Annahme der vollständigen Nachricht durch den Mailserver, nicht die Zustellung ins Postfach. Zusätzliche Angaben zu Workflow und Empfängerrollen stehen für neu protokollierte Workflow-Mails zur Verfügung.',
    'LBL_MT_DATE'=>'Zeitpunkt', 'LBL_MT_SOURCE'=>'Herkunft', 'LBL_MT_SUBJECT'=>'Betreff',
    'LBL_MT_STARTED'=>'Versandstart', 'LBL_MT_FINISHED'=>'Versandende',
    'LBL_MT_RECIPIENTS'=>'Empfänger', 'LBL_MT_STATUS'=>'Ergebnis', 'LBL_MT_WORKFLOW'=>'Workflow',
    'LBL_MT_TASK'=>'Aufgabe', 'LBL_MT_RECORD'=>'CRM-Datensatz', 'LBL_MT_EMAIL'=>'CRM-E-Mail',
    'LBL_MT_FROM'=>'Absender', 'LBL_MT_ROLE'=>'Empfängerrolle', 'LBL_MT_ADDRESS'=>'Adresse',
    'LBL_MT_ROLE_TO'=>'An', 'LBL_MT_ROLE_CC'=>'CC', 'LBL_MT_ROLE_BCC'=>'BCC',
    'LBL_MT_TO_MAILER'=>'An Mailer übergeben', 'LBL_MT_ENVELOPE'=>'Empfängerprüfung beim Mailserver',
    'LBL_MT_RECIPIENT_pending'=>'Kein SMTP-Ergebnis erfasst',
    'LBL_MT_RECIPIENT_invalid'=>'Ungültige Adresse', 'LBL_MT_RECIPIENT_duplicate'=>'Doppelte Adresse; nicht erneut hinzugefügt',
    'LBL_MT_RECIPIENT_accepted'=>'Empfängeradresse vom Mailserver akzeptiert',
    'LBL_MT_RECIPIENT_rejected'=>'Empfängeradresse vom Mailserver abgelehnt',
    'LBL_MT_RECIPIENT_NOTICE'=>'Die Akzeptanz einer Empfängeradresse ist noch keine Bestätigung der vollständigen Nachrichtenannahme. Beachte auch das Gesamtergebnis oben. BCC-Adressen sind nur in dieser Adminansicht sichtbar.',
    'LBL_MT_STATE_waiting'=>'Wartend', 'LBL_MT_STATE_preparing'=>'Wird vorbereitet',
    'LBL_MT_STATE_sending'=>'Versand läuft', 'LBL_MT_STATE_accepted'=>'An Mailserver übergeben',
    'LBL_MT_STATE_failed'=>'Fehlgeschlagen', 'LBL_MT_STATE_partial'=>'Teilweise an Mailserver übergeben',
    'LBL_MT_STATE_unknown'=>'Ergebnis unklar',
    'LBL_MT_FAILED_NOTICE'=>'Die Nachricht konnte nicht vollständig übergeben werden. Öffne die technischen Details für die Fehlerursache.',
    'LBL_MT_PREPARATION_FAILED'=>'Die Workflow-Mail konnte nicht vorbereitet werden. Prüfe Absender, An-, CC- und BCC-Adressen sowie die technischen Details.',
    'LBL_MT_SENDER_FAILED'=>'Der Mailserver hat den Absender abgelehnt. Prüfe die Absenderkonfiguration.',
    'LBL_MT_RECIPIENT_FAILED'=>'Der Mailserver hat Empfängeradressen abgelehnt. Prüfe die Ergebnisse bei An, CC und BCC.',
    'LBL_MT_DATA_FAILED'=>'Der Mailserver hat die vollständige Nachricht abgelehnt. Die technischen Details enthalten seine Antwort.',
    'LBL_MT_RELATED_ATTEMPTS'=>'Alle Versandversuche dieser Workflow-Ausführung anzeigen',
    'LBL_MT_PARTIAL_NOTICE'=>'Der Mailserver hat die Nachricht für mindestens einen Empfänger angenommen und andere Empfänger abgelehnt. Ein vollständiger erneuter Versand kann doppelte Nachrichten erzeugen.',
    'LBL_MT_UNKNOWN_NOTICE'=>'Das abschließende Versandergebnis ist nicht bestätigt. Dazu zählen auch seit mehr als 30 Minuten nicht abgeschlossene Versandversuche. Vor einem erneuten Versand den tatsächlichen Versand prüfen.',
    'LBL_MT_LEGACY_NOTICE'=>'Dieser Eintrag enthält die bisherigen Trackerdaten. Eine Trennung nach An, CC und BCC sowie die Workflowzuordnung wurden darin nicht erfasst.',
    'LBL_MT_EXISTING'=>'Direkter Versand', 'LBL_MT_NOT_RECORDED'=>'Nicht erfasst',
    'LBL_MT_TECHNICAL'=>'Technische Details', 'LBL_MT_PHASE'=>'Versandschritt',
    'LBL_MT_TRANSACTION'=>'Server-Queue-ID', 'LBL_MT_RUN'=>'Workflow-Ausführung',
    'LBL_MT_DATE_FROM'=>'Von Datum', 'LBL_MT_DATE_TO'=>'Bis Datum',
    'LBL_MT_RECIPIENT_SEARCH'=>'Empfängeradresse (An, CC oder BCC)', 'LBL_MT_USER'=>'CRM-Benutzer-ID',
    'LBL_MT_ALL'=>'Alle', 'LBL_MT_YES'=>'Ja', 'LBL_MT_NO'=>'Nein',
    'LBL_MT_FILTER'=>'Filtern', 'LBL_MT_RESET'=>'Zurücksetzen', 'LBL_MT_BACK'=>'Zur Übersicht',
    'LBL_MT_PAGE'=>'Seite', 'LBL_MT_RESULTS'=>'Treffer', 'LBL_MT_OF'=>'von',
    'LBL_MT_PREVIOUS'=>'Zurück', 'LBL_MT_NEXT'=>'Weiter', 'LBL_MT_DETAILS'=>'Details',
    'LBL_MT_EMPTY'=>'Keine passenden Versandversuche gefunden.',
    'LBL_MT_UNAVAILABLE'=>'Das Versandprotokoll konnte nicht geladen werden. Prüfe, ob das CRM-Datenbankupdate ausgeführt wurde und der Eintrag vorhanden ist.'
);
