berlimap 3.3.1 – Core-Version
==========================

Installation / Aktualisierung
-----------------------------
Das Paket build/berlimap-3.3.1.zip über den Modulmanager manuell installieren
beziehungsweise das vorhandene Modul damit aktualisieren. Identischer
Paketstand: packages/vtiger/optional/berlimap.zip.
Nach dem Update die CRM-Seite mit geleertem Browsercache neu laden.
Es ist keine Composer-Installation erforderlich. Die bestehende Tabelle
berli_map wird weiterverwendet; es werden keine Immobilienmodule benötigt.

Bedienung
---------
1. Eine zugängliche Liste aus Unternehmen, Kontakten oder Leads auswählen.
2. „Liste anzeigen“ lädt die Standorte. Fehlende Geodaten werden über die
   bestehende Google-Methode und den unter Einstellungen > Google
   hinterlegten Schlüssel ermittelt. Ein vorhandener Environment-Schlüssel
   bleibt als Rückfall erhalten.
3. Bereich über „Rechteck aufziehen“, „Umkreis suchen“ oder
   „Kartenausschnitt übernehmen“ auswählen. Ein Rechteck kann gezogen oder
   durch zwei Klicks auf gegenüberliegende Ecken festgelegt werden.
4. Beim Umkreis den Mittelpunkt anklicken, über eine Adresse ermitteln
   oder „Mein Standort“ verwenden. Radius: 0,1 bis 1.000 km.
5. „Suchen“ prüft ausschließlich bereits gespeicherte, zur aktuellen
   CRM-Adresse passende Positionen. Zeichnen und Kartenschwenks lösen
   keine Geokodierung der CRM-Datensätze aus.
6. Die Trefferliste zeigt Name, Straße, PLZ, Ort und Entfernung zum
   Suchmittelpunkt. Ein Klick auf den Namen öffnet den Datensatz;
   „Auf Karte zeigen“ öffnet den Marker. Entfernungen sind sortierbar.
7. „Bereich zurücksetzen“ kehrt zur normalen Anzeige der gewählten Liste zurück.

Rechte und Grenzen
------------------
Es gelten die nativen Modul-, Listen-, Datensatz- und Feldberechtigungen.
Die Bereichssuche prüft alle zugänglichen Datensätze der gewählten Liste,
bevor die ausgegebenen Treffer auf 500 begrenzt werden. Beim Umkreis werden
die nächsten 500 Treffer ausgewählt. Datensätze ohne gültige gespeicherte
Position werden getrennt ausgewiesen. Veraltete Adress-Caches werden nicht
als gültige Positionen übernommen. Die normale Listenanzeige ist vor der
Geokodierung auf Listen mit höchstens 500 Datensätzen begrenzt.
Der Browserstandort wird erst nach einem ausdrücklichen Klick abgefragt.
Es werden Punktpositionen gesucht; Umkreisentfernungen sind Luftlinien.

Direkter Modulaufruf
-------------------
index.php?module=berlimap&view=List&targetModule=Accounts
index.php?module=berlimap&view=List&targetModule=Contacts
index.php?module=berlimap&view=List&targetModule=Leads
Der Aufruf wählt eine zugängliche Liste des Moduls und startet die Anzeige
nach Initialisierung der Karte automatisch. Ein normaler Einstieg ohne
targetModule behält die manuelle Anzeige bei.

Erstellung und lokale Prüfungen
------------------------------
php -d extension=zip build/berlimap/package.php
php -d extension=pdo_sqlite -d extension=mbstring build/berlimap/tests/core.php
php -d extension=zip build/berlimap/tests/package.php
node build/berlimap/tests/map-browser.cjs
Die Tests verwenden native Request-Verarbeitung, lokale Datenbank- und
HTTP-Fixtures sowie den vorhandenen Browser; keine Produktivdatenbank
und kein externer Google-Aufruf werden benötigt.
Automatische Startansicht ab Version 3.3.1
-----------------------------------------
Wenn eine klare räumliche Mehrheit und einzelne sehr weit entfernte
Standorte vorhanden sind, wird die Startansicht auf den Schwerpunkt
zentriert. Die übrigen Standorte bleiben als Marker und in der Trefferliste
erhalten. Ein Hinweis nennt ihre Anzahl. „Alle Treffer zeigen“ öffnet die
Gesamtansicht mit sämtlichen Standorten. Bei kleinen Listen oder ohne
klaren Schwerpunkt zeigt die Startansicht weiterhin alle Positionen.
Vor der Zentrierung wird die tatsächliche Containergröße mit OpenLayers
synchronisiert, damit geänderte Layoutbreiten die Karte nicht verschieben.