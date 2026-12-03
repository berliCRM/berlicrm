WFPotsdam – Immobilienverwaltung für berliCRM
Version 1.0.12

Installation: ein ZIP, manuell über den berliCRM-Modulmanager.
Installationspaket: build/new module/WFProperties-1.0.12.zip
Anleitung und Abnahme: build/wfpotsdam/INSTALLATION.txt

Die Quellen folgen der berliCRM-Struktur:
  modules/WFProperties   Immobilienobjekte und gemeinsame Dienste
  modules/WFEstates      Gewerbegebiete
  modules/WFExposes      Exposés
  modules/WFTemplates    Exposé-Vorlagen
  modules/berlimap       Ergänzende Aktion für Immobilien-Geodaten
  layouts/vlayout       Modulvorlagen und Editor-Anbindung
  languages             Modul- und Feldbezeichnungen
  build/wfpotsdam        Installation, Paketbau, Dokumentation und Prüfungen

Alle vier Entitätsmodule erhalten vtiger_tab.parent = 'WFPotsdam'.
Die gemeinsame Menügruppe heißt „Immobilienverwaltung“.

Es wird kein Composer-Installationsschritt hinzugefügt. Excel, PDF und
Rich-Text verwenden die bereits im berliCRM vorgesehenen Bibliotheken.
Die Geokodierung verwendet den vorhandenen Google-GeoCoder und berli_map.
Archikart und ArcGIS werden über konfigurierbare Browserlinks angebunden.

Diese Arbeitskopie enthält berliCRM und die WFPotsdam-Erweiterung.
Die berlimap-Anpassungen liegen auch unter pkg/vtiger/modules/berlimap
und im optionalen Installationspaket packages/vtiger/optional/berlimap.zip.
Die Modulinstallation und Datenbankeinrichtung erfolgen über den Modulmanager.

Paketbau im Repository-Hauptverzeichnis:
  php -d extension=zip build/wfpotsdam/package.php
  php -d extension=zip build/wfpotsdam/package-berlimap.php

Paketbau und PHPDoc-Erzeugung verarbeiten ausschließlich WFPotsdam-Dateien.

Unter build wird nur das aktuelle WFProperties-Installationspaket versioniert.
Build-Werkzeuge, Tests und frühere Pakete bleiben lokal. Die Build-Werkzeuge
sind zusätzlich im Installationspaket unter modules/WFProperties/install/build/wfpotsdam
enthalten und werden bei der Modulinstallation nach build/wfpotsdam übernommen.
