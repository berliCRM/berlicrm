<?php
/**
 * Workflow SMTP observer which retains only envelope/DATA outcomes, never authentication or body data.
 *
 * @package berliCRM.MailTracker
 */
// A Composer autoloader can exist without a registered PHPMailer package.
if (!class_exists('PHPMailer\\PHPMailer\\SMTP')) {
    require_once __DIR__.'/PHPMailer/src/SMTP.php';
}
/** Observes the existing SMTP calls without adding commands, connections or retries. */
class Emails_MailTracker_Smtp extends \PHPMailer\PHPMailer\SMTP {
    /** @var array Envelope/DATA outcomes for the current workflow attempt. */
    public $tracking = array();

    /** @return void Clear outcomes before the next transport attempt. */
    public function resetTracking() {
        $this->tracking = array('recipients' => array(), 'data_attempted' => false, 'data_accepted' => false);
    }

    /**
     * Captures the result of the existing MAIL FROM command.
     *
     * @param string $from Envelope sender.
     * @return bool Original SMTP result.
     */
    public function mail($from) {
        $result = parent::mail($from);
        $this->tracking['phase'] = 'sender';
        $this->tracking['reply'] = $this->getLastReply();
        return $result;
    }

    /**
     * Captures RCPT acceptance independently of eventual message acceptance.
     *
     * @param string $address Recipient address.
     * @param string $dsn Existing delivery-notification flags.
     * @return bool Original SMTP result.
     */
    public function recipient($address, $dsn = '') {
        $result = parent::recipient($address, $dsn);
        $this->tracking['phase'] = 'recipient';
        $this->tracking['reply'] = $this->getLastReply();
        $this->tracking['recipients'][strtolower($address)] = array(
            'accepted' => (bool)$result, 'reply' => $this->getLastReply()
        );
        return $result;
    }

    /**
     * Captures the final DATA reply before PHPMailer issues QUIT or RSET.
     *
     * @param string $msg_data Message bytes passed through without retaining them.
     * @return bool Original SMTP result.
     */
    public function data($msg_data) {
        $this->tracking['phase'] = 'data';
        $this->tracking['data_attempted'] = true;
        $result = parent::data($msg_data);
        $this->tracking['data_accepted'] = (bool)$result;
        $this->tracking['reply'] = $this->getLastReply();
        $this->tracking['transaction_id'] = $this->getLastTransactionID();
        return $result;
    }
}
