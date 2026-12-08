<?php

/** Install a default-enabled PDF option and its per-module permissions. */
function ensurePdfDisplaySetting($adb, string $fieldName): void
{
    // These are schema column names, never request parameters.
    if (!in_array($fieldName, ['netpriceshow', 'hideemptydiscount'], true)) {
        throw new InvalidArgumentException('Unknown PDF display setting.');
    }

    if (!in_array($fieldName, $adb->getColumnNames('berli_pdfconfiguration'), true)) {
        $result = $adb->pquery("ALTER TABLE berli_pdfconfiguration ADD COLUMN $fieldName VARCHAR(5) NOT NULL DEFAULT 'true'", []);
        if (!$result) {
            throw new RuntimeException("Could not add PDF display setting $fieldName.");
        }
    }

    foreach (['Quotes', 'Invoice', 'SalesOrder', 'PurchaseOrder'] as $module) {
        $existing = $adb->pquery('SELECT pdfieldid FROM berli_pdfsettings WHERE pdffieldname = ? AND pdfmodul = ?', [$fieldName, $module]);
        if (!$existing) {
            throw new RuntimeException("Could not read PDF display permissions for $fieldName.");
        }
        if ($adb->num_rows($existing) > 0) {
            continue;
        }
        $result = $adb->pquery(
            'INSERT INTO berli_pdfsettings (pdfieldid, pdffieldname, pdfeditable, pdfmodul)
             SELECT COALESCE(MAX(pdfieldid), 0) + 1, ?, 0, ? FROM berli_pdfsettings',
            [$fieldName, $module]
        );
        if (!$result) {
            throw new RuntimeException("Could not add PDF display permissions for $fieldName.");
        }
    }
}
