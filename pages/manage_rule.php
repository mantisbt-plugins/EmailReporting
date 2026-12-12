<?php
auth_reauthenticate( );
access_ensure_global_level( config_get( 'manage_plugin_threshold' ) );

if ( gpc_isset( 'rule_action' ) || gpc_isset( 'select_rule' ) )
{
	form_security_validate( 'plugin_erp_rule_select' );
}

plugin_require_api( 'core/config_api.php' );

require_api( 'custom_field_api.php' );

$t_this_page = 'manage_rule';
ERP_page_begin( $t_this_page );

if ( !plugin_config_get( 'mail_rule_system' ) )
{
	ERP_output_note_open();
?>
<p><i class="fa fa-warning"></i> 
<?php echo plugin_lang_get( 'mail_rule_system' ) . ': ' . lang_get( 'disabled' ) ?>
</p>
<?php
	ERP_output_note_close();
}

ERP_output_note_open();
echo '<p><b>' . plugin_lang_get( 'rule_wildcards' ) . '</b><br />' . nl2br( plugin_lang_get( 'rule_wildcards_help' ) ) . '</p>';
ERP_output_note_close();

ERP_output_note_open();
echo '<p><b>' . plugin_lang_get( 'rule_conditions' ) . '</b><br />' . nl2br( plugin_lang_get( 'rule_conditions_help' ) ) . '</p>';
ERP_output_note_close();

ERP_output_note_open();
echo '<p><b>' . plugin_lang_get( 'rule_actions' ) . '</b><br />' . nl2br( plugin_lang_get( 'rule_actions_help' ) ) . '</p>';
ERP_output_note_close();

ERP_output_note_open();
echo '<p><b>' . plugin_lang_get( 'rule_exceptions' ) . '</b><br />' . nl2br( plugin_lang_get( 'rule_exceptions_help' ) ) . '</p>';
ERP_output_note_close();

?>

<form action="<?php echo plugin_page( $t_this_page . '_edit' )?>" method="post">
<?php echo form_security_field( 'plugin_erp_rule_edit' ) ?>
<?php

# check whether rule user exists
$t_rule_user_id = plugin_config_get( 'rule_user_id' );

if ( !( is_int( $t_rule_user_id ) && user_exists( $t_rule_user_id ) && user_is_enabled( $t_rule_user_id ) ) )
{
	# We need to allow blank emails for a sec
	ERP_set_temporary_overwrite( 'allow_blank_email', ON );

	$t_rand = mt_rand( 1000, 99999 );

	$t_username = 'ERP_Rule_System_' . $t_rand;

	$t_email = '';

	$t_seed = $t_email . $t_username;

	# Create random password
	$t_password = auth_generate_random_password( $t_seed );

	# Get the highest needed permission for this user
	$t_permission = max(
		config_get( 'update_bug_threshold', NULL, ALL_USERS, ALL_PROJECTS ),
		config_get( 'private_bug_threshold', NULL, ALL_USERS, ALL_PROJECTS ),
		config_get( 'handle_bug_threshold', NULL, ALL_USERS, ALL_PROJECTS ),
	);

	# create the user
	$t_result_user_create = user_create( $t_username, $t_password, $t_email, $t_permission, TRUE, TRUE, 'ERP Rule System', plugin_lang_get( 'plugin_title' ) );

	# Save these after the user has been created successfully
	if ( $t_result_user_create )
	{
		$t_user_id = user_get_id_by_name( $t_username );

		plugin_config_set( 'rule_user_id', $t_user_id );
	}
}

$t_rules = plugin_config_get( 'rules' );

$f_rule_action = gpc_get_string( 'rule_action', 'add' );
$f_select_rule = ( ( gpc_isset( 'select_rule' ) ) ? gpc_get_int( 'select_rule' ) : array() );

$t_rule = array(
	'conditions' => array(),
	'actions' => array(),
	'exceptions' => array(),
);

if ( $f_rule_action !== 'add' && is_int( $f_select_rule ) )
{
	if ( isset( $t_rules[ $f_select_rule ] ) )
	{
		$t_rule = $t_rules[ $f_select_rule ];

		// Add "Copy of" text if necessary to rules being copied
		if ( $f_rule_action === 'copy' )
		{
			$t_rule[ 'description' ] = plugin_lang_get( 'copy_of') . ' ' . $t_rule[ 'description' ];
		}
	}
	else
	{
		$f_rule_action = 'add';
	}
}

ERP_output_config_option( 'rule_action', 'hidden', $f_rule_action );
ERP_output_config_option( 'select_rule', 'hidden', $f_select_rule );

ERP_output_table_open( 'rule_settings' );
ERP_output_config_option( 'enabled', 'boolean', $t_rule );
ERP_output_config_option( 'description', 'string', $t_rule );
ERP_output_table_close();

ERP_output_table_open( 'rule_conditions' );
ERP_output_config_option( 'cond_issue_creation_source', 'dropdown_multiselect', $t_rule[ 'conditions' ], 'print_descriptions_option_list', array_keys( $GLOBALS[ 'g_plugin_cache' ] ) );
ERP_output_config_option( 'cond_mailbox', 'dropdown_multiselect', $t_rule[ 'conditions' ], 'print_descriptions_option_list', plugin_config_get( 'mailboxes' ) );
ERP_output_config_option( 'cond_event_type', 'dropdown_multiselect', $t_rule[ 'conditions' ], 'print_descriptions_option_list', array( 'EVENT_BUGNOTE_ADD', 'EVENT_REPORT_BUG' ) );
ERP_output_config_option( 'cond_issuenote_reporter_accesslevel', 'dropdown_multiselect', $t_rule[ 'conditions' ], 'print_access_levels_option_list' );
ERP_output_config_option( 'cond_issue_reporter', 'dropdown_multiselect', $t_rule[ 'conditions' ], 'print_reporter_option_list' );
ERP_output_config_option( 'cond_issuenote_reporter', 'dropdown_multiselect', $t_rule[ 'conditions' ], 'print_reporter_option_list' );
ERP_output_config_option( 'cond_issue_handler', 'dropdown_multiselect', $t_rule[ 'conditions' ], 'print_handler_option_list' );
ERP_output_config_option( 'cond_email_from', 'string', $t_rule[ 'conditions' ] );
ERP_output_config_option( 'cond_email_to', 'string', $t_rule[ 'conditions' ] );
ERP_output_config_option( 'cond_issue_project', 'dropdown_multiselect', $t_rule[ 'conditions' ], 'print_projects_option_list' );
ERP_output_config_option( 'cond_issue_category', 'dropdown_multiselect', $t_rule[ 'conditions' ], 'print_global_category_option_list' );
ERP_output_config_option( 'cond_issue_priority', 'dropdown_multiselect', $t_rule[ 'conditions' ], 'print_priority_option_list' );
ERP_output_config_option( 'cond_issue_summary', 'string', $t_rule[ 'conditions' ] );
ERP_output_config_option( 'cond_issuenote_description', 'string', $t_rule[ 'conditions' ] );
ERP_output_config_option( 'cond_issuenote_attachments', 'dropdown', $t_rule[ 'conditions' ], 'print_descriptions_option_list', array( '', 'has_attachments', 'no_attachments' ) );
ERP_output_config_option( 'cond_issuenote_attachment_filename', 'string', $t_rule[ 'conditions' ] );
ERP_output_table_close();

ERP_output_table_open( 'rule_actions' );
ERP_output_config_option( 'act_issue_project', 'dropdown_any', $t_rule[ 'actions' ], 'print_projects_option_list', TRUE );
ERP_output_config_option( 'act_issue_category', 'dropdown_any', $t_rule[ 'actions' ], 'print_global_category_option_list' );
ERP_output_config_option( 'act_issue_severity', 'dropdown_any', $t_rule[ 'actions' ], 'print_severity_option_list' );
ERP_output_config_option( 'act_issue_status', 'dropdown_any', $t_rule[ 'actions' ], 'print_status_option_list' );
ERP_output_config_option( 'act_issue_view_state', 'dropdown_any', $t_rule[ 'actions' ], 'print_view_state_option_list' );
ERP_output_config_option( 'act_issuenote_view_state', 'dropdown_any', $t_rule[ 'actions' ], 'print_view_state_option_list' );
ERP_output_config_option( 'act_issue_reproducibility', 'dropdown_any', $t_rule[ 'actions' ], 'print_reproducibility_option_list' );
ERP_output_config_option( 'act_issue_reporter', 'dropdown_any', $t_rule[ 'actions' ], 'print_reporter_option_list' );
ERP_output_config_option( 'act_issuenote_reporter', 'dropdown_any', $t_rule[ 'actions' ], 'print_reporter_option_list' );
ERP_output_config_option( 'act_issue_handler', 'dropdown_any', $t_rule[ 'actions' ], 'print_handler_option_list' );
ERP_output_config_option( 'act_issue_monitor', 'dropdown_multiselect', $t_rule[ 'actions' ], 'print_monitor_option_list' );
ERP_output_config_option( 'act_issue_duedate', 'custom', $t_rule[ 'actions' ], 'print_duedate_option' );
ERP_output_config_option( 'act_issue_priority', 'dropdown_any', $t_rule[ 'actions' ], 'print_priority_option_list' );
ERP_output_config_option( 'act_issue_tag', 'dropdown_multiselect', $t_rule[ 'actions' ], 'print_tag_option_list' );
ERP_output_config_option( 'act_issue_custom_fields', 'custom', $t_rule[ 'actions' ], 'print_custom_fields_options' );
ERP_output_table_close();

ERP_output_table_open( 'rule_exceptions' );
ERP_output_config_option( 'excep_email_from', 'string', $t_rule[ 'exceptions' ] );
ERP_output_config_option( 'excep_issue_summary', 'string', $t_rule[ 'exceptions' ] );
ERP_output_config_option( 'excep_issuenote_description', 'string', $t_rule[ 'exceptions' ] );
ERP_output_config_option( 'excep_issuenote_attachment_filename', 'string', $t_rule[ 'exceptions' ] );
ERP_output_table_close();

ERP_output_table_open();
ERP_output_table_close( $f_rule_action . '_action' );

?>

</form>

<div class="space-10"></div>

<form action="<?php echo plugin_page( $t_this_page )?>" method="post">
<?php echo form_security_field( 'plugin_erp_rule_select' ) ?>
<?php

ERP_output_table_open( 'rules' );
ERP_output_config_option( 'rule_action', 'radio_buttons', $f_rule_action, 'print_rule_action_radio_buttons', $t_rules );
ERP_output_config_option( 'select_rule', 'dropdown', $f_select_rule, 'print_descriptions_option_list', $t_rules );
ERP_output_table_close( 'select_rule' );

?>

</form>

<?php
form_security_purge( 'plugin_erp_rule_select' );

ERP_page_end( __FILE__ );
?>
