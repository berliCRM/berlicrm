<?php
/*********************************************************************************
 ** The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *
 ********************************************************************************/
 
use TheNetworg\OAuth2\Client\Provider\Azure;
use League\OAuth2\Client\Provider\Exception\IdentityProviderException;

use Webklex\PHPIMAP\ClientManager;
use Webklex\PHPIMAP\Header;
use Webklex\PHPIMAP\IMAP;

require_once('modules/Settings/MailConverter/handlers/MailScannerInfo.php');
require_once('modules/MailManager/models/IMAP_Message.php');

/**
 * Class to work with server mailbox.
 */
class Vtiger_MailBox {
	// Mailbox credential information
	var $_scannerinfo = false;
	// IMAP connection instance
	var $_imap = false;
	// IMAP url to use for connecting
	var $_imapurl = false;
	// IMAP folder currently opened
	var $_imapfolder = false;
	// Should we need to expunge while closing imap connection?
	var $_needExpunge = false;

	// Mailbox crendential information (as a map)
	var $_mailboxsettings = false;

	/** DEBUG functionality. */
	var $debug = false;
	
	// IMAP folder object currently used
	var $_folderObject = false;
	function log($message, $force=false) {
		if( ($force || $this->debug) ) echo "$message\n";
	}

	/**
	 * Constructor
	 */
	function __construct($scannerinfo) {
		$this->_scannerinfo = $scannerinfo;
		$this->_mailboxsettings = $scannerinfo->getAsMap();

		if($this->_mailboxsettings['ssltype'] == '')  $this->_mailboxsettings['ssltype'] = 'notls';
		if($this->_mailboxsettings['sslmethod']== '') $this->_mailboxsettings['sslmethod'] = 'novalidate-cert';

		$server = $this->_mailboxsettings['server'];
		$serverPort = explode(':', $server);
		if(empty($serverPort[1])) {
			if($this->_mailboxsettings['protocol'] == 'pop3') { $port = '110'; }
			else {
				if($this->_mailboxsettings['ssltype'] == 'ssl') {
						$port = '993';
				}
				else $port = '143';
			}
		} else {
			$port = $serverPort[1];
			$this->_mailboxsettings['server'] = $serverPort[0];
		}
		$this->_mailboxsettings['port'] = $port;
	}

	/**
	 * Connect to mail box folder.
	 */
	function connect($folder='INBOX') {
		$includePath = 'vendor/autoload.php';
		require_once($includePath);
		
		$imap = false;
		$mailboxsettings = $this->_mailboxsettings;
		$isconnected = false;
		
		$server = $mailboxsettings['server'];
		$port = $mailboxsettings['port'];
		$protocol = $mailboxsettings['protocol'];
		$sslType = $mailboxsettings['ssltype'];
		$sslMethod = $mailboxsettings['sslmethod'];
		$userName = $mailboxsettings['username'];
		$password = $mailboxsettings['password'];
		$connectUrl = $mailboxsettings['connecturl'];
		$type = strtolower($this->_scannerinfo->oauth_type);

		if ($type == 'office 365') {
			$scannerId = $this->_scannerinfo->scannerid;
			if (empty($scannerId)) {
				global $dbconfig;
				$adb = PearDatabase::getInstance();
				// we need to get the next insert somehow
				$query = "SELECT auto_increment FROM INFORMATION_SCHEMA.TABLES
						  WHERE table_name = 'vtiger_mailscanner' AND table_schema = ?;";
				$res = $adb->pquery($query, [$dbconfig['db_name']]);
				$row = $adb->getNextRow($res, false);
				$scannerId = $row['auto_increment'];
			}
			$identifier = 'mailscanner_'.$scannerId;
			
			require_once 'modules/Settings/Vtiger/models/ConfigoAuth.php';
			
			$settingsoAuth = Settings_Vtiger_oAuth::getInstance($identifier);
			$oAuthDetails = $settingsoAuth->getData();
			$access_token = $oAuthDetails['hidden_access_token'];
			$refresh_token = $oAuthDetails['hidden_refresh_token'];
			$access_token_expire = $oAuthDetails['hidden_access_token_expire'];
			// refresh access_token if necessary
			if (empty($access_token) || $access_token_expire <= time()) {
				if (!empty($refresh_token)) {
					require_once('modules/Settings/Vtiger/actions/RefreshoAuthToken.php');
					$action = new Settings_Vtiger_RefreshoAuthToken_Action();
					$request = new Vtiger_Request(array('provider' => 'AZURE', 'type' => $identifier));
					$tmp = ob_get_contents();
					$action->process($request);
					ob_end_clean();
					
					$settingsoAuth->load();
					$oAuthDetails = $settingsoAuth->getData();
					$access_token = $oAuthDetails['hidden_access_token'];
				} else {
					throw new Exception("Couldn't refresh access_token");
				}
			}
			$cm = new ClientManager($options = []);
			
			$client = $cm->make([
				'host'          => 'outlook.office365.com',
				'port'          => 993,
				'encryption'    => 'ssl',
				'validate_cert' => true,
				'username'      => $userName,
				'password'      => $access_token,
				'protocol'      => 'imap',
				'authentication' => 'oauth'
			]);
			if ($client->connect()) {
				$imap = $client;
				$this->_imapurl = $connectUrl;
				$this->_folderObject = $client->getFolderByName($folder);
				if ($this->_folderObject) {
					$this->_imapfolder = $folder;
					$isconnected = true;
				} else {
					$this->log("Folder not found: $folder");
				}
			}
		} else {
			$this->log("Trying to connect to $server:$port ($folder)");
			$encryption = $sslType === 'tls' ? 'starttls' : $sslType;
			$cm = new ClientManager($options = []);
			$client = $cm->make([
				'host'          => $server,
				'port'          => $port,
				'encryption'    => $encryption,
				'validate_cert' => $sslMethod === 'validate-cert',
				'username'      => $userName,
				'password'      => $password,
				'protocol'      => $protocol ?: 'imap',
				'authentication' => null
			]);
			if ($client->connect()) {
				$imap = $client;
				$this->_imapurl = $connectUrl;
				$this->_folderObject = $client->getFolderByName($folder);
				if ($this->_folderObject) {
					$this->_imapfolder = $folder;
					$isconnected = true;
					$this->log("Successfully connected");
				} else {
					$this->log("Folder not found: $folder");
				}
			}
		}

		$this->_imap = $imap;
		return $isconnected;
	}

	/**
	 * Open the mailbox folder.
	 * @param $folder Folder name to open
	 * @param $reopen set to true for re-opening folder if open (default=false)
	 * @return true if connected, false otherwise
	 */
	function open($folder, $reopen=false) {
		/** Avoid re-opening of the box if not requested. */
		if(!$reopen && ($folder == $this->_imapfolder)) return true;

		if(!$this->_imap) return $this->connect($folder);

		// $mailboxsettings = $this->_mailboxsettings;

		$isconnected = false;
		$this->_folderObject = $this->_imap->getFolderByName($folder);
		if ($this->_folderObject) {
			$this->_imapfolder = $folder;
			$isconnected = true;
		}
		return $isconnected;
	}

	/** Find scan candidates within a snapshot of the selected folder. */
	function findScanCandidates(string $folder, array $state): array {
		if (!$this->open($folder)) {
			throw new RuntimeException('Cannot open mail scanner folder.');
		}

		$status = $this->_imap->openFolder($this->_folderObject->path, true);
		$uidValidity = (int) ($status['uidvalidity'] ?? 0);
		$uidNext = (int) ($status['uidnext'] ?? 0);
		$lastUid = $uidNext - 1;
		$unseenOnly = strtoupper((string) $this->_scannerinfo->searchfor) === 'UNSEEN';
		$canCheckpoint = !$unseenOnly && $uidValidity > 0 && $uidNext > 0;
		$incremental = $canCheckpoint && empty($state['rescan'])
			&& ($state['lastuid'] ?? null) !== null
			&& (int) ($state['uidvalidity'] ?? 0) === $uidValidity
			&& (int) $state['lastuid'] <= $lastUid;
		$firstUid = $incremental ? (int) $state['lastuid'] + 1 : 1;
		$uids = [];

		if ((int) ($status['exists'] ?? 0) > 0 && ($uidNext <= 0 || $firstUid <= $lastUid)) {
			$terms = [];
			if ($unseenOnly) {
				$terms[] = 'UNSEEN';
			}
			if (!$incremental && !empty($state['lastscan'])) {
				$date = DateTimeImmutable::createFromFormat('!d-M-Y', $state['lastscan']);
				if (!$date || $date->format('d-M-Y') !== $state['lastscan']) {
					throw new RuntimeException('Invalid mail scanner last-scan date.');
				}
				$terms[] = 'SINCE ' . $date->format('d-M-Y');
			}
			if ($uidNext > 0) {
				$terms[] = "UID $firstUid:$lastUid";
			}

			$uids = $this->_imap->getConnection()
				->search([implode(' ', $terms) ?: 'ALL'], IMAP::ST_UID)
				->validatedData();
			$uids = array_values(array_filter(array_map('intval', $uids), static function ($uid) use ($firstUid, $lastUid, $uidNext) {
				return $uid >= $firstUid && ($uidNext <= 0 || $uid <= $lastUid);
			}));
			sort($uids, SORT_NUMERIC);
		}

		return [
			'uids' => $uids,
			'uidvalidity' => $canCheckpoint ? $uidValidity : null,
			'lastuid' => $canCheckpoint ? $lastUid : null,
		];
	}

	/**
	 * Get folder names (as list) for the given mailbox connection
	 */
	function getFolders() {
		$folders = false;
		if($this->_imap) {
			$folders = [];
			$result = $this->_imap->getFolders();
			foreach($result AS $row) {
				$folderName = $row->name;
				$folders[] = $folderName;
			}
		}
		return $folders;
	}

	/** Fetch raw headers for a bounded set of UIDs in the selected folder. */
	function scanHeaders(array $uids): array {
		$headers = $this->_imap->getConnection()->headers($uids)->validatedData();
		$records = [];
		$config = $this->_imap->getConfig();
		foreach ($uids as $uid) {
			if (!isset($headers[$uid])) {
				// A message may have been expunged after the UID search.
				continue;
			}
			$fallback = 'imap-' . hash('sha256', $this->_imapfolder . ':' . $uid . ':' . $headers[$uid]);
			$records[$uid] = MailManager_IMAPMessage_Model::fromScannerHeader(new Header($headers[$uid], $config), $fallback);
		}
		return $records;
	}

	function fetchMessageBody($mailrecord, int $uid): void {
		if (!$mailrecord->_bodyparsed) {
			$message = $this->_folderObject->query()->getMessageByUid($uid);
			$mailrecord->__parseBody($message);
		}
	}

	function markMessage(int $uid): void {
		$mark = strtoupper((string) $this->_scannerinfo->markas);
		if ($mark === 'SEEN' || $mark === 'UNSEEN') {
			$this->_imap->getConnection()
				->store(['\\Seen'], $uid, $uid, $mark === 'SEEN' ? '+' : '-', true, IMAP::ST_UID)
				->validatedData();
		}
	}

	/**
	 * Close the open IMAP connection.
	 */
	function close() {
		if (!empty($this->_imap)) {
			$this->_imap->disconnect();
			$this->_imap = null;
		}
	}
}

?>
