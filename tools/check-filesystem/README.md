# Dateisystem nach Updates prüfen

```sh
php tools/check-filesystem/check-filesystem.php
php tools/check-filesystem/check-filesystem.php --root /var/www/berlicrm --json
php tools/check-filesystem/check-filesystem.php --ignore modules/MeineErweiterung --ignore lokale-datei.php
```

Das ausschließlich per CLI aufrufbare Tool liest das Dateisystem und meldet
Dateien, deren Pfad nicht zur mitgelieferten Release-Referenz gehört. Ohne
`--interactive` löscht und verändert es beim Prüfen keine Dateien, lädt keine CRM-Konfiguration und
benötigt keine Datenbank, kein Git und keine Composer-Abhängigkeiten.
PHP ab 8.2 reicht zum Prüfen mit dem mitgelieferten Manifest aus.

Eine Meldung bedeutet **manuell prüfen**, nicht automatisch überflüssig:
Auch eigene Erweiterungen, zusätzliche Sprachpakete, Serverkonfigurationen,
Backups und Hilfsprogramme können unbekannte Pfade haben. Inhaltliche Änderungen
an bekannten Dateien werden nicht geprüft. Fehlende Referenzdateien werden
nicht gemeldet, da nicht alle optionalen Module installiert sein müssen.
Leere Verzeichnisse werden nicht gemeldet. Symbolische Links werden außerhalb
der Ausnahmen immer gemeldet und niemals verfolgt, auch bei bekanntem Pfad.

Die Referenz enthält die ausgelieferten Dateien sowie die Zielpfade aus den
mitgelieferten obligatorischen und optionalen ZIP-Modulen und Sprachpaketen,
einschließlich verschachtelter Modulpakete und erzeugter `schema.xml`-Dateien.
Die Pakete werden dafür gelesen, ihr PHP-Code wird nicht ausgeführt.
ZIP-Dateien ohne `manifest.xml` im Archivwurzelverzeichnis werden wie im
CRM-Importer übersprungen.

Standardmäßig ausgenommen sind:

- `storage`, `logs`, `log`, `cache`, `test`, `user_privileges` und `vendor`.
  `test` enthält in BerliCRM auch Uploads und erzeugte Dokumente; `tests` wird geprüft.
- Git/SVN-Verwaltung und lokale Werkzeugverzeichnisse `.agents`, `.codex`, `.aws`, `.composer`.
- Alle `node_modules`-Verzeichnisse.
- `config.inc.php`, `config.csrf-secret.php`, `tabdata.php`, `parent_tabdata.php`.
- CSRF-Geheimnisse der beiden Kundenportale, lokale Outlook-Konfigurationen
  und `outlook-addin/manifest.generated.xml`.

Die vollständigen Pfade stehen in der JSON-Ausgabe unter `ignored`.
`--ignore` ergänzt exakte, relativ zum CRM-Verzeichnis angegebene Pfade samt
Unterverzeichnissen; keine Wildcards. Individuell konfigurierte Datenverzeichnisse
innerhalb des CRM müssen über diese Option ergänzt werden. Konfigurationsdateien
werden bewusst nicht ausgeführt. Außerhalb des CRM wird nicht gesucht.
In ausgenommenen Verzeichnissen werden auch etwaige Altdateien nicht erkannt.

Exitcodes: `0` keine Kandidaten, `1` Kandidaten gefunden, `2` Fehler oder
unvollständige Prüfung, etwa wegen eines nicht lesbaren Verzeichnisses.
Bei `--json` stehen Scanfehler in `errors`; Aufruf- und Referenzfehler gehen nach stderr.

## Interaktive Auswahl und Löschen

```sh
php tools/check-filesystem/check-filesystem.php --interactive
php tools/check-filesystem/check-filesystem.php --interactive --root /var/www/berlicrm
```

Die Baumansicht benötigt ein ANSI-fähiges Unix-Terminal für Ein- und Ausgabe,
das Systemwerkzeug `stty` und die PHP-Funktion `proc_open`. Zusätzliche
PHP-Erweiterungen sind nicht nötig. Die Tasten wirken sofort, ohne Enter.
Der fokussierte Eintrag wird mit `>` und inverser Darstellung hervorgehoben.

| Taste | Wirkung |
| --- | --- |
| ↑ / ↓ oder `w` / `s` | Fokus nach oben / unten bewegen |
| → oder `d` | Ordner aufklappen; bei offenem Ordner zum ersten Kind wechseln |
| ← oder `a` | Ordner zuklappen; andernfalls zum übergeordneten Ordner wechseln |
| Leertaste oder `x` | Fokussierte Datei oder sämtliche Kandidaten im Ordner markieren/abwählen |
| Bild↑ / Bild↓ | Eine Bildschirmseite springen |
| Pos1 / Ende | Zum ersten / letzten sichtbaren Eintrag springen |
| `*` | Alle Kandidaten, auch in zugeklappten Ordnern, markieren |
| `c` | Gesamte Auswahl leeren |
| Entf oder `l` | Vollständige Löschvorschau der Auswahl anzeigen |
| `q`, Escape oder Strg+C | Ohne Löschen beenden |

Die Liste scrollt beim Navigieren automatisch; der vollständige fokussierte
Pfad steht unter dem Baum (bei schmalem Terminal gegebenenfalls gekürzt).
`[x]` bedeutet vollständig markiert, `[~]` teilweise markiert, `[ ]` nicht markiert.
Eine Auswahl bleibt beim Zuklappen oder Scrollen bestehen. Erneutes
Markieren eines teilweise ausgewählten Ordners markiert alle Kandidaten darin.
Eine Vorschau löscht noch nichts: Erst die exakte Eingabe von beispielsweise
`LOESCHEN 5` bestätigt das endgültige Löschen der fünf angezeigten Dateien.
Diese Bestätigung wird mit Enter abgeschlossen und unterstützt Backspace.
Eine abweichende Bestätigung oder Escape führt zurück zur Auswahl;
Strg+C/Strg+D beendet ohne Löschen. Die ursprünglichen Terminaleinstellungen
werden nach Beenden oder einem PHP-Fehler wiederhergestellt.

Ordner werden **nicht rekursiv gelöscht**. Die Ordnerauswahl betrifft nur
erkannte Kandidaten, niemals bekannte Release-Dateien oder ignorierte Daten.
Leere Verzeichnisse bleiben bestehen. Bei Symlinks wird ausschließlich der
Link entfernt, sein Ziel bleibt erhalten. Es gibt keinen Papierkorb.

Bei einer unvollständigen Prüfung ist das interaktive Löschen gesperrt.
Dateien müssen lesbar sein, damit Inhalt und Dateiinformationen für die Auswahl
gespeichert und vor dem Löschen erneut geprüft werden können. Veränderungen
oder verlinkte Elternverzeichnisse brechen den Vorgang ab. Beim Vorabcheck
bleibt die gesamte Auswahl erhalten; tritt ein Fehler erst während des Löschens
auf, wird gestoppt und die bereits gelöschten Dateien werden einzeln ausgegeben.
Die Prüfung und das Löschen sind keine atomare Operation; während der
Bereinigung sollten keine Updates oder anderen Änderungen am Code laufen.

Exitcode nach dem Löschen: `0`, wenn alle Kandidaten gelöscht wurden; `1`, wenn
Kandidaten übrig bleiben oder ohne Löschen beendet wurde; `2` bei Fehlern.
`--interactive` lässt sich mit `--ignore`, `--manifest` oder `--reference`
kombinieren, jedoch nicht mit `--json` oder `--build-manifest`.

## Referenz für einen neuen Release erstellen

**Bei jedem Release muss die Referenzliste neu erstellt und mit ausgeliefert
werden.** Eine veraltete oder aus einer bestehenden Installation gewonnene Liste
kann keine verlässliche Aussage über Altdateien treffen. Die mitgelieferte Liste
wurde aus dem Git-Tag **`1.1.3`** (Commit
`f180788116f6f4f9525ebe0c6d5ec321af8c939e`) einschließlich seiner
Installationspakete erstellt. Zusätzlich sind die vier Dateien dieses
Prüfwerkzeugs enthalten. Release und Commit stehen im Manifest in `release`
und `revision`. Die Liste enthält 11.944 Referenzpfade.

Beim Prüfen eines neueren Entwicklungsstands gegen diese Liste können auch
Dateien gemeldet werden, die erst nach 1.1.3 hinzugekommen sind. Diese Meldungen
belegen daher nicht, dass die betreffenden Dateien überflüssig sind.

Aus einem vollständigen, sauberen Release-Verzeichnis vor der Installation:

```sh
php tools/check-filesystem/check-filesystem.php --reference /tmp/sauberer-release \
  --build-manifest /tmp/filesystem-manifest.json
```

Die neue JSON-Datei anschließend als `tools/filesystem-manifest.json` im Release
ausliefern. Die Datei muss auch im sauberen Release-Verzeichnis bereits enthalten
sein (beim ersten Erstellen genügt dort ein leerer Platzhalter), damit ihr eigener
Pfad in die Liste eingeht. Das Ziel von `--build-manifest` darf noch nicht
existieren; diese explizite Aktion schreibt nur die angegebene Referenzdatei
und vorübergehend verschachtelte ZIP-Pakete ins System-Tempverzeichnis.
Hierfür wird zusätzlich die PHP-Erweiterung `zip` benötigt.

Alternativ direkt gegen einen sauberen Release prüfen:

```sh
php tools/check-filesystem/check-filesystem.php --reference /tmp/sauberer-release
php tools/check-filesystem/check-filesystem.php --manifest /tmp/filesystem-manifest.json
```

Eine Referenz mit `config.inc.php` wird als bereits installiert abgewiesen.
Das erkennt nicht jede unsaubere Quelle: Die Verantwortung für einen vollständigen,
unveränderten Release bleibt beim Ersteller. Nicht den bestehenden CRM-Ordner
als neue Referenz verwenden, sonst werden dessen Altdateien übernommen.
