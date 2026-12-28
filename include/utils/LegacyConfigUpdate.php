<?php

/**
 * Migrates the error-reporting statement shipped with older tenant configurations.
 */
final class BerliCRM_Legacy_Config_Update
{
    private const LEGACY_REPORTING = "version_compare(PHP_VERSION, '5.5.0') <= 0"
        . ' ? error_reporting(E_WARNING & ~E_NOTICE & ~E_DEPRECATED & E_ERROR)'
        . ' : error_reporting(E_WARNING & ~E_NOTICE & ~E_DEPRECATED & E_ERROR & ~E_STRICT);';

    /**
     * Replace the legacy statement using the current production reporting mask.
     *
     * @param string $configFile Path to the existing tenant configuration.
     * @return bool Whether a legacy statement was replaced.
     * @throws RuntimeException If the configuration cannot be read or safely updated.
     */
    public static function migrateErrorReporting(string $configFile): bool
    {
        $path = realpath($configFile);
        $original = $path !== false && is_file($path) ? @file_get_contents($path) : false;
        if ($original === false) {
            throw new RuntimeException('Could not read config.inc.php.');
        }
        $contents = self::replaceLegacyReporting($original);
        if ($contents === $original) {
            return false;
        }

        $metadata = @stat($path);
        if ($metadata === false) {
            throw new RuntimeException('Could not read the permissions of config.inc.php.');
        }
        $temporary = dirname($path) . '/.berlicrm-config-' . bin2hex(random_bytes(12)) . '.php';
        $handle = @fopen($temporary, 'xb');
        if ($handle === false) {
            throw new RuntimeException('Could not create a temporary configuration in the CRM directory.');
        }
        try {
            if (!@chmod($temporary, 0600) || @fwrite($handle, $contents) !== strlen($contents) || !@fflush($handle)) {
                throw new RuntimeException('Could not write the temporary CRM configuration.');
            }
            fclose($handle);
            $handle = null;

            if (DIRECTORY_SEPARATOR === '/' && (
                (filegroup($temporary) !== $metadata['gid'] && !@chgrp($temporary, $metadata['gid']))
                || (fileowner($temporary) !== $metadata['uid'] && !@chown($temporary, $metadata['uid']))
            )) {
                throw new RuntimeException('Could not preserve the owner and group of config.inc.php.');
            }
            if (!@chmod($temporary, $metadata['mode'] & 0777)) {
                throw new RuntimeException('Could not preserve the permissions of config.inc.php.');
            }

            // Do not overwrite a change made by a separate configuration editor.
            clearstatcache(true, $path);
            if (@file_get_contents($path) !== $original) {
                throw new RuntimeException('config.inc.php changed while the update was running.');
            }
            if (!@rename($temporary, $path)) {
                throw new RuntimeException('Could not replace config.inc.php.');
            }
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            if (is_file($temporary)) {
                @unlink($temporary);
            }
        }

        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }
        return true;
    }

    /**
     * Match executable PHP tokens and leave unrelated configuration bytes intact.
     *
     * @param string $contents Original configuration source.
     * @return string Configuration source with the old production statement replaced.
     */
    private static function replaceLegacyReporting(string $contents): string
    {
        $withoutWhitespace = static fn(PhpToken $token): bool => !$token->is(T_WHITESPACE);
        $expected = array_column(array_filter(
            array_slice(PhpToken::tokenize('<?php ' . self::LEGACY_REPORTING), 1),
            $withoutWhitespace
        ), 'text');
        $tokens = array_values(array_filter(PhpToken::tokenize($contents), $withoutWhitespace));
        $length = count($expected);

        // Start at the end so earlier token offsets remain valid after replacement.
        for ($index = count($tokens) - $length; $index >= 0; $index--) {
            $start = $tokens[$index];
            if (!$start->is(T_STRING) || $start->text !== 'version_compare'
                || array_column(array_slice($tokens, $index, $length), 'text') !== $expected) {
                continue;
            }

            $previous = $index - 1;
            while ($previous >= 0 && $tokens[$previous]->is([T_COMMENT, T_DOC_COMMENT])) {
                $previous--;
            }
            if ($previous >= 0 && !$tokens[$previous]->is([T_OPEN_TAG, ';', '{', '}'])) {
                continue;
            }

            $end = $tokens[$index + $length - 1]->pos + 1;
            $contents = substr_replace($contents, 'error_reporting(E_ALL & ~E_DEPRECATED);', $start->pos, $end - $start->pos);
        }
        return $contents;
    }
}
