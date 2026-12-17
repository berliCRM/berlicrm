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
use Webklex\PHPIMAP\Client;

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

	/**
	 * Get the mails based on searchquery.
	 * @param $folder Folder in which mails to be read.
	 * @param $searchQuery IMAP query, (default false: fetches mails newer from lastscan)
	 * @return imap_search records or false
	 */
	function search($folder, $searchQuery=false) {
		if($this->open($folder)) {
			$this->log("Searching mailbox[$folder] using query: $searchQuery");
			$query = $this->_folderObject->query();
			
			if(!$searchQuery) {
				$lastscanOn = $this->_scannerinfo->getLastscan($folder);
				$searchfor = $this->_scannerinfo->searchfor;

				if($searchfor && $lastscanOn) {
					if($searchfor == 'ALL') {
						$searchQuery = "SINCE $lastscanOn";
						$query->since($lastscanOn);
					} else {
						$searchQuery = "$searchfor SINCE $lastscanOn";
						$query->text($searchfor)->since($lastscanOn);
					}
				} else {
					$searchQuery = $lastscanOn ? "SINCE $lastscanOn" : "BEFORE ". $this->_scannerinfo->dateBasedOnMailServerTimezone('d-M-Y');
					if ($lastscanOn) {
						$query->since($lastscanOn);
					} else {
						$query->before($this->_scannerinfo->dateBasedOnMailServerTimezone('d-M-Y'));
					}
				}
			} else {
				syslog(LOG_DEBUG, __FILE__.': '.serialize($searchQuery));
				return false;
			}
			
			return $query->get();
		}
		return false;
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

	/**
	 * Fetch the email based on the messageid.
	 * @param $msgNo msgNo of the email
	 * @param $fetchbody set to false to defer fetching the body, (default: true)
	 */
	function getMessage($message, $fetchbody=true) {
		$model = new MailManager_IMAPMessage_Model($message, true);
		if ($message) {
			$model->setMsgNo($msgNo);
			$message->setFlag('Seen');
		}
		return new MailManager_IMAPMessage_Model($message, $fetchbody);
	}

	/**
	 * Mark the message in the mailbox.
	 */
	function markMessage($messageid) {
		// $markas = $this->_scannerinfo->markas;
		// if ($this->_imap && $markas) {
		    // if (strtoupper($markas) == 'SEEN') {
				// $markas = "\\Seen";
				// imap_setflag_full($this->_imap, $messageid, $markas);
		    // } else if (strtoupper($markas) == 'UNSEEN') {
				// imap_clearflag_full($this->_imap, $messageid, "\\Seen");
		    // }
		// }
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
