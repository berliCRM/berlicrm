<?php

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

if ($argc !== 1) {
    fwrite(STDERR, "Usage: php tools/backfill-document-checksums.php\n");
    exit(1);
}

chdir(dirname(__DIR__));
require_once 'config.php';
require_once 'vendor/autoload.php';
require_once 'include/database/PearDatabase.php';
require_once 'include/utils/DocumentFileHash.php';

try {
    $db = PearDatabase::getInstance();
    $maxIdResult = $db->pquery('SELECT MAX(attachmentsid) AS last_id FROM vtiger_attachments', []);
    if (!$maxIdResult) {
        throw new RuntimeException('Could not read the attachment ID range.');
    }
    $maxId = (int) $db->fetchByAssoc($maxIdResult, -1, false)['last_id'];
    $lastId = 0;
    $updated = 0;
    $unreadable = 0;
    do {
        $result = $db->pquery(
            "SELECT attachmentsid, path, name FROM vtiger_attachments
             WHERE attachmentsid > ? AND attachmentsid <= ? AND sha256 IS NULL
                 AND EXISTS (
                     SELECT 1 FROM vtiger_seattachmentsrel
                     INNER JOIN vtiger_notes ON vtiger_notes.notesid = vtiger_seattachmentsrel.crmid
                     WHERE vtiger_seattachmentsrel.attachmentsid = vtiger_attachments.attachmentsid
                         AND vtiger_notes.filelocationtype = 'I'
                 )
             ORDER BY attachmentsid LIMIT 250",
            [$lastId, $maxId]
        );
        if (!$result) {
            throw new RuntimeException('Could not load attachments. Apply the CRM database update first.');
        }
        $batch = [];
        while ($row = $db->fetchByAssoc($result, -1, false)) {
            $batch[] = $row;
        }
        foreach ($batch as $attachment) {
            $lastId = (int) $attachment['attachmentsid'];
            $directory = $attachment['path'];
            $name = $attachment['name'];
            $hash = null;
            if ($directory !== null && $directory !== '' && $name !== '' && basename($name) === $name) {
                $prefix = rtrim($directory, '/\\') . DIRECTORY_SEPARATOR . $lastId . '_';
                $hash = BerliCRM_DocumentFileHash::calculate($prefix . $name);
                $decodedName = html_entity_decode($name, ENT_QUOTES, $default_charset ?: 'UTF-8');
                if ($hash === null && $decodedName !== $name && basename($decodedName) === $decodedName) {
                    $hash = BerliCRM_DocumentFileHash::calculate($prefix . $decodedName);
                }
            }
            if ($hash === null) {
                ++$unreadable;
                fwrite(STDERR, "Attachment $lastId: file missing or unreadable.\n");
                continue;
            }
            $write = $db->pquery(
                'UPDATE vtiger_attachments SET sha256 = ?
                 WHERE attachmentsid = ? AND sha256 IS NULL AND BINARY path = ? AND BINARY name = ?',
                [$hash, $lastId, $directory, $name]
            );
            if (!$write) {
                throw new RuntimeException("Could not save checksum for attachment $lastId.");
            }
            $updated += (int) $db->getAffectedRowCount($write);
        }
    } while ($batch);

    echo "Checksums stored: $updated. Missing or unreadable files: $unreadable.\n";
    exit($unreadable > 0 ? 2 : 0);
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
    exit(1);
}
