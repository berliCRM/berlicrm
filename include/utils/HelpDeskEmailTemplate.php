<?php

/** Installs the tenant's ticket reply template without assuming a fixed ID. */
class BerliCRM_HelpDesk_Email_Template
{
    public static function ensure($db, $root)
    {
        $path = $root . '/config.php';
        $config = file_get_contents($path);
        if ($config === false) {
            throw new RuntimeException('Could not read config.php.');
        }

        $templateId = 0;
        $configuredId = (int) ($GLOBALS['HELPDESK_SUPPORT_EMAIL_TEMPLATE'] ?? 0);
        $result = self::query($db,
            'SELECT templateid, subject, body FROM vtiger_emailtemplates WHERE deleted = 0 AND (templateid = ? OR templatename = ?) ORDER BY templateid = ? DESC, templateid',
            array($configuredId, 'Ticket Antwort', $configuredId)
        );
        for ($i = 0; $i < $db->num_rows($result); $i++) {
            $subject = $db->query_result($result, $i, 'subject');
            $body = $db->query_result($result, $i, 'body');
            // A legacy ID may point at a completely unrelated mail template.
            if (trim($subject) !== '' && trim($body) !== ''
                && strpos($subject . $body, '$helpdesk-') !== false) {
                $templateId = (int) $db->query_result($result, $i, 'templateid');
                break;
            }
        }

        if (!$templateId) {
            $body = file_get_contents(__DIR__ . '/templates/HelpDeskReply.html');
            if ($body === false) {
                throw new RuntimeException('Could not read the ticket reply template.');
            }
            // Migrated tenants may have a sequence lagging behind existing IDs.
            $result = self::query($db, 'SELECT COALESCE(MAX(templateid), 0) AS maxid FROM vtiger_emailtemplates', array());
            $maxId = (int) $db->query_result($result, 0, 'maxid');
            self::query($db, 'UPDATE vtiger_emailtemplates_seq SET id = GREATEST(id, ?)', array($maxId));
            self::query($db, 'INSERT INTO vtiger_emailtemplates_seq (id) SELECT ? WHERE NOT EXISTS (SELECT 1 FROM vtiger_emailtemplates_seq)', array($maxId));
            $templateId = (int) $db->getUniqueID('vtiger_emailtemplates');
            if ($templateId <= $maxId) {
                throw new RuntimeException('Could not allocate a ticket template ID.');
            }
            self::query($db,
                'INSERT INTO vtiger_emailtemplates (foldername, templatename, subject, description, body, deleted, templateid) VALUES (?, ?, ?, ?, ?, ?, ?)',
                array('Public', 'Ticket Antwort', '$helpdesk-ticket_no$ [Ticket ID: $helpdesk-ticketid$] $helpdesk-title$',
                    'Ticket-Antwort mit Kommentar und mandantenspezifischem Kundenportal-Link.', $body, 0, $templateId)
            );
        }

        $assignment = '$HELPDESK_SUPPORT_EMAIL_TEMPLATE = ' . $templateId . ';';
        $updated = preg_replace('/^[\t ]*\$HELPDESK_SUPPORT_EMAIL_TEMPLATE\s*=[^;]*;/m', $assignment, $config, -1, $count);
        if (!$count) {
            // Support tenant config files with and without a closing PHP tag.
            if (preg_match('/\?>\s*$/', $updated)) {
                $updated = preg_replace('/\?>\s*$/', $assignment . "\n?>\n", $updated);
            } else {
                $updated = rtrim($updated) . "\n\n" . $assignment . "\n";
            }
        }
        if ($updated !== $config) {
            $temporary = tempnam(dirname($path), '.ticket-config-');
            if ($temporary === false) {
                throw new RuntimeException('Could not create temporary config.php.');
            }
            try {
                if (file_put_contents($temporary, $updated) !== strlen($updated)
                    || !chmod($temporary, fileperms($path) & 0777)
                    || !rename($temporary, $path)) {
                    throw new RuntimeException('Could not save the ticket template ID in config.php.');
                }
            } finally {
                if (file_exists($temporary)) {
                    unlink($temporary);
                }
            }
        }
        $GLOBALS['HELPDESK_SUPPORT_EMAIL_TEMPLATE'] = $templateId;
        return $templateId;
    }

    private static function query($db, $sql, $params)
    {
        $result = $db->pquery($sql, $params);
        if ($result === false) {
            throw new RuntimeException('Ticket email template database operation failed.');
        }
        return $result;
    }
}
