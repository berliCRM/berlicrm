<?php
/*+**********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 ************************************************************************************/
require_once('modules/com_vtiger_workflow/VTEntityCache.inc');
require_once('modules/com_vtiger_workflow/VTWorkflowUtils.php');
require_once('modules/com_vtiger_workflow/VTEmailRecipientsTemplate.inc');
require_once('modules/Emails/mail.php');
require_once('include/simplehtmldom/simple_html_dom.php');

/**
 * Sends workflow mail through the existing CRM transport with an isolated supplemental audit context.
 *
 * @package berliCRM.Workflows
 */
class VTEmailTask extends VTTask{
	/** @var bool Always process mail tasks through the existing workflow queue. */
	public $executeImmediately = false;
	/** @var string Optional independent reply address template. */
	public $replyTo = '';
	/** @var string Current preparation step, retained if an exception has no message. */
	protected $mailPreparationStep = 'initialization';
	/** @var array Known requested recipient addresses; unresolved template tokens are excluded. */
	protected $mailPreparationRecipients = array();
	/** @var string Latest available subject/template. */
	protected $mailPreparationSubject = '';
	/** @var string Resolved sender, if preparation reached that step. */
	protected $mailPreparationSender = '';
	/** @var string Specific reason when template preparation keeps its legacy false return value. */
	protected $mailPreparationFailureReason = '';

	/** @return string[] Mail template fields supported by the workflow editor. */
	public function getFieldNames(){
		return array("subject", "content", "recepient", 'emailcc', 'emailbcc', 'fromEmail', 'replyTo');
	}
	/**
	 * Establishes a workflow audit run and restores user/context state even after preparation failure.
	 *
	 * @param VTEntityData $entity Workflow source record.
	 * @return mixed Task result.
	 * @throws Throwable When preparation fails; the existing workflow runner handles the failure.
	 */
	public function doTask($entity){
		require_once 'modules/Emails/MailTracker.php';
		$this->mailPreparationStep = 'initialization';
		$this->mailPreparationSubject = (string)$this->subject;
		$this->mailPreparationSender = '';
		$this->mailPreparationFailureReason = '';
		$this->mailPreparationRecipients = array();
		foreach (array('TO'=>'recepient','CC'=>'emailcc','BCC'=>'emailbcc') as $role=>$field) {
			$template = (string)($this->$field ?? '');
			$this->mailPreparationRecipients[$role] = strpos($template,'$') === false ? $template : '';
		}
		$id = vtws_getIdComponents($entity->getId());
		Emails_MailTracker_Service::pushContext(array('workflow_id'=>$this->workflowId,
			'task_id'=>$this->id, 'task_name'=>$this->summary, 'record_id'=>$id[1], 'module_name'=>$entity->getModuleName()));
		global $current_user;
		$previousUser = $current_user;
		$stackDepth = count(VTWorkflowUtils::$userStack ?? array());
		try {
			return $this->performEmailTask($entity);
		} catch (Throwable $error) {
			Emails_MailTracker_Service::preparationFailure($this->mailPreparationSubject, $this->mailPreparationRecipients,
				Emails_MailTracker_Service::exceptionText($error,$this->mailPreparationStep), array('sender'=>$this->mailPreparationSender));
			throw $error;
		} finally {
			while (count(VTWorkflowUtils::$userStack ?? array()) > $stackDepth) array_pop(VTWorkflowUtils::$userStack);
			$current_user = $previousUser;
			Emails_MailTracker_Service::popContext();
		}
	}

	/**
	 * Prepares and sends workflow mail, including CC/BCC-only messages.
	 *
	 * @param VTEntityData $entity Workflow source record.
	 * @return void
	 */
	protected function performEmailTask($entity){
		global $adb, $current_user;
		$util = new VTWorkflowUtils();
		$admin = $util->adminUser();
		$module = $entity->getModuleName();

		$this->mailPreparationStep = 'resolve_templates';
		$taskContents = json_decode($this->getContents($entity), true);
		if (!is_array($taskContents)) throw new InvalidArgumentException($this->mailPreparationFailureReason ?: 'Workflow email preparation failed: check sender and recipients');
		$from_email	= $taskContents['fromEmail'];
		$from_name	= $taskContents['fromName'];
		$replyTo = $taskContents['replyTo'] ?? ''; // Older queued tasks have no Reply-To.
		$to_email	= $taskContents['toEmail'];
		$cc			= $taskContents['ccEmail'];
		$bcc		= $taskContents['bccEmail'];
		$subject	= $taskContents['subject'];
		$content	= $taskContents['content'];
		$this->mailPreparationRecipients = array('TO'=>$to_email,'CC'=>$cc,'BCC'=>$bcc);
		$this->mailPreparationSubject = $subject;
		$this->mailPreparationSender = $from_email;
		$this->mailPreparationStep = 'recipient_validation';
		// Validate the whole workflow recipient set before sending to the first recipient.
		// Keep normalization here; the shared send_mail() function remains unchanged.
		$groups = array('TO'=>$to_email,'CC'=>$cc,'BCC'=>$bcc);
		$recipients = Emails_MailTracker_Service::recipients($groups);
		if (!$recipients) {
			Emails_MailTracker_Service::preparationFailure($subject,$groups,'No workflow recipient address provided',array('sender'=>$from_email));
			throw new InvalidArgumentException('No workflow recipient address provided');
		}
		foreach ($recipients as $recipient) {
			if (!$recipient['valid']) {
				$error = 'Invalid '.$recipient['role'].' recipient address: '.Emails_MailTracker_Service::clean($recipient['address']);
				Emails_MailTracker_Service::preparationFailure($subject,$groups,$error,array('sender'=>$from_email));
				throw new InvalidArgumentException($error);
			}
		}
		$toAddresses = array();
		foreach ($recipients as $recipient) if ($recipient['role']==='TO') $toAddresses[]=$recipient['address'];
		$to_email = implode(',',$toAddresses);
		$cc = implode(',', Emails_MailTracker_Service::splitAddresses($cc));
		$bcc = implode(',', Emails_MailTracker_Service::splitAddresses($bcc));

		if(!empty($to_email) || !empty($cc) || !empty($bcc)) {
			$this->mailPreparationStep = 'save_email_record';
			//Storing the details of emails
			$entityIdDetails = vtws_getIdComponents($entity->getId());
			$entityId = $entityIdDetails[1];
			$moduleName = 'Emails';
			$userId = $current_user->id;
			$emailFocus = CRMEntity::getInstance($moduleName);
			$emailFieldValues = array(
					'assigned_user_id' => $userId,
					'subject' => $subject,
					'description' => $content,
					'from_email' => $from_email,
					'saved_toid' => $to_email,
					'ccmail' => $cc,
					'bccmail' => $bcc,
					'parent_id' => $entityId."@-1",
					'email_flag' => 'SENT',
					'activitytype' => $moduleName,
					'date_start' => date('Y-m-d'),
					'time_start' => date('H:i:s'),
					'mode' => '',
					'id' => ''
			);
			$emailFocus->column_fields = $emailFieldValues;
			$emailFocus->save($moduleName);

			//Including email tracking details
			global $site_URL, $application_unique_key;
			$emailId = $emailFocus->id;
//			$trackURL = "$site_URL/modules/Emails/actions/TrackAccess.php?record=$entityId&mailid=$emailId&app_key=$application_unique_key";
//			$content = "<img src='$trackURL' alt='' width='1' height='1'>$content";

			$logo = 0;
			if (stripos($content, '<img src="cid:logo" />')) {
				$logo = 1;
			}

			$this->mailPreparationStep = 'mail_transport';
			$status = send_mail($module, $to_email, $from_name, $from_email, $subject, $content, $cc, $bcc, '', $emailId, $logo, false, $replyTo);

			if(!empty($emailId)) {
				$emailFocus->setEmailAccessCountValue($emailId);
			}
			if ($status !== true && $status !== 1) {
				//If mail is not sent then removing the details about email
				$emailFocus->trash($moduleName, $emailId);
			}
		}
		$util->revertUser();

	}

	/**
	 * Resolves and caches workflow mail templates for the queued source record.
	 *
	 * @param VTEntityData $entity Workflow source record.
	 * @param VTEntityCache|false $entityCache Optional existing entity cache.
	 * @return string|false Resolved JSON fields, or false if preparation lacks sender/recipients.
	 */
	public function getContents($entity, $entityCache=false) {
		if (!$this->contents) {
			$this->mailPreparationStep = 'record_owner';
			global $adb, $current_user;
			$taskContents = array();
			$entityId = $entity->getId();

            $utils = new VTWorkflowUtils();
            $adminUser = $utils->adminUser();
			if (!$entityCache) {
				$entityCache = new VTEntityCache($adminUser);
			}

			$fromName = '';
			$fromUserId = Users::getActiveAdminId();
			$entityOwnerId = $entity->get('assigned_user_id');
			if ($entityOwnerId) {
				list ($moduleId, $fromUserId) = explode('x', $entityOwnerId);
			}

			$ownerEntity = $entityCache->forId($entityOwnerId);
			if($ownerEntity->getModuleName() === 'Groups') {
				list($moduleId, $recordId) = vtws_getIdComponents($entityId);
				$fromUserId = Vtiger_Util_Helper::getCreator($recordId);
			}

			$this->mailPreparationStep = 'sender_template';
			if ($this->fromEmail && !($ownerEntity->getModuleName() === 'Groups' && strpos($this->fromEmail, 'assigned_user_id : (Users) ') !== false)) {
				$et = new VTEmailRecipientsTemplate($this->fromEmail);
				$fromEmailDetails = $et->render($entityCache, $entityId);

				if(strpos($this->fromEmail, '&lt;') && strpos($this->fromEmail, '&gt;')) {
					list($fromName, $fromEmail) = explode('&lt;', $fromEmailDetails);
					list($fromEmail, $rest) = explode('&gt;', $fromEmail);
				} else {
					$fromEmail = $fromEmailDetails;
				}
			} else {
				$userObj = CRMEntity::getInstance('Users');
				$userObj->retrieveCurrentUserInfoFromFile($fromUserId);
				if ($userObj) {
					$fromEmail = $userObj->email1;
					$fromName =	$userObj->user_name;
				} else {
					$result = $adb->pquery('SELECT user_name, email1 FROM vtiger_users WHERE id = ?', array($fromUserId));
					$fromEmail = $adb->query_result($result, 0, 'email1');
					$fromName =	$adb->query_result($result, 0, 'user_name');
				}
			}

			if (!$fromEmail) {
				$this->mailPreparationFailureReason = 'Workflow sender template resolved to an empty email address';
                $utils->revertUser();
				return false;
			}

			$taskContents['fromEmail'] = $fromEmail;
			$taskContents['fromName'] =	$fromName;
			$this->mailPreparationSender = $fromEmail;

			$this->mailPreparationStep = 'reply_to_template';
			$replyToTemplate = new VTEmailRecipientsTemplate($this->replyTo ?? '');
			$taskContents['replyTo'] = decode_html($replyToTemplate->render($entityCache, $entityId));

			if ($entity->getModuleName() === 'Events') {
				$contactId = $entity->get('contact_id');
				if ($contactId) {
					$contactIds = '';
					list($wsId, $recordId) = explode('x', $entityId);
					$webserviceObject = VtigerWebserviceObject::fromName($adb, 'Contacts');

					$result = $adb->pquery('SELECT contactid FROM vtiger_cntactivityrel WHERE activityid = ?', array($recordId));
					$numOfRows = $adb->num_rows($result);
					for($i=0; $i<$numOfRows; $i++) {
						$contactIds .= vtws_getId($webserviceObject->getEntityId(), $adb->query_result($result, $i, 'contactid')).',';
					}
				}
				$entity->set('contact_id', trim($contactIds, ','));
				$entityCache->cache[$entityId] = $entity;
			}

			$this->mailPreparationStep = 'recipient_templates';
			$et = new VTEmailRecipientsTemplate($this->recepient);
			$toEmail = $et->render($entityCache, $entityId);
			$this->mailPreparationRecipients['TO'] = $toEmail;

			$ecct = new VTEmailRecipientsTemplate($this->emailcc);
			$ccEmail = $ecct->render($entityCache, $entityId);
			$this->mailPreparationRecipients['CC'] = $ccEmail;

			$ebcct = new VTEmailRecipientsTemplate($this->emailbcc);
			$bccEmail = $ebcct->render($entityCache, $entityId);
			$this->mailPreparationRecipients['BCC'] = $bccEmail;

			if(strlen(trim($toEmail, " \t\n,")) == 0 && strlen(trim($ccEmail, " \t\n,")) == 0 && strlen(trim($bccEmail, " \t\n,")) == 0) {
				$this->mailPreparationFailureReason = 'Workflow recipient templates resolved to no To, CC or BCC address';
                $utils->revertUser();
				return false;
			}

			$taskContents['toEmail'] = $toEmail;
			$taskContents['ccEmail'] = $ccEmail;
			$taskContents['bccEmail'] = $bccEmail;

			$this->mailPreparationStep = 'subject_template';
			$st = new VTSimpleTemplate($this->subject);
			$taskContents['subject'] = decode_html($st->render($entityCache, $entityId));
			$this->mailPreparationSubject = $taskContents['subject'];

			$this->mailPreparationStep = 'body_template';
			$ct = new VTSimpleTemplate($this->content);
			$taskContents['content'] = $ct->render($entityCache, $entityId);
			$this->mailPreparationStep = 'conditional_body_blocks';
			$taskContents['content'] = Vtiger_Functions::getMergedDescriptionBlocks($taskContents['content']);
			$this->contents = $taskContents;
            $utils->revertUser();
		}
		if(is_array($this->contents)) {
			$this->contents = json_encode($this->contents);
		}
		return $this->contents;
	}
}
?>
