<?php
declare(strict_types=1);

/** Escape control characters in filenames before writing to a terminal. */
function reviewLabel(string $path): string
{
    return json_encode($path, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
}

function reviewSnapshot(string $root, string $path): array
{
    auditPath($path);
    clearstatcache(true);
    $parent = $root;
    $parts = explode('/', $path);
    array_pop($parts);
    foreach ($parts as $part) {
        $parent .= '/' . $part;
        if (is_link($parent) || !is_dir($parent)) {
            throw new RuntimeException('Elternverzeichnis verändert oder verlinkt: ' . reviewLabel($path));
        }
    }
    $absolute = $root . '/' . $path;
    $stat = @lstat($absolute);
    if ($stat === false || (!is_link($absolute) && !is_file($absolute))) {
        throw new RuntimeException('Datei nicht mehr vorhanden oder Typ verändert: ' . reviewLabel($path));
    }
    $identity = array_intersect_key($stat, array_flip(['dev', 'ino', 'mode', 'size', 'mtime', 'ctime']));
    $content = is_link($absolute) ? @readlink($absolute) : @hash_file('sha256', $absolute);
    if ($content === false) {
        throw new RuntimeException('Datei nicht lesbar: ' . reviewLabel($path));
    }
    return [$identity, $content];
}

/** Build a tree of candidates only; directories never imply recursive deletion. */
function reviewNodes(array $candidates): array
{
    $nodes = [];
    foreach ($candidates as $candidate) {
        $path = $candidate['path'];
        $parts = explode('/', $path);
        $prefix = '';
        foreach ($parts as $i => $part) {
            $prefix = $prefix === '' ? $part : $prefix . '/' . $part;
            if (!isset($nodes[$prefix])) {
                $nodes[$prefix] = ['directory' => $i < count($parts) - 1, 'files' => []];
            }
            $nodes[$prefix]['files'][] = $path;
        }
    }
    $children = [];
    foreach ($nodes as $path => $node) {
        $children[dirname($path)][] = $path;
    }
    foreach ($children as &$siblings) {
        usort($siblings, static function (string $a, string $b) use ($nodes): int {
            return ($nodes[$b]['directory'] <=> $nodes[$a]['directory'])
                ?: strcasecmp(basename($a), basename($b))
                ?: strcmp(basename($a), basename($b));
        });
    }
    unset($siblings);
    // Visit each directory's complete subtree before continuing with its siblings.
    $ordered = [];
    $visit = static function (string $parent) use (&$visit, &$ordered, $children, $nodes): void {
        foreach ($children[$parent] ?? [] as $path) {
            $ordered[$path] = $nodes[$path];
            if ($nodes[$path]['directory']) {
                $visit($path);
            }
        }
    };
    $visit('.');
    return $ordered;
}

function reviewToggle(array &$selected, array $files): void
{
    $all = count(array_intersect_key($selected, array_flip($files))) === count($files);
    foreach ($files as $file) {
        if ($all) {
            unset($selected[$file]);
        } else {
            $selected[$file] = true;
        }
    }
}

/** Preflight the entire batch, then recheck each file immediately before unlink. */
function reviewDelete(string $root, array $selected, array $snapshots): array
{
    foreach ($selected as $path => $_) {
        if (!isset($snapshots[$path]) || reviewSnapshot($root, $path) !== $snapshots[$path]) {
            throw new RuntimeException('Datei seit der Prüfung verändert; nichts gelöscht: ' . reviewLabel($path));
        }
    }
    $deleted = [];
    $errors = [];
    foreach ($selected as $path => $_) {
        try {
            if (reviewSnapshot($root, $path) !== $snapshots[$path]) {
                throw new RuntimeException('Datei seit der Prüfung verändert: ' . reviewLabel($path));
            }
            if (!@unlink($root . '/' . $path)) {
                throw new RuntimeException('Löschen fehlgeschlagen: ' . reviewLabel($path));
            }
            $deleted[] = $path;
        } catch (Throwable $exception) {
            $errors[] = $exception->getMessage();
            break;
        }
    }
    return ['deleted' => $deleted, 'errors' => $errors];
}

/** Run stty against the actual input terminal, without a shell. */
function reviewStty(array $args): string
{
    if (!is_callable('proc_open')) {
        throw new RuntimeException('Die Tastatursteuerung benötigt proc_open und das Unix-Werkzeug stty.');
    }
    $process = @proc_open(['stty', ...$args], [0 => STDIN, 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Terminal konnte nicht konfiguriert werden (stty).');
    }
    $output = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) {
        throw new RuntimeException('Terminal konnte nicht konfiguriert werden (stty): ' . trim($error));
    }
    return trim($output);
}

/** Reads one key, including ANSI/SS3 cursor keys; Escape never blocks indefinitely. */
function reviewKey(): string
{
    // A timed select also lets PHP dispatch termination signals while idle.
    do {
        $read = [STDIN];
        $write = $except = [];
        $ready = stream_select($read, $write, $except, 0, 200000);
    } while ($ready === 0);
    if ($ready === false) {
        return 'quit';
    }
    $key = fread(STDIN, 1);
    if ($key === '' || $key === false || $key === "\x03" || $key === "\x04") {
        return 'quit';
    }
    if ($key !== "\033") {
        return $key;
    }
    $sequence = '';
    for ($i = 0; $i < 8; ++$i) {
        $read = [STDIN];
        $write = $except = [];
        if (stream_select($read, $write, $except, 0, 60000) !== 1) {
            break;
        }
        $char = fread(STDIN, 1);
        if ($char === '' || $char === false) {
            break;
        }
        $sequence .= $char;
        if (strlen($sequence) > 1 && preg_match('/[A-Za-z~]/D', $char)) {
            break;
        }
    }
    return match ($sequence) {
        '[A', 'OA' => 'up', '[B', 'OB' => 'down',
        '[C', 'OC' => 'right', '[D', 'OD' => 'left',
        '[3~' => 'delete',
        '[5~' => 'page-up', '[6~' => 'page-down',
        '[H', 'OH', '[1~', '[7~' => 'home',
        '[F', 'OF', '[4~', '[8~' => 'end',
        '' => 'escape', default => 'unknown',
    };
}

/** Explicit confirmation remains typed text, with editing, Escape and Ctrl+C. */
function reviewConfirmation(string $confirmation): ?string
{
    echo 'Zum endgültigen Löschen exakt "' . $confirmation . '" eingeben (Esc: zurück): ';
    $answer = '';
    while (true) {
        $key = reviewKey();
        if ($key === 'quit') {
            return null;
        }
        if ($key === 'escape') {
            echo "\n";
            return '';
        }
        if ($key === "\r" || $key === "\n") {
            echo "\n";
            return $answer;
        }
        if ($key === "\x7f" || $key === "\x08") {
            if ($answer !== '') {
                $answer = substr($answer, 0, -1);
                echo "\x08 \x08";
            }
        } elseif (strlen($key) === 1 && ord($key) >= 32 && ord($key) <= 126 && strlen($answer) < 80) {
            $answer .= $key;
            echo $key;
        }
    }
}

function reviewVisible(array $nodes, array $expanded): array
{
    $visible = [];
    foreach ($nodes as $path => $node) {
        $parent = dirname($path);
        while ($parent !== '.' && isset($expanded[$parent])) {
            $parent = dirname($parent);
        }
        if ($parent === '.') {
            $visible[] = $path;
        }
    }
    return $visible;
}

/** Keep every display row on one terminal line, including deeply nested paths. */
function reviewClip(string $line, int $columns): string
{
    if (function_exists('mb_strimwidth')) {
        return mb_strimwidth($line, 0, max(1, $columns - 1), '…', 'UTF-8');
    }
    // JSON escaping makes the fallback ASCII even without mbstring.
    $line = preg_replace_callback('/[^\x20-\x7E]/u', static fn(array $m): string =>
        substr(json_encode($m[0]), 1, -1), $line);
    return strlen($line) < $columns ? $line : substr($line, 0, max(0, $columns - 4)) . '...';
}

function auditReview(array $result, array $manifest): int
{
    if (!stream_isatty(STDIN) || !stream_isatty(STDOUT)) {
        throw new RuntimeException('--interactive benötigt ein Terminal für Ein- und Ausgabe.');
    }
    if ($result['errors']) {
        throw new RuntimeException('Interaktives Löschen bei unvollständiger Prüfung gesperrt: '
            . implode('; ', $result['errors']));
    }
    if (!$result['candidates']) {
        echo "Keine Kandidaten gefunden.\n";
        return 0;
    }
    if (getenv('TERM') === 'dumb') {
        throw new RuntimeException('Die Baumansicht benötigt ein ANSI-fähiges Terminal (TERM ist dumb).');
    }
    $snapshots = [];
    foreach ($result['candidates'] as $candidate) {
        $snapshots[$candidate['path']] = reviewSnapshot($result['root'], $candidate['path']);
    }
    $state = reviewStty(['-g']);
    if ($state === '') {
        throw new RuntimeException('Terminalzustand konnte nicht gelesen werden.');
    }
    $active = true;
    $restore = static function () use (&$active, $state): void {
        if ($active) {
            $active = false;
            try {
                reviewStty([$state]);
            } finally {
                echo "\033[0m\033[?25h";
            }
        }
    };
    register_shutdown_function(static function () use ($restore): void {
        try {
            $restore();
        } catch (Throwable $exception) {
            fwrite(STDERR, $exception->getMessage() . "\n");
        }
    });
    $signalHandlers = [];
    $previousAsync = null;
    try {
        // Ctrl+C is read as a key so that the terminal is restored in finally.
        reviewStty(['-icanon', '-echo', '-isig', 'min', '1', 'time', '0']);
        if (function_exists('pcntl_async_signals') && function_exists('pcntl_signal_get_handler')) {
            $previousAsync = pcntl_async_signals(true);
            foreach ([SIGTERM, SIGHUP, SIGINT] as $signal) {
                $signalHandlers[$signal] = pcntl_signal_get_handler($signal);
                pcntl_signal($signal, static function (): void {
                    throw new RuntimeException('Terminalansicht durch Signal beendet.');
                }, false);
            }
        }
        return reviewTree($result, $manifest, $snapshots);
    } finally {
        foreach ($signalHandlers as $signal => $handler) {
            pcntl_signal($signal, $handler);
        }
        if ($previousAsync !== null) {
            pcntl_async_signals($previousAsync);
        }
        $restore();
    }
}

function reviewTree(array $result, array $manifest, array $snapshots): int
{
    $nodes = reviewNodes($result['candidates']);
    $expanded = $selected = [];
    $cursor = $offset = 0;
    $message = '';
    while (true) {
        $visible = reviewVisible($nodes, $expanded);
        $cursor = max(0, min($cursor, count($visible) - 1));
        $path = $visible[$cursor];
        $size = preg_split('/\s+/', reviewStty(['size']));
        $height = (int) ($size[0] ?? 0) ?: 24;
        $width = (int) ($size[1] ?? 0) ?: 80;
        $pageSize = max(1, $height - 13);
        $offset = max(0, min($offset, $cursor));
        if ($cursor >= $offset + $pageSize) {
            $offset = $cursor - $pageSize + 1;
        }
        $lines = [
            'BerliCRM – Dateiauswahl | Release: ' . reviewLabel((string) ($manifest['release'] ?? 'eigene Referenz')),
            'CRM: ' . reviewLabel($result['root']),
            'Unbekannte Dateien können Anpassungen oder neueren Code enthalten.',
            'Ordnerauswahl betrifft nur erkannte Kandidaten.', '',
        ];
        foreach (array_slice($visible, $offset, $pageSize) as $index => $rowPath) {
            $node = $nodes[$rowPath];
            $count = count(array_intersect_key($selected, array_flip($node['files'])));
            $mark = $count === 0 ? ' ' : ($count === count($node['files']) ? 'x' : '~');
            $symbol = $node['directory'] ? (isset($expanded[$rowPath]) ? '[-]' : '[+]') : '   ';
            $line = ($cursor === $offset + $index ? '> ' : '  ') . "[$mark] "
                . str_repeat('  ', min(12, substr_count($rowPath, '/'))) . $symbol . ' '
                . reviewLabel(basename($rowPath)) . ($node['directory'] ? ' / (' . count($node['files']) . ')' : '');
            $lines[] = $line;
        }
        $lines[] = '';
        $lines[] = ($cursor + 1) . '/' . count($visible) . ' | ' . count($selected) . ' Datei(en) markiert';
        $lines[] = 'Fokus: ' . reviewLabel($path);
        $lines[] = '↑↓ / W S: bewegen | ←→ / A D: zu/auf | Leertaste: markieren';
        $lines[] = 'Bild↑↓: blättern | Pos1/Ende | *: alle | c: leeren';
        $lines[] = 'Entf / l: Löschvorschau | q / Esc / Strg+C: beenden';
        $lines[] = $message;
        echo "\033[?25l\033[H\033[2J";
        foreach ($lines as $index => $line) {
            $rendered = reviewClip($line, $width);
            // The focused row gets a visible cursor and inverse video.
            echo (str_starts_with($line, '> ') ? "\033[7m" . $rendered . "\033[0m" : $rendered);
            if ($index < count($lines) - 1) {
                echo "\n";
            }
        }
        $message = '';
        $key = reviewKey();
        if (in_array($key, ['quit', 'q', 'escape'], true)) {
            echo "\nBeendet. Keine Dateien gelöscht.\n";
            return 1;
        }
        $key = match ($key) {
            'w', 'W' => 'up', 's', 'S' => 'down', 'a', 'A' => 'left', 'd', 'D' => 'right',
            default => $key,
        };
        if ($key === 'up' || $key === 'down') {
            $cursor += $key === 'up' ? -1 : 1;
        } elseif ($key === 'page-up' || $key === 'page-down') {
            $cursor += $key === 'page-up' ? -$pageSize : $pageSize;
        } elseif ($key === 'home' || $key === 'end') {
            $cursor = $key === 'home' ? 0 : count($visible) - 1;
        } elseif ($key === 'right') {
            if ($nodes[$path]['directory']) {
                if (isset($expanded[$path])) {
                    ++$cursor;
                } else {
                    $expanded[$path] = true;
                }
            }
        } elseif ($key === 'left') {
            if (isset($expanded[$path])) {
                unset($expanded[$path]);
            } elseif (dirname($path) !== '.') {
                $cursor = (int) array_search(dirname($path), $visible, true);
            }
        } elseif ($key === ' ' || $key === 'x') {
            reviewToggle($selected, $nodes[$path]['files']);
        } elseif ($key === '*') {
            $selected = array_fill_keys(array_keys($snapshots), true);
        } elseif ($key === 'c') {
            $selected = [];
        } elseif ($key === 'l' || $key === 'delete') {
            if (!$selected) {
                $message = 'Zuerst Dateien mit Leertaste markieren.';
                continue;
            }
            ksort($selected, SORT_STRING);
            // Leave the full preview in terminal scrollback for inspection.
            echo "\033[?25h\033[H\033[2JEndgültig zu löschende Dateien in " . reviewLabel($result['root']) . ":\n";
            foreach ($selected as $selectedPath => $_) {
                echo '  ' . reviewLabel($selectedPath) . "\n";
            }
            echo "Ordner und nicht markierte Dateien bleiben erhalten. Symlinkziele bleiben erhalten.\n";
            $answer = reviewConfirmation('LOESCHEN ' . count($selected));
            if ($answer === null) {
                echo "\nBeendet. Keine Dateien gelöscht.\n";
                return 1;
            }
            if ($answer !== 'LOESCHEN ' . count($selected)) {
                $message = 'Löschen abgebrochen; Auswahl erhalten.';
                continue;
            }
            $deletion = reviewDelete($result['root'], $selected, $snapshots);
            foreach ($deletion['deleted'] as $deletedPath) {
                echo 'Gelöscht: ' . reviewLabel($deletedPath) . "\n";
            }
            foreach ($deletion['errors'] as $error) {
                fwrite(STDERR, $error . "\n");
            }
            echo count($deletion['deleted']) . " Datei(en) gelöscht.\n";
            return $deletion['errors'] ? 2 : (count($selected) === count($snapshots) ? 0 : 1);
        }
    }
}

