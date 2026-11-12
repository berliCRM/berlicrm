<?php
/**
 * English administrator mail history translations.
 *
 * @package berliCRM.MailTracker
 */
$languageStrings = array(
    'LBL_MAIL_TRACKER'=>'Email sending log',
    'LBL_MT_NOTICE'=>'“Accepted by mail server” confirms acceptance of the complete message by the mail server, not delivery to the inbox. Additional workflow and recipient-role information is available for newly logged workflow emails.',
    'LBL_MT_DATE'=>'Time', 'LBL_MT_SOURCE'=>'Source', 'LBL_MT_SUBJECT'=>'Subject',
    'LBL_MT_STARTED'=>'Sending started', 'LBL_MT_FINISHED'=>'Sending finished',
    'LBL_MT_RECIPIENTS'=>'Recipients', 'LBL_MT_STATUS'=>'Result', 'LBL_MT_WORKFLOW'=>'Workflow',
    'LBL_MT_TASK'=>'Task', 'LBL_MT_RECORD'=>'CRM record', 'LBL_MT_EMAIL'=>'CRM email',
    'LBL_MT_FROM'=>'Sender', 'LBL_MT_ROLE'=>'Recipient role', 'LBL_MT_ADDRESS'=>'Address',
    'LBL_MT_ROLE_TO'=>'To', 'LBL_MT_ROLE_CC'=>'CC', 'LBL_MT_ROLE_BCC'=>'BCC',
    'LBL_MT_TO_MAILER'=>'Passed to mailer', 'LBL_MT_ENVELOPE'=>'Mail server recipient check',
    'LBL_MT_RECIPIENT_pending'=>'No SMTP result recorded',
    'LBL_MT_RECIPIENT_invalid'=>'Invalid address', 'LBL_MT_RECIPIENT_duplicate'=>'Duplicate address; not added again',
    'LBL_MT_RECIPIENT_accepted'=>'Recipient address accepted by mail server',
    'LBL_MT_RECIPIENT_rejected'=>'Recipient address rejected by mail server',
    'LBL_MT_RECIPIENT_NOTICE'=>'Acceptance of a recipient address does not confirm acceptance of the complete message. Also check the overall result above. BCC addresses are visible only in this administrator view.',
    'LBL_MT_STATE_waiting'=>'Waiting', 'LBL_MT_STATE_preparing'=>'Preparing',
    'LBL_MT_STATE_sending'=>'Sending', 'LBL_MT_STATE_accepted'=>'Accepted by mail server',
    'LBL_MT_STATE_failed'=>'Failed', 'LBL_MT_STATE_partial'=>'Partially accepted by mail server',
    'LBL_MT_STATE_unknown'=>'Result unknown',
    'LBL_MT_FAILED_NOTICE'=>'The message could not be submitted completely. Open the technical details to see the error.',
    'LBL_MT_PREPARATION_FAILED'=>'The workflow email could not be prepared. Check the sender, To, CC and BCC addresses and the technical details.',
    'LBL_MT_SENDER_FAILED'=>'The mail server rejected the sender. Check the sender configuration.',
    'LBL_MT_RECIPIENT_FAILED'=>'The mail server rejected recipient addresses. Check the To, CC and BCC results.',
    'LBL_MT_DATA_FAILED'=>'The mail server rejected the complete message. Its reply is available in the technical details.',
    'LBL_MT_RELATED_ATTEMPTS'=>'Show all sending attempts for this workflow execution',
    'LBL_MT_PARTIAL_NOTICE'=>'The mail server accepted the message for at least one recipient and rejected other recipients. Sending the whole message again may create duplicates.',
    'LBL_MT_UNKNOWN_NOTICE'=>'The final sending result is unconfirmed. This also includes attempts left unfinished for more than 30 minutes. Check the actual sending result before trying again.',
    'LBL_MT_LEGACY_NOTICE'=>'This entry contains existing tracker data. Separate To, CC and BCC roles and a workflow association were not recorded.',
    'LBL_MT_EXISTING'=>'Direct sending', 'LBL_MT_NOT_RECORDED'=>'Not recorded',
    'LBL_MT_TECHNICAL'=>'Technical details', 'LBL_MT_PHASE'=>'Sending step',
    'LBL_MT_TRANSACTION'=>'Server queue ID', 'LBL_MT_RUN'=>'Workflow execution',
    'LBL_MT_DATE_FROM'=>'From date', 'LBL_MT_DATE_TO'=>'To date',
    'LBL_MT_RECIPIENT_SEARCH'=>'Recipient address (To, CC or BCC)', 'LBL_MT_USER'=>'CRM user ID',
    'LBL_MT_ALL'=>'All', 'LBL_MT_YES'=>'Yes', 'LBL_MT_NO'=>'No',
    'LBL_MT_FILTER'=>'Filter', 'LBL_MT_RESET'=>'Reset', 'LBL_MT_BACK'=>'Back to list',
    'LBL_MT_PAGE'=>'Page', 'LBL_MT_RESULTS'=>'Results', 'LBL_MT_OF'=>'of',
    'LBL_MT_PREVIOUS'=>'Previous', 'LBL_MT_NEXT'=>'Next', 'LBL_MT_DETAILS'=>'Details',
    'LBL_MT_EMPTY'=>'No matching sending attempts found.',
    'LBL_MT_UNAVAILABLE'=>'Could not load the sending log. Check that the CRM database update has been run and the entry exists.'
);
