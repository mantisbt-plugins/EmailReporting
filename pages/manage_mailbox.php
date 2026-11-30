<?php
auth_reauthenticate( );
access_ensure_global_level( config_get( 'manage_plugin_threshold' ) );

if ( gpc_isset( 'mailbox_action' ) || gpc_isset( 'select_mailbox' ) )
{
	form_security_validate( 'plugin_erp_mailbox_select' );
}

plugin_require_api( 'core/config_api.php' );

$t_this_page = 'manage_mailbox';
ERP_page_begin( $t_this_page );

?>

<form action="<?php echo plugin_page( $t_this_page . '_edit' )?>" method="post">
<?php echo form_security_field( 'plugin_erp_mailbox_edit' ) ?>
<?php

$t_mailboxes = ERP_get_mailboxes();

$f_mailbox_action = gpc_get_string( 'mailbox_action', 'add' );
$f_select_mailbox = ( ( gpc_isset( 'select_mailbox' ) ) ? gpc_get_int( 'select_mailbox' ) : array() );

// the defaults different from the default NULL value
$t_mailbox = ERP_get_default_mailbox();
unset( $t_mailbox[ 'enabled' ] );

if ( $f_mailbox_action !== 'add' && is_int( $f_select_mailbox ) )
{
	if ( isset( $t_mailboxes[ $f_select_mailbox ] ) )
	{
		// merge existing selected mailbox into the default mailbox overwriting existing default values
		$t_mailbox = $t_mailboxes[ $f_select_mailbox ] + $t_mailbox;

		// Add "Copy of" text if necessary to mailboxes being copied
		if ( $f_mailbox_action === 'copy' )
		{
			$t_mailbox[ 'description' ] = plugin_lang_get( 'copy_of') . ' ' . $t_mailbox[ 'description' ];
		}
	}
	else
	{
		$f_mailbox_action = 'add';
	}
}

ERP_output_config_option( 'mailbox_action', 'hidden', $f_mailbox_action );
ERP_output_config_option( 'select_mailbox', 'hidden', $f_select_mailbox );

if ( $f_mailbox_action === 'complete_test' )
{
	ERP_output_note_open();
?>
<p><i class="fa fa-warning"></i> 
<?php echo nl2br( plugin_lang_get( 'complete_test_action_note' ) ) ?>
</p>
<?php
	ERP_output_note_close();
}

ERP_output_table_open( 'mailbox_settings' );
ERP_output_config_option( 'enabled', 'boolean', $t_mailbox );
ERP_output_config_option( 'description', 'string', $t_mailbox );
ERP_output_config_option( 'mailbox_type', 'dropdown', $t_mailbox, 'print_descriptions_option_list', array( 'IMAP', 'POP3' ) + array( 'visibility-controller' => TRUE ) );
ERP_output_config_option( 'hostname', 'string', $t_mailbox );
ERP_output_config_option( 'port', 'integer', $t_mailbox );
ERP_output_config_option( 'encryption', 'dropdown', $t_mailbox, 'print_encryption_option_list' );
ERP_output_config_option( 'ssl_cert_verify', 'boolean', $t_mailbox );
ERP_output_config_option( 'auth_method', 'dropdown', $t_mailbox, 'print_auth_method_option_list', array( 'visibility-controller' => TRUE ) );
ERP_output_table_close();

ERP_output_table_open( 'mailbox_settings_logininfo', array( 'auth_method' => [ '!=' => [ 'XOAUTH2' ] ] ) );
ERP_output_config_option( 'erp_username', 'string', $t_mailbox );
ERP_output_config_option( 'erp_password_v2', 'string_password', $t_mailbox );
ERP_output_table_close();

ERP_output_table_open( 'mailbox_settings_oauth', array( 'auth_method' => [ 'XOAUTH2' ] ) );
ERP_output_config_option( 'oauth_provider', 'dropdown', $t_mailbox, 'print_descriptions_option_list', array( ERP_PROVIDER_GOOGLE, ERP_PROVIDER_MICROSOFT ) + array( 'visibility-controller' => TRUE ) );
ERP_output_table_close();

if ( isset( $t_mailbox[ 'oauth_provider' ], $t_mailbox[ 'auth_method' ] ) && $t_mailbox[ 'auth_method' ] === 'XOAUTH2' )
{
	$t_DOCUMENT_ROOT = realpath( $_SERVER['DOCUMENT_ROOT'] );
	$t_sensitiveFile = ( ( $t_mailbox[ 'oauth_provider' ] === ERP_PROVIDER_GOOGLE ) ? realpath( $t_mailbox[ 'g_serviceAccountCredentials' ] ) : ( ( $t_mailbox[ 'oauth_provider' ] === ERP_PROVIDER_MICROSOFT ) ? realpath( $t_mailbox[ 'm_pfxPath' ] ) : FALSE ) );

	if (
		$t_DOCUMENT_ROOT !== FALSE &&
		$t_sensitiveFile !== FALSE &&
		str_starts_with(
			$t_sensitiveFile,
			$t_DOCUMENT_ROOT . DIRECTORY_SEPARATOR
		)
	)
	{
	ERP_output_note_open();
?>
<p><i class="fa fa-warning"></i> 
<?php echo nl2br( plugin_lang_get( 'sensitive_data_storage' ) ) ?>
</p>
<?php
	ERP_output_note_close();
	}
}

ERP_output_table_open( 'mailbox_settings_oauth_google', array( 'auth_method' => [ 'XOAUTH2' ], 'oauth_provider' => [ ERP_PROVIDER_GOOGLE ] ) );
ERP_output_config_option( 'g_mailbox', 'string', $t_mailbox );
ERP_output_config_option( 'g_serviceAccountCredentials', 'file_string', $t_mailbox );
ERP_output_table_close();

ERP_output_table_open( 'mailbox_settings_oauth_microsoft', array( 'auth_method' => [ 'XOAUTH2' ], 'oauth_provider' => [ ERP_PROVIDER_MICROSOFT ] ) );
ERP_output_config_option( 'm_mailbox', 'string', $t_mailbox );
ERP_output_config_option( 'm_tenantId', 'string', $t_mailbox );
ERP_output_config_option( 'm_clientId', 'string', $t_mailbox );
ERP_output_config_option( 'm_clientSecret_v2', 'string_password', $t_mailbox );
ERP_output_config_option( 'm_pfxPath', 'file_string', $t_mailbox );
ERP_output_config_option( 'm_pfxPassword_v2', 'string_password', $t_mailbox );
ERP_output_table_close();

ERP_output_table_open( 'mailbox_settings_imap', array( 'mailbox_type' => [ 'IMAP' ] ) );
ERP_output_config_option( 'imap_basefolder', 'string', $t_mailbox );
ERP_output_config_option( 'imap_createfolderstructure', 'boolean', $t_mailbox );
ERP_output_table_close();

ERP_output_table_open( 'mailbox_settings_issue' );
ERP_output_config_option( 'project_id', 'dropdown', $t_mailbox, 'print_projects_option_list' );
ERP_output_config_option( 'global_category_id', 'dropdown', $t_mailbox, 'print_global_category_option_list' );
ERP_output_table_close();

event_signal( 'EVENT_ERP_OUTPUT_MAILBOX_FIELDS', $f_select_mailbox );

ERP_output_table_open();
ERP_output_table_close( $f_mailbox_action . '_action' );

echo '<script src="' . plugin_file( 'emailreporting.js' ) .	'"></script>';

?>
</form>

<div class="space-10"></div>

<form action="<?php echo plugin_page( $t_this_page )?>" method="post">
<?php echo form_security_field( 'plugin_erp_mailbox_select' ) ?>
<?php

ERP_output_table_open( 'mailboxes' );
ERP_output_config_option( 'mailbox_action', 'radio_buttons', $f_mailbox_action, 'print_mailbox_action_radio_buttons', $t_mailboxes );
ERP_output_config_option( 'select_mailbox', 'dropdown', $f_select_mailbox, 'print_descriptions_option_list', $t_mailboxes );
ERP_output_table_close( 'select_mailbox' );

?>
</form>

<?php
form_security_purge( 'plugin_erp_mailbox_select' );

ERP_page_end( __FILE__ );
?>
