<?php
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/
$includePath = 'vendor/autoload.php';
if (file_exists($includePath)) {
	require_once($includePath);
}
// Older deployments can have a Composer loader without the PHPMailer package.
// Resolve each class independently so the ordinary editor works on its first call too.
if (!class_exists('PHPMailer\\PHPMailer\\PHPMailer')) {
	require_once("modules/Emails/PHPMailer/src/PHPMailer.php");
}
if (!class_exists('PHPMailer\\PHPMailer\\SMTP')) {
	require_once("modules/Emails/PHPMailer/src/SMTP.php");
}
if (!class_exists('PHPMailer\\PHPMailer\\Exception')) {
	require_once("modules/Emails/PHPMailer/src/Exception.php");
}
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\OAuth;
use PHPMailer\PHPMailer\SMTP;
use TheNetworg\OAuth2\Client\Provider\Azure;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;
include_once('include/utils/CommonUtils.php');
include_once('config.inc.php');
include_once('include/database/PearDatabase.php');
include_once('vtlib/Vtiger/Utils.php');
include_once('vtlib/Vtiger/Event.php');
require_once 'vtlib/Vtiger/EnvelopeFrom.php';
require_once 'modules/Emails/MailTracker.php';

/**
 * Provides API to work with PHPMailer & Email Templates
 * @package vtlib
 */
class Vtiger_Mailer extends PHPMailer {

	var $_serverConfigured = false;
	
	// save body that will be sent by queue here
	var $unalteredBody = '';

	/** ID of the persisted Emails record, never the recipient's CRM ID. */
	public $emailId = null;
	/** @var int|string|null Supplemental mail attempt ID. */
	public $trackingId = null;
	/** @var array Mail/workflow metadata restored during queue dispatch. */
	public $trackingContext = array();
	/** @var array Actual recipient additions, including rejected and duplicate addresses. */
	public $trackingRecipients = array();
	/** @var bool Whether this attempt has finished and a subsequent send needs a new record. */
	public $trackingFinished = false;

	/**
	 * Observes SMTP outcomes for regular and workflow mail without changing custom transports.
	 *
	 * Custom SMTP transports are retained unchanged.
	 *
	 * @return SMTP Existing custom SMTP instance or shared observer.
	 */
	public function getSMTPInstance() {
		require_once 'modules/Emails/MailTrackerSmtp.php';
		if ($this->smtp === null || get_class($this->smtp) === 'PHPMailer\\PHPMailer\\SMTP') $this->smtp = new Emails_MailTracker_Smtp();
		return $this->smtp;
	}

	/**
	 * Records the result of the original address addition without changing validation or deduplication.
	 * Reply-To addresses remain outside recipient tracking. No database access occurs here.
	 *
	 * @param string $kind PHPMailer recipient kind.
	 * @param string $address Requested address.
	 * @param string $name Display name.
	 * @return bool Original PHPMailer result.
	 */
	protected function addOrEnqueueAnAddress($kind, $address, $name) {
		$result = false;
		try {
			return $result = parent::addOrEnqueueAnAddress($kind, $address, $name);
		} finally {
			if (in_array($kind, array('to','cc','bcc'), true)) {
				try {
					$value = is_scalar($address) ? trim((string)$address) : '';
					$duplicate = !$result && (isset($this->all_recipients[strtolower($value)]) || isset($this->RecipientsQueue[$value]));
					$valid = $result || $duplicate || static::validateAddress($value);
					$this->trackingRecipients[] = array('role'=>strtoupper($kind),'address'=>$value,
						'valid'=>(int)$valid,'submitted'=>(int)$result,
						'result'=>$duplicate?'duplicate':($valid?'pending':'invalid'));
				} catch (Throwable $auditError) { /* Audit metadata must never affect recipient preparation. */ }
			}
		}
	}

	/**
	 * Clears recipient snapshots along with the actual recipients before reusing a mailer.
	 *
	 * @return void
	 */
	public function clearAllRecipients() {
		parent::clearAllRecipients();
		$this->trackingRecipients = array();
	}

	/**
	 * Removes snapshots for one cleared recipient role without changing the other roles.
	 *
	 * @param string $role Recipient role.
	 * @return void
	 */
	private function clearTrackingRole($role) {
		$this->trackingRecipients = array_values(array_filter($this->trackingRecipients, function ($row) use ($role) {
			return $row['role'] !== $role;
		}));
	}

	/** @return void Clear original TO addresses and their audit snapshots. */
	public function clearAddresses() { parent::clearAddresses(); $this->clearTrackingRole('TO'); }
	/** @return void Clear original CC addresses and their audit snapshots. */
	public function clearCCs() { parent::clearCCs(); $this->clearTrackingRole('CC'); }
	/** @return void Clear original BCC addresses and their audit snapshots. */
	public function clearBCCs() { parent::clearBCCs(); $this->clearTrackingRole('BCC'); }

	/**
	 * Lets PHPMailer prepare the original message and observes resolved recipient metadata only.
	 *
	 * @return bool Original preparation result.
	 */
	public function preSend() {
		$result = parent::preSend();
		if ($result) Emails_MailTracker_Service::prepared($this);
		return $result;
	}

	/**
	 * Constructor
	 */
	function __construct() {
		$this->initialize();
	}

	/**
	 * Get the unique id for insertion
	 * @access private
	 */
	function __getUniqueId() {
		global $adb;
		return $adb->getUniqueID('vtiger_mailer_queue');
	}

	/**
	 * Initialize this instance
	 * @access private
	 */
	function initialize() {
		$this->isSMTP();

		global $adb;
		$result = $adb->pquery("SELECT * FROM vtiger_systems WHERE server_type=?", Array('email'));
		// check for save in Settings
		if (isset($_REQUEST['action']) && $_REQUEST['action'] == 'Save' && isset($_REQUEST['server'])) {
			$this->Host = $_REQUEST['server'];
			$this->Username = $_REQUEST['server_username'];
			$this->Password = $_REQUEST['server_password'];
			$this->SMTPAuth = $_REQUEST['smtp_auth'];
			$fromValue = $_REQUEST['from_email_field'];
		} elseif($adb->num_rows($result)) {
			$this->Host = $adb->query_result($result, 0, 'server');
			$this->Username = decode_html($adb->query_result($result, 0, 'server_username'));
			$this->Password = decode_html($adb->query_result($result, 0, 'server_password'));
			$this->SMTPAuth = $adb->query_result($result, 0, 'smtp_auth');
			$fromValue = $adb->query_result($result, 0, 'from_email_field');
		} else {
			$this->Host = '';
		}
        
		if (!empty($this->Host)) {
			// To support TLS
			$hostinfo = explode("://", $this->Host);
			$smtpsecure = $hostinfo[0];
			if($smtpsecure == 'tls'){
				$this->SMTPSecure = $smtpsecure;
				$this->Host = $hostinfo[1];
			} else {
				$this->SMTPAutoTLS = false;
			}
			// End
			
			if(empty($this->SMTPAuth)) $this->SMTPAuth = false;
			
			// set CharSet here
			$this->CharSet = PHPMailer::CHARSET_UTF8;

			$this->ConfigSenderInfo($fromValue);

			$this->_serverConfigured = true;
			// oAuth
			require_once 'modules/Settings/Vtiger/models/ConfigoAuth.php';
			$settingsoAuth = Settings_Vtiger_oAuth::getInstance();
			$oAuthDetails = $settingsoAuth->getData();
			// rewrite with $_REQUEST data
			if (isset($_REQUEST['action']) && $_REQUEST['action'] == 'Save' && isset($_REQUEST['server'])) {
				$request = new Vtiger_Request($_REQUEST);
				$settingsoAuth->save($request);
				$oAuthDetails = $settingsoAuth->getData();
			}
			if ($oAuthDetails['provider'] == 'AZURE') {
				$constants = $settingsoAuth->getClassConstants();
				if (isset($constants['CONFIG_KEY'])) {
					unset($constants['CONFIG_KEY']);
				}
				if (isset($constants['PARAM_ENABLED'])) {
					unset($constants['PARAM_ENABLED']);
				}
				$present = true;
				foreach ($constants AS $name => $value) {
					if (empty($oAuthDetails[$value])) {
						$present = false;
						break;
					}
				}
				if ($present) {
					$this->Host = 'smtp.office365.com';
					$this->Port = 587;
					$this->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;

					$this->SMTPAuth = true;
					$this->AuthType = 'XOAUTH2';
					
					// OAuth2 provider (Azure / Entra ID)
					// PHPMailer will use the refresh token to fetch/refresh access tokens automatically
					$scopes = ['offline_access',
							   'https://outlook.office.com/SMTP.Send'
							  ];
					$provider = new Azure([
						'clientId'               => $oAuthDetails['client_id'],
						'clientSecret'           => $oAuthDetails['client_secret'],
						'tenant'                 => $oAuthDetails['tenant_id'],
						'defaultEndPointVersion' => Azure::ENDPOINT_VERSION_2_0,
						'scopes'                 => $scopes
					]);

					$this->setOAuth(new OAuth([
						'provider'      => $provider,
						'clientId'      => $oAuthDetails['client_id'],
						'clientSecret'  => $oAuthDetails['client_secret'],
						'refreshToken'  => $oAuthDetails['hidden_refresh_token'],
						'userName'      => $this->Username
					]));
				}
			}
		}
	}

	/**
	 * Reinitializes message, recipient and audit state for the next mail.
	 * @access private
	 * @return void
	 */
	function reinitialize() {
		$this->emailId = null;
		$this->trackingId = null;
		$this->trackingContext = array();
		$this->trackingFinished = false;
		if ($this->smtp instanceof Emails_MailTracker_Smtp) $this->smtp->resetTracking();
		$this->ClearAllRecipients();
		$this->ClearReplyTos();
		$this->msgHTML('');
		$this->Subject ='';
		$this->ClearAttachments();
	}

	/**
	 * Initialize this instance using mail template
	 * @access private
	 */
	function initFromTemplate($emailtemplate) {
		global $adb;
		$result = $adb->pquery("SELECT * from vtiger_emailtemplates WHERE templatename=? AND foldername=?",
			Array($emailtemplate, 'Public'));
		if($adb->num_rows($result)) {
			$this->IsHTML(true);
			$usesubject = $adb->query_result($result, 0, 'subject');
			$usebody = $adb->query_result($result, 0, 'body');

			$this->Subject = $usesubject;
			$this->msgHTML($usebody);
			return true;
		}
		return false;
	}
	/**
	*Adding signature to mail
	*/
	function addSignature($userId) {
		global $adb;
		$sign = nl2br($adb->query_result($adb->pquery("select signature from vtiger_users where id=?", array($userId)),0,"signature"));
		$this->Signature = $sign;
	}


	/**
	 * Configure sender information
	 */
	function ConfigSenderInfo($fromemail, $fromname='', $replyto='') {
		if(empty($fromname)) $fromname = $fromemail;

		$this->From = $fromemail;
		//fix for (http://trac.vtiger.com/cgi-bin/trac.cgi/ticket/8001)
                $this->FromName = decode_html($fromname); 
		$this->AddReplyTo($replyto);
	}

	/**
	 * Observes regular and workflow transport outcomes while preserving send/queue return values.
	 *
	 * @param bool $sync Whether to send immediately.
	 * @param int|false $linktoid Existing CRM relation.
	 * @param bool $ignoreConfigCheck Existing sender configuration override.
	 * @return bool|null Original transport result.
	 */
	function Send($sync=false, $linktoid=false, $ignoreConfigCheck = false) {
		Emails_MailTracker_Service::beginMailer($this, $linktoid);
		if (empty($this->Host)) {
			$error = vtranslate('LBL_EMAIL_SERVER_CONFIGURATION');
			$this->ErrorInfo = $error;
			Emails_MailTracker_Service::finish($this, false, $error);
			return false;
		}
		$smtp = $this->getSMTPInstance();
		if ($smtp instanceof Emails_MailTracker_Smtp) $smtp->resetTracking();
		Emails_MailTracker_Service::sending($this, $sync);
		try {
			$result = $this->sendTracked($sync, $linktoid, $ignoreConfigCheck);
			if ($sync || !$result) Emails_MailTracker_Service::finish($this, $result === true, $result ? '' : $this->ErrorInfo);
			return $result;
		} catch (Throwable $error) {
			Emails_MailTracker_Service::finish($this, false, $error);
			throw $error;
		}
	}

	/**
	 * Executes the original send/queue implementation without changing the message or transport.
	 *
	 * @param bool $sync Immediate-send flag.
	 * @param int|false $linktoid CRM relation.
	 * @param bool $ignoreConfigCheck Existing configuration override.
	 * @return bool|null Original transport result.
	 */
	protected function sendTracked($sync, $linktoid, $ignoreConfigCheck) {
		if(!$ignoreConfigCheck && !$this->_serverConfigured) return;
		// oAuth
		// require_once 'modules/Settings/Vtiger/models/ConfigoAuth.php';
		// $settingsoAuth = Settings_Vtiger_oAuth::getInstance();
		// $oAuthDetails = $settingsoAuth->getData();
		// if ($oAuthDetails['provider'] == 'AZURE' && !empty($oAuthDetails['user_name'])) {
			// // overwrite FROM for now
			// $this->From = $oAuthDetails['user_name'];
		// }

		// Sender controls SMTP MAIL FROM and the -f option for mail()/sendmail.
		// Resolve at delivery time too, including existing queue entries.
		$envelopeFrom = (string) ($GLOBALS['mail_envelope_from'] ?? '');
		if ($envelopeFrom !== '') {
			if (!Vtiger_EnvelopeFrom::isValidTemplate($envelopeFrom)) {
				$this->ErrorInfo = 'Invalid Envelope-From address';
				return false;
			}
			try {
				// Validate instance data before creating a record for an unarchived mail.
				Vtiger_EnvelopeFrom::resolve($envelopeFrom, $this->emailId ?: 1);
				if (strpos($envelopeFrom, '$uniqmailid$') !== false && !$this->emailId) {
					$this->storeEmailForBounceTracking($linktoid);
				}
				$this->Sender = Vtiger_EnvelopeFrom::resolve($envelopeFrom, $this->emailId);
			} catch (Exception $e) {
				$this->ErrorInfo = $e->getMessage();
				return false;
			}
		}

		if($sync) return parent::Send();

		$this->__AddToQueue($linktoid);
		return true;
	}

	/** Give system mails without an existing Emails record a durable bounce target. */
	protected function storeEmailForBounceTracking($linktoid) {
		global $current_user;
		$email = CRMEntity::getInstance('Emails');
		$email->column_fields['assigned_user_id'] = !empty($current_user->id) ? $current_user->id : Users::getActiveAdminId();
		$email->column_fields['subject'] = $this->Subject;
		$email->column_fields['description'] = $this->Body;
		$email->column_fields['from_email'] = $this->From;
		$email->column_fields['saved_toid'] = implode(',', array_column($this->to, 0));
		$email->column_fields['ccmail'] = implode(',', array_column($this->cc, 0));
		$email->column_fields['bccmail'] = implode(',', array_column($this->bcc, 0));
		$email->column_fields['activitytype'] = 'Emails';
		$email->column_fields['email_flag'] = 'SENT';
		$email->column_fields['date_start'] = date('Y-m-d');
		$email->column_fields['time_start'] = date('H:i:s');
		if (preg_match('/^[1-9][0-9]*$/', (string) $linktoid)) {
			$email->column_fields['parent_id'] = $linktoid . '@-1';
		}
		$email->save('Emails');
		$this->emailId = $email->id;
	}

	/**
	 * Send mail using the email template
	 * @param String Recipient email
	 * @param String Recipient name
	 * @param String vtiger CRM Email template name to use
	 */
	function SendTo($toemail, $toname='', $emailtemplate=false, $linktoid=false, $sync=false) {
		if(empty($toname)) $toname = $toemail;
		$this->AddAddress($toemail, $toname);
		if($emailtemplate) $this->initFromTemplate($emailtemplate);
		return $this->Send($sync, $linktoid);
	}

	/** Mail Queue **/
	// Check if this instance is initialized.
	var $_queueinitialized = false;
	function __initializeQueue() {
		if(!$this->_queueinitialized) {
			if(!Vtiger_Utils::CheckTable('vtiger_mailer_queue')) {
				Vtiger_Utils::CreateTable('vtiger_mailer_queue',
					'(id INT NOT NULL PRIMARY KEY,
					fromname VARCHAR(100), fromemail VARCHAR(100), emailid INT DEFAULT NULL,
					mailer VARCHAR(10), content_type VARCHAR(15), subject VARCHAR(999), body TEXT, relcrmid INT,
					failed INT(1) NOT NULL DEFAULT 0, failreason VARCHAR(255))',
					true);
			}
			Vtiger_Utils::AddColumn('vtiger_mailer_queue', 'emailid', 'INT DEFAULT NULL');
			if(!Vtiger_Utils::CheckTable('vtiger_mailer_queueinfo')) {
				Vtiger_Utils::CreateTable('vtiger_mailer_queueinfo',
					'(id INTEGER, name VARCHAR(100), email VARCHAR(100), type VARCHAR(7))',
					true);
			}
			if(!Vtiger_Utils::CheckTable('vtiger_mailer_queueattachments')) {
				Vtiger_Utils::CreateTable('vtiger_mailer_queueattachments',
					'(id INTEGER, path TEXT, name VARCHAR(100), encoding VARCHAR(50), type VARCHAR(100))',
					true);
			}
			if(!Vtiger_Utils::CheckTable('berlicrm_mailtracker')) {
				Vtiger_Utils::CreateTable('`berlicrm_mailtracker`',
					'(
					`id` int(11) NOT NULL AUTO_INCREMENT,
					`subject` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
					`receiver` text COLLATE utf8_unicode_ci NOT NULL,
					`send_date` datetime NOT NULL,
					`send_user` int(11) NOT NULL,
					`crmid` int(11) DEFAULT NULL,
					`smtp_answer` text COLLATE utf8_unicode_ci NOT NULL,
					`messageid` text COLLATE utf8_unicode_ci,
					PRIMARY KEY (`id`)
					)',
					true);
			}
			$this->_queueinitialized = true;
		}
		return true;
	}

	/**
	 * Add this mail to queue
	 */
	function __AddToQueue($linktoid) {
		if($this->__initializeQueue()) {
			global $adb;
			$uniqueid = self::__getUniqueId();
			$adb->pquery('INSERT INTO vtiger_mailer_queue(id,fromname,fromemail,content_type,subject,body,mailer,relcrmid,emailid) VALUES(?,?,?,?,?,?,?,?,?)',
				Array($uniqueid, $this->FromName, $this->From, $this->ContentType, $this->Subject, $this->unalteredBody, $this->Mailer, $linktoid, $this->emailId));
			$queueid = $uniqueid; //$adb->database->Insert_ID();
			Emails_MailTracker_Service::queued($this, $queueid);
			foreach($this->to as $toinfo) {
				if(empty($toinfo[0])) continue;
				$adb->pquery('INSERT INTO vtiger_mailer_queueinfo(id, name, email, type) VALUES(?,?,?,?)',
					Array($queueid, $toinfo[1], $toinfo[0], 'TO'));
			}
			foreach($this->cc as $ccinfo) {
				if(empty($ccinfo[0])) continue;
				$adb->pquery('INSERT INTO vtiger_mailer_queueinfo(id, name, email, type) VALUES(?,?,?,?)',
					Array($queueid, $ccinfo[1], $ccinfo[0], 'CC'));
			}
			foreach($this->bcc as $bccinfo) {
				if(empty($bccinfo[0])) continue;
				$adb->pquery('INSERT INTO vtiger_mailer_queueinfo(id, name, email, type) VALUES(?,?,?,?)',
					Array($queueid, $bccinfo[1], $bccinfo[0], 'BCC'));
			}
			foreach($this->ReplyTo as $rtoinfo) {
				if(empty($rtoinfo[0])) continue;
				$adb->pquery('INSERT INTO vtiger_mailer_queueinfo(id, name, email, type) VALUES(?,?,?,?)',
					Array($queueid, $rtoinfo[1], $rtoinfo[0], 'RPLYTO'));
			}
			foreach($this->attachment as $attachmentinfo) {
				if(empty($attachmentinfo[0])) continue;
				$adb->pquery('INSERT INTO vtiger_mailer_queueattachments(id, path, name, encoding, type) VALUES(?,?,?,?,?)',
					Array($queueid, $attachmentinfo[0], $attachmentinfo[2], $attachmentinfo[3], $attachmentinfo[4]));
			}
		}
	}

    /**
     * Function to prepares email as string
     * @return type
     */
    public function getMailString() {
        return $this->MIMEHeader.$this->MIMEBody;
    }

	/**
	 * Dispatch (send) email that was queued.
	 * Restores supplemental context for both regular and workflow mails before transport.
	 *
	 * @param Vtiger_Mailer_Listener|null $listener Optional delivery outcome listener.
	 * @return void
	 */
	static function dispatchQueue(Vtiger_Mailer_Listener $listener=null) {
		global $adb, $mailerScheduleLimit;
		if(!Vtiger_Utils::CheckTable('vtiger_mailer_queue')) return;
		
		if (empty($mailerScheduleLimit)) {
			$mailerScheduleLimit = 10000;
		}

		$mailer = new self();
		$mailer->__initializeQueue();
		$queue = $adb->pquery('SELECT * FROM vtiger_mailer_queue WHERE failed != ?', array(1));
		if($adb->num_rows($queue)) {
			$currentUserModel = Users_Record_Model::getCurrentUserModel();
			$counter = 0;
			$infos = '';
			while ($queue_record = $adb->getNextRow($queue, false)) {
				$mailer->reinitialize();

				$queueid = $queue_record['id'];
				$relcrmid= $queue_record['relcrmid'];
				$mailer->emailId = $queue_record['emailid'] ?? null;

				$mailer->From = $queue_record['fromemail'];
				$mailer->FromName = ($queue_record['fromname']);
				$mailer->Subject = ($queue_record['subject']);
				$mailer->msgHTML($queue_record['body']);
				$mailer->Mailer = $queue_record['mailer'];
				if (!empty($queue_record['content_type'])) {
					$mailer->ContentType = $queue_record['content_type'];
				}
				
				$emails = $adb->pquery('SELECT * FROM vtiger_mailer_queueinfo WHERE id=?', Array($queueid));
				while ($email_record = $adb->getNextRow($emails, false)) {
					if($email_record['type'] == 'TO') $mailer->AddAddress($email_record['email'], ($email_record['name']));
					else if($email_record['type'] == 'CC') $mailer->AddCC($email_record['email'], ($email_record['name']));
					else if($email_record['type'] == 'BCC') $mailer->AddBCC($email_record['email'], ($email_record['name']));
					else if($email_record['type'] == 'RPLYTO') $mailer->AddReplyTo($email_record['email'], ($email_record['name']));
				}

				$attachments = $adb->pquery('SELECT * FROM vtiger_mailer_queueattachments WHERE id=?', Array($queueid));
				while ($attachment_record = $adb->getNextRow($attachments, false)) {
					if($attachment_record['path'] != '') {
						$mailer->AddAttachment($attachment_record['path'], $attachment_record['name'],
												$attachment_record['encoding'], $attachment_record['type']);
					}
				}

				Emails_MailTracker_Service::resumeQueue($mailer, $queueid, $relcrmid);
				try {
					$sent = $mailer->Send(true, $relcrmid);
				} catch (Exception $e) {
					$sent = false;
					$mailer->ErrorInfo = $e->getMessage();
				}
				// Keep the bounce target for retries of pre-existing queue entries too.
				if ($mailer->emailId && empty($queue_record['emailid'])) {
					$adb->pquery('UPDATE vtiger_mailer_queue SET emailid=? WHERE id=?', array($mailer->emailId, $queueid));
				}
				if($sent) {
					// Event doesn't exist for now in vtiger_eventhandlers, but an object is generated anyway so skip it for now to save time
					// Vtiger_Event::trigger('vtiger.mailer.mailsent', $relcrmid);
					if($listener) {
						$listener->mailsent($queueid);
					}
					$adb->pquery('DELETE FROM vtiger_mailer_queue WHERE id=?', Array($queueid));
					$adb->pquery('DELETE FROM vtiger_mailer_queueinfo WHERE id=?', Array($queueid));
					$adb->pquery('DELETE FROM vtiger_mailer_queueattachments WHERE id=?', Array($queueid));
				} else {
					if($listener) {
						$listener->mailerror($queueid);
					}
					$adb->pquery('UPDATE vtiger_mailer_queue SET failed=?, failreason=? WHERE id=?', Array(1, $mailer->ErrorInfo, $queueid));
				}
				
				// auto_inc ID, subject, receiver, send_date, send_user, crmid, smtp_answer, messageId
				$mtQuery = "INSERT INTO berlicrm_mailtracker VALUES(?,?,?,?,?,?,?,?);";
				$cDT = date('Y-m-d H:i:s');
				$allReveivers = json_encode($mailer->getAllRecipientAddresses());
				$messageId = '';
				if ($sent == 1) {
					$messageId = $mailer->getLastMessageID();
					$errorMsg = $sent;
				} else {
					$errorMsg = $mailer->ErrorInfo;
				}
				
				$trackerWritten = $adb->pquery($mtQuery, array(NULL, $queue_record['subject'], $allReveivers, $cDT, $currentUserModel->getId(), $relcrmid, $errorMsg, $messageId));
				if ($trackerWritten && $mailer->trackingId) Emails_MailTracker_Service::attachTracker($mailer, $adb->getLastInsertID());
				
				$counter += 1;
				$infos .= "$counter: TO: '{$allReveivers}' SUBJECT: '{$queue_record['subject']}' ID: '$relcrmid' STATUS: '$errorMsg'<br>";
				if ($counter >= $mailerScheduleLimit) {
					break;
				}
				set_time_limit(0);
			}
			// send info mail
			global $HELPDESK_SUPPORT_EMAIL_ID, $HELPDESK_SUPPORT_NAME, $dbconfig, $current_user;
			$mailer->reinitialize();
			$mailer->From = $HELPDESK_SUPPORT_EMAIL_ID;
			$mailer->FromName = $HELPDESK_SUPPORT_NAME;
			$mailer->AddAddress($current_user->email1, 'Admin');
			$mailer->Subject = "Information Massenmailing {$dbconfig['db_name']}";
			$mailer->Mailer = 'smtp';
			$mailer->ContentType = 'text/html';
			
			$mailer->msgHTML($infos);
			try {
				$mailer->Send(true);
			} catch (Exception $e) {
				syslog(LOG_DEBUG, __FILE__);
				syslog(LOG_DEBUG, serialize($e->getMessage()));
			}
			// also create new Document
			include_once('modules/Documents/Documents.php');
			$date = date('Y-m-d H:i:s');
			if(function_exists('date_default_timezone_set')) {
				$default_timezone = 'Europe/Amsterdam';
				$oldTimezone = date_default_timezone_get();
				@date_default_timezone_set($default_timezone);
				$date = date('Y-m-d H:i:s');
				@date_default_timezone_set($oldTimezone);
			}
			$documents = new Documents();
			$documents->column_fields['assigned_user_id'] = $current_user->id;
			$documents->column_fields['notes_title'] 	= 	"Information Massenmailing {$date}";
			$documents->column_fields['smownerid']	=	$current_user->id;
			$documents->column_fields['notecontent'] = $infos;
			$documents->column_fields['folderid'] = 1;
			$documents->save("Documents");
		}
	}
}

/**
 * Provides API to act on the different events triggered by send email action.
 * @package vtlib
 */
abstract class Vtiger_Mailer_Listener {
	function mailsent($queueid) { }
	function mailerror($queueid) { }
}

?>
