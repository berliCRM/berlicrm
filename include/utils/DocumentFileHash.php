<?php

class BerliCRM_DocumentFileHash
{
    public static function calculate(string $filePath): ?string
    {
        if (!is_file($filePath)) {
            return null;
        }

        $hash = @hash_file('sha256', $filePath);
        return $hash === false ? null : $hash;
    }

    public static function install($db): void
    {
        $columns = $db->pquery('SHOW COLUMNS FROM vtiger_attachments WHERE Field = ?', ['sha256']);
        if (!$columns) {
            throw new RuntimeException('Could not inspect the attachment checksum column.');
        }
        if (!$db->num_rows($columns) && !$db->pquery(
            'ALTER TABLE vtiger_attachments ADD COLUMN sha256 CHAR(64) CHARACTER SET ascii COLLATE ascii_bin DEFAULT NULL',
            []
        )) {
            throw new RuntimeException('Could not add the attachment checksum column.');
        }

        $indexes = $db->pquery('SHOW INDEX FROM vtiger_attachments WHERE Key_name = ?', ['attachments_sha256_idx']);
        if (!$indexes) {
            throw new RuntimeException('Could not inspect the attachment checksum index.');
        }
        if (!$db->num_rows($indexes) && !$db->pquery(
            'ALTER TABLE vtiger_attachments ADD INDEX attachments_sha256_idx (sha256)',
            []
        )) {
            throw new RuntimeException('Could not add the attachment checksum index.');
        }
    }
}
