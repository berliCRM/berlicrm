<?php

/**
 * Renders the standalone CRM updater without external UI dependencies.
 */
class BerliCRM_Update_Page
{
    private static $allowedStates = array('pending', 'running', 'success', 'skipped', 'error');

    /**
     * Converts the updater's legacy HTML messages into a safe plain-text log.
     */
    public static function plainLog($output)
    {
        $output = preg_replace('/<br\s*\/?>/i', PHP_EOL, (string) $output);
        $output = preg_replace('/<\/p>|<\/pre>|<\/h[1-6]>/i', PHP_EOL, $output);
        return trim(html_entity_decode(strip_tags($output), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    public static function render($fromVersion, $toVersion, $statuses, $log, $title, $outcome)
    {
        if (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
        }
        $outcome = in_array($outcome, array('success', 'skipped', 'error'), true) ? $outcome : 'error';
        $safeTitle = self::escape($title);
        $openLog = $outcome === 'error' ? ' open' : '';

        echo '<!doctype html><html lang="en"><head><meta charset="utf-8">';
        echo '<meta name="viewport" content="width=device-width,initial-scale=1">';
        echo '<meta name="robots" content="noindex,nofollow"><title>berliCRM updater</title>';
        echo '<style>' . self::styles() . '</style></head><body>';
        echo '<main class="shell"><header class="hero"><div><p class="eyebrow">System maintenance</p>';
        echo '<h1>berliCRM updater</h1><p class="version">' . self::escape($fromVersion) . ' <span aria-hidden="true">&rarr;</span> ' . self::escape($toVersion) . '</p></div>';
        echo '<span class="result result-' . $outcome . '">' . ucfirst($outcome) . '</span></header>';
        echo '<section class="notice notice-' . $outcome . '"><h2>' . $safeTitle . '</h2></section>';
        echo '<section class="status-grid" aria-label="Update status">';
        foreach ($statuses as $status) {
            $state = isset($status['state']) && in_array($status['state'], self::$allowedStates, true)
                ? $status['state'] : 'pending';
            echo '<article class="status-card status-' . $state . '"><div class="status-mark" aria-hidden="true"></div>';
            echo '<div><p class="status-state">' . self::escape($state) . '</p><h2>' . self::escape($status['title']) . '</h2>';
            echo '<p>' . self::escape($status['message']) . '</p></div></article>';
        }
        echo '</section>';
        echo '<details class="log"' . $openLog . '><summary>Technical details</summary><pre>' . self::escape(self::plainLog($log)) . '</pre></details>';
        echo '</main></body></html>';
    }

    private static function escape($value)
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private static function styles()
    {
        return ':root{color-scheme:light;--navy:#15324b;--blue:#2477a8;--line:#dbe4eb;--muted:#5f7180;--bg:#eef3f6;--ok:#1f7a52;--warn:#9a6800;--bad:#b33b3b}'
            . '*{box-sizing:border-box}body{margin:0;background:linear-gradient(135deg,#e7eff4,#f7f9fa 55%,#eaf3f1);color:#20313e;font:15px/1.55 -apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}'
            . '.shell{width:min(1080px,calc(100% - 32px));margin:40px auto}.hero{display:flex;justify-content:space-between;gap:24px;align-items:flex-start;background:var(--navy);color:#fff;padding:30px 34px;border-radius:18px;box-shadow:0 18px 50px #15324b26}'
            . '.eyebrow,.status-state{margin:0 0 4px;text-transform:uppercase;letter-spacing:.12em;font-size:11px;font-weight:750}.hero h1{margin:0;font-size:clamp(28px,4vw,42px);line-height:1.15}.version{margin:10px 0 0;color:#cde3ef;font:600 14px ui-monospace,SFMono-Regular,Menlo,monospace}'
            . '.result{padding:7px 12px;border-radius:999px;background:#ffffff1c;border:1px solid #ffffff40;font-size:12px;font-weight:750;text-transform:uppercase}.notice{margin:22px 0;padding:18px 22px;border-radius:12px;background:#fff;border-left:5px solid var(--blue);box-shadow:0 8px 28px #15324b12}.notice h2{margin:0;font-size:18px}.notice-error{border-color:var(--bad)}.notice-success{border-color:var(--ok)}'
            . '.status-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:16px}.status-card{display:flex;gap:14px;background:#fff;border:1px solid var(--line);border-radius:14px;padding:20px;min-height:145px;box-shadow:0 8px 24px #15324b0d}.status-card h2{font-size:17px;margin:0 0 6px}.status-card p{margin:0;color:var(--muted)}.status-card .status-state{color:var(--blue)}.status-mark{width:12px;height:12px;margin-top:5px;border-radius:50%;background:#8fa1ad;box-shadow:0 0 0 5px #8fa1ad20;flex:0 0 auto}.status-success .status-mark{background:var(--ok);box-shadow:0 0 0 5px #1f7a5220}.status-error .status-mark{background:var(--bad);box-shadow:0 0 0 5px #b33b3b20}.status-skipped .status-mark{background:var(--warn);box-shadow:0 0 0 5px #9a680020}'
            . '.log{margin-top:22px;background:#101d27;color:#d8e5ec;border-radius:14px;overflow:hidden}.log summary{cursor:pointer;padding:16px 20px;font-weight:700;color:#fff}.log pre{margin:0;padding:0 20px 22px;white-space:pre-wrap;overflow-wrap:anywhere;font:12px/1.65 ui-monospace,SFMono-Regular,Menlo,monospace}.result-success{color:#c8f5dd}.result-error{color:#ffd0d0}.result-skipped{color:#ffe4a8}'
            . '@media(max-width:760px){.shell{margin:18px auto;width:min(100% - 20px,1080px)}.hero{padding:24px;flex-direction:column}.status-grid{grid-template-columns:1fr}.status-card{min-height:0}}';
    }
}
