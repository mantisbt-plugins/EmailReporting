<?php
auth_reauthenticate( );
access_ensure_global_level( config_get( 'manage_plugin_threshold' ) );

form_security_validate( 'plugin_erp_mailbox_edit' );

plugin_require_api( 'core/config_api.php' );

$f_mailbox_action = gpc_get_string( 'mailbox_action' );
$f_select_mailbox = gpc_get_int( 'select_mailbox' );

$t_mailboxes = ERP_get_mailboxes();

if ( $f_mailbox_action === 'add' || $f_mailbox_action === 'copy' || ( ( $f_mailbox_action === 'edit' || $f_mailbox_action === 'test' || $f_mailbox_action === 'complete_test' ) && $f_select_mailbox >= 0 ) )
{
	$t_mailbox = array(
		'enabled'                => gpc_get_int( 'enabled', OFF ),
		'description'            => gpc_get_string( 'description', '' ),
		'mailbox_type'           => gpc_get_string( 'mailbox_type', 'POP3' ),
		'hostname'               => gpc_get_string( 'hostname', '' ),
		'port'                   => gpc_get_string( 'port', '' ), // Leave this as string to allow empty values
		'encryption'             => gpc_get_string( 'encryption', 'None' ),
		'ssl_cert_verify'        => gpc_get_int( 'ssl_cert_verify', ON ),
		'auth_method'            => gpc_get_string( 'auth_method', 'USER' ),
	);

	$t_isOAuth = $t_mailbox[ 'auth_method' ] === 'XOAUTH2';
	if ( !$t_isOAuth )
	{
		$t_mailbox += array(
			'erp_username'           => gpc_get_string( 'erp_username', '' ),
			'erp_password_v2'        => ERP_encrypt_string( gpc_get_string( 'erp_password_v2', '' ) ),
		);
	}

	if ( $t_isOAuth )
	{
		$t_mailbox[ 'oauth_provider' ] = gpc_get_string( 'oauth_provider', '' );
		$t_isGoogle = $t_mailbox[ 'oauth_provider' ] === ERP_PROVIDER_GOOGLE;
		$t_isMicrosoft = $t_mailbox[ 'oauth_provider' ] === ERP_PROVIDER_MICROSOFT;
		if ( $t_isGoogle )
		{
			if ( empty( $t_mailbox[ 'hostname' ] ) )
			{
				$t_mailbox[ 'hostname' ] = ( ( $t_mailbox[ 'mailbox_type' ] === 'IMAP' ) ? 'imap.gmail.com' : 'pop.gmail.com' );
				$t_mailbox[ 'port' ] = '';
				$t_mailbox[ 'encryption' ] = 'SSL';
			}

			$t_mailbox += array(
				'g_mailbox'                   => gpc_get_string( 'g_mailbox', '' ),
				'g_serviceAccountCredentials' => ERP_prepare_directory_string( gpc_get_string( 'g_serviceAccountCredentials', '' ) ),
			);
		}
		elseif ( $t_isMicrosoft )
		{
			if ( empty( $t_mailbox[ 'hostname' ] ) )
			{
				$t_mailbox[ 'hostname' ] = 'outlook.office365.com';
				$t_mailbox[ 'port' ] = '';
				$t_mailbox[ 'encryption' ] = 'SSL';
			}

			$t_mailbox += array(
				'm_mailbox'           => gpc_get_string( 'm_mailbox', '' ),
				'm_tenantId'          => gpc_get_string( 'm_tenantId', '' ),
				'm_clientId'          => gpc_get_string( 'm_clientId', '' ),
				'm_clientSecret_v2'   => ERP_encrypt_string( gpc_get_string( 'm_clientSecret_v2', '' ) ),
				'm_pfxPath'           => ERP_prepare_directory_string( gpc_get_string( 'm_pfxPath', '' ) ),
				'm_pfxPassword_v2'    => ERP_encrypt_string( gpc_get_string( 'm_pfxPassword_v2', '' ) ),
			);
		}
	}

	$t_isImap = $t_mailbox[ 'mailbox_type' ] === 'IMAP';
	if ( $t_isImap )
	{
		$t_mailbox += array(
			'imap_basefolder'               => ERP_prepare_directory_string( gpc_get_string( 'imap_basefolder', '' ), TRUE ),
			'imap_createfolderstructure'    => gpc_get_int( 'imap_createfolderstructure', OFF ),
		);
	}

	$t_mailbox += array(
		'project_id'             => gpc_get_int( 'project_id', 0 ),
		'global_category_id'     => gpc_get_int( 'global_category_id', 0 ),
	);

	$t_plugin_content = gpc_get_string_array( 'plugin_content', array() );

	if ( is_array( $t_plugin_content ) && !empty( $t_plugin_content ) )
	{
		$t_mailbox += array( 'plugin_content' => $t_plugin_content );
	}
}

if ( $f_mailbox_action === 'add' || $f_mailbox_action === 'copy' )
{
	$t_mailboxes[] = $t_mailbox;
}
elseif ( $f_mailbox_action === 'edit' && $f_select_mailbox >= 0 && isset( $t_mailboxes[ $f_select_mailbox ] ) )
{
	$t_mailboxes[ $f_select_mailbox ] = $t_mailbox;
}
elseif ( $f_mailbox_action === 'delete' && $f_select_mailbox >= 0 )
{
	unset( $t_mailboxes[ $f_select_mailbox ] );
}
elseif ( ( $f_mailbox_action === 'test' || $f_mailbox_action === 'complete_test' ) && $f_select_mailbox >= 0 )
{
	$t_no_redirect = TRUE;

	# Verify mailbox - from Recmail by Cas Nuy
	plugin_require_api( 'core/mail_api.php' );

	ERP_page_begin( 'manage_mailbox' );

	echo '<pre>';
	$t_mailbox_api_index = ERP_get_mailbox_api_name();

	$GLOBALS[ $t_mailbox_api_index ] = new ERP_mailbox_api( ( ( $f_mailbox_action === 'complete_test' ) ? FALSE : TRUE ) );
	$GLOBALS[ $t_mailbox_api_index ]->process_mailbox( $f_select_mailbox, $t_mailbox );
	echo '</pre>';

	$t_is_error = ( $GLOBALS[ $t_mailbox_api_index ]->hasError() );
?>
<br /><div class="center">
<?php
	$t_message = '';
	$t_message .= plugin_lang_get( ( ( $t_is_error ) ? 'test_failure' : 'test_success' ) ) . '<br /><br />';

	foreach ( $t_mailbox AS $t_key => $t_value )
	{
		if ( $t_key === 'plugin_content' )
		{
			continue;
		}

		if ( is_array( $t_value ) )
		{
			$t_value = implode( ' - ', $t_value );
		}

		switch ( $t_key )
		{
			// boolean
			case 'enabled':
			case 'ssl_cert_verify':
			case 'imap_createfolderstructure':
				$t_value = ( ( $t_value ) ? lang_get( 'yes' ) : lang_get( 'no' ) );
				break;

			// sensitive information
			case 'erp_password_v2':
			case 'm_clientSecret_v2':
			case 'm_pfxPassword_v2':
				$t_value = '******';
				break;
		}

		if ( $t_key !== 'project_id' && $t_key !== 'global_category_id' )
		{
			$t_message .= plugin_lang_get( $t_key ) . ': ' . string_html_specialchars( $t_value ) . '<br />';
		}
	}

	while ( $GLOBALS[ $t_mailbox_api_index ]->hasError() )
	{
		$t_message .= '<br />' . nl2br( string_html_specialchars( $GLOBALS[ $t_mailbox_api_index ]->getError() ) ) . '<br />';
	}

	if ( ( $t_is_error ) )
	{
		html_operation_failure( plugin_page( 'manage_mailbox', TRUE ), $t_message );
	}
	else
	{
		html_operation_successful( plugin_page( 'manage_mailbox', TRUE ), $t_message );
	}
?>
</div>
<?php
	ERP_page_end( __FILE__ );
}

if( plugin_config_get( 'mailboxes' ) !== $t_mailboxes && ( $f_mailbox_action === 'add' || $f_mailbox_action === 'copy' || ( ( $f_mailbox_action === 'edit' || $f_mailbox_action === 'delete' ) && $f_select_mailbox >= 0 ) ) )
{
	plugin_config_set( 'mailboxes', $t_mailboxes );
}

form_security_purge( 'plugin_erp_mailbox_edit' );

if ( !isset( $t_no_redirect ) )
{
	print_header_redirect( plugin_page( 'manage_mailbox', TRUE ) );
}
