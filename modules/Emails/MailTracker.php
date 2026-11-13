<?php
/**
 * Supplemental audit for regular and workflow mail, alongside the historical tracker.
 *
 * @package berliCRM.MailTracker
 */
/** Provides mail context, recipient snapshots and fail-open supplemental persistence. */
class Emails_MailTracker_Service {
    /** @var array Nested mail preparation and workflow execution contexts. */
    private static $contexts = array();

    /**
     * Defines the supplemental schema shared by fresh installation and additive upgrades.
     *
     * Defaults leave unavailable historical facts empty/unknown instead of inventing them.
     * The existing berlicrm_mailtracker table is deliberately outside this definition.
     *
     * @return array Table names mapped to column and named index definitions.
     */
    private static function tableDefinitions() {
        return array(
            'berlicrm_mailtracker_context' => array(
                'columns' => array(
                    'id' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY',
                    'tracker_id' => 'INT DEFAULT NULL', 'group_id' => "CHAR(32) NOT NULL DEFAULT ''",
                    'queue_id' => 'INT DEFAULT NULL', 'email_id' => 'INT DEFAULT NULL',
                    'workflow_id' => 'INT DEFAULT NULL', 'task_id' => 'INT DEFAULT NULL',
                    'workflow_name' => "VARCHAR(255) NOT NULL DEFAULT ''", 'task_name' => "VARCHAR(255) NOT NULL DEFAULT ''",
                    'record_id' => 'INT DEFAULT NULL', 'module_name' => "VARCHAR(100) NOT NULL DEFAULT ''",
                    'subject' => "VARCHAR(255) NOT NULL DEFAULT ''", 'sender' => "VARCHAR(320) NOT NULL DEFAULT ''",
                    'reply_to' => 'TEXT', 'envelope_from' => "VARCHAR(320) NOT NULL DEFAULT ''", 'user_id' => 'INT DEFAULT NULL',
                    'state' => "VARCHAR(20) NOT NULL DEFAULT 'unknown'", 'created_at' => 'DATETIME DEFAULT NULL',
                    'started_at' => 'DATETIME DEFAULT NULL', 'finished_at' => 'DATETIME DEFAULT NULL',
                    'error_text' => 'TEXT', 'phase' => "VARCHAR(32) NOT NULL DEFAULT ''", 'smtp_reply' => 'TEXT',
                    'transaction_id' => "VARCHAR(255) NOT NULL DEFAULT ''", 'message_id' => 'TEXT'
                ),
                'indexes' => array(
                    'tracker_id' => 'UNIQUE KEY tracker_id (tracker_id)', 'queue_id' => 'KEY queue_id (queue_id)',
                    'group_id' => 'KEY group_id (group_id)', 'workflow_date' => 'KEY workflow_date (workflow_id, created_at)',
                    'state_date' => 'KEY state_date (state, created_at)', 'email_id' => 'KEY email_id (email_id)',
                    'record_id' => 'KEY record_id (record_id)', 'created_at' => 'KEY created_at (created_at)'
                )
            ),
            'berlicrm_mailtracker_recipient' => array(
                'columns' => array(
                    'id' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY',
                    'context_id' => 'BIGINT UNSIGNED DEFAULT NULL', 'role' => "VARCHAR(3) NOT NULL DEFAULT ''",
                    'address' => "VARCHAR(512) NOT NULL DEFAULT ''", 'valid' => 'TINYINT NOT NULL DEFAULT 0',
                    'submitted' => 'TINYINT NOT NULL DEFAULT 0', 'result' => "VARCHAR(24) NOT NULL DEFAULT 'unknown'",
                    'smtp_reply' => 'TEXT'
                ),
                'indexes' => array('context_id' => 'KEY context_id (context_id)', 'address' => 'KEY address (address(191))')
            )
        );
    }

    /**
     * Returns CREATE statements for the two supplemental tables only.
     *
     * @return string[] MySQL/MariaDB CREATE TABLE statements.
     */
    public static function schema() {
        $statements = array();
        foreach (self::tableDefinitions() as $table => $definition) {
            $parts = array();
            foreach ($definition['columns'] as $column => $type) $parts[] = '`'.$column.'` '.$type;
            $parts = array_merge($parts, array_values($definition['indexes']));
            $statements[] = 'CREATE TABLE IF NOT EXISTS '.$table." (\n                ".implode(",\n                ", $parts)
                ."\n            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
        }
        return $statements;
    }

    /**
     * Creates missing supplemental tables and adds missing columns/indexes to older versions.
     *
     * Runs only from installation/update entry points, never during mail transport.
     * Retains existing records, column definitions and the original tracking table.
     * A failed migration propagates so the updater cannot announce completion.
     *
     * @return void
     * @throws RuntimeException If schema creation, inspection or migration fails.
     */
    public static function install() {
        foreach (self::schema() as $sql) self::query($sql, array());
        foreach (self::tableDefinitions() as $table => $definition) {
            $columns = array();
            $result = self::query('SELECT COLUMN_NAME AS column_name FROM information_schema.columns WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', array($table));
            while ($row = self::db()->fetchByAssoc($result, -1, false)) $columns[strtolower($row['column_name'])] = true;
            foreach ($definition['columns'] as $column => $type) {
                if (!isset($columns[$column])) self::query('ALTER TABLE `'.$table.'` ADD COLUMN `'.$column.'` '.$type, array());
            }
            $indexes = array();
            $result = self::query('SELECT DISTINCT INDEX_NAME AS index_name FROM information_schema.statistics WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?', array($table));
            while ($row = self::db()->fetchByAssoc($result, -1, false)) $indexes[strtolower($row['index_name'])] = true;
            foreach ($definition['indexes'] as $name => $sql) {
                if (!isset($indexes[$name])) self::query('ALTER TABLE `'.$table.'` ADD '.$sql, array());
            }
        }
    }

    /** @return PearDatabase Current CRM database connection. */
    private static function db() { return PearDatabase::getInstance(); }

    /**
     * Executes a bound supplemental audit query.
     *
     * @param string $sql Statement.
     * @param array $params Bound values.
     * @return mixed Database result.
     * @throws RuntimeException If the query fails.
     */
    private static function query($sql, $params) {
        $result = self::db()->pquery($sql, $params);
        if (!$result) throw new RuntimeException('Mail audit database operation failed');
        return $result;
    }

    /**
     * Contains audit failures so they never trigger a resend of a submitted message.
     *
     * @param callable $work Audit operation.
     * @param mixed $fallback Result on failure.
     * @return mixed Operation result or fallback.
     */
    private static function safely($work, $fallback = null) {
        try { return $work(); }
        catch (Throwable $error) {
            return $fallback;
        }
    }

    /**
     * Pushes an isolated preparation scope and snapshots workflow names when applicable.
     *
     * @param array $context Available mail/workflow/task/CRM identifiers and names.
     * @return void
     */
    public static function pushContext($context) {
        $context['group_id'] = !empty($context['workflow_id']) ? bin2hex(random_bytes(16)) : '';
        $context['attempts'] = 0;
        $context['attempt_ids'] = array();
        if (!empty($context['workflow_id'])) {
            $context['workflow_name'] = self::safely(function () use ($context) {
                $r = self::query('SELECT summary FROM com_vtiger_workflows WHERE workflow_id=?', array($context['workflow_id']));
                return html_entity_decode((string)self::db()->query_result($r, 0, 'summary'), ENT_QUOTES, 'UTF-8');
            }, '');
        }
        self::$contexts[] = $context;
    }

    /** @return void Restore the preceding mail preparation/execution context. */
    public static function popContext() { array_pop(self::$contexts); }
    /** @return array Current mail/workflow metadata, or an empty array outside a preparation scope. */
    public static function context() { return self::$contexts ? end(self::$contexts) : array(); }

    /**
     * Splits lists outside quoted names and angle brackets, retaining invalid tokens for audit.
     *
     * Used for workflow validation and audit snapshots, never for ordinary CRM recipient preparation.
     *
     * @param string|array|null $value Comma/semicolon-separated list or nested lists.
     * @return string[] Nonempty original address tokens.
     */
    public static function splitAddresses($value) {
        if (is_array($value)) {
            $result = array();
            foreach ($value as $part) $result = array_merge($result, self::splitAddresses($part));
            return $result;
        }
        $tokens = array(); $token = ''; $quoted = false; $angle = 0; $escaped = false;
        foreach (str_split((string)$value) as $char) {
            if (!$escaped && $char === '"') $quoted = !$quoted;
            if (!$quoted && $char === '<') $angle++;
            if (!$quoted && $char === '>') $angle = max(0, $angle - 1);
            if (!$quoted && !$angle && ($char === ',' || $char === ';')) {
                if (trim($token) !== '') $tokens[] = trim($token);
                $token = '';
            } else $token .= $char;
            $escaped = !$escaped && $char === '\\';
        }
        if (trim($token) !== '') $tokens[] = trim($token);
        return $tokens;
    }

    /**
     * Reads workflow recipient fields stored by CRM uitype 8 as a flat JSON string list.
     *
     * Accepts raw or HTML-escaped JSON as returned by CRM record retrieval, and plain lists.
     * Malformed JSON, objects and non-string list entries remain invalid address tokens.
     * Ordinary CRM send preparation does not call this method.
     *
     * @param string|array|null $value Stored field or already resolved workflow addresses.
     * @return string[] Nonempty address tokens for validation.
     */
    public static function storedAddresses($value) {
        if (is_array($value)) {
            $tokens = array();
            foreach ($value as $part) $tokens = array_merge($tokens, self::storedAddresses($part));
            return $tokens;
        }
        $text = trim((string)$value);
        if (substr($text,0,1) === '[') {
            $decoded = json_decode($text, true);
            if (!is_array($decoded)) $decoded = json_decode(html_entity_decode($text,ENT_QUOTES,'UTF-8'),true);
            if (is_array($decoded) && ($decoded === array() || array_keys($decoded) === range(0,count($decoded)-1))
                && count(array_filter($decoded,'is_string')) === count($decoded)) {
                return self::splitAddresses($decoded);
            }
        }
        return self::splitAddresses($value);
    }

    /**
     * Classifies requested recipient roles, validity and duplicates without sending anything.
     * Loads the bundled validator only if the normal mailer/autoloader has not loaded it yet.
     *
     * @param array $groups TO, CC and BCC lists.
     * @return array Recipient snapshots with role, address, name, validity and result.
     */
    public static function recipients($groups) {
        if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
            require_once __DIR__.'/PHPMailer/src/PHPMailer.php';
        }
        $rows = array(); $seen = array();
        foreach (array('TO', 'CC', 'BCC') as $role) {
            foreach (self::storedAddresses($groups[$role] ?? '') as $token) {
                $address = $token; $name = '';
                if (!preg_match('/[\r\n\x00]/', $token) && strpos($token, '<') !== false) {
                    if (preg_match('/^([^<>]*)<([^<>]+)>$/s', $token, $parts)) {
                        $address = trim($parts[2]); $name = trim(trim($parts[1]), '" ');
                    }
                }
                $valid = !preg_match('/[\r\n\x00]/', $address)
                    && \PHPMailer\PHPMailer\PHPMailer::validateAddress($address);
                $key = strtolower($address);
                $duplicate = $valid && isset($seen[$key]);
                if ($valid) $seen[$key] = true;
                $rows[] = array('role' => $role, 'address' => $address, 'name' => $name,
                    'valid' => (int)$valid, 'result' => !$valid ? 'invalid' : ($duplicate ? 'duplicate' : 'pending'));
            }
        }
        return $rows;
    }

    /**
     * Removes credentials, auth values and control characters from bounded technical text.
     *
     * @param mixed $text Transport error or safe envelope/DATA reply.
     * @param object|null $mailer Mailer whose credentials must be removed.
     * @return string Sanitized text; never a message body or full SMTP transcript.
     */
    public static function clean($text, $mailer = null) {
        $text = (string)$text;
        if ($mailer) {
            foreach (array($mailer->Password ?? '', $mailer->Username ?? '') as $secret) {
                if ($secret !== '') $text = str_replace(array($secret, base64_encode($secret)), '[redacted]', $text);
            }
        }
        $text = preg_replace('/\b(Bearer|AUTH\s+(?:PLAIN|LOGIN|XOAUTH2))\s+\S+/i', '$1 [redacted]', $text);
        return self::cut(str_replace(array("\r", "\n", "\0"), ' ', $text), 4000);
    }

    /**
     * Bounds metadata and preserves an ASCII diagnostic when legacy input contains invalid UTF-8.
     *
     * @param mixed $text Text.
     * @param int $length Maximum characters.
     * @return string Bounded text.
     */
    public static function cut($text, $length) {
        $text = (string)$text;
        if (preg_match('//u',$text) !== 1) $text = preg_replace('/[\x80-\xff]/','?',$text);
        return function_exists('mb_substr') ? mb_substr($text, 0, $length, 'UTF-8') : iconv_substr($text, 0, $length, 'UTF-8');
    }

    /**
     * Describes even an exception with an empty message without copying arguments or a stack trace.
     *
     * @param Throwable $error Preparation/transport failure.
     * @param string $step Optional workflow preparation step.
     * @return string Nonempty class, source location and available message.
     */
    public static function exceptionText(Throwable $error, $step = '') {
        $message = trim($error->getMessage());
        if ($message === '') {
            $public = get_object_vars($error);
            $message = isset($public['message']) && is_string($public['message']) ? trim($public['message']) : '';
        }
        $location = basename($error->getFile()).':'.$error->getLine();
        return self::clean(($step !== '' ? 'step='.$step.'; ' : '').get_class($error).' at '.$location
            .($message !== '' ? ': '.$message : ': exception has no message'));
    }

    /**
     * Opens one regular or workflow attempt before validation without changing delivery behavior.
     *
     * @param array $meta Subject, email ID and optional workflow/sender metadata.
     * @param array $groups Requested TO/CC/BCC lists.
     * @param array|null $recipientRows Optional snapshots of actual mailer address additions.
     * @return int|string|null Supplemental attempt ID, or null if audit is unavailable.
     */
    public static function begin($meta, $groups, $recipientRows = null) {
        if (self::$contexts) self::$contexts[count(self::$contexts)-1]['attempts']++;
        return self::safely(function () use ($meta, $groups, $recipientRows) {
            global $current_user;
            $meta = array_merge(self::context(), $meta);
            $columns = array('group_id','email_id','workflow_id','task_id','workflow_name','task_name',
                'record_id','module_name','subject','user_id','state','created_at','sender','reply_to');
            $values = array(!empty($meta['workflow_id']) ? ($meta['group_id'] ?? bin2hex(random_bytes(16))) : '', $meta['email_id'] ?? null,
                $meta['workflow_id'] ?? null, $meta['task_id'] ?? null,
                self::cut($meta['workflow_name'] ?? '', 255), self::cut($meta['task_name'] ?? '', 255),
                $meta['record_id'] ?? null, $meta['module_name'] ?? '',
                self::cut($meta['subject'] ?? '', 255), $meta['user_id'] ?? $current_user->id ?? null, 'preparing', date('Y-m-d H:i:s'),
                self::cut($meta['sender'] ?? '',320),self::cut($meta['reply_to'] ?? '',4000));
            self::query('INSERT INTO berlicrm_mailtracker_context ('.implode(',', $columns).') VALUES ('.implode(',', array_fill(0,count($columns),'?')).')', $values);
            $id = self::db()->getLastInsertID();
            if (self::$contexts) self::$contexts[count(self::$contexts)-1]['attempt_ids'][] = $id;
            self::saveRecipients($id, $recipientRows ?? self::recipients($groups));
            return $id;
        });
    }

    /**
     * Replaces preparation-time snapshots belonging only to the new supplemental attempt.
     *
     * @param int|string $id Supplemental attempt ID.
     * @param array $rows Classified recipients.
     * @return void
     */
    private static function saveRecipients($id, $rows) {
        self::query('DELETE FROM berlicrm_mailtracker_recipient WHERE context_id=?', array($id));
        foreach ($rows as $row) self::query('INSERT INTO berlicrm_mailtracker_recipient (context_id,role,address,valid,submitted,result) VALUES (?,?,?,?,?,?)',
            array($id,$row['role'],self::cut(self::clean($row['address']),512),$row['valid'],$row['submitted'] ?? 0,$row['result']));
    }

    /**
     * Opens a mailer attempt unless preparation already opened it; repeat sends get new attempts.
     *
     * @param Vtiger_Mailer $mailer Transport instance.
     * @param int|false|null $linkId Existing CRM relation supplied to the transport.
     * @return int|string|null Supplemental attempt ID.
     */
    public static function beginMailer($mailer, $linkId = null) {
        if (!empty($mailer->trackingId) && empty($mailer->trackingFinished)) return $mailer->trackingId;
        $mailer->trackingId = null;
        $mailer->trackingFinished = false;
        return self::safely(function () use ($mailer,$linkId) {
            $groups = array('TO'=>array_column($mailer->getToAddresses(),0), 'CC'=>array_column($mailer->getCcAddresses(),0),
                'BCC'=>array_column($mailer->getBccAddresses(),0));
            $meta = array_merge(array('subject'=>$mailer->Subject, 'email_id'=>$mailer->emailId ?? null), $mailer->trackingContext ?? array());
            if (!array_key_exists('record_id',$meta) && empty(self::context()['record_id']) && ctype_digit((string)$linkId) && $linkId > 0) $meta['record_id'] = (int)$linkId;
            $workflow = !empty($meta['workflow_id']) || !empty(self::context()['workflow_id']);
            $mailer->trackingId = self::begin($meta, $groups, $workflow ? null : self::mailerRecipients($mailer));
            return $mailer->trackingId;
        });
    }

    /**
     * Snapshots actual regular-mail additions without imposing workflow recipient parsing.
     * Retains invalid/duplicate requests and maps deferred IDN addresses to their SMTP form.
     *
     * @param Vtiger_Mailer $mailer Mailer with its original prepared addresses.
     * @return array Recipient snapshots, including original submission results.
     */
    private static function mailerRecipients($mailer) {
        $rows=$mailer->trackingRecipients ?? array(); $seen=array(); $effective=array();
        foreach (array('TO'=>$mailer->getToAddresses(),'CC'=>$mailer->getCcAddresses(),'BCC'=>$mailer->getBccAddresses()) as $role=>$addresses) {
            foreach ($addresses as $address) $effective[$role][strtolower($address[0])]=$address[0];
        }
        foreach ($rows as &$row) {
            $address=$mailer->punyencodeAddress($row['address']); $key=strtolower($address);
            if ($row['result']==='pending' && $row['valid'] && !$mailer::validateAddress($address)) {
                $row['valid']=0; $row['submitted']=0; $row['result']='invalid';
            }
            if (isset($effective[$row['role']][$key]) && $row['result']!=='duplicate' && $row['valid']) {
                $row['address']=$effective[$row['role']][$key];
                $row['submitted']=1;
                $seen[$row['role']][$key]=true;
            }
        }
        unset($row);
        foreach ($effective as $role=>$addresses) foreach ($addresses as $key=>$address) {
            if (empty($seen[$role][$key])) $rows[]=array('role'=>$role,'address'=>$address,'valid'=>1,'submitted'=>1,'result'=>'pending');
        }
        return $rows;
    }

    /**
     * Refreshes regular-mail recipient snapshots after PHPMailer has resolved deferred addresses.
     * Existing workflow validation snapshots remain authoritative for workflow attempts.
     *
     * @param Vtiger_Mailer $mailer Prepared mailer.
     * @return void
     */
    public static function prepared($mailer) {
        if (!$mailer->trackingId || !empty($mailer->trackingContext['workflow_id']) || !empty(self::context()['workflow_id'])) return;
        self::safely(function () use ($mailer) {
            $rows=self::mailerRecipients($mailer);
            if ($rows) self::saveRecipients($mailer->trackingId,$rows);
        });
    }

    /**
     * Validates all workflow roles before sending; never silently drops an invalid CC/BCC.
     *
     * This method is never called for ordinary CRM mail.
     *
     * @param Vtiger_Mailer $mailer Workflow mailer.
     * @param array $groups Requested TO/CC/BCC lists.
     * @return void
     * @throws InvalidArgumentException If a recipient is invalid or no address is supplied.
     */
    public static function prepareRecipients($mailer, $groups) {
        $rows = self::recipients($groups);
        if (!empty($mailer->trackingId)) self::safely(function () use ($mailer,$rows) { self::saveRecipients($mailer->trackingId,$rows); });
        foreach ($rows as $row) if (!$row['valid']) throw new InvalidArgumentException('Invalid '.$row['role'].' recipient address: '.self::clean($row['address']));
        $mailer->clearAllRecipients();
        $count = 0;
        foreach ($rows as $row) {
            if ($row['result'] === 'duplicate') continue;
            $method = array('TO'=>'addAddress','CC'=>'addCC','BCC'=>'addBCC')[$row['role']];
            if (!$mailer->$method($row['address'], $row['name'])) throw new InvalidArgumentException('Could not add '.$row['role'].' recipient: '.self::clean($row['address']));
            $count++;
            if ($mailer->trackingId) self::safely(function () use ($mailer,$row) {
                self::query("UPDATE berlicrm_mailtracker_recipient SET submitted=1 WHERE context_id=? AND role=? AND address=? AND result<>'duplicate'", array($mailer->trackingId,$row['role'],$row['address']));
            });
        }
        if (!$count) throw new InvalidArgumentException('No recipient address provided');
    }

    /**
     * Snapshots effective sender and marks the start of a regular or workflow transport attempt.
     *
     * @param Vtiger_Mailer $mailer Mailer being sent or queued.
     * @param bool $transportStarted Whether SMTP delivery starts now, rather than queue preparation.
     * @return void
     */
    public static function sending($mailer, $transportStarted = true) {
        if (!$mailer->trackingId) return;
        self::prepared($mailer);
        self::safely(function () use ($mailer,$transportStarted) {
            self::query('UPDATE berlicrm_mailtracker_context SET state=?,started_at=?,sender=?,reply_to=?,envelope_from=?,email_id=?,subject=?,module_name=? WHERE id=?',
                array($transportStarted?'sending':'preparing',$transportStarted?date('Y-m-d H:i:s'):null,$mailer->From,implode(', ',array_column($mailer->getReplyToAddresses(),0)),
                    $mailer->Sender ?: $mailer->From,$mailer->emailId ?? null,self::cut($mailer->Subject,255),
                    $mailer->trackingContext['module_name'] ?? self::context()['module_name'] ?? '',$mailer->trackingId));
            foreach (array('TO'=>$mailer->getToAddresses(),'CC'=>$mailer->getCcAddresses(),'BCC'=>$mailer->getBccAddresses()) as $role=>$addresses) {
                foreach ($addresses as $address) self::query("UPDATE berlicrm_mailtracker_recipient SET submitted=1 WHERE context_id=? AND role=? AND LOWER(address)=? AND result<>'duplicate'",
                    array($mailer->trackingId,$role,strtolower($address[0])));
            }
        });
    }

    /**
     * Persists a queue correlation without modifying the existing mail queue schema.
     *
     * @param Vtiger_Mailer $mailer Mailer whose existing queue entry is being correlated.
     * @param int|string $queueId Existing queue entry ID.
     * @return void
     */
    public static function queued($mailer, $queueId) {
        if (!$mailer->trackingId) return;
        self::safely(function () use ($mailer,$queueId) {
            self::query("UPDATE berlicrm_mailtracker_context SET state='waiting',queue_id=? WHERE id=?", array($queueId,$mailer->trackingId));
        });
    }

    /**
     * Restores persisted mail metadata across queue processes, including regular mail.
     * Older queue entries start a new attempt with only the metadata still available.
     *
     * @param Vtiger_Mailer $mailer Queue dispatch mailer.
     * @param int|string $queueId Existing queue entry ID.
     * @param int|false|null $linkId Existing CRM relation from the queue.
     * @return void
     */
    public static function resumeQueue($mailer, $queueId, $linkId = null) {
        self::safely(function () use ($mailer,$queueId,$linkId) {
            $r = self::query('SELECT * FROM berlicrm_mailtracker_context WHERE queue_id=? ORDER BY id DESC LIMIT 1',array($queueId));
            $row = self::db()->fetchByAssoc($r,-1,false);
            if ($row) {
                $mailer->trackingContext = $row;
                if ($row['state'] === 'waiting') $mailer->trackingId = $row['id'];
                if (empty($row['workflow_id'])) self::safely(function () use ($mailer,$row) {
                    $r=self::query('SELECT * FROM berlicrm_mailtracker_recipient WHERE context_id=? ORDER BY id',array($row['id']));
                    $recipients=array();
                    while ($recipient=self::db()->fetchByAssoc($r,-1,false)) {
                        if (!in_array($recipient['result'],array('invalid','duplicate'),true)) $recipient['result']='pending';
                        $recipients[]=$recipient;
                    }
                    if ($recipients) $mailer->trackingRecipients=$recipients;
                });
            }
            self::beginMailer($mailer,$linkId);
            self::queued($mailer,$queueId);
        });
    }

    /**
     * Stores final DATA acceptance separately from RCPT acceptance and preserves partial/uncertain outcomes.
     *
     * @param Vtiger_Mailer $mailer Mailer whose original transport result is being recorded.
     * @param bool $success Original transport result.
     * @param string|Throwable $error Transport or validation error.
     * @param string $phase Optional preparation phase override.
     * @return void
     */
    public static function finish($mailer, $success, $error = '', $phase = '') {
        $mailer->trackingFinished = true;
        if (!$mailer->trackingId) return;
        self::prepared($mailer);
        self::safely(function () use ($mailer,$success,$error,$phase) {
            $error = $error instanceof Throwable ? self::exceptionText($error,$phase) : (string)$error;
            if (!$success && trim($error) === '') $error = 'Mail transport failed without an error message';
            $smtp = $mailer->getSMTPInstance();
            $trace = $smtp instanceof Emails_MailTracker_Smtp ? $smtp->tracking : array();
            $state = $success ? 'accepted' : 'failed';
            if (!$success && !empty($trace['data_accepted'])) {
                $rejected = array_filter($trace['recipients'] ?? array(),function ($result) { return !$result['accepted']; });
                $state = $rejected ? 'partial' : 'accepted';
            }
            elseif (!$success && !empty($trace['data_attempted']) && !preg_match('/^[45]\d\d\b/', trim($trace['reply'] ?? ''))) $state = 'unknown';
            foreach ($trace['recipients'] ?? array() as $address=>$result) {
                self::query("UPDATE berlicrm_mailtracker_recipient SET submitted=1,result=?,smtp_reply=? WHERE context_id=? AND LOWER(address)=? AND result<>'duplicate'",
                    array($result['accepted'] ? 'accepted' : 'rejected',self::clean($result['reply'],$mailer),$mailer->trackingId,$address));
            }
            self::query('UPDATE berlicrm_mailtracker_context SET state=?,finished_at=?,error_text=?,phase=?,smtp_reply=?,transaction_id=?,message_id=?,sender=?,reply_to=?,envelope_from=?,email_id=?,subject=? WHERE id=?',
                array($state,date('Y-m-d H:i:s'),self::clean($error,$mailer),$phase ?: ($trace['phase'] ?? 'transport'),
                    self::clean($trace['reply'] ?? '',$mailer),self::cut(self::clean($trace['transaction_id'] ?? '',$mailer),255),
                    ($success || !empty($trace['data_accepted'])) ? $mailer->getLastMessageID() : '',$mailer->From,implode(', ',array_column($mailer->getReplyToAddresses(),0)),
                    $mailer->Sender ?: $mailer->From,$mailer->emailId ?? null,self::cut($mailer->Subject,255),$mailer->trackingId));
        });
    }

    /**
     * Links the exact existing tracker insert ID on the same database connection.
     *
     * @param Vtiger_Mailer $mailer Mailer associated with the existing tracker insert.
     * @param int|string $trackerId Newly inserted tracker row ID.
     * @return void
     */
    public static function attachTracker($mailer, $trackerId) {
        if (!$mailer->trackingId || !$trackerId) return;
        self::safely(function () use ($mailer,$trackerId) {
            self::query('UPDATE berlicrm_mailtracker_context SET tracker_id=? WHERE id=?',array($trackerId,$mailer->trackingId));
        });
    }

    /**
     * Records failures before the mailer exists, without duplicate run-level failure rows.
     *
     * @param string $subject Available subject or template.
     * @param array $groups Available requested recipient groups.
     * @param string $error Preparation failure.
     * @param array $meta Optional email/workflow identifiers and known sender metadata.
     * @return void
     */
    public static function preparationFailure($subject, $groups, $error, $meta = array()) {
        if (trim((string)$error) === '') $error = 'Mail preparation failed without an error message';
        self::safely(function () use ($subject,$groups,$error,$meta) {
            $context = self::context();
            if (!empty($context['attempts'])) {
                if (empty($context['attempt_ids'])) return;
                self::query("UPDATE berlicrm_mailtracker_context SET state='failed',finished_at=?,error_text=?,phase='preparation' WHERE id IN (".implode(',',array_fill(0,count($context['attempt_ids']),'?')).") AND (state='preparing' OR (state='failed' AND (error_text IS NULL OR TRIM(error_text)='')))",
                    array_merge(array(date('Y-m-d H:i:s'),self::clean($error)),$context['attempt_ids']));
                return;
            }
            $id = self::begin(array_merge($meta,array('subject'=>$subject)), $groups);
            if ($id) self::query("UPDATE berlicrm_mailtracker_context SET state='failed',finished_at=?,error_text=?,phase='preparation' WHERE id=?",array(date('Y-m-d H:i:s'),self::clean($error),$id));
        });
    }
}
