<?php

/* +***********************************************************************************
 * The contents of this file are subject to the vtiger CRM Public License Version 1.0
 * ("License"); You may not use this file except in compliance with the License
 * The Original Code is:  vtiger CRM Open Source
 * The Initial Developer of the Original Code is vtiger.
 * Portions created by vtiger are Copyright (C) vtiger.
 * All Rights Reserved.
 * *********************************************************************************** */
vimport('~~modules/Users/DefaultDataPopulator.php');
vimport('~~include/PopulateComboValues.php');
require_once('includes/main/WebUI.php');
require_once('include/utils/utils.php');
require_once('include/utils/VersionUtils.php');
require_once('modules/com_vtiger_workflow/VTTaskManager.inc');
require_once('modules/com_vtiger_workflow/tasks/VTEmailTask.inc');

/**
 * Initializes CRM schema, defaults, integrations and supplemental workflow-mail audit tables.
 *
 * @package berliCRM.Install
 */
class Install_InitSchema_Model
{
    /**
     * Stores the release installed by this source tree.
     *
     * The row is created as well as updated because older or interrupted
     * installations can have an empty vtiger_version table.
     */
    private static function setCurrentVersionTag()
    {
        global $adb;

        require 'vtigerversion.php';
        BerliCRM_Version_Utils::setInstalledTag($adb, $current_release_tag, $vtiger_current_version);
    }

    /**
     * Function starts applying schema changes
     */
    public static function initialize()
    {
        global $adb;
        $path = Install_Utils_Model::INSTALL_LOG;
        file_put_contents($path, "[".date('Y-m-d h:i:s')."] ".__FILE__." ".__LINE__." Init DB from Session vars\n", FILE_APPEND);
        $adb = PearDatabase::getInstance();
        $configParams = $_SESSION['config_file_info'];
        $adb->resetSettings($configParams['db_type'], $configParams['db_hostname'], $configParams['db_name'], $configParams['db_username'], $configParams['db_password']);
        $adb->query('SET NAMES utf8');

        file_put_contents($path, "[".date('Y-m-d h:i:s')."] ".__FILE__." ".__LINE__." Set MultiQuery Mode (requires mysqli) and import SQL dump\n", FILE_APPEND);
        $schema = file_get_contents('schema/DatabaseSchema.sql');
        $delimiter = ';';
        $queries = preg_split('/' . $delimiter . '\s*(\n|$)/', $schema);
        foreach ($queries as $query) {
            $query = trim($query);
            if (!empty($query)) {
                $adb->pquery($query);
            }
        }
        if ($adb->database->_failedQuery) {
            return $adb->database->_failedQuery;
        } else {
            self::setCurrentVersionTag();
        }

        self::createCurrency();

        return true;
    }

    /**
     * Function upgrades the schema with changes post 540 version
     */
    public static function upgrade()
    {
        $migrateVersions = Migration_Module_Model::getInstance('')->getAllowedMigrationVersions();

        define('VTIGER_UPGRADE', true);
        $oldVersion = null;
        foreach ($migrateVersions as $migrateVersion) {
            foreach ($migrateVersion as $newVersion => $versionLabel) {
                // Not ready?
                if ($oldVersion == null) {
                    $oldVersion = $newVersion;
                    break;
                }
                $oldVersion = str_replace(array('.', ' '), '', $oldVersion);
                $newVersion = str_replace(array('.', ' '), '', $newVersion);
                $filename =  "modules/Migration/schema/".$oldVersion."_to_".$newVersion.".php";
                if (is_file($filename)) {
                    include($filename);
                }
                $oldVersion = $newVersion;
            }
        }

        //crm-now: modifications during install
        self::setCRMNOWmodifications();
    }

    //get currency from installation
    public static function createCurrency()
    {
        global $adb;
        $query = 'SELECT * FROM `vtiger_currencies` WHERE `currency_name` = ?;';
        $res = $adb->pquery($query, array($_SESSION['config_file_info']['currency_name']));

        if ($res && $adb->num_rows($res) > 0) {
            $row = $adb->getNextRow($res, false);
            $query = 'UPDATE vtiger_currency_info SET currency_name = ?, currency_code = ?, currency_symbol = ? WHERE id = ?';
            $params = array($row['currency_name'], $row['currency_code'], $row['currency_symbol'], '1');
            $adb->pquery($query, $params);
        }
    }

    public static function createUser()
    {
        global $adb;
        $path = Install_Utils_Model::INSTALL_LOG;
        file_put_contents($path, "[".date('Y-m-d h:i:s')."] ".__FILE__." ".__LINE__." Get AdoDB instance and new Users object\n", FILE_APPEND);
        $adb = PearDatabase::getInstance();

        $adminPassword = $_SESSION['config_file_info']['password'];
        $userDateFormat = $_SESSION['config_file_info']['dateformat'];
        $userTimeZone = $_SESSION['config_file_info']['timezone'];
        //Fix for http://trac.vtiger.com/cgi-bin/trac.cgi/ticket/7974
        $userFirstName = $_SESSION['config_file_info']['firstname'];
        $userLastName = $_SESSION['config_file_info']['lastname'];
        $userLanguage = $_SESSION['config_file_info']['default_language'];
        // create default admin user
        $user = CRMEntity::getInstance('Users');
        //Fix for http://trac.vtiger.com/cgi-bin/trac.cgi/ticket/7974
        $user->column_fields["first_name"] = $userFirstName;
        $user->column_fields["last_name"] = $userLastName;
        //Ends
        $user->column_fields["user_name"] = 'admin';
        $user->column_fields["status"] = 'Active';
        $user->column_fields["is_admin"] = 'on';
        $user->column_fields["user_password"] = $adminPassword;
        $user->column_fields["time_zone"] = $userTimeZone;
        $user->column_fields["language"] = $userLanguage;
        $user->column_fields["holidays"] = 'de,en_uk,fr,it,us,';
        $user->column_fields["workdays"] = '0,1,2,3,4,5,6,';
        $user->column_fields["weekstart"] = '1';
        $user->column_fields["namedays"] = '';
        $user->column_fields["currency_id"] = 1;
        $user->column_fields["reminder_interval"] = '30 Minutes';
        $user->column_fields["reminder_next_time"] = date('Y-m-d H:i');
        $user->column_fields["date_format"] = $userDateFormat;
        $user->column_fields["hour_format"] = '24';
        $user->column_fields["start_hour"] = '08:00';
        $user->column_fields["end_hour"] = '23:00';
        $user->column_fields["imagename"] = '';
        $user->column_fields["internal_mailer"] = '1';
        $user->column_fields["activity_view"] = 'This Week';
        $user->column_fields["lead_view"] = 'Today';
        $user->column_fields["dayoftheweek"] = 'Monday';
        $user->column_fields["currency_decimal_separator"] = ',';
        $user->column_fields["currency_grouping_separator"] = '.';
        $user->column_fields["callduration"] = '30';
        $user->column_fields["othereventduration"] = '30';
        $user->column_fields["currency_symbol_placement"] = '1.0$';
        $user->column_fields["currency_decimal_separator"] = ',';
        $user->column_fields["currency_grouping_pattern"] = '123456789';
        $user->column_fields["no_of_currency_decimals"] = '2';
        $user->column_fields["lead_view"] = 'Last Week';
        $user->column_fields["defaulteventstatus"] = 'Planned';
        $user->column_fields["defaultactivitytype"] = 'Call';

        $adminEmail = (!empty($_SESSION['config_file_info']['admin_email'])) ? $_SESSION['config_file_info']['admin_email'] : 'admin@berlicrm.de';
        $user->column_fields["email1"] = $adminEmail;
        $user->column_fields["roleid"] = 'H2';

        file_put_contents($path, "[".date('Y-m-d h:i:s')."] ".__FILE__." ".__LINE__." Save User\n", FILE_APPEND);
        $user->save("Users");
        $adminUserId = 1;

        //create new profile
        file_put_contents($path, "[".date('Y-m-d h:i:s')."] ".__FILE__." ".__LINE__." starting to add new profile\n", FILE_APPEND);

        try {
            self::createProfileAndRole();
            $user->column_fields["roleid"] = 'H6';
            $user->mode = 'edit';
            $user->save("Users");
        } catch (Exception $e) {
            file_put_contents($path, "[".date('Y-m-d h:i:s')."] ".__FILE__." ".__LINE__." Fehler: ".$e->getMessage(), FILE_APPEND);
        }

        file_put_contents($path, "[".date('Y-m-d h:i:s')."] ".__FILE__." ".__LINE__." Update User ID\n", FILE_APPEND);
        //due to late user entry the groups already exist, so cheat admin to id 1
        $adb->pquery("UPDATE vtiger_users SET id = ? WHERE id = ?;", array($adminUserId, $user->id));

        //Creating the flat files for admin user
        file_put_contents($path, "[".date('Y-m-d h:i:s')."] ".__FILE__." ".__LINE__." Create Privilege file\n", FILE_APPEND);
        createUserPrivilegesfile($adminUserId);
        file_put_contents($path, "[".date('Y-m-d h:i:s')."] ".__FILE__." ".__LINE__." Create Sharing file\n", FILE_APPEND);
        createUserSharingPrivilegesfile($adminUserId);
        return true;
    }

    public static function createNonAdminUser()
    {
        global $adb;
        $path = Install_Utils_Model::INSTALL_LOG;
        file_put_contents($path, "[".date('Y-m-d h:i:s')."] ".__FILE__." ".__LINE__." Get AdoDB instance and new Users object\n", FILE_APPEND);
        $adb = PearDatabase::getInstance();

        $adminPassword = $_SESSION['config_file_info']['password'];
        $userDateFormat = $_SESSION['config_file_info']['dateformat'];
        $userTimeZone = $_SESSION['config_file_info']['timezone'];
        $manangerlastname = $_SESSION['config_file_info']['managerfirstname'];
        //$selectCurrency = $_SESSION['selectedCurrency'];
        //Fix for http://trac.vtiger.com/cgi-bin/trac.cgi/ticket/7974
        $userFirstName = $_SESSION['config_file_info']['managerfirstname'];
        $userLastName = $_SESSION['config_file_info']['managerlastname'];
        $userLanguage = $_SESSION['config_file_info']['default_language'];
        // create default admin user
        $user = CRMEntity::getInstance('Users');
        //Fix for http://trac.vtiger.com/cgi-bin/trac.cgi/ticket/7974
        $user->column_fields["first_name"] = $userFirstName;
        $user->column_fields["last_name"] = $userLastName;
        //Ends
        $user->column_fields["user_name"] = $manangerlastname;
        $user->column_fields["status"] = 'Active';
        $user->column_fields["is_admin"] = 'off';
        $user->column_fields["user_password"] = $adminPassword;
        $user->column_fields["time_zone"] = $userTimeZone;
        $user->column_fields["language"] = $userLanguage;
        $user->column_fields["holidays"] = 'de,en_uk,fr,it,us,';
        $user->column_fields["workdays"] = '0,1,2,3,4,5,6,';
        $user->column_fields["weekstart"] = '1';
        $user->column_fields["namedays"] = '';
        $user->column_fields["currency_id"] = 1;
        $user->column_fields["reminder_interval"] = '30 Minutes';
        $user->column_fields["reminder_next_time"] = date('Y-m-d H:i');
        $user->column_fields["date_format"] = $userDateFormat;
        $user->column_fields["hour_format"] = '24';
        $user->column_fields["start_hour"] = '08:00';
        $user->column_fields["end_hour"] = '23:00';
        $user->column_fields["imagename"] = '';
        $user->column_fields["internal_mailer"] = '1';
        $user->column_fields["activity_view"] = 'This Week';
        $user->column_fields["lead_view"] = 'Today';
        $user->column_fields["dayoftheweek"] = 'Monday';
        $user->column_fields["currency_decimal_separator"] = ',';
        $user->column_fields["currency_grouping_separator"] = '.';
        $user->column_fields["callduration"] = '30';
        $user->column_fields["othereventduration"] = '30';
        $user->column_fields["currency_symbol_placement"] = '1.0$';
        $user->column_fields["currency_decimal_separator"] = ',';
        $user->column_fields["currency_grouping_pattern"] = '123456789';
        $user->column_fields["no_of_currency_decimals"] = '2';
        $user->column_fields["lead_view"] = 'Last Week';
        $user->column_fields["defaulteventstatus"] = 'Planned';
        $user->column_fields["defaultactivitytype"] = 'Call';


        $adminEmail = (!empty($_SESSION['config_file_info']['admin_email'])) ? $_SESSION['config_file_info']['admin_email'] : 'admin@berlicrm.de';
        $user->column_fields["email1"] = $adminEmail;
        $user->column_fields["roleid"] = 'H2';

        file_put_contents($path, "[".date('Y-m-d h:i:s')."] ".__FILE__." ".__LINE__." Save User\n", FILE_APPEND);
        $user->save("Users");
        $adminUserId = 1;

        file_put_contents($path, "[".date('Y-m-d h:i:s')."] ".__FILE__." ".__LINE__." Update User ID\n", FILE_APPEND);

        //Creating the flat files for admin user
        file_put_contents($path, "[".date('Y-m-d h:i:s')."] ".__FILE__." ".__LINE__." Create Privilege file\n", FILE_APPEND);
        createUserPrivilegesfile($adminUserId);
        file_put_contents($path, "[".date('Y-m-d h:i:s')."] ".__FILE__." ".__LINE__." Create Sharing file\n", FILE_APPEND);
        createUserSharingPrivilegesfile($adminUserId);

        return true;
    }

    /**
     * Function add necessary schema for event handlers and workflows, also add defaul workflows
     */
    public static function installDefaultEventsAndWorkflows()
    {
        global $adb;
        $adb = PearDatabase::getInstance();

        // Register All the Events
        self::registerEvents($adb);

        // Register All the Entity Methods
        self::registerEntityMethods($adb);

        // Populate Default Workflows
        self::populateDefaultWorkflows($adb);

        // Populate Links
        self::populateLinks();

        // Set Help Information for Fields
        self::setFieldHelpInfo();

        // Register Cron Jobs
        self::registerCronTasks();
    }

    /**
     *  Register all the Cron Tasks
     */
    public static function registerCronTasks()
    {
        vimport('~~vtlib/Vtiger/Cron.php');
        Vtiger_Cron::register('Workflow', 'cron/modules/com_vtiger_workflow/com_vtiger_workflow.service', 900, 'com_vtiger_workflow', 1, 1, 'LBL_WORKFLOW_DES');
        Vtiger_Cron::register('RecurringInvoice', 'cron/modules/SalesOrder/RecurringInvoice.service', 86400, 'SalesOrder', 1, 2, 'LBL_REC_INVOICE_DES');
        Vtiger_Cron::register('SendReminder', 'cron/SendReminder.service', 900, 'Calendar', 1, 3, 'LBL_SENDREMINDER_DES');
        Vtiger_Cron::register('ScheduleReports', 'cron/modules/Reports/ScheduleReports.service', 900, 'Reports', 1, 4, 'LBL_REPORT_DES');
        Vtiger_Cron::register('MailScanner', 'cron/MailScanner.service', 900, 'Settings', 1, 5, 'LBL_MAILSCANNER_DES');
    }

    /**
     * Function registers all the event handlers
     */
    public static function registerEvents($adb)
    {
        vimport('~~include/events/include.inc');
        $em = new VTEventsManager($adb);

        // Registering event for Recurring Invoices
        $em->registerHandler('vtiger.entity.aftersave', 'modules/SalesOrder/RecurringInvoiceHandler.php', 'RecurringInvoiceHandler');

        //Registering Entity Delta handler for before save and after save events of the record to track the field value changes
        $em->registerHandler('vtiger.entity.beforesave', 'data/VTEntityDelta.php', 'VTEntityDelta');
        $em->registerHandler('vtiger.entity.aftersave', 'data/VTEntityDelta.php', 'VTEntityDelta');

        // Workflow manager
        $dependentEventHandlers = array('VTEntityDelta');
        $dependentEventHandlersJson = json_encode($dependentEventHandlers);
        $em->registerHandler(
            'vtiger.entity.aftersave',
            'modules/com_vtiger_workflow/VTEventHandler.inc',
            'VTWorkflowEventHandler',
            '',
            $dependentEventHandlersJson
        );

        //Registering events for On modify
        $em->registerHandler('vtiger.entity.afterrestore', 'modules/com_vtiger_workflow/VTEventHandler.inc', 'VTWorkflowEventHandler');

        // Registering event for HelpDesk - To reset from_portal value
        $em->registerHandler('vtiger.entity.aftersave.final', 'modules/HelpDesk/HelpDeskHandler.php', 'HelpDeskHandler');
    }

    /**
     * Function registers all the work flow custom entity methods
     * @param <PearDatabase> $adb
     */
    public static function registerEntityMethods($adb)
    {
        vimport("~~modules/com_vtiger_workflow/include.inc");
        vimport("~~modules/com_vtiger_workflow/tasks/VTEntityMethodTask.inc");
        vimport("~~modules/com_vtiger_workflow/VTEntityMethodManager.inc");
        $emm = new VTEntityMethodManager($adb);

        // Registering method for Updating Inventory Stock
        $emm->addEntityMethod("SalesOrder", "UpdateInventory", "include/InventoryHandler.php", "handleInventoryProductRel");//Adding EntityMethod for Updating Products data after creating SalesOrder
        $emm->addEntityMethod("Invoice", "UpdateInventory", "include/InventoryHandler.php", "handleInventoryProductRel");//Adding EntityMethod for Updating Products data after creating Invoice

        // Register Entity Method for Customer Portal Login details email notification task
        $emm->addEntityMethod("Contacts", "SendPortalLoginDetails", "modules/Contacts/ContactsHandler.php", "Contacts_sendCustomerPortalLoginDetails");

        // Register Entity Method for Email notification on ticket creation from Customer portal
        $emm->addEntityMethod("HelpDesk", "NotifyOnPortalTicketCreation", "modules/HelpDesk/HelpDeskHandler.php", "HelpDesk_nofifyOnPortalTicketCreation");

        // Register Entity Method for Email notification on ticket comment from Customer portal
        $emm->addEntityMethod("HelpDesk", "NotifyOnPortalTicketComment", "modules/HelpDesk/HelpDeskHandler.php", "HelpDesk_notifyOnPortalTicketComment");

        // Register Entity Method for Email notification to Record Owner on ticket change, which is not from Customer portal
        $emm->addEntityMethod("HelpDesk", "NotifyOwnerOnTicketChange", "modules/HelpDesk/HelpDeskHandler.php", "HelpDesk_notifyOwnerOnTicketChange");

        // Register Entity Method for Email notification to Related Customer on ticket change, which is not from Customer portal
        $emm->addEntityMethod("HelpDesk", "NotifyParentOnTicketChange", "modules/HelpDesk/HelpDeskHandler.php", "HelpDesk_notifyParentOnTicketChange");
    }

    /**
     * Function adds default system workflows
     * @param <PearDatabase> $adb
     */
    public static function populateDefaultWorkflows($adb)
    {
        vimport("~~modules/com_vtiger_workflow/include.inc");
        vimport("~~modules/com_vtiger_workflow/tasks/VTEntityMethodTask.inc");
        vimport("~~modules/com_vtiger_workflow/VTEntityMethodManager.inc");
        vimport("~~modules/com_vtiger_workflow/VTTaskManager.inc");

        // register the workflow tasks
        $taskTypes = array();
        $defaultModules = array('include' => array(), 'exclude' => array());
        $createToDoModules = array('include' => array("Leads","Accounts","Potentials","Contacts","HelpDesk","Campaigns","Quotes","PurchaseOrder","SalesOrder","Invoice"), 'exclude' => array("Calendar", "FAQ", "Events"));
        $createEventModules = array('include' => array("Leads","Accounts","Potentials","Contacts","HelpDesk","Campaigns"), 'exclude' => array("Calendar", "FAQ", "Events"));

        $taskTypes[] = array("name" => "VTEmailTask", "label" => "Send Mail", "classname" => "VTEmailTask", "classpath" => "modules/com_vtiger_workflow/tasks/VTEmailTask.inc", "templatepath" => "com_vtiger_workflow/taskforms/VTEmailTask.tpl", "modules" => $defaultModules, "sourcemodule" => '');
        $taskTypes[] = array("name" => "VTEntityMethodTask", "label" => "Invoke Custom Function", "classname" => "VTEntityMethodTask", "classpath" => "modules/com_vtiger_workflow/tasks/VTEntityMethodTask.inc", "templatepath" => "com_vtiger_workflow/taskforms/VTEntityMethodTask.tpl", "modules" => $defaultModules, "sourcemodule" => '');
        $taskTypes[] = array("name" => "VTCreateTodoTask", "label" => "Create Todo", "classname" => "VTCreateTodoTask", "classpath" => "modules/com_vtiger_workflow/tasks/VTCreateTodoTask.inc", "templatepath" => "com_vtiger_workflow/taskforms/VTCreateTodoTask.tpl", "modules" => $createToDoModules, "sourcemodule" => '');
        $taskTypes[] = array("name" => "VTCreateEventTask", "label" => "Create Event", "classname" => "VTCreateEventTask", "classpath" => "modules/com_vtiger_workflow/tasks/VTCreateEventTask.inc", "templatepath" => "com_vtiger_workflow/taskforms/VTCreateEventTask.tpl", "modules" => $createEventModules, "sourcemodule" => '');
        $taskTypes[] = array("name" => "VTUpdateFieldsTask", "label" => "Update Fields", "classname" => "VTUpdateFieldsTask", "classpath" => "modules/com_vtiger_workflow/tasks/VTUpdateFieldsTask.inc", "templatepath" => "com_vtiger_workflow/taskforms/VTUpdateFieldsTask.tpl", "modules" => $defaultModules, "sourcemodule" => '');
        $taskTypes[] = array("name" => "VTCreateEntityTask", "label" => "Create Entity", "classname" => "VTCreateEntityTask", "classpath" => "modules/com_vtiger_workflow/tasks/VTCreateEntityTask.inc", "templatepath" => "com_vtiger_workflow/taskforms/VTCreateEntityTask.tpl", "modules" => $defaultModules, "sourcemodule" => '');
        $taskTypes[] = array("name" => "VTSMSTask", "label" => "SMS Task", "classname" => "VTSMSTask", "classpath" => "modules/com_vtiger_workflow/tasks/VTSMSTask.inc", "templatepath" => "com_vtiger_workflow/taskforms/VTSMSTask.tpl", "modules" => $defaultModules, "sourcemodule" => 'SMSNotifier');

        foreach ($taskTypes as $taskType) {
            VTTaskType::registerTaskType($taskType);
        }

        // Creating Workflow for Updating Inventory Stock for Invoice
        $vtWorkFlow = new VTWorkflowManager($adb);
        $invWorkFlow = $vtWorkFlow->newWorkFlow("Invoice");
        $invWorkFlow->test = '[{"fieldname":"subject","operation":"does not contain","value":"`!`"}]';
        $invWorkFlow->description = "LBL_INVENTORY_UPDATE";
        $invWorkFlow->defaultworkflow = 1;
        $vtWorkFlow->save($invWorkFlow);

        $tm = new VTTaskManager($adb);
        $task = $tm->createTask('VTEntityMethodTask', $invWorkFlow->id);
        $task->active = true;
        $task->methodName = "UpdateInventory";
        $tm->saveTask($task);

        // Creating Workflow for Accounts when Notifyowner is true
        $vtaWorkFlow = new VTWorkflowManager($adb);
        $accWorkFlow = $vtaWorkFlow->newWorkFlow("Accounts");
        $accWorkFlow->test = '[{"fieldname":"notify_owner","operation":"is","value":"true:boolean"}]';
        $accWorkFlow->description = "LBL_SEND_OWNER_EMAIL";
        $accWorkFlow->executionCondition = 2;
        $accWorkFlow->defaultworkflow = 1;
        $vtaWorkFlow->save($accWorkFlow);
        $id1 = $accWorkFlow->id;

        $tm = new VTTaskManager($adb);
        $task = $tm->createTask('VTEmailTask', $accWorkFlow->id);
        $task->active = true;
        $task->methodName = "NotifyOwner";
        $task->recepient = "\$(assigned_user_id : (Users) email1)";
        $task->subject = "Regarding Account Creation";
        $task->content = "An Account has been assigned to you on the CRM<br>Details of account are:<br><br>".
            "Account Id: ".'<b>$account_no</b><br>'."Account Name: ".'<b>$accountname</b><br>'."Rating: ".'<b>$rating</b><br>'.
            "Industry: ".'<b>$industry</b><br>'."Account Type: ".'<b>$accounttype</b><br>'.
            "Description:".'<b>$description</b><br><br><br>'."Thank You";
        $task->summary = "An account has been created ";
        $tm->saveTask($task);
        $adb->pquery("update com_vtiger_workflows set defaultworkflow=? where workflow_id=?", array(1,$id1));

        // Creating Workflow for Contacts when Notifyowner is true

        $vtcWorkFlow = new VTWorkflowManager($adb);
        $conWorkFlow = 	$vtcWorkFlow->newWorkFlow("Contacts");
        $conWorkFlow->summary = "A contact has been created ";
        $conWorkFlow->executionCondition = 2;
        $conWorkFlow->test = '[{"fieldname":"notify_owner","operation":"is","value":"true:boolean"}]';
        $conWorkFlow->description = "LBL_SEND_OWNER_EMAIL";
        $conWorkFlow->defaultworkflow = 1;
        $vtcWorkFlow->save($conWorkFlow);
        $id1 = $conWorkFlow->id;
        $tm = new VTTaskManager($adb);
        $task = $tm->createTask('VTEmailTask', $conWorkFlow->id);
        $task->active = true;
        $task->methodName = "NotifyOwner";
        $task->recepient = "\$(assigned_user_id : (Users) email1)";
        $task->subject = "Regarding Contact Creation";
        $task->content = "A Contact has been assigned to you on the CRM<br>Details of Contact are :<br><br>".
            "Contact Id:".'<b>$contact_no</b><br>'."LastName:".'<b>$lastname</b><br>'."FirstName:".'<b>$firstname</b><br>'.
            "Lead Source:".'<b>$leadsource</b><br>'.
            "Department:".'<b>$department</b><br>'.
            "Description:".'<b>$description</b><br><br><br>'."Thank You<br>Admin";
        $task->summary = "A contact has been created ";
        $tm->saveTask($task);
        $adb->pquery("update com_vtiger_workflows set defaultworkflow=? where workflow_id=?", array(1,$id1));


        // Creating Workflow for Contacts when PortalUser is true

        $vtcWorkFlow = new VTWorkflowManager($adb);
        $conpuWorkFlow = $vtcWorkFlow->newWorkFlow("Contacts");
        $conpuWorkFlow->test = '[{"fieldname":"portal","operation":"is","value":"true:boolean"}]';
        $conpuWorkFlow->description = "LBL_SEND_PORTAL_EMAIL";
        $conpuWorkFlow->executionCondition = 2;
        $conpuWorkFlow->defaultworkflow = 1;
        $vtcWorkFlow->save($conpuWorkFlow);
        $id1 = $conpuWorkFlow->id;

        $taskManager = new VTTaskManager($adb);
        $task = $taskManager->createTask('VTEntityMethodTask', $id1);
        $task->active = true;
        $task->summary = 'Email Customer Portal Login Details';
        $task->methodName = "SendPortalLoginDetails";
        $taskManager->saveTask($task);
        // Creating Workflow for Potentials

        $vtcWorkFlow = new VTWorkflowManager($adb);
        $potentialWorkFlow = $vtcWorkFlow->newWorkFlow("Potentials");
        $potentialWorkFlow->description = "LBL_SEND_POTENTIAL_EMAIL";
        $potentialWorkFlow->executionCondition = 1;
        $potentialWorkFlow->defaultworkflow = 1;
        $vtcWorkFlow->save($potentialWorkFlow);
        $id1 = $potentialWorkFlow->id;

        $tm = new VTTaskManager($adb);
        $task = $tm->createTask('VTEmailTask', $potentialWorkFlow->id);

        $task->active = true;
        $task->recepient = "\$(assigned_user_id : (Users) email1)";
        $task->subject = "Regarding Potential Assignment";
        $task->content = "An Potential has been assigned to you on the CRM<br>Details of Potential are :<br><br>".
            "Potential No:".'<b>$potential_no</b><br>'."Potential Name:".'<b>$potentialname</b><br>'.
            "Amount:".'<b>$amount</b><br>'.
            "Expected Close Date:".'<b>$closingdate</b><br>'.
            "Type:".'<b>$opportunity_type</b><br><br><br>'.
            "Description :".'$description<br>'."<br>Thank You<br>Admin";

        $task->summary = "A Potential has been created ";
        $tm->saveTask($task);

        $workflowManager = new VTWorkflowManager($adb);
        $taskManager = new VTTaskManager($adb);

        // Contact workflow on creation/modification
        $contactWorkFlow = $workflowManager->newWorkFlow("Contacts");
        $contactWorkFlow->test = '';
        $contactWorkFlow->description = "LBL_CONT_CRE_OR_MOD";
        $contactWorkFlow->executionCondition = VTWorkflowManager::$ON_EVERY_SAVE;
        $contactWorkFlow->defaultworkflow = 1;
        $workflowManager->save($contactWorkFlow);

        $tm = new VTTaskManager($adb);
        $task = $tm->createTask('VTEmailTask', $contactWorkFlow->id);

        $task->active = true;
        $task->recepient = "\$(assigned_user_id : (Users) email1)";
        $task->subject = "Regarding Contact Assignment";
        $task->content = "A Contact has been assigned to you on the CRM<br>The Details of the Contact are:<br><br>".
            "Contact Id:".'<b>$contact_no</b><br>'."LastName:".'<b>$lastname</b><br>'."FirstName:".'<b>$firstname</b><br>'.
            "Lead Source:".'<b>$leadsource</b><br>'.
            "Department:".'<b>$department</b><br>'.
            "<br>Thank You<br>";

        $task->summary = "A contact has been created ";
        $tm->saveTask($task);
        $adb->pquery("update com_vtiger_workflows set defaultworkflow=? where workflow_id=?", array(1,$id1));

        // Trouble Tickets workflow on creation from Customer Portal
        $helpDeskWorkflow = $workflowManager->newWorkFlow("HelpDesk");
        $helpDeskWorkflow->test = '[{"fieldname":"from_portal","operation":"is","value":"true:boolean"}]';
        $helpDeskWorkflow->description = "LBL_PORTAL_TICKET_CR_EMAIL";
        $helpDeskWorkflow->executionCondition = VTWorkflowManager::$ON_FIRST_SAVE;
        $helpDeskWorkflow->defaultworkflow = 1;
        $workflowManager->save($helpDeskWorkflow);

        $task = $taskManager->createTask('VTEntityMethodTask', $helpDeskWorkflow->id);
        $task->active = true;
        $task->summary = 'Notify Record Owner and the Related Contact when Ticket is created from Portal';
        $task->methodName = "NotifyOnPortalTicketCreation";
        $taskManager->saveTask($task);

        // Trouble Tickets workflow on ticket update from Customer Portal
        $helpDeskWorkflow = $workflowManager->newWorkFlow("HelpDesk");
        $helpDeskWorkflow->test = '[{"fieldname":"from_portal","operation":"is","value":"true:boolean"}]';
        $helpDeskWorkflow->description = "LBL_PORTAL_TICKET_UP_EMAIL";
        $helpDeskWorkflow->executionCondition = VTWorkflowManager::$ON_MODIFY;
        $helpDeskWorkflow->defaultworkflow = 1;
        $workflowManager->save($helpDeskWorkflow);

        $task = $taskManager->createTask('VTEntityMethodTask', $helpDeskWorkflow->id);
        $task->active = true;
        $task->summary = 'Notify Record Owner when Comment is added to a Ticket from Customer Portal';
        $task->methodName = "NotifyOnPortalTicketComment";
        $taskManager->saveTask($task);

        // Trouble Tickets workflow on ticket change, which is not from Customer Portal - Both Record Owner and Related Customer
        $helpDeskWorkflow = $workflowManager->newWorkFlow("HelpDesk");
        $helpDeskWorkflow->test = '[{"fieldname":"from_portal","operation":"is","value":"false:boolean"}]';
        $helpDeskWorkflow->description = "Workflow for Ticket Change, not from the Portal";
        $helpDeskWorkflow->executionCondition = VTWorkflowManager::$ON_EVERY_SAVE;
        $helpDeskWorkflow->defaultworkflow = 1;
        $workflowManager->save($helpDeskWorkflow);

        $task = $taskManager->createTask('VTEntityMethodTask', $helpDeskWorkflow->id);
        $task->active = true;
        $task->summary = 'Notify Record Owner on Ticket Change, which is not done from Portal';
        $task->methodName = "NotifyOwnerOnTicketChange";
        $taskManager->saveTask($task);

        $task = $taskManager->createTask('VTEntityMethodTask', $helpDeskWorkflow->id);
        $task->active = true;
        $task->summary = 'Notify Related Customer on Ticket Change, which is not done from Portal';
        $task->methodName = "NotifyParentOnTicketChange";
        $taskManager->saveTask($task);

        // Events workflow when Send Notification is checked
        $eventsWorkflow = $workflowManager->newWorkFlow("Events");
        $eventsWorkflow->test = '[{"fieldname":"sendnotification","operation":"is","value":"true:boolean"}]';
        $eventsWorkflow->description = "LBL_EVENT_NOTIFY_EMAIL";
        $eventsWorkflow->executionCondition = VTWorkflowManager::$ON_EVERY_SAVE;
        $eventsWorkflow->defaultworkflow = 1;
        $workflowManager->save($eventsWorkflow);

        $task = $taskManager->createTask('VTEmailTask', $eventsWorkflow->id);
        $task->active = true;
        $task->summary = 'Send Notification Email to Record Owner';
        $task->recepient = "\$(assigned_user_id : (Users) email1)";
        $task->subject = "Event :  \$subject";
        $task->content = '$(assigned_user_id : (Users) first_name) $(assigned_user_id : (Users) last_name) ,<br/>'
            .'<b>Activity Notification Details:</b><br/>'
            .'Subject             : $subject<br/>'
            .'Start date and time : $date_start  $time_start ( $(general : (__VtigerMeta__) dbtimezone) ) <br/>'
            .'End date and time   : $due_date  $time_end ( $(general : (__VtigerMeta__) dbtimezone) ) <br/>'
            .'Status              : $eventstatus <br/>'
            .'Priority            : $taskpriority <br/>'
            .'Related To          : $(parent_id : (Leads) lastname) $(parent_id : (Leads) firstname) $(parent_id : (Accounts) accountname) '
            .'$(parent_id : (Potentials) potentialname) $(parent_id : (HelpDesk) ticket_title) <br/>'
            .'Contacts List       : $(contact_id : (Contacts) lastname) $(contact_id : (Contacts) firstname) <br/>'
            .'Location            : $location <br/>'
            .'Description         : $description';
        $taskManager->saveTask($task);

        // Calendar workflow when Send Notification is checked
        $calendarWorkflow = $workflowManager->newWorkFlow("Calendar");
        $calendarWorkflow->test = '[{"fieldname":"sendnotification","operation":"is","value":"true:boolean"}]';
        $calendarWorkflow->description = "LBL_TASK_NOTIFY_EMAIL";
        $calendarWorkflow->executionCondition = VTWorkflowManager::$ON_EVERY_SAVE;
        $calendarWorkflow->defaultworkflow = 1;
        $workflowManager->save($calendarWorkflow);

        $task = $taskManager->createTask('VTEmailTask', $calendarWorkflow->id);
        $task->active = true;
        $task->summary = 'Send Notification Email to Record Owner';
        $task->recepient = "\$(assigned_user_id : (Users) email1)";
        $task->subject = "Task :  \$subject";
        $task->content = '$(assigned_user_id : (Users) first_name) $(assigned_user_id : (Users) last_name) ,<br/>'
            .'<b>Task Notification Details:</b><br/>'
            .'Subject : $subject<br/>'
            .'Start date and time : $date_start  $time_start ( $(general : (__VtigerMeta__) dbtimezone) ) <br/>'
            .'End date and time   : $due_date ( $(general : (__VtigerMeta__) dbtimezone) ) <br/>'
            .'Status              : $taskstatus <br/>'
            .'Priority            : $taskpriority <br/>'
            .'Related To          : $(parent_id : (Leads) lastname) $(parent_id : (Leads) firstname) $(parent_id : (Accounts) accountname) '
            .'$(parent_id         : (Potentials) potentialname) $(parent_id : (HelpDesk) ticket_title) <br/>'
            .'Contacts List       : $(contact_id : (Contacts) lastname) $(contact_id : (Contacts) firstname) <br/>'
            .'Location            : $location <br/>'
            .'Description         : $description';
        $taskManager->saveTask($task);
    }

    /**
     * Function adds default details view links
     */
    public static function populateLinks()
    {
        vimport('~~vtlib/Vtiger/Module.php');

        // Links for Accounts module
        $accountInstance = Vtiger_Module::getInstance('Accounts');
        // Detail View Custom link
        $accountInstance->addLink(
            'DETAILVIEWBASIC',
            'LBL_ADD_NOTE',
            'index.php?module=Documents&action=EditView&return_module=$MODULE$&return_action=DetailView&return_id=$RECORD$&parent_id=$RECORD$',
            'themes/images/bookMark.gif'
        );
        $accountInstance->addLink('DETAILVIEWBASIC', 'LBL_SHOW_ACCOUNT_HIERARCHY', 'index.php?module=Accounts&action=AccountHierarchy&accountid=$RECORD$');

        $leadInstance = Vtiger_Module::getInstance('Leads');
        $leadInstance->addLink(
            'DETAILVIEWBASIC',
            'LBL_ADD_NOTE',
            'index.php?module=Documents&action=EditView&return_module=$MODULE$&return_action=DetailView&return_id=$RECORD$&parent_id=$RECORD$',
            'themes/images/bookMark.gif'
        );
        $leadInstance->addLink(
            'DETAILVIEWBASIC',
            'Export vCard',
            'index.php?module=Leads&action=getvCard&src_module=Leads&src_record=$RECORD$',
            ''
        );

        $contactInstance = Vtiger_Module::getInstance('Contacts');
        $contactInstance->addLink(
            'DETAILVIEWBASIC',
            'LBL_ADD_NOTE',
            'index.php?module=Documents&action=EditView&return_module=$MODULE$&return_action=DetailView&return_id=$RECORD$&parent_id=$RECORD$',
            'themes/images/bookMark.gif'
        );
        $contactInstance->addLink(
            'DETAILVIEWBASIC',
            'Export vCard',
            'index.php?module=Contacts&action=getvCard&src_module=Contacts&src_record=$RECORD$',
            ''
        );
    }

    /**
     * Function add help information on special fields
     */
    public static function setFieldHelpInfo()
    {
        // Added Help Info for Hours and Days fields of HelpDesk module.
        vimport('~~vtlib/Vtiger/Module.php');
        $helpDeskModule = Vtiger_Module::getInstance('HelpDesk');
        $field1 = Vtiger_Field::getInstance('hours', $helpDeskModule);
        $field2 = Vtiger_Field::getInstance('days', $helpDeskModule);

        $field1->setHelpInfo('This gives the estimated hours for the Ticket.'.
            '<br>When the same ticket is added to a Service Contract,'.
            'based on the Tracking Unit of the Service Contract,'.
            'Used units is updated whenever a ticket is Closed.');

        $field2->setHelpInfo('This gives the estimated days for the Ticket.'.
            '<br>When the same ticket is added to a Service Contract,'.
            'based on the Tracking Unit of the Service Contract,'.
            'Used units is updated whenever a ticket is Closed.');

        $usersModuleInstance = Vtiger_Module::getInstance('Users');
        $field1 = Vtiger_Field::getInstance('currency_grouping_pattern', $usersModuleInstance);
        $field2 = Vtiger_Field::getInstance('currency_decimal_separator', $usersModuleInstance);
        $field3 = Vtiger_Field::getInstance('currency_grouping_separator', $usersModuleInstance);
        $field4 = Vtiger_Field::getInstance('currency_symbol_placement', $usersModuleInstance);

        $field1->setHelpInfo("<b>Currency - Digit Grouping Pattern</b> <br/><br/>".
            "This pattern specifies the format in which the currency separator will be placed.");
        $field2->setHelpInfo("<b>Currency - Decimal Separator</b> <br/><br/>".
            "Decimal separator specifies the separator to be used to separate ".
            "the fractional values from the whole number part. <br/>".
            "<b>Eg:</b> <br/>".
            ". => 123.45 <br/>".
            ", => 123,45 <br/>".
            "' => 123'45 <br/>".
            "  => 123 45 <br/>".
            "$ => 123$45 <br/>");
        $field3->setHelpInfo("<b>Currency - Grouping Separator</b> <br/><br/>".
            "Grouping separator specifies the separator to be used to group ".
            "the whole number part into hundreds, thousands etc. <br/>".
            "<b>Eg:</b> <br/>".
            ". => 123.456.789 <br/>".
            ", => 123,456,789 <br/>".
            "' => 123'456'789 <br/>".
            "  => 123 456 789 <br/>".
            "$ => 123$456$789 <br/>");
        $field4->setHelpInfo("<b>Currency - Symbol Placement</b> <br/><br/>".
            "Symbol Placement allows you to configure the position of the ".
            "currency symbol with respect to the currency value.<br/>".
            "<b>Eg:</b> <br/>".
            "$1.0 => $123,456,789.50 <br/>".
            "1.0$ => 123,456,789.50$ <br/>");
    }

    /**
     * Apply CRM customizations and register built-in settings tools after installation.
     *
     * @return bool True after the installation completion marker is written.
     */
    public static function setCRMNOWmodifications()
    {
        global $adb;
        self::registerCreateInvoicePdf();
        require_once 'modules/Settings/Vtiger/models/Backup.php';
        Settings_Vtiger_Backup_Model::install();
        $path = Install_Utils_Model::INSTALL_LOG;
        file_put_contents($path, "[".date('Y-m-d h:i:s')."] Include Webservice Utils, get AdoDB instance\n", FILE_APPEND);
        vimport('~~include/Webservices/Utils.php');
        $adb = PearDatabase::getInstance();

        //set tag
        require_once dirname(__DIR__, 3) . '/include/utils/HelpDeskEmailTemplate.php';
        BerliCRM_HelpDesk_Email_Template::ensure($adb, dirname(__DIR__, 3));
        file_put_contents($path, "[".date('Y-m-d h:i:s')."] Update version table\n", FILE_APPEND);
        self::setCurrentVersionTag();

        //crm-now: new settings menu for PDF templates
        file_put_contents($path, "[".date('Y-m-d h:i:s')."] Update vtiger_field to add PDF Templates entry\n", FILE_APPEND);
        $ID = $adb->getUniqueID('vtiger_settings_field');
        $params = array($ID, '3', 'LBL_PDF_TEMPLATES', '', 'LBL_PDF_TEMPLATE_DESCRIPTION', 'index.php?parent=Settings&module=Vtiger&view=listpdftexttemplates', '3', '0', '0');
        $adb->pquery("INSERT INTO `vtiger_settings_field` (`fieldid` ,`blockid` ,`name` ,`iconpath` ,`description` ,`linkto` ,`sequence` ,`active`, `pinned`)
		VALUES (".generateQuestionMarks($params).")", $params);

        //crm-now: add all modules to tracking (this was done in migration script)
        file_put_contents($path, "[".date('Y-m-d h:i:s')."] Update Modtracker tracked modules\n", FILE_APPEND);
        if (file_exists('modules/ModTracker/ModTrackerUtils.php')) {
            require_once 'modules/ModTracker/ModTrackerUtils.php';
            $modules = $adb->pquery('SELECT * FROM vtiger_tab WHERE isentitytype = ?;', array(1));
            $rows = $adb->num_rows($modules);
            for ($i = 0; $i < $rows; $i++) {
                $tabid = $adb->query_result($modules, $i, 'tabid');
                $module = $adb->query_result($modules, $i, 'name');
                file_put_contents($path, "[".date('Y-m-d h:i:s')."] Track $module\n", FILE_APPEND);
                ModTrackerUtils::modTrac_changeModuleVisibility($tabid, 'module_enable');
            }
        }

        // set default language specifics
        if ($_SESSION['config_file_info']['default_language'] == "de_de") {

            // german defaults for new users
            $adb->query("UPDATE vtiger_field SET defaultvalue = 'This Week' WHERE tablename = 'vtiger_users' AND columnname = 'activity_view'");
            $adb->query("UPDATE vtiger_field SET defaultvalue = 'Last Week' WHERE tablename = 'vtiger_users' AND columnname = 'lead_view'");
            $adb->query("UPDATE vtiger_field SET defaultvalue = '24' WHERE tablename = 'vtiger_users' AND columnname = 'hour_format'");
            $adb->query("UPDATE vtiger_field SET defaultvalue = '08:00' WHERE tablename = 'vtiger_users' AND columnname = 'start_hour'");
            $adb->query("UPDATE vtiger_field SET defaultvalue = 'Europe/Amsterdam' WHERE tablename = 'vtiger_users' AND columnname = 'time_zone'");
            $adb->query("UPDATE vtiger_field SET defaultvalue = '123456789' WHERE tablename = 'vtiger_users' AND columnname = 'currency_grouping_pattern'");
            $adb->query("UPDATE vtiger_field SET defaultvalue = ',' WHERE tablename = 'vtiger_users' AND columnname = 'currency_decimal_separator'");
            $adb->query("UPDATE vtiger_field SET defaultvalue = '.' WHERE tablename = 'vtiger_users' AND columnname = 'currency_grouping_separator'");
            $adb->query("UPDATE vtiger_field SET defaultvalue = '1.0$' WHERE tablename = 'vtiger_users' AND columnname = 'currency_symbol_placement'");
            $adb->query("UPDATE vtiger_field SET defaultvalue = '30 Minutes' WHERE tablename = 'vtiger_users' AND columnname = 'reminder_interval'");
            $adb->query("UPDATE vtiger_field SET defaultvalue = 'Monday' WHERE tablename = 'vtiger_users' AND columnname = 'dayoftheweek'");
            $adb->query("UPDATE vtiger_field SET defaultvalue = '30' WHERE tablename = 'vtiger_users' AND columnname = 'callduration'");
            $adb->query("UPDATE vtiger_field SET defaultvalue = '30' WHERE tablename = 'vtiger_users' AND columnname = 'othereventduration'");
            $adb->query("UPDATE vtiger_field SET defaultvalue = 'Planned' WHERE tablename = 'vtiger_users' AND columnname = 'defaulteventstatus'");
            $adb->query("UPDATE vtiger_field SET defaultvalue = 'Call' WHERE tablename = 'vtiger_users' AND columnname = 'defaultactivitytype'");
        }

        //save language after package is installed
        $query = 'SELECT * FROM vtiger_users;';
        $res = $adb->pquery($query, array());
        global $default_language;
        while ($row = $adb->fetch_row($res, false)) {
            $userId = $row['id'];
            $userRecordModel = Users_Record_Model::getInstanceById($userId, 'Users');
            $userRecordModel->set('mode', 'edit');
            $userRecordModel->set('language', $default_language);
            $userRecordModel->save();
        }

        self::startWidgetGui();
        self::translateSettings();
        self::translateWorkflowstasks();
        self::removeGroups();
        self::addingSalutation();
        self::addNewFields();
        self::addUITypes();
        self::installSelfBilledInvoiceStatus();
        self::installSelfBillingIban();
        self::installMailScannerCheckpoints();
        self::addNewWebservices();
        self::addNewRelatedLists();
        self::addNewConfigEditSettingTables();
        self::addEmailConfigurator();
        self::alterTables();

        self::installWorkflowMailTracking();

        self::installInactiveUserData();
        require_once 'include/utils/DashboardReport.php';
        BerliCRM_Dashboard_Report_Installer::install($adb);

        require_once 'include/utils/KanbanConfig.php';
        BerliCRM_Kanban_Config_Installer::install($adb);
        require_once 'include/utils/ProjectGantt.php';
        BerliCRM_Project_Gantt_Installer::install($adb);

        // Office add-ins installation START
        // New installations need the same registrations as the CRM updater.
        require_once 'modules/Settings/WordAddin/models/Module.php';
        Settings_WordAddin_Module_Model::registerSettingsMenu();
        Settings_WordAddin_Module_Model::registerOperations();
        require_once 'outlook-addin/update.php';
        berli_outlookAddinUpdate();
        // Office add-ins installation END

        self::installDatev();

        //last step, set info this system was installed
        $path = Install_Utils_Model::INSTALL_FINISHED;
        $fh = fopen($path, 'a+');
        fclose($fh);

        return true;
    }

    /**
     * Installs or upgrades workflow-mail audit tables and the administrator settings menu.
     *
     * Shared by fresh installation and db_update.php, including same-release repairs.
     * Existing tracking records and ordinary CRM sending remain unchanged.
     *
     * @return void
     * @throws RuntimeException If schema migration or menu registration fails.
     */
    public static function installWorkflowMailTracking()
    {
        require_once 'modules/Settings/MailTracker/models/Module.php';
        Settings_MailTracker_Module_Model::install();
    }

    /**
     * Register the inactive-user data settings page for new and existing installations.
     *
     * @return void
     */
    public static function installInactiveUserData()
    {
        require_once 'modules/Settings/Vtiger/models/inactiveUserData.php';
        Settings_Vtiger_inactiveUserData_Model::registerSettingsMenu();
    }

    public static function installDatev(): void
    {
        require_once 'modules/Settings/Datev/models/Module.php';
        Settings_Datev_Module_Model::registerAll();
    }

    public static function installSelfBilledInvoiceStatus(): void
    {
        require_once 'modules/Invoice/Invoice.php';
        $adb = PearDatabase::getInstance();
        $adb->startTransaction();
        try {
            $correction = $adb->pquery(
                'SELECT invoicestatusid, picklist_valueid, sortorderid
                   FROM vtiger_invoicestatus WHERE invoicestatus = ? FOR UPDATE',
                ['Credit Invoice']
            );
            $picklist = $adb->pquery('SELECT picklistid FROM vtiger_picklist WHERE name = ?', ['invoicestatus']);
            if (!$adb->num_rows($correction) || !$adb->num_rows($picklist)) {
                throw new RuntimeException('The invoice status picklist is missing its correction status.');
            }

            $status = Invoice::STATUS_SELF_BILLED;
            $existing = $adb->pquery('SELECT 1 FROM vtiger_invoicestatus WHERE invoicestatus = ?', [$status]);
            if ($adb->num_rows($existing)) {
                return;
            }

            $correctionId = (int) $adb->query_result($correction, 0, 'invoicestatusid');
            $correctionValueId = (int) $adb->query_result($correction, 0, 'picklist_valueid');
            $correctionSort = (int) $adb->query_result($correction, 0, 'sortorderid');
            $picklistId = (int) $adb->query_result($picklist, 0, 'picklistid');
            $statusId = $adb->getUniqueID('vtiger_invoicestatus');
            $valueId = $adb->getUniqueID('vtiger_picklistvalues');
            $sort = $correctionSort + 1;

            // Older installations can have other statuses sharing the correction's sort position.
            $shiftedStatuses = $adb->pquery(
                'UPDATE vtiger_invoicestatus SET sortorderid = sortorderid + 2
                  WHERE sortorderid > ? OR (sortorderid = ? AND invoicestatusid > ?)',
                [$correctionSort, $correctionSort, $correctionId]
            );
            $shiftedRoles = $adb->pquery(
                'UPDATE vtiger_role2picklist AS entry
                   JOIN vtiger_role2picklist AS correction
                     ON correction.roleid = entry.roleid AND correction.picklistid = entry.picklistid
                   SET entry.sortid = entry.sortid + 2
                 WHERE entry.picklistid = ? AND correction.picklistvalueid = ?
                   AND entry.picklistvalueid <> correction.picklistvalueid AND entry.sortid >= correction.sortid',
                [$picklistId, $correctionValueId]
            );
            $insertedStatus = $adb->pquery(
                'INSERT INTO vtiger_invoicestatus
                    (invoicestatusid, invoicestatus, presence, picklist_valueid, sortorderid)
                 VALUES (?, ?, 1, ?, ?)',
                [$statusId, $status, $valueId, $sort]
            );
            $insertedRoles = $adb->pquery(
                'INSERT INTO vtiger_role2picklist (roleid, picklistvalueid, picklistid, sortid)
                 SELECT r.roleid, ?, ?, COALESCE(correction.sortid + 1, ?)
                   FROM vtiger_role AS r
                   LEFT JOIN vtiger_role2picklist AS correction
                     ON correction.roleid = r.roleid AND correction.picklistid = ? AND correction.picklistvalueid = ?',
                [$valueId, $picklistId, $sort, $picklistId, $correctionValueId]
            );
            if (!$statusId || !$valueId || !$shiftedStatuses || !$shiftedRoles || !$insertedStatus || !$insertedRoles) {
                throw new RuntimeException('The self-billed invoice status could not be installed.');
            }
        } catch (Throwable $exception) {
            $adb->database->FailTrans();
            throw $exception;
        } finally {
            $adb->completeTransaction();
        }
    }

    public static function installSelfBillingIban(): void
    {
        require_once 'modules/Invoice/models/SelfBilling.php';
        $accounts = Vtiger_Module::getInstance('Accounts');
        $fieldName = Invoice_SelfBilling::IBAN_FIELD;
        if (!Vtiger_Field::getInstance($fieldName, $accounts)) {
            $block = Vtiger_Block::getInstance('LBL_CUSTOM_INFORMATION', $accounts);
            if (!$block) {
                $block = new Vtiger_Block();
                $block->label = 'LBL_CUSTOM_INFORMATION';
                $accounts->addBlock($block);
            }
            $field = new Vtiger_Field();
            $field->name = $fieldName;
            $field->label = 'LBL_SELF_BILLING_IBAN';
            $field->table = 'vtiger_account';
            $field->columntype = 'VARCHAR(64)';
            $field->uitype = 1;
            $field->typeofdata = 'V~O';
            $block->addField($field);
        }
        if (!Vtiger_Field::getInstance($fieldName, $accounts)
            || !in_array($fieldName, PearDatabase::getInstance()->getColumnNames('vtiger_account'), true)) {
            throw new RuntimeException('The organization IBAN field for self-billing could not be installed.');
        }
    }

    public static function installMailScannerCheckpoints(): void
    {
        foreach (['uidvalidity', 'lastuid'] as $column) {
            Vtiger_Utils::AddColumn('vtiger_mailscanner_folders', $column, 'BIGINT UNSIGNED DEFAULT NULL');
        }
    }

    private static function createProfileAndRole()
    {
        global $current_user;
        $current_user = Users::getActiveAdminUser();
        $adb = PearDatabase::getInstance();
        $allModuleModules = Vtiger_Module_Model::getAll(array(0), Settings_Profiles_Module_Model::getNonVisibleModulesList());
        $eventModule = Vtiger_Module_Model::getInstance('Events');
        $allModuleModules[$eventModule->getId()] = $eventModule;
        $actionModels = Vtiger_Action_Model::getAll(true);
        $permissions = array();
        foreach ($allModuleModules as $tabId => $moduleModel) {
            $permissions[$tabId]['is_permitted'] = 'on';
            if ($moduleModel->isEntityModule()) {
                $permissions[$tabId]['actions'] = array();
                foreach ($actionModels as $actionModel) {
                    // if ($actionModel->isModuleEnabled($moduleModel)) {
                        $permissions[$tabId]['actions'][$actionModel->getId()] = 'on';
                    // }
                }
                $permissions[$tabId]['fields'] = array();
                $moduleFields = $moduleModel->getFields();
                foreach ($moduleFields as $fieldModel) {
                    if ($fieldModel->isEditEnabled()) {
                        $permissions[$tabId]['fields'][$fieldModel->getId()] = Settings_Profiles_Record_Model::PROFILE_FIELD_READWRITE;
                    } elseif ($fieldModel->isViewEnabled()) {
                        $permissions[$tabId]['fields'][$fieldModel->getId()] = Settings_Profiles_Record_Model::PROFILE_FIELD_READONLY;
                    } else {
                        $permissions[$tabId]['fields'][$fieldModel->getId()] = Settings_Profiles_Record_Model::PROFILE_FIELD_INACTIVE;
                    }
                }
            }
        }
        $recordModel = new Settings_Profiles_Record_Model();
        $recordModel->set('profilename', 'Corporate Management');
        $recordModel->set('description', 'has all previleges');
        $recordModel->set('viewall', 'off');
        $recordModel->set('editall', 'off');
        $recordModel->set('profile_permissions', $permissions);
        $recordModel->save();

        $profileId = $recordModel->getId();

        $organizationRecordModel = Settings_Roles_Record_Model::getInstanceById('H2');
        $organizationRecordModel->set('mode', 'edit');
        $organizationRecordModel->set('profileIds', array($profileId));
        $roleName = $organizationRecordModel->get('rolename');
        $roleName = html_entity_decode($roleName);
        $organizationRecordModel->set('rolename', $roleName);
        $organizationRecordModel->save();

        $roleRecordModel = new Settings_Roles_Record_Model();
        $parentRole = Settings_Roles_Record_Model::getInstanceById('H1');

        $roleRecordModel->set('rolename', 'CRM Administrator');
        $roleRecordModel->set('profileIds', array('1'));
        $roleRecordModel->set('allowassignedrecordsto', 1);
        $parentRole->addChildRole($roleRecordModel);
    }

    private static function translateSettings()
    {
        //change language of profile description and name of profile in system
        global $adb;

        if (vglobal('default_language') == 'de_de') {
            $sqlProfil = 'UPDATE `vtiger_profile` SET `profilename` = ?, `description` = ? WHERE `profileid` = ?;';
            $profiles = array(1 => array('Administrator','Admin Profil'),
                2 => array('Vertriebsprofil','Alle Vertrieb'),
                3 => array('Support Profil','Alle Support'),
                4 => array('Gastprofil','Nur gucken'),
                5 => array('Unternehmensleitung','Kann und darf alles'),
            );
            foreach ($profiles as $profileId => $infos) {
                $adb->pquery($sqlProfil, array($infos[0], $infos[1], $profileId));
            }

            $sqlRoles = 'UPDATE `vtiger_role` SET `rolename` = ? WHERE `roleid` = ?;';
            $users = array('H1' => array('Organization'),
                'H2' => array('Geschäftsführung'),
                'H3' => array('VP Marketing und Vertrieb'),
                'H4' => array('Vertiebsmanager'),
                'H5' => array('Vertriebsbeauftragte'),
                'H6' => array('CRM Administrator/in'),
            );
            foreach ($users as $roleId => $infos) {
                $adb->pquery($sqlRoles, array($infos[0], $roleId));
            }

            $sqlGroup = 'UPDATE `vtiger_groups` SET `groupname` = ?, `description` = ? WHERE `groupid` = ?;';
            $groups = array(2 => array('Vertriebsteam','Alle Vertrieb'));

            foreach ($groups as $groupId => $infos) {
                $adb->pquery($sqlGroup, array($infos[0], $infos[1], $groupId));
            }
        }
    }

    private static function translateWorkflowstasks()
    {
        //translate all workflowtasks into german
        global $current_user;
        $current_user = Users::getActiveAdminUser();

        $adb = PearDatabase::getInstance();
        $query = "SELECT * FROM `com_vtiger_workflowtasks` WHERE task LIKE '%VTEmailTask%' AND summary NOT LIKE 'LBL_%'";
        $result = $adb->pquery($query, array());

        $translations = array(
            'An account has been created ' => array(
                'Eine Organisation wurde erstellt',
                'Regarding Account Assignment' => array(
                    'Zuweisung einer erstellten Organisation',
                    'Ihnen wurde eine Organisation im CRM zugewiesen<br>Details der Organisation sind:<br><br>Organisations ID: <b>$account_no</b><br>Organisationsname: <b>$accountname</b><br>Wertung: <b>$rating</b><br>Branche: <b>$industry</b><br>Typ: <b>$accounttype</b><br>Beschreibung:<b>$description</b><br><br><br>Mit freundlichen Gr&uuml;&szlig;en<br> Administrator'
                )
            ),
            'A contact has been created ' => array(
                'Eine Person wurde erstellt',
                'Regarding Contact Creation' => array(
                    'Zuweisung einer erstellten Person',
                    'Ihnen wurde eine Person im CRM zugewiesen.<br>Die Details zur der Person sind:<br><br>Person ID:<b>$contact_no</b><br>Nachname:<b>$lastname</b><br>Vorname:<b>$firstname</b><br>Leadquelle:<b>$leadsource</b><br>Abteilung:<b>$department</b><br>Beschreibung:<b>$description</b><br><br><br>Mit freundlichen Gr&uuml;&szlig;en<br>Administrator'
                ),
                'Regarding Contact Assignment' => array(
                    'Erstellung oder Veränderung einer zugewiesenen Person',
                    'Ihnen wurde eine Person im CRM zugewiesen.<br>Die Details zur der Person sind:<br><br>Person ID:<b>$contact_no</b><br>Nachname:<b>$lastname</b><br>Vorname:<b>$firstname</b><br>Leadquelle:<b>$leadsource</b><br>Abteilung:<b>$department</b><br><br>Beschreibung:<b>$description</b><br><br><br>Mit freundlichen Gr&uuml;&szlig;en<br>Administrator'
                )
            ),
            'A Potential has been created ' => array(
                'Eine Potential wurde erstellt',
                'Regarding Potential Assignment' => array(
                    'Zuweisung eines Potentials',
                    'Ihnen wurde ein Potential im CRM zugewiesen<br>Details des Potentials sind:<br><br>Potential Nr.:<b>$potential_no</b><br>Potentialname:<b>$potentialname</b><br>Betrag:<b>$amount</b><br>Erwartetes Abschlussdatum:<b>$closingdate ($_DATE_FORMAT_)</b><br>Typ:<b>$opportunity_type</b><br><br><br>Beschreibung:$description<br><br>Mit freundlichen Gr&uuml;&szlig;en<br>Administrator'
                )
            ),
            'Notify Related Contact when Ticket is created from Portal' => array(
                'Benachrichtigung an betreffende Person, bei Ticket-Erstellung vom Portal',
                '[From Portal] $ticket_no [ Ticket Id : $(general : (__VtigerMeta__) recordId) ] $ticket_title' => array(
                    '[From Portal] $ticket_no [ Ticket Id : $(general : (__VtigerMeta__) recordId) ] $ticket_title', 'Ticket Nr.: $ticket_no<br>Ticket ID : $(general : (__VtigerMeta__) recordId)<br>Tickettitel: $ticket_title<br><br>Beschreibung:<br>$description'
                )
            ),
            'Send Email to Contact on Ticket Update' => array(
                'Sendet E-Mail an Person bei einer Ticketaktualisierung',
                '$ticket_no [ Ticket Id : $(general : (__VtigerMeta__) recordId) ] $ticket_title' => array(
                    '$ticket_no [ Ticket Id: $(general : (__VtigerMeta__) recordId) ] $ticket_title',
                    'Ticket ID: $(general : (__VtigerMeta__) recordId)<br>Tickettitel: $ticket_title<br><br>Sehr geehrte:r $(contact_id : (Contacts) lastname) $(contact_id : (Contacts) firstname),<br><br>auf das Ticket wurde reagiert. Die Details dazu lauten wie folgt:<br><br>Ticket Nr.: $ticket_no<br>Status: $ticketstatus<br>Kategorie: $ticketcategories<br>Gewichtung: $ticketseverities<br>Priorit&auml;t: $ticketpriorities<br><br>Beschreibung: <br>$description<br><br>L&ouml;sung: <br>$solution<br>Die Kommentare dazu: <br> $allComments<br><br>Mit freundlichen Gr&uuml;&szlig;en<br>Support Administrator'
                )
            ),
            'Send Notification Email to Record Owner' => array(
                'Sendet Benachrichtigung an den Zuständigen',
                'Event :  $subject' => array(
                    'Ereignis:  $subject',
                    '$(assigned_user_id : (Users) last_name) $(assigned_user_id : (Users) first_name) ,<br/><b>Details zur Aktivitätsbenachrichtigung:</b><br/>Betreff: $subject<br/>Startdatum &-zeit: $date_start ($(general : (__VtigerMeta__) usertimezone))<br/>Enddatum &-zeit: $due_date ($(general : (__VtigerMeta__) usertimezone)) <br/>Status: $eventstatus <br/>Priorit&auml;t: $taskpriority <br/>Bezogen auf: $(parent_id : (Leads) lastname) $(parent_id : (Leads) firstname) $(parent_id : (Accounts) accountname) $(parent_id : (Potentials) potentialname) $(parent_id : (HelpDesk) ticket_title) $(parent_id : (Campaigns) campaignname) <br/>Personenliste: $contact_id <br/>Ort: $location <br/>Beschreibung: $description'
                ),
                'Task :  $subject' => array(
                    'Aufgabe:  $subject',
                    '$(assigned_user_id : (Users) last_name) $(assigned_user_id : (Users) first_name) ,<br/><b>Details zur Aufgabenbenachrichtigung:</b><br/>Betreff: $subject<br/>Startdatum &-zeit: $date_start ($(general : (__VtigerMeta__) usertimezone))<br/>Enddatum &-zeit: $due_date ($_DATE_FORMAT_) <br/>Status: $taskstatus <br/>Priorit&auml;t: $taskpriority <br/>Bezogen auf: $(parent_id : (Leads) lastname) $(parent_id : (Leads) firstname) $(parent_id : (Accounts) accountname) $(parent_id : (Potentials) potentialname) $(parent_id : (HelpDesk) ticket_title) $(parent_id : (Campaigns) campaignname) <br/>Personenliste: $contact_id <br/>Beschreibung: $description'
                )
            ),
            'Comment Added From Portal : Send Email to Record Owner' => array(
                'Kommentar hinzugefügt von Portal: E-Mail an Zuständigen schicken',
                'Respond to Ticket ID## $(general : (__VtigerMeta__) recordId) ## in Customer Portal - URGENT' => array(
                    'Antwort auf Ticket ID## $(general : (__VtigerMeta__) recordId) ## im Kunden Portal - URGENT',
                    'Sehr geehrte:r $(assigned_user_id : (Users) last_name) $(assigned_user_id : (Users) first_name),<br><br>Der Kunde hat die folgenden zusätzlichen Informationen zu Ihrer Antwort bereitgestellt:<br><br><b>$lastComment</b><br><br>Bitte schnellstmöglich auf das Ticket reagieren.<br><br>Mit freundlichen Gr&uuml;&szlig;en<br>Support Administrator'
                )
            ),
            'Comment Added From CRM : Send Email to Contact, where Contact is not a Portal User' => array(
                'Kommentar hinzugefügt von CRM: E-Mail an Person senden, wenn Person kein Portalnutzer ist',
                '$ticket_no [ Ticket Id : $(general : (__VtigerMeta__) recordId) ] $ticket_title' => array(
                    '$ticket_no [ Ticket ID: $(general : (__VtigerMeta__) recordId) ] $ticket_title',
                    'Sehr geehrte:r $(contact_id : (Contacts) lastname) $(contact_id : (Contacts) firstname),<br><br>auf das Ticket wurde reagiert. Die Details dazu lauten wie folgt:<br><br>Ticket Nr.: $ticket_no<br>Status: $ticketstatus<br>Kategorie: $ticketcategories<br>Gewichtung: $ticketseverities<br>Priorit&auml;t: $ticketpriorities<br><br>Beschreibung: <br>$description<br><br>L&ouml;sung: <br>$solution<br>Die Kommentare sind: <br>$allComments<br><br>Mit freundlichen Gr&uuml;&szlig;en<br>Support Administrator'
                )
            ),
            'Comment Added From CRM : Send Email to Contact, where Contact is Portal User' => array(
                'Kommentar hinzugefügt von CRM: E-Mail an Person senden, wenn Person ein Portalnutzer ist',
                '$ticket_no [ Ticket Id : $(general : (__VtigerMeta__) recordId) ] $ticket_title' => array(
                    '$ticket_no [ Ticket ID: $(general : (__VtigerMeta__) recordId) ] $ticket_title',
                    'Ticket Nr.: $ticket_no<br>Ticket ID: $(general : (__VtigerMeta__) recordId)<br>Thema: $ticket_title<br><br>Sehr geehrte:r $(contact_id : (Contacts) lastname) $(contact_id : (Contacts) firstname),<br><br>Es gibt eine Antwort auf <b>$ticket_title</b> im "Kundenportal". Sie können den folgenden Link verwenden, um die Antwort zu sehen:<br><a href="$(general : (__VtigerMeta__) portaldetailviewurl)">Ticket Details</a><br><br>Mit freundlichen Gr&uuml;&szlig;en<br>$(general : (__VtigerMeta__) supportName)'
                )
            ),
            'Comment Added From CRM : Send Email to Organization' => array(
                'Kommentar hinzugefügt von CRM: E-Mail an Organisation senden',
                '$ticket_no [ Ticket Id : $(general : (__VtigerMeta__) recordId) ] $ticket_title' => array(
                    '$ticket_no [ Ticket ID : $(general : (__VtigerMeta__) recordId) ] $ticket_title',
                    'Ticket ID: $(general : (__VtigerMeta__) recordId)<br>Tickettitel : $ticket_title<br><br>Sehr geehrte:r $(parent_id : (Accounts) accountname),<br><br>auf das Ticket wurde reagiert. Die Details dazu lauten wie folgt:<br><br>Ticket Nr.: $ticket_no<br>Status: $ticketstatus<br>Kategorie: $ticketcategories<br>Gewichtung: $ticketseverities<br>Priorit&auml;t: $ticketpriorities<br><br>Beschreibung: <br>$description<br><br>L&ouml;sung: <br>$solution<br>Die Kommentare sind: <br>$allComments<br><br>Mit freundlichen Gr&uuml;&szlig;en<br>Support Administrator'
                )
            ),
            'Notify Record Owner when Ticket is created from Portal' => array(
                'Zuständigen benachrichtigen, wenn ein Ticket vom Portal erstellt wurde',
                '[From Portal] $ticket_no [ Ticket Id : $(general : (__VtigerMeta__) recordId) ] $ticket_title' => array(
                    '[From Portal] $ticket_no [ Ticket ID: $(general : (__VtigerMeta__) recordId) ] $ticket_title',
                    'Ticket Nr.: $ticket_no<br>Ticket ID: $(general : (__VtigerMeta__) recordId)<br>Tickettitel: $ticket_title<br><br>$description'
                )
            ),
            'Send Email to Record Owner on Ticket Update' => array(
                'Sendet Zuständigen eine E-Mail zur Ticketaktualisierung',
                'Ticket Number : $ticket_no $ticket_title' => array(
                    'Ticket Nummer: $ticket_no $ticket_title',
                    'Ticket ID : $(general : (__VtigerMeta__) recordId)<br>Tickettitel: $ticket_title<br><br>Sehr geehrte:r $(assigned_user_id : (Users) last_name) $(assigned_user_id : (Users) first_name),<br><br>auf das Ticket wurde reagiert. Die Details dazu lauten wie folgt:<br><br>Ticket Nr.: $ticket_no<br>Status: $ticketstatus<br>Kategorie: $ticketcategories<br>Gewichtung: $ticketseverities<br>Priorit&auml;t: $ticketpriorities<br><br>Beschreibung: <br>$description<br><br>L&ouml;sung: <br>$solution$allComments<br><br>Mit freundlichen Gr&uuml;&szlig;en<br>Support Administrator'
                )
            ),
            'Ticket Creation From CRM : Send Email to Record Owner' => array(
                'Ticketerstellung von CRM: E-Mail an Zuständigen schicken',
                'Ticket Number : $ticket_no $ticket_title' => array(
                    'Ticket Nummer: $ticket_no $ticket_title',
                    'Ticket ID: $(general : (__VtigerMeta__) recordId)<br>Tickettitel: $ticket_title<br><br>Sehr geehrte:r $(assigned_user_id : (Users) last_name) $(assigned_user_id : (Users) first_name),<br><br>auf das Ticket wurde reagiert. Die Details dazu lauten wie folgt:<br><br>Ticket Nr.: $ticket_no<br>Status: $ticketstatus<br>Kategorie: $ticketcategories<br>Gewichtung: $ticketseverities<br>Priorit&auml;t: $ticketpriorities<br><br>Beschreibung: <br>$description<br><br>L&ouml;sung: <br>$solution$allComments<br><br>Mit freundlichen Gr&uuml;&szlig;en<br>Support Administrator'
                )
            ),
            'Send Email to Organization on Ticket Update' =>  array(
                'Sendet E-Mail an Organisation zur Ticketaktualisierung',
                '$ticket_no [ Ticket Id : $(general : (__VtigerMeta__) recordId) ] $ticket_title' => array(
                    '$ticket_no [ Ticket ID: $(general : (__VtigerMeta__) recordId) ] $ticket_title',
                    'Ticket ID: $(general : (__VtigerMeta__) recordId)<br>Tickettitel : $ticket_title<br><br>Sehr geehrte Damen und Herren von $(parent_id : (Accounts) accountname),<br><br>auf das Ticket wurde reagiert. Die Details dazu lauten wie folgt:<br><br>Ticket Nr.: $ticket_no<br>Status: $ticketstatus<br>Kategorie: $ticketcategories<br>Gewichtung: $ticketseverities<br>Priorit&auml;t: $ticketpriorities<br><br>Beschreibung: <br>$description<br><br>L&ouml;sung: <br>$solution<br>Die Kommentare sind: <br>$allComments<br><br>Mit freundlichen Gr&uuml;&szlig;en<br>Support Administrator'
                )
            ),
            'Ticket Creation From CRM : Send Email to Organization' => array(
                'Ticketerstellung von CRM: Sendet E-Mail an Organisation',
                '$ticket_no [ Ticket Id : $(general : (__VtigerMeta__) recordId) ] $ticket_title' => array(
                    '$ticket_no [ Ticket ID: $(general : (__VtigerMeta__) recordId) ] $ticket_title',
                    'Ticket ID : $(general : (__VtigerMeta__) recordId)<br>Ticket Title : $ticket_title<br><br>Sehr geehrte:r $(parent_id : (Accounts) accountname),<br><br>auf das Ticket wurde reagiert. Die Details dazu lauten wie folgt:<br><br>Ticket Nr.: $ticket_no<br>Status: $ticketstatus<br>Kategorie: $ticketcategories<br>Gewichtung: $ticketseverities<br>Priorit&auml;t: $ticketpriorities<br><br>Beschreibung: <br>$description<br><br>L&ouml;sung: <br>$solution<br>Die Kommentare sind: <br>$allComments<br><br>Mit freundlichen Gr&uuml;&szlig;en<br>Support Administrator'
                )
            ),
            'Ticket Creation From CRM : Send Email to Contact' => array(
                'Ticketerstellung von CRM: Sendet E-Mail an Person',
                '$ticket_no [ Ticket Id : $(general : (__VtigerMeta__) recordId) ] $ticket_title' => array(
                    '$ticket_no [ Ticket Id : $(general : (__VtigerMeta__) recordId) ] $ticket_title',
                    'Ticket ID : $(general : (__VtigerMeta__) recordId)<br>Tickettitle : $ticket_title<br><br>Sehr geehrte:r  $(contact_id : (Contacts) lastname) $(contact_id : (Contacts) firstname),<br><br>auf das Ticket wurde reagiert. Die Details dazu lauten wie folgt:<br><br>Ticket Nr.: $ticket_no<br>Status : $ticketstatus<br>Kategorie: $ticketcategories<br>Gewichtung: $ticketseverities<br>Priorit&auml;t: $ticketpriorities<br><br>Beschreibung: <br>$description<br><br>L&ouml;sung: <br>$solution<br>Die Kommentare sind: <br>$allComments<br><br>Mit freundlichen Gr&uuml;&szlig;en<br>Support Administrator'
                )
            ),
        );

        while ($row = $adb->getNextRow($result, false)) {
            $task = $row['task'];
            $taskId = $row['task_id'];
            $taskObject = unserialize($task);
            $taskClass = get_class($taskObject);
            $summary = $taskObject->summary;
            $subject = $taskObject->subject;
            if (isset($translations[$summary][0])) {
                $taskObject->summary = $translations[$summary][0];
                if (isset($translations[$summary][$subject][0])) {
                    $taskObject->subject = $translations[$summary][$subject][0];
                    $taskObject->content = $translations[$summary][$subject][1];
                    $task = serialize($taskObject);
                    $adb->pquery("UPDATE `com_vtiger_workflowtasks` SET task = ? WHERE task_id = ?;", array($task, $taskId));
                }
            }
        }

        $query = "SELECT * FROM `com_vtiger_workflowtasks` WHERE task LIKE '%VTEntityMethodTask%' AND summary NOT LIKE 'LBL_%'";
        $result = $adb->pquery($query, array());

        $translations = array('Email Customer Portal Login Details' => array('E-Mail Kundenportal Login Details'),
            'Update Inventory Products' => array('Aktualisierung vom Lagerbestand')
        );


        while ($row = $adb->getNextRow($result, false)) {
            $task = $row['task'];
            $taskId = $row['task_id'];
            $taskObject = unserialize($task, ['allowed_classes' => ['VTEntityMethodTask']]);
            $taskClass = get_class($taskObject);
            $summary = $taskObject->summary;
            if (isset($translations[$summary][0])) {
                $taskObject->summary = $translations[$summary][0];
                $task = serialize($taskObject);
                $adb->pquery("UPDATE `com_vtiger_workflowtasks` SET task = ? WHERE task_id = ?;", array($task, $taskId));
            }
        }

        $query = "SELECT * FROM `com_vtiger_workflowtasks` WHERE task LIKE '%VTUpdateFieldsTask%' AND summary NOT LIKE 'LBL_%'";
        $result = $adb->pquery($query, array());

        $translations = array('update forecast amount' => array('Aktualisierung vom Forecast Betrag'),
        );


        while ($row = $adb->getNextRow($result, false)) {
            $task = $row['task'];
            $taskId = $row['task_id'];
            $taskObject = unserialize($task, ['allowed_classes' => ['VTUpdateFieldsTask']]);
            $taskClass = get_class($taskObject);
            $summary = $taskObject->summary;
            if (isset($translations[$summary][0])) {
                $taskObject->summary = $translations[$summary][0];
                $task = serialize($taskObject);
                $adb->pquery("UPDATE `com_vtiger_workflowtasks` SET task = ? WHERE task_id = ?;", array($task, $taskId));
            }
        }

    }

    private static function removeGroups()
    {
        global $adb;

        $query = 'SELECT * FROM vtiger_groups WHERE groupid > 2;';
        $res = $adb->pquery($query, array());
        $groupRecordModel = Settings_Groups_Record_Model::getInstance('2');
        if ($groupRecordModel) {
            while ($row = $adb->fetch_row($res, false)) {
                $groupId = $row['groupid'];
                $recordModel = Settings_Groups_Record_Model::getInstance($groupId);
                $recordModel->delete($groupRecordModel);
            }
        }

    }

    private static function startWidgetGui()
    {
        global $adb;

        $queryWidget = 'INSERT INTO `vtiger_module_dashboard_widgets` (id, linkid, userid, filterid, title, data, position) VALUES ( ?,  ?,  ?,  ?,  ?,  ?,  ?)';
        $standardWidgets = array('1' => array('66', '1', '0', 'CRM Administrator/in Notizen', '{"contents":"'.date('d.m.y').' CRM bereitgestellt","lastSavedOn":"'.date('Y-m-d h:i:s').'"}', '{"row":"1","col":"5"}'),
            '2' => array('29', '1', '0', '0', 'false', '{"row":"1","col":"1"}'),
            '3' => array('30', '5', '0', '0', false, null),
            '4' => array('39', '5', '0', '0', false, null),
            '5' => array('29',  '5', '0', '0', false, null),
        );
        foreach ($standardWidgets as $widgetId => $infos) {
            $adb->pquery($queryWidget, array($widgetId, $infos[0], $infos[1], $infos[2], $infos[3], $infos[4], $infos[5]));
        }
    }

    // adding a missing salutetype
    private static function addingSalutation():void {
        $pickListFieldName = 'Sehr geehrte Frau Prof.';
        $pickListName = 'salutationtype';
        $moduleName = 'Contacts';
        $moduleModel = Settings_Picklist_Module_Model::getInstance($moduleName);
        $fieldModel = Settings_Picklist_Field_Model::getInstance($pickListName, $moduleModel);
        $rolesSelected = array();
        $roleRecordList = Settings_Roles_Record_Model::getAll(true);
        foreach($roleRecordList AS $roleRecord) {
            $rolesSelected[] = $roleRecord->getId();
        }
        $moduleModel->addPickListValues($fieldModel, $pickListFieldName, $rolesSelected);
    }

	public static function addUITypes() {
		global $adb;

		$uiTypesToAdd = array('crmnow15' => 'UserPicklist');
		$query = 'SELECT 1 FROM vtiger_ws_fieldtype WHERE uitype = ?';
		$insert = 'INSERT INTO vtiger_ws_fieldtype (uitype, fieldtype) VALUES (?, ?)'
			. ' ON DUPLICATE KEY UPDATE uitype = uitype';

		foreach ($uiTypesToAdd AS $uitype => $fieldType) {
			$res = $adb->pquery($query, array($uitype));

			if ($res === false) {
				throw new RuntimeException('Could not read the webservice field type for UI type ' . $uitype . '.');
			}
			if ($adb->num_rows($res) == 0 && !$adb->pquery($insert, array($uitype, $fieldType))) {
				throw new RuntimeException('Could not register the webservice field type for UI type ' . $uitype . '.');
			}
		}
	}

	public static function addNewWebservices() {
		global $adb;

		$query = "SELECT * FROM vtiger_ws_operation WHERE name = ?;";

		// Public, machine-readable documentation for every registered REST operation.
		$wsName = 'describeapi';
		$res = $adb->pquery($query, array($wsName));
		if ($res === false) {
			throw new RuntimeException('Could not read the describeapi webservice registration.');
		}
		$count = $adb->num_rows($res);
		if ($count > 1) {
			throw new RuntimeException('Multiple describeapi registrations exist. Resolve them before installing.');
		}
		if ($count === 0) {
			$operationId = vtws_addWebserviceOperation(
				$wsName,
				'include/Webservices/DescribeApi.php',
				'vtws_describeapi',
				'GET',
				1
			);
			if (empty($operationId)) {
				throw new RuntimeException('Could not register describeapi.');
			}
		} else {
			$operationId = $adb->query_result($res, 0, 'operationid');
			$updated = $adb->pquery(
				'UPDATE vtiger_ws_operation SET handler_path = ?, handler_method = ?, type = ?, prelogin = ? WHERE operationid = ?',
				array('include/Webservices/DescribeApi.php', 'vtws_describeapi', 'GET', 1, $operationId)
			);
			if ($updated === false) {
				throw new RuntimeException('Could not repair describeapi.');
			}
		}
		if ($adb->pquery('DELETE FROM vtiger_ws_operation_parameters WHERE operationid = ?', array($operationId)) === false) {
			throw new RuntimeException('Could not clear describeapi parameters.');
		}

		$wsName = 'get_new_multi_relations';
		$res = $adb->pquery($query, array($wsName));
		if ($res && $adb->num_rows($res) == 0) {
			// add new webservice operation get_new_multi_relations
			$operationId = vtws_addWebserviceOperation($wsName, 'include/Webservices/Custom/getNewMultiRelations.php', 'berli_get_new_multi_relations', 'GET', '0');
			vtws_addWebserviceOperationParam($operationId, 'id', 'string', '1');
			vtws_addWebserviceOperationParam($operationId, 'relModule', 'string', '2');
		}
		
		$wsName = 'get_deleted_entities';
		$res = $adb->pquery($query, array($wsName));
		if ($res && $adb->num_rows($res) == 0) {
			// add new webservice operation get_deleted_entities
			$operationId = vtws_addWebserviceOperation($wsName, 'include/Webservices/Custom/GetDeletedEntities.php', 'berli_getDeletedEntities', 'GET', '0');
			vtws_addWebserviceOperationParam($operationId, 'modules', 'encoded', '1');
			vtws_addWebserviceOperationParam($operationId, 'searchDate', 'String', '2');
		}
		
		$wsName = 'bulkUpdate';
		$res = $adb->pquery($query, array($wsName));
		if ($res && $adb->num_rows($res) == 0) {
			$operationId = vtws_addWebserviceOperation($wsName, 'include/Webservices/Custom/BulkUpdate.php', 'berli_bulkUpdate', 'POST', '0');
			vtws_addWebserviceOperationParam($operationId, 'elements', 'encoded', '1');
			vtws_addWebserviceOperationParam($operationId, 'skipHandlers', 'Boolean', '2');
		}
		
		$wsName = 'send_mail_with_attachments';
		$res = $adb->pquery($query, array($wsName));
		if ($res && $adb->num_rows($res) == 0) {
			$operationId = vtws_addWebserviceOperation($wsName, 'include/Webservices/Custom/SendMailWithAttachments.php', 'berli_sendMailWithAttachments', 'POST', '0');
			vtws_addWebserviceOperationParam($operationId, 'receiverIds', 'encoded', '1');
			vtws_addWebserviceOperationParam($operationId, 'templateId', 'String', '2');
			vtws_addWebserviceOperationParam($operationId, 'documentIds', 'encoded', '3');
			vtws_addWebserviceOperationParam($operationId, 'mailFieldToUse', 'String', '4');
			vtws_addWebserviceOperationParam($operationId, 'fromId', 'String', '5');
			vtws_addWebserviceOperationParam($operationId, 'fromName', 'String', '6');
		}
	}

	public static function addNewRelatedLists() {
		global $adb;

		$query = "SELECT * FROM vtiger_relatedlists WHERE tabid = ? AND related_tabid = ?;";

		$relations = array(
            'Vendors' => array('Documents' => array(array('ADD', 'SELECT'), 'get_attachments')),
            'HelpDesk' => array('Emails' => array(array(), 'get_emails'))
        );

		foreach ($relations AS $moduleName => $relation) {
			foreach ($relation AS $relModuleName => $details) {
				$actions = $details[0];
				$methodName = $details[1];
				$tabId = getTabId($moduleName);
				$relTabId = getTabId($relModuleName);

				$res = $adb->pquery($query, array($tabId, $relTabId));

                if ($adb->num_rows($res) == 0) {
                    $moduleInstance = Vtiger_Module::getInstance($moduleName);
                    $relInstance = Vtiger_Module::getInstance($relModuleName);
                    $moduleInstance->setRelatedList($relInstance , $relModuleName, $actions, $methodName);
                }
            }
        }
    }

    public static function addNewConfigEditSettingTables() {
        global $adb;

        $errors = '';
        // "New tables for config settings to set on email sending from ticket another email or name <br>";
        $query = "CREATE TABLE IF NOT EXISTS `vtiger_settings_config` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `config_key` varchar(100) COLLATE utf8_unicode_ci NOT NULL,
        `label` varchar(255) COLLATE utf8_unicode_ci DEFAULT NULL,
        `description` text COLLATE utf8_unicode_ci,
        `is_active` tinyint(1) NOT NULL DEFAULT '1',
        `updated_at` datetime DEFAULT NULL,
        `updated_by_user_id` int(11) DEFAULT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_config_key` (`config_key`),
        KEY `idx_updated_by_user_id` (`updated_by_user_id`)
        ) ENGINE=InnoDB  DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci  ";
        $res = $adb->pquery($query, array());
        if(!$res) {
            $errors = $errors."Error creating table vtiger_settings_config. \n";
        }
        // Check if FK already exists
        try {
            $check = $adb->pquery("SELECT CONSTRAINT_NAME
                FROM information_schema.REFERENTIAL_CONSTRAINTS
                WHERE CONSTRAINT_NAME = 'fk_settings_config_updated_by_user'
            ");
            if ($adb->num_rows($check) == 0) {
                // Try to add FK
                try {
                    $adb->pquery("ALTER TABLE `vtiger_settings_config`
                        ADD CONSTRAINT `fk_settings_config_updated_by_user`
                        FOREIGN KEY (`updated_by_user_id`)
                        REFERENCES `vtiger_users` (`id`)
                        ON DELETE SET NULL "
                    );
                } catch (Exception $e) {
                    // FK creation failed (e.g., already exists or other issue)
                    $errors = $errors. "Error adding foreign key. \n"  ;
                }
            }
        } catch (Exception $e) {
            // information_schema query failed (extremely rare)
            $errors = $errors. "Error checking foreign key.\n";
        }

        $query2 = "CREATE TABLE IF NOT EXISTS `vtiger_settings_config_param` (
        `id` int(11) NOT NULL AUTO_INCREMENT,
        `config_id` int(11) NOT NULL,
        `param_key` varchar(191) COLLATE utf8_unicode_ci NOT NULL,
        `param_value` longtext COLLATE utf8_unicode_ci,
        `value_type` varchar(20) COLLATE utf8_unicode_ci NOT NULL DEFAULT 'string',
        `sort_order` int(11) NOT NULL DEFAULT '0',
        `updated_at` datetime DEFAULT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `uniq_config_param` (`config_id`,`param_key`),
        KEY `idx_config_id` (`config_id`)
        ) ENGINE=InnoDB  DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci  ";
        $res2 = $adb->pquery($query2, array());
        if(!$res2) {
            $errors = $errors. "Error creating table vtiger_settings_config_param. \n" ;
        }
        // Check if FK already exists
        try {
            $check2 = $adb->pquery("SELECT CONSTRAINT_NAME
                FROM information_schema.REFERENTIAL_CONSTRAINTS
                WHERE CONSTRAINT_NAME = 'fk_settings_config_param_config'
            ");
            if ($adb->num_rows($check2) == 0) {
                // Try to add FK
                try {
                    $adb->pquery("ALTER TABLE `vtiger_settings_config_param`
                        ADD CONSTRAINT `fk_settings_config_param_config`
                        FOREIGN KEY (`config_id`)
                        REFERENCES `vtiger_settings_config` (`id`)
                        ON DELETE CASCADE 
                    ");
                } catch (Exception $e) {
                    $errors = $errors.  "Error adding foreign key fk_settings_config_param_config.\n"  ;
                }
            }
        } catch (Exception $e) {
            $errors = $errors.  "Error checking foreign key fk_settings_config_param_config.\n "  ;
        }

        return $errors;
    }

    public static function addNewFields() {
        global $adb;

        //
        // Adding some fields *** START ***
        //
        $arrFields = array(
            // needed for E-Rechnung
            'Accounts' => array(
                'LBL_CUSTOM_INFORMATION' => array(
                    array('Leitweg-ID', 'buyerreference', 'V~O', 1, 'VARCHAR(50)', '', 'Die Leitweg-ID ist ein Kennzeichen einer elektronischen Rechnung zur eindeutigen Adressierung von öffentlichen Auftraggebern in Deutschland (Beispiele: Behörden, Kommunen, Ministerien).'),
                )
            ),
            'Invoice' => array(
                'LBL_INVOICE_INFORMATION' => array(
                    // array('Statusdatum', 'statusdate', 'D~O', 5, 'DATE', '', 'Datum des letzten Status, nicht ändern, wird vom automatischen Mahnwesen verwendet.'), // Datum
                    array('Lieferdatum', 'deliveryperiod', 'D~O', 5, 'DATE', '', 'Lieferdatum, wird für E-Rechnung verwendet'), // Datum
                ),
            ),

            // for HelpDesk
            'HelpDesk' => array(
                'LBL_TICKET_INFORMATION' => array(
                    array('Owner', 'ticketowner', 'V~O', 'crmnow15', 'VARCHAR(100)', '', 'Der Prozessverantwortliche des Tickets.')
                )
            ),

            'ModComments' => array(
                'LBL_OTHER_INFORMATION' => array(
                    array('LBL_MAIL_TO', 'mailto', 'E~O', 13, 'VARCHAR(100)'),
                    array('LBL_MAIL_FROM', 'mailfrom', 'E~O', 13, 'VARCHAR(255)'),
                    array('LBL_EMAIL_RECORD', 'emailid', 'I~O', 1, 'INT(19)'),
                    array('LBL_EXTERNAL', 'external', 'C~O', 56, 'VARCHAR(3)'),
                    array('LBL_TIME_NEEDED', 'timeneeded', 'T~O', 2, 'varchar(50)'),
                    array('LBL_CC', 'carboncopy', 'V~O', 1, 'VARCHAR(255)'),
                    array('LBL_BCC', 'blindcarboncopy', 'V~O', 1, 'VARCHAR(255)'),
                )
            ),

            'Users' => array(
                'LBL_USER_ADV_OPTIONS' => array( // '83' is 'LBL_USER_ADV_OPTIONS' => 'erweiterte Optionen',
                    array('LBL_SSO_UNIQUE_ID'	,'sso_unique_id'   		,'V~O'     	,1   	,'VARCHAR(255)'   ),
                )
            )

        );

        foreach ($arrFields as $moduleName => $blocks) {
            $moduleInstance = Vtiger_Module::getInstance($moduleName);
            if (!$moduleInstance) {
                die("$moduleName no instance");
            }

            foreach ($blocks as $blockName => $fieldInfos) {
                $blockInstance = Vtiger_Block::getInstance($blockName, $moduleInstance);

                if (!$blockInstance) {
                    //// to create new block
                    $blockInstance = new Vtiger_Block();
                    $blockInstance->label = $blockName;
                    $moduleInstance->addBlock($blockInstance);

                } else {
                    // if we need to del the BLOCK:
                    //$blockInstance->delete();
                }

                foreach ($fieldInfos as $fieldInfo) {
                    $fieldObj = Vtiger_Field::getInstance($fieldInfo[1], $moduleInstance);

                    if (!$fieldObj) {
                        $fieldObj = new Vtiger_Field();
                        $fieldObj->name = $fieldInfo[1];
                        $fieldObj->label = $fieldInfo[0];
                        $fieldObj->table = $moduleInstance->basetable;
                        $fieldObj->typeofdata = $fieldInfo[2];
                        $fieldObj->uitype = $fieldInfo[3];
                        $fieldObj->columntype = $fieldInfo[4];
                        $fieldObj->info_type = 'BAS';
                        $fieldObj->displaytype = '1';
                        if (!empty($fieldInfo[6])) {
                            $fieldObj->helpinfo = $fieldInfo[6];
                        }

                        if (($fieldInfo[3] == 16 || $fieldInfo[3] == 33) && !empty($fieldInfo[5])) {
                            $fieldObj->setPicklistValues($fieldInfo[5]);
                        }

                        $blockInstance->addField($fieldObj);

                        if ($fieldInfo[3] == 10 && isset($fieldInfo[5])) {
                            $query = "SELECT * FROM vtiger_fieldmodulerel WHERE fieldid = ?;";
                            $res = $adb->pquery($query, array($fieldObj->id));

                            if ($adb->num_rows($res) == 0) {
                                $query = "INSERT INTO vtiger_fieldmodulerel VALUES(?, ?, ?, ?, ?);";
                                $adb->pquery($query, array($fieldObj->id, $moduleName, $fieldInfo[5], null, null));
                                $relInstance = Vtiger_Module::getInstance($fieldInfo[5]);
                                $relInstance->setRelatedList($moduleInstance, $moduleName, array('ADD'), 'get_dependents_list');
                            }
                        } elseif ($fieldInfo[3] == 13) {
                            $query = "SELECT * FROM vtiger_relatedlists WHERE tabid = ? AND related_tabid = ?;";
                            $res = $adb->pquery($query, array($moduleInstance->getId(), getTabId('Emails')));

                            if ($adb->num_rows($res) == 0) {
                                $relInstance = Vtiger_Module::getInstance('Emails');
                                $moduleInstance->setRelatedList($relInstance, 'Emails', array('ADD'), 'get_emails');
                            }
                        }

                    } else {
                        //$fieldObj->delete();
                    }
                }
            }
        }
        //
        // Adding some fields *** END ***
        //
    }

    public static function alterTables() {
        global $adb;
        $ret = array();

        $alterStatements = array("ALTER TABLE `vtiger_mailer_queue` MODIFY body MEDIUMTEXT;" // base64 inline images can be saved there
        );
        foreach ($alterStatements AS $index => $query) {
            $tmp = $adb->pquery($query, array());
            if (!$tmp) {
                $ret[$index] = $adb->database->errorMsg();
            }
        }

        return empty($ret) ? true : $ret;
    }

    /**
     * Keep the list-view indexes in a state that works with module joins.
     *
     * @return bool|array True on success or the database errors by index.
     */
    public static function updateListViewIndexes() {
        global $adb;
        $ret = array();
        $listViewIndexes = array(
            array(
                'table' => 'vtiger_notes',
                'name' => 'notes_folderid_idx',
                'columns' => array('folderid'),
            ),
            array(
                'table' => 'berli_listview_colors',
                'name' => 'listview_colors_fieldid_idx',
                'columns' => array('listfieldid'),
            ),
        );
        foreach ($listViewIndexes as $index => $indexInfo) {
            $indexResult = $adb->pquery('SHOW INDEX FROM `' . $indexInfo['table'] . '`', array());
            if (!$indexResult) {
                $ret['listViewIndexCheck' . $index] = $adb->database->errorMsg();
                continue;
            }

            $existingIndexes = array();
            for ($row = 0; $row < $adb->num_rows($indexResult); $row++) {
                $keyName = $adb->query_result($indexResult, $row, 'key_name');
                $sequence = (int) $adb->query_result($indexResult, $row, 'seq_in_index');
                $columnName = $adb->query_result($indexResult, $row, 'column_name');
                $existingIndexes[$keyName][$sequence] = $columnName;
            }

            $matchingIndexExists = false;
            foreach ($existingIndexes as $existingColumns) {
                ksort($existingColumns);
                $existingColumns = array_values($existingColumns);
                if (array_slice($existingColumns, 0, count($indexInfo['columns'])) === $indexInfo['columns']) {
                    $matchingIndexExists = true;
                    break;
                }
            }
            if ($matchingIndexExists) {
                continue;
            }

            $quotedColumns = array();
            foreach ($indexInfo['columns'] as $columnName) {
                $quotedColumns[] = '`' . $columnName . '`';
            }
            $query = 'ALTER TABLE `' . $indexInfo['table'] . '` ADD INDEX `' .
                $indexInfo['name'] . '` (' . implode(', ', $quotedColumns) . ')';
            if (!$adb->pquery($query, array())) {
                $ret['listViewIndex' . $index] = $adb->database->errorMsg();
            }
        }

        // This index looks suitable for the default list sort, but its leading
        // deleted column is not selective. MySQL can choose it before the
        // module table joins and then walk nearly all active CRM records in
        // modified-time order. That makes list views of every module slower,
        // especially modules containing only a small part of vtiger_crmentity.
        $crmentityIndexes = $adb->pquery('SHOW INDEX FROM `vtiger_crmentity`', array());
        if (!$crmentityIndexes) {
            $ret['listViewIndexCleanupCheck'] = $adb->database->errorMsg();
        } else {
            $removeIndex = false;
            for ($row = 0; $row < $adb->num_rows($crmentityIndexes); $row++) {
                if ($adb->query_result($crmentityIndexes, $row, 'key_name') === 'crmentity_deleted_modifiedtime_idx') {
                    $removeIndex = true;
                    break;
                }
            }
            if ($removeIndex && !$adb->pquery(
                    'ALTER TABLE `vtiger_crmentity` DROP INDEX `crmentity_deleted_modifiedtime_idx`',
                    array()
                )) {
                $ret['listViewIndexCleanup'] = $adb->database->errorMsg();
            }
        }

        return empty($ret) ? true : $ret;
    }

	/**
	 * Add the indexes used by dashboard history queries without relying on a
	 * specific package installation path. The method is safe to run repeatedly.
	 *
	 * @return bool|array
	 */
	public static function updateDashboardWidgetIndexes() {
		global $adb;
		$errors = array();
		$indexes = array(
			array('vtiger_modtracker_basic', 'modtracker_module_id_idx', array('module', 'id')),
			array('vtiger_modtracker_basic', 'modtracker_crmid_id_idx', array('crmid', 'id')),
			array('vtiger_modtracker_detail', 'modtracker_detail_id_idx', array('id')),
			array('vtiger_modcomments', 'modcomments_related_id_idx', array('related_to', 'modcommentsid')),
		);

		foreach ($indexes as $position => $indexInfo) {
			list($table, $name, $columns) = $indexInfo;
			$result = $adb->pquery('SHOW INDEX FROM `' . $table . '`', array());
			if (!$result) {
				$errors[$position] = $adb->database->errorMsg();
				continue;
			}
			$existing = array();
			for ($row = 0; $row < $adb->num_rows($result); $row++) {
				$key = $adb->query_result($result, $row, 'key_name');
				$sequence = (int) $adb->query_result($result, $row, 'seq_in_index');
				$existing[$key][$sequence] = $adb->query_result($result, $row, 'column_name');
			}
			$found = false;
			foreach ($existing as $existingColumns) {
				ksort($existingColumns);
				if (array_slice(array_values($existingColumns), 0, count($columns)) === $columns) {
					$found = true;
					break;
				}
			}
			if (!$found) {
				$quotedColumns = array_map(function ($column) { return '`' . $column . '`'; }, $columns);
				if (!$adb->pquery('ALTER TABLE `' . $table . '` ADD INDEX `' . $name . '` (' . implode(', ', $quotedColumns) . ')', array())) {
					$errors[$position] = $adb->database->errorMsg();
				}
			}
		}

		return empty($errors) ? true : $errors;
	}

    /** Register/repair the authenticated Core Invoice export operation.
     * No renderer bootstrap: registration only writes webservice metadata.
     * Throws on failure so installation/update cannot report success.
     * ADODB completion is checked directly; PearDatabase discards its return.
     * The mysqli driver still cannot guarantee COMMIT SQL durability.
     * @return int operation ID
     */
    public static function registerCreateInvoicePdf()
    {
        require_once 'include/Webservices/Utils.php';
        $adb = PearDatabase::getInstance();
        $handlerPath = 'include/Webservices/Custom/CreateInvoicePdf.php';
        $handlerMethod = 'berli_createInvoicePdf';
        $entryDepth = (int)$adb->database->transOff;
        $adb->startTransaction();
        try {
            $result = $adb->pquery('SELECT operationid FROM vtiger_ws_operation WHERE name = ?', array('createinvoicepdf'));
            if ($result === false) {
                throw new RuntimeException('Could not read the webservice registration.');
            }
            $count = $adb->num_rows($result);
            if ($count > 1) {
                throw new RuntimeException('Multiple createinvoicepdf registrations exist. Resolve them before installing.');
            }
            if ($count === 0) {
                $operationId = vtws_addWebserviceOperation('createinvoicepdf', $handlerPath, $handlerMethod, 'POST', 0);
                if (empty($operationId)) {
                    throw new RuntimeException('Could not register createinvoicepdf.');
                }
            } else {
                $operationId = $adb->query_result($result, 0, 'operationid');
                $updated = $adb->pquery(
                    'UPDATE vtiger_ws_operation SET handler_path = ?, handler_method = ?, type = ?, prelogin = ? WHERE operationid = ?',
                    array($handlerPath, $handlerMethod, 'POST', 0, $operationId)
                );
                if ($updated === false) {
                    throw new RuntimeException('Could not update createinvoicepdf.');
                }
            }
            // Replace the parameter definition so repeated runs repair the registration.
            if ($adb->pquery('DELETE FROM vtiger_ws_operation_parameters WHERE operationid = ?', array($operationId)) === false
                || !vtws_addWebserviceOperationParam($operationId, 'id', 'string', 1)
                || !vtws_addWebserviceOperationParam($operationId, 'output_format', 'string', 2)) {
                throw new RuntimeException('Could not register the Invoice export parameters.');
            }
            if ($adb->hasFailedTransaction()) {
                throw new RuntimeException('The webservice installation transaction failed.');
            }
            if ($adb->database->CompleteTrans() !== true) {
                throw new RuntimeException('Webservice installation did not complete successfully.');
            }
            return (int)$operationId;
        } catch (Throwable $e) {
            $connection = $adb->database;
            try {
                if ((int)$connection->transOff === 0 && $entryDepth === 0) {
                    // Completion can close smart bookkeeping before failing.
                    if ($connection->RollbackTrans() !== true) {
                        throw new RuntimeException('Webservice registration rollback failed.');
                    }
                } else {
                    $connection->FailTrans();
                    while ((int)$connection->transOff > $entryDepth) {
                        $before = (int)$connection->transOff;
                        try {
                            $connection->CompleteTrans();
                        } catch (Throwable $cleanupError) {
                            if ((int)$connection->transOff >= $before) throw $cleanupError;
                        }
                        if ((int)$connection->transOff >= $before) {
                            throw new RuntimeException('Webservice registration rollback made no progress.');
                        }
                    }
                }
            } catch (Throwable $cleanupError) {
                throw new RuntimeException($e->getMessage() . ' Rollback failed: ' . $cleanupError->getMessage(), 0, $e);
            }
            throw $e;
        }
    }


    public static function addEmailConfigurator() {
        global $adb;

        // ---------------------------------------------------------
        // EmailConfigurator installation into Settings
        // ---------------------------------------------------------
        // Check if EmailConfigurator already exists
        $checked = $adb->pquery( "SELECT fieldid FROM vtiger_settings_field WHERE vtiger_settings_field.name = 'LBL_EMAILCONFIGURATOR'", [] );
        if ($adb->num_rows($checked) == 0) {

            // Retrieve the current maximum fieldid from vtiger_settings_field
            $sql0 = "SELECT MAX(fieldid) AS max_fieldid FROM vtiger_settings_field";
            $params0 = array();
            $res0 = $adb->pquery($sql0, $params0);
            $max_fieldid = 0;

            while ($rowSelect = $adb->getNextRow($res0, false)) {
                $max_fieldid = $rowSelect['max_fieldid'];
            }

            if ($max_fieldid > 0) {

                // ---------------------------------------------------------
                // (001) Insert new Settings entry for EmailConfigurator
                // Block ID 5 = "Integration" section in Settings
                // ---------------------------------------------------------

                $sql1 = "INSERT INTO `vtiger_settings_field`
                    (`fieldid`, `blockid`, `name`, `iconpath`, `description`, `linkto`, `sequence`, `active`, `pinned`)
                    VALUES
                    (?, 5, 'LBL_EMAILCONFIGURATOR', NULL, 'LBL_EMAILCONFIGURATOR_DESCRIPTION',
                    'index.php?module=EmailConfigurator&view=Index&parent=Settings', 14, 0, 0)
                ";
                $params1 = array($max_fieldid + 1);
                $res1 = $adb->pquery($sql1, $params1);

                // ---------------------------------------------------------
                // (002) Update sequence table for vtiger_settings_field
                // ---------------------------------------------------------

                $sql2 = "UPDATE `vtiger_settings_field_seq` SET `id` = ?";
                // Eigentlich sollte da immer der maxid sein. Aber ich habe schon gesehen, dass dort um eins hoher stehen konnte.
                $params2 = array($max_fieldid + 1);
                $res2 = $adb->pquery($sql2, $params2);

                // ---------------------------------------------------------
                // (003) Create EmailConfigurator data table
                // Stores configured sender addresses
                // ---------------------------------------------------------

                $sql3 = "CREATE TABLE IF NOT EXISTS `crmnow_emailconfig` (
                    `emailid` int(11) NOT NULL AUTO_INCREMENT,
                    `email_firstname` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
                    `email_lastname` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
                    `email_address` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
                    `email_desc` varchar(250) COLLATE utf8_unicode_ci DEFAULT NULL,
                    PRIMARY KEY (`emailid`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci AUTO_INCREMENT=11;";
                $params3 = array();
                $res3 = $adb->pquery($sql3, $params3);

                // ---------------------------------------------------------
                // (004) Create sequence table for EmailConfigurator
                // ---------------------------------------------------------

                $sql4 = "CREATE TABLE IF NOT EXISTS `crmnow_emailconfig_seq` (
                    `id` int(11) NOT NULL
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_unicode_ci;";
                $params4 = array();
                $res4 = $adb->pquery($sql4, $params4);

                // ---------------------------------------------------------
                // (005) Initialize sequence table with starting value
                // ---------------------------------------------------------
                // Check if sequence table already has a row
                $seqCheck = $adb->pquery("SELECT COUNT(*) AS cnt FROM crmnow_emailconfig_seq", []);
                $seqCount = (int)$adb->query_result($seqCheck, 0, 'cnt');

                if ($seqCount == 0) {
                    // Insert initial sequence value only once
                    $sql5 = "INSERT INTO crmnow_emailconfig_seq (id) VALUES (?)";
                    $params5 = array(0);
                    $res5 = $adb->pquery($sql5, $params5);
                } else {
                }

                // Default Values
                // Insert default EmailConfigurator entry if table is empty
                //$check = $adb->pquery("SELECT COUNT(*) AS cnt FROM crmnow_emailconfig", []);
                //$count = (int)$adb->query_result($check, 0, 'cnt');
                //if ($count == 0) {
                //    $adb->pquery(
                //        "INSERT INTO crmnow_emailconfig (email_firstname, email_lastname, email_address, email_desc)
                //        VALUES (?, ?, ?, ?)",
                //        ['Hanss', 'Geheimm', 'hg@example.com', 'Default sender address']
                //    );
                //}


            }
        }

    }

}
