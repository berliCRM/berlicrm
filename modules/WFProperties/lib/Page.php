<?php
/**
 * Provides the Page component of the WFPotsdam CRM extension.
 *
 * @package WFPotsdam
 */

require_once __DIR__ . '/Access.php';
require_once __DIR__ . '/RichText.php';

/**
 * Renders escaped CRM pages, CSRF-protected forms and file downloads.
 *
 * @package WFPotsdam
 */
final class WFPage
{
    /**
     * Escapes a value for HTML output.
     *
     * @param mixed $value Value used by this operation.
     * @return string Resulting text or file location.
     */
    public static function e($value): string { return WFRichText::escape($value); }

    /**
     * Renders the shared page heading and accessible module navigation.
     *
     * @param string $title Title used by this operation.
     * @return void No return value.
     */
    public static function start(string $title): void
    {
        echo '<div class="listViewPageDiv" style="padding:24px;max-width:1300px"><h2>' . self::e($title) . '</h2><nav aria-label="Immobilienverwaltung" style="display:flex;flex-wrap:wrap;gap:12px;margin:16px 0">';
        foreach (WFSchema::modules() as $name => $spec) {
            if (Users_Privileges_Model::isPermitted($name, 'DetailView')) {
                echo '<a class="btn" href="index.php?module=' . $name . '&amp;view=List">' . self::e($spec['label']) . '</a> ';
            }
        }
        echo '</nav><hr>';
    }

    /**
     * Closes the shared page container.
     *
     * @return void No return value.
     */
    public static function end(): void { echo '</div>'; }

    /**
     * Obtains a token from the CRM CSRF implementation and renders its hidden input.
     *
     * @return string Resulting text or file location.
     */
    public static function csrf(): string
    {
        global $csrf_magic_name;
        if (!function_exists('csrf_get_tokens')) {
            throw new RuntimeException('CRM-CSRF-Schutz ist nicht geladen.');
        }
        return '<input type="hidden" name="' . self::e($csrf_magic_name ?: '__vtrftk') . '" value="' . self::e(csrf_get_tokens()) . '">';
    }

    /**
     * Opens a multipart POST form with a valid CRM CSRF token.
     *
     * @param string $module Validated CRM module name.
     * @param string $action Action used by this operation.
     * @param array $values Values used by this operation.
     * @return void No return value.
     */
    public static function form(string $module, string $action, array $values = []): void
    {
        echo '<form method="post" action="index.php" enctype="multipart/form-data">' . self::csrf();
        foreach (['module' => $module, 'action' => $action] + $values as $name => $value) {
            echo '<input type="hidden" name="' . self::e($name) . '" value="' . self::e($value) . '">';
        }
    }

    /**
     * Streams a prepared file with attachment and cache-control headers.
     *
     * @param string $path Destination or source file path.
     * @param string $name Name used by this operation.
     * @param string $type Type used by this operation.
     * @return void No return value.
     */
    public static function download(string $path, string $name, string $type): void
    {
        header('Content-Type: ' . $type);
        header('Content-Disposition: attachment; filename="' . $name . '"');
        header('Content-Length: ' . filesize($path));
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        readfile($path);
    }
}
