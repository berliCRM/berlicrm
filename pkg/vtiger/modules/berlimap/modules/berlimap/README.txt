berlimap 3.6.1.5 – Core-Version
==========================

Installation / Aktualisierung
-----------------------------
Das Paket berlimap-3.6.1.5.zip über den Modulmanager manuell installieren
beziehungsweise das vorhandene Modul damit aktualisieren. Identischer
Paketstand: packages/vtiger/optional/berlimap.zip.
Nach dem Update die CRM-Seite mit geleertem Browsercache neu laden.
Es ist keine Composer-Installation erforderlich. Die bestehende Tabelle
berli_map wird weiterverwendet; es werden keine Immobilienmodule benötigt.

Bedienung
---------
1. Eine zugängliche Liste aus Unternehmen, Kontakten oder Leads auswählen.
2. „Liste anzeigen“ lädt die Standorte. Bei Listen mit höchstens 500
   Datensätzen werden fehlende Geodaten über die bestehende Google-Methode
   und den unter Einstellungen > Google hinterlegten Schlüssel ermittelt.
   Ein vorhandener Environment-Schlüssel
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
Rechteck, Umkreis und Kartenausschnitt filtern die gespeicherten Positionen
in der Datenbank. Große Trefferbestände werden dort zu Kartengruppen
zusammengefasst; pro Antwort kommen höchstens 500 Kartenelemente und 500
Detailzeilen zum Browser. Alle gültigen Treffer bleiben über Gruppenzahlen
und Zoom erreichbar. Beim Umkreis zeigt die Tabelle die nächsten Treffer.
Klick auf eine Gruppe sowie Verschieben oder Zoomen laden die Positionen
im aktuellen Kartenausschnitt nach. „Alle Treffer zeigen“ lädt die gesamte
gewählte Liste beziehungsweise den Suchbereich wieder als Übersicht.
Globale Trefferzahl und Ausschnitt-Trefferzahl werden getrennt angezeigt.
Listen mit mehr als 500 Datensätzen verwenden ausschließlich vorhandene
Koordinaten aus berli_map. Fehlende Geodaten bei Bedarf durch kleinere
CRM-Listen (höchstens 500 Datensätze) über „Liste anzeigen“ ermitteln.
Datensätze ohne gültige Koordinaten und veraltete Adress-Caches werden
getrennt ausgewiesen. Kartenbewegungen lösen keine Google-Abfragen aus.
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
php -d extension=pdo_sqlite -d extension=mbstring build/berlimap/tests/large.php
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

Stabile Anzeige ab Version 3.4
----------------------------
Die Statusmeldung reserviert stets zwei Textzeilen, auf kleinen Ansichten
vier. Längere Meldungen sind innerhalb der Statusbox scrollbar. Wechselnde
Lade- und Treffermeldungen verschieben die Karte beim Zoomen nicht mehr.

Gruppenmarker ab berlimap 3.5.2
-----------------------------------
Auch kleine Treffermengen werden nach Bildschirmabstand (40 Pixel) als
anklickbare Zahlen zusammengefasst. Ein Klick zoomt zur Gruppe. Beim
Herauszoomen werden auch Datenbankgruppen mit der Summe ihrer Standorte
zusammengefasst. Einzelne Punkte behalten ihre bisherigen Markerfarben.
Die Trefferliste bleibt vollständig innerhalb der bisherigen Detailgrenze.
Datensätze an identischer Position sind in der Nahansicht über eine
scrollbare Auswahlliste im Popup einzeln erreichbar.
Die Anzahl der Kartenelemente folgt der aktuellen Gruppierung; die Anzahl
der Datensätze bleibt unverändert. Nach dem Update den Browsercache leeren.

Berechtigungsfehler werden in der gewählten CRM-Sprache angezeigt, auch wenn
ein älterer Endpunkt den Schlüssel LBL_PERMISSION_DENIED zurückgibt.

Ein Spinner direkt hinter dem Statushinweis zeigt laufende Kartenabfragen an.
Nach Erfolg, Fehler oder Abbruch wird er wieder ausgeblendet.

Kartenhöhe und Vollbild ab berlimap 3.6.0
---------------------------------------
Die Kartenhöhe lässt sich mit dem Regler über der Karte oder durch Ziehen
am unteren rechten Rand des Kartenrahmens ändern. Der Regler ist auch
mit der Tastatur bedienbar. „Standardhöhe“ setzt die flexible Höhe zurück.

„Vollbild“ vergrößert dieselbe Karte auf den gesamten Bildschirm. Falls
der Browser die Vollbildfunktion nicht freigibt, wird das Browserfenster
verwendet. Mit „Vollbild verlassen“ oder Esc zur normalen Ansicht zurückkehren.
Mittelpunkt, Zoom, Suchbereich und Listenauswahl bleiben erhalten. Bei
großen Treffermengen wird der größere sichtbare Bereich mit gespeicherten
Positionen nachgeladen. Die Größenänderung ermittelt keine neuen Geodaten.

Standort und Routenexport ab berlimap 3.6.1
------------------------------------------
Bei „Liste anzeigen“ kann der Browser den eigenen Standort freigeben.
Die Karte kennzeichnet diesen Standort separat. „Mein Standort“ kann
ihn als Mittelpunkt einer Umkreissuche übernehmen.

Die Trefferliste zeigt „Route als PDF“ und „Navi-Daten (GPX)“ auch vor
dem Laden einer Liste. Sobald Treffer vorliegen, sind die Exporte verfügbar.
Beide Dateien enthalten die sichtbaren Treffer in einer offenen Route
nach Luftlinienentfernungen. Ein einzelner GPX-Treffer ist ein Wegpunkt.
Bei einer Umkreissuche enthält das PDF auch die Luftlinienentfernung zum
Suchmittelpunkt. Das PDF nennt den Mittelpunkt mit Koordinaten und Radius.
Es zeigt außerdem das Firmenlogo, den Erstellzeitpunkt und Seitenzahlen.
