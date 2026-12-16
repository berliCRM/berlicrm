<?php
/*+***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 *************************************************************************************/

class Settings_Vtiger_OutgoingServer_Model extends Settings_Vtiger_Systems_Model {
    
    private $defaultLoaded = false;


    public function getSubject() {
        return getTranslatedString('LBL_CONFIRM_SUBJECT','Vtiger');
    }
    
    public function getBody() {
        $currentUser = Users_Record_Model::getCurrentUserModel();
        return getTranslatedString('LBL_CONFIRM_BODY','Vtiger');
    }
    
    public function loadDefaultValues() {
        $defaultOutgoingServerDetails = VtigerConfig::getOD('DEFAULT_OUTGOING_SERVER_DETAILS');
        foreach ($defaultOutgoingServerDetails as $key=>$value){
            $this->set($key,$value);
        }
        $this->defaultLoaded = true;
    }
	
	/**
	 * Function to get CompanyDetails Menu item
	 * @return menu item Model
	 */
	public function getMenuItem() {
		$menuItem = Settings_Vtiger_MenuItem_Model::getInstance('LBL_MAIL_SERVER_SETTINGS');
		return $menuItem;
	}
    
	public function getEditViewUrl() {
		$menuItem = $this->getMenuItem();
		return '?module=Vtiger&parent=Settings&view=OutgoingServerEdit&block='.$menuItem->get('blockid').'&fieldid='.$menuItem->get('fieldid');
	}
	
	public function getDetailViewUrl() {
		$menuItem = $this->getMenuItem();
		return '?module=Vtiger&parent=Settings&view=OutgoingServerDetail&block='.$menuItem->get('blockid').'&fieldid='.$menuItem->get('fieldid');
	}
	
    public function isDefaultSettingLoaded() {
        return $this->defaultLoaded;
    }
    
    public function save(?array $oauth = null) {
        vimport('~~/modules/Emails/mail.php');
        require_once 'modules/Settings/Vtiger/models/ConfigoAuth.php';
        $oauth ??= Settings_Vtiger_oAuth::getInstance()->getData();
        $settings = $this->getData();
        $user = Users_Record_Model::getCurrentUserModel();
        $recipient = getUserEmailId('id', $user->getId());

        if (!$this->isDefaultSettingLoaded()) {
            require_once 'vtlib/Vtiger/Mailer.php';
            if (!$recipient || empty($settings['server'])) {
                throw new DomainException('LBL_SMTP_TEST_CONFIGURATION');
            }
            $mailer = new Vtiger_Mailer($settings, $oauth);
            if (!$mailer->From) {
                $mailer->setFrom($recipient);
            }
            $mailer->Subject = $this->getSubject();
            $mailer->msgHTML(getMergedDescription($this->getBody(), $user->getId(), 'Users'));
            if (!$mailer->addAddress($recipient) || !$mailer->send(true)) {
                throw new DomainException('LBL_SMTP_TEST_FAILED');
            }
        }

        $db = PearDatabase::getInstance();
        $db->startTransaction();
        try {
            $id = parent::save();
            Settings_Vtiger_oAuth::getInstance()->saveValues($oauth);
            if ($db->hasFailedTransaction()) {
                throw new RuntimeException('Unable to save outgoing mail settings');
            }
        } catch (Throwable $error) {
            $db->database->FailTrans();
            $db->completeTransaction();
            throw $error;
        }
        if (!$db->database->CompleteTrans()) {
            throw new RuntimeException('Unable to commit outgoing mail settings');
        }
        return $id;
    }
}
