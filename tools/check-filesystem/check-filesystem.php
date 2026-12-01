<?php
/** Filesystem audit with optional interactive cleanup. No CRM bootstrap required. */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('Nur per CLI aufrufbar.');
}

function auditPath(string $path): string
{
    if ($path === '' || str_contains($path, '\\') || str_contains($path, "\0")
        || str_starts_with($path, '/') || preg_match('~(^|/)\.{1,2}(/|$)~', $path)
        || preg_match('~^[A-Za-z]:~', $path)) {
        throw new RuntimeException('Ungültiger relativer Pfad: ' . json_encode($path));
    }
    return rtrim($path, '/');
}

function auditIgnored(string $path, array $ignores): bool
{
    foreach ($ignores as $ignore) {
        if ($path === $ignore || str_starts_with($path, $ignore . '/')) {
            return true;
        }
    }
    // Dependency trees can occur in several add-ins and extensions.
    return in_array('node_modules', explode('/', $path), true);
}

/** Never follow links; unreadable directories are errors, not empty directories. */
function auditWalk(string $root, array $ignores, array &$errors, string $prefix = ''): array
{
    $files = [];
    $entries = @scandir($root . ($prefix === '' ? '' : '/' . $prefix));
    if ($entries === false) {
        $errors[] = 'Verzeichnis nicht lesbar: ' . ($prefix ?: '.');
        return [];
    }
    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..') {
            continue;
        }
        $path = $prefix === '' ? $entry : $prefix . '/' . $entry;
        if (auditIgnored($path, $ignores)) {
            continue;
        }
        $absolute = $root . '/' . $path;
        if (is_link($absolute)) {
            $files[$path] = 'symlink';
        } elseif (is_dir($absolute)) {
            $files += auditWalk($root, $ignores, $errors, $path);
        } elseif (is_file($absolute)) {
            $files[$path] = 'file';
        } else {
            $errors[] = 'Dateityp nicht bestimmbar: ' . $path;
        }
    }
    return $files;
}

function auditXmlValue(string $xml, string $name): string
{
    preg_match('~<' . $name . '(?:\s[^>]*)?>(.*?)</' . $name . '>~s', $xml, $match);
    return trim(html_entity_decode($match[1] ?? '', ENT_QUOTES | ENT_XML1, 'UTF-8'));
}

/** Mirrors PackageImport/LanguageImport destinations without executing package code. */
function auditPackage(string $filename, array &$expected, int $depth = 0): void
{
    if ($depth > 5) {
        throw new RuntimeException('Zu tief verschachteltes Paket: ' . $filename);
    }
    $zip = new ZipArchive();
    if ($zip->open($filename) !== true) {
        throw new RuntimeException('Paket nicht lesbar: ' . $filename);
    }
    try {
        $xml = $zip->getFromName('manifest.xml');
        if ($xml === false) {
            // The CRM importer also skips archives without a root manifest.
            return;
        }
        $module = auditXmlValue($xml, 'name');
        $type = strtolower(auditXmlValue($xml, 'type'));
        $bundle = strtolower(auditXmlValue($xml, 'modulebundle'));
        if ($bundle === 'true' || $bundle === '1') {
            for ($i = 0; $i < $zip->numFiles; ++$i) {
                $entry = $zip->getNameIndex($i);
                if (!str_ends_with(strtolower($entry), '.zip')) {
                    continue;
                }
                $temp = tempnam(sys_get_temp_dir(), 'crm-audit-');
                if ($temp === false) {
                    throw new RuntimeException('Temporäre Paketdatei konnte nicht angelegt werden.');
                }
                try {
                    $data = $zip->getFromIndex($i);
                    if ($data === false || file_put_contents($temp, $data) !== strlen($data)) {
                        throw new RuntimeException('Verschachteltes Paket nicht lesbar: ' . $entry);
                    }
                    auditPackage($temp, $expected, $depth + 1);
                } finally {
                    unlink($temp);
                }
            }
            return;
        }
        if (!preg_match('/^[A-Za-z0-9_]+$/D', $module)) {
            throw new RuntimeException('Ungültiger Modulname im Paket: ' . $filename);
        }
        $mappings = [
            'templates/' => "layouts/vlayout/modules/$module/",
            'cron/' => "cron/modules/$module/",
            'languages/' => 'languages/',
            "modules/$module/" => "modules/$module/",
            'layouts/' => 'layouts/',
        ];
        foreach (['actions', 'views', 'models', 'connectors', 'libraries', 'templates'] as $folder) {
            $mappings["settings/$folder/"] = $folder === 'templates'
                ? "layouts/vlayout/modules/Settings/$module/"
                : "modules/Settings/$module/$folder/";
        }
        if ($type === 'language') {
            $prefix = auditXmlValue($xml, 'prefix');
            if (!preg_match('/^[A-Za-z0-9_]+$/D', $prefix)) {
                throw new RuntimeException('Ungültiges Sprachpräfix: ' . $filename);
            }
            $mappings = ['modules/' => "languages/$prefix/"];
        } else {
            // PackageImport::createModule creates schema.xml during installation.
            $expected["modules/$module/schema.xml"] = true;
        }
        for ($i = 0; $i < $zip->numFiles; ++$i) {
            $entry = str_replace('\\', '/', $zip->getNameIndex($i));
            if (str_ends_with($entry, '/')) {
                continue;
            }
            auditPath($entry);
            foreach ($mappings as $source => $destination) {
                if (str_starts_with($entry, $source)) {
                    $expected[auditPath($destination . substr($entry, strlen($source)))] = true;
                    break;
                }
            }
            if ($type !== 'language' && $entry === "$module.png") {
                $expected["layouts/vlayout/skins/images/$module.png"] = true;
            }
        }
    } finally {
        $zip->close();
    }
}

function auditMain(array $argv): int
{
    $options = [];
    $extraIgnores = [];
    for ($i = 1; $i < count($argv); ++$i) {
        $arg = $argv[$i];
        if (in_array($arg, ['--help', '--json', '--interactive'], true)) {
            $options[substr($arg, 2)] = true;
            continue;
        }
        $parts = explode('=', $arg, 2);
        if (!in_array($parts[0], ['--root', '--manifest', '--reference', '--build-manifest', '--ignore'], true)) {
            throw new RuntimeException('Unbekannte Option: ' . $arg);
        }
        $value = $parts[1] ?? ($argv[++$i] ?? '');
        if ($value === '' || str_starts_with($value, '--')) {
            throw new RuntimeException('Fehlender Wert für ' . $parts[0]);
        }
        if ($parts[0] === '--ignore') {
            $extraIgnores[] = auditPath($value);
        } else {
            $options[substr($parts[0], 2)] = $value;
        }
    }
    if (isset($options['help'])) {
        echo <<<'HELP'
BerliCRM-Dateisystemprüfung (PHP >= 8.2)
  php tools/check-filesystem.php [--root PFAD] [--json] [--ignore RELATIVER/PFAD]
      [--manifest DATEI | --reference SAUBERES_RELEASE]
  php tools/check-filesystem.php --reference SAUBERES_RELEASE --build-manifest DATEI
  php tools/check-filesystem.php --interactive [--root PFAD] [--ignore PFAD]

Ohne Referenzoption: mitgeliefertes tools/filesystem-manifest.json.
--ignore ist wiederholbar; exakter Pfad einschließlich aller Unterverzeichnisse.
--reference muss ein vollständiger, sauberer, NICHT installierter Release sein.
--build-manifest schreibt ausschließlich die angegebene Referenzdatei.
Prüfungen ändern keine Dateien. Symlinks werden niemals verfolgt.
--interactive: Baumansicht, Auswahl und Löschen nach ausdrücklicher Bestätigung.
Tasten: Pfeile/WASD, Leertaste markieren, Entf/l Vorschau, q beenden (Unix/stty).
Exitcodes: 0 = keine Kandidaten, 1 = manuell zu prüfende Kandidaten, 2 = Fehler.
HELP;
        echo "\n";
        return 0;
    }
    if (isset($options['reference'], $options['manifest'])
        || (isset($options['build-manifest']) && !isset($options['reference']))) {
        throw new RuntimeException('Referenzoptionen widersprüchlich oder --reference fehlt.');
    }
    if (isset($options['interactive']) && (isset($options['json']) || isset($options['build-manifest']))) {
        throw new RuntimeException('--interactive ist nicht mit --json oder --build-manifest kombinierbar.');
    }
    $ignores = [
        '.git', '.svn', '.agents', '.codex', '.aws', '.composer',
        'storage', 'logs', 'log', 'cache', 'test', 'user_privileges', 'vendor',
        'config.inc.php', 'config.csrf-secret.php', 'tabdata.php', 'parent_tabdata.php',
        'kundenportal/config.csrf-secret.php', 'customerportal/config.csrf-secret.php',
        'rest/outlook.config.php', 'outlook-addin/rest/outlook.config.php',
        'outlook-addin/manifest.generated.xml',
    ];
    $errors = [];
    if (isset($options['reference'])) {
        $reference = realpath($options['reference']);
        if ($reference === false || !is_dir($reference) || !is_file($reference . '/vtigerversion.php')
            || is_file($reference . '/config.inc.php')) {
            throw new RuntimeException('Referenz muss ein sauberer, nicht installierter BerliCRM-Release sein.');
        }
        $expected = array_fill_keys(array_keys(auditWalk($reference, $ignores, $errors)), true);
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('Zum Erstellen der Referenz wird die PHP-Erweiterung zip benötigt.');
        }
        foreach (['mandatory', 'optional'] as $directory) {
            foreach (glob($reference . '/packages/vtiger/' . $directory . '/*.zip') ?: [] as $package) {
                auditPackage($package, $expected);
            }
        }
        if ($errors) {
            throw new RuntimeException(implode("\n", $errors));
        }
        $files = array_keys($expected);
        sort($files, SORT_STRING);
        $manifest = ['format' => 1, 'files' => $files];
        if (isset($options['build-manifest'])) {
            $data = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
            $handle = @fopen($options['build-manifest'], 'x');
            if ($handle === false) {
                throw new RuntimeException('Ausgabedatei existiert bereits oder ist nicht schreibbar.');
            }
            try {
                if (fwrite($handle, $data) !== strlen($data)) {
                    throw new RuntimeException('Referenzdatei konnte nicht vollständig geschrieben werden.');
                }
            } finally {
                fclose($handle);
            }
            echo count($files) . " Referenzpfade geschrieben.\n";
            return 0;
        }
        $source = $reference;
    } else {
        $source = $options['manifest'] ?? __DIR__ . '/filesystem-manifest.json';
        $data = @file_get_contents($source);
        if ($data === false) {
            throw new RuntimeException('Referenzdatei nicht lesbar: ' . $source);
        }
        $manifest = json_decode($data, true, 512, JSON_THROW_ON_ERROR);
        if (($manifest['format'] ?? null) !== 1 || !is_array($manifest['files'] ?? null)
            || !$manifest['files'] || !array_is_list($manifest['files'])) {
            throw new RuntimeException('Ungültiges Referenzformat.');
        }
        $expected = [];
        foreach ($manifest['files'] as $file) {
            if (!is_string($file)) {
                throw new RuntimeException('Referenz enthält ungültige Dateipfade.');
            }
            $expected[auditPath($file)] = true;
        }
    }
    $root = realpath($options['root'] ?? dirname(__DIR__));
    if ($root === false || !is_dir($root) || !is_file($root . '/vtigerversion.php')) {
        throw new RuntimeException('Ungültiges CRM-Verzeichnis.');
    }
    $candidates = [];
    foreach (auditWalk($root, array_merge($ignores, $extraIgnores), $errors) as $file => $type) {
        if (!isset($expected[$file]) || $type === 'symlink') {
            $candidates[] = ['path' => $file, 'reason' => $type === 'symlink' ? 'symlink' : 'unknown'];
        }
    }
    usort($candidates, static fn(array $a, array $b): int => strcmp($a['path'], $b['path']));
    $result = ['root' => $root, 'reference' => $source, 'candidates' => $candidates,
        'ignored' => array_merge($ignores, $extraIgnores), 'errors' => $errors];
    if (isset($options['interactive'])) {
        require_once __DIR__ . '/FilesystemReview.php';
        return auditReview($result, $manifest);
    }
    if (isset($options['json'])) {
        echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR) . "\n";
    } else {
        echo "CRM: $root\nReferenz: $source\n";
        echo "Kandidaten zur manuellen Prüfung (kein Löschvorschlag; auch eigene Erweiterungen sind möglich):\n";
        foreach ($candidates as $candidate) {
            echo '[' . $candidate['reason'] . '] ' . json_encode($candidate['path'], JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . "\n";
        }
        echo count($candidates) . " Kandidat(en). Keine Dateien verändert.\n";
        foreach ($errors as $error) {
            fwrite(STDERR, $error . "\n");
        }
    }
    return $errors ? 2 : ($candidates ? 1 : 0);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        exit(auditMain($argv));
    } catch (Throwable $exception) {
        fwrite(STDERR, 'Fehler: ' . $exception->getMessage() . "\n");
        exit(2);
    }
}
