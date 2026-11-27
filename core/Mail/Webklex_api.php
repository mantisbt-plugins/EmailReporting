<?php

declare(strict_types=1);

# Load Composer autoloader module tester
if ( file_exists( __DIR__ . '/vendor/autoload.php' ) )
{
	require_once( __DIR__ . '/vendor/autoload.php' );
}

/**
 * EmailReporting adapter for webklex/php-imap 6.x.
 * Composer: webklex/php-imap
 */

plugin_require_api( 'core/error_api.php' );

abstract class ERP_Transport extends ERP_ErrorHandling
{
	protected bool $_test_only = FALSE;
	protected bool $_ssl_cert_verify = TRUE;

	protected ?object $_mailserver = NULL;
}

class ERP_POP3_Transport extends ERP_Transport
{
	# --------------------
	# Constructor
	public function __construct( bool $p_test_only = FALSE, int|bool $p_ssl_cert_verify = TRUE, int $p_timeout = 30 )
	{
		$this->setError( 'No support for POP3.' );
		return;

		if ( !class_exists( '\Webklex\PHPIMAP\ClientManager' ) )
		{
			$this->setError( 'Webklex/PHP-IMAP composer package missing.' );
			return;
		}
	}

	# --------------------
	# Get supported auth methods
	public function getsupportedAuthMethods(): array
	{
		$t_supportedAuthMethods = array(); // no support POP3: 'USER',

		return( $t_supportedAuthMethods );
	}

	# --------------------
	# Connnect to a mailbox
	public function connect( string $p_hostname, int $p_port, string|FALSE $p_encryption = FALSE ): bool
	{
		$this->__construct();

		return( FALSE );
	}
}

class ERP_IMAP_Transport extends ERP_Transport
{
	private array $_options = array();

	private ?object $_messages = NULL;

	private ?string $_hierarchydelimiter = NULL;

	# --------------------
	# Constructor
	public function __construct( bool $p_test_only = FALSE, int|bool $p_ssl_cert_verify = TRUE, int $p_timeout = 30 )
	{
		$this->_test_only = (bool) $p_test_only;
		$this->_ssl_cert_verify = (bool) $p_ssl_cert_verify;

		$this->_options[ 'validate_cert' ] = $this->_ssl_cert_verify;
		$this->_options[ 'protocol' ] = 'imap';
		$this->_options[ 'timeout' ] = $p_timeout;

		if ( !class_exists( '\Webklex\PHPIMAP\ClientManager' ) )
		{
			$this->setError( 'Webklex/PHP-IMAP composer package missing.' );
			return;
		}
	}

	# --------------------
	# Get supported auth methods
	public function getsupportedAuthMethods(): array
	{
		$t_supportedAuthMethods = array( 'LOGIN', 'PLAIN', 'XOAUTH2' );

		return( $t_supportedAuthMethods );
	}

	# --------------------
	# Connect to a mailbox
	public function connect( string $p_hostname, int $p_port, string|FALSE $p_encryption = FALSE ): bool
	{
		$this->_options[ 'host' ] = $p_hostname;
		$this->_options[ 'port' ] = $p_port;
		$this->_options[ 'encryption' ] = ( ( $p_encryption !== FALSE && $p_encryption !== 'None' ) ? strtolower( $p_encryption ) : FALSE );

		return( TRUE );
	}

	# --------------------
	# Disconnect from a mailbox
	public function disconnect(): bool
	{
		$this->_messages = NULL;
		$this->_hierarchydelimiter = NULL;

		if ( $this->_mailserver === NULL )
		{
			return( TRUE );
		}

		if ( !$this->_mailserver->isConnected() )
		{
			$this->_mailserver = NULL;
			return( TRUE );
		}

		try
		{
			$this->_mailserver->disconnect();
		}
		catch ( \Throwable $t_exception )
		{
			$this->handleThrowable( $t_exception );
			return( FALSE );
		}

		$this->_mailserver = NULL;

		return( TRUE );
	}

	# --------------------
	# Perform the login to the mailbox
	public function login(
		string $p_mailbox_username,
		#[\SensitiveParameter]
		string $p_mailbox_password,
		string $p_mailbox_auth_method
	): bool
	{
		$this->_options[ 'username' ] = $p_mailbox_username;
		$this->_options[ 'password' ] = $p_mailbox_password;
		$this->_options[ 'authentication' ] = ( ( $p_mailbox_auth_method === 'XOAUTH2' ) ? 'oauth' : NULL );

		$this->_messages = NULL;
		$this->_hierarchydelimiter = NULL;
		$this->_mailserver = NULL;

		try
		{
			$t_cm = new \Webklex\PHPIMAP\ClientManager();
			$this->_mailserver = $t_cm->make( $this->_options );

			$this->_mailserver->getConfig()->set( 'options.fetch_body', FALSE );

			$this->runWithErrorAsException( 'connect', $this->_mailserver ); // $this->_mailserver->connect()

			$t_connectresult = $this->_mailserver->isConnected();

			if ( $t_connectresult )
			{
				$t_foldername = $this->_mailserver->getConfig()->get( 'options.common_folders.root' );

				$t_selectresult = $this->selectMailbox( $t_foldername );

				if ( $t_selectresult === FALSE )
				{
					return( FALSE );
				}
			}
			else
			{
				$this->setError( 'Unknown connection state error.' );
				return( FALSE );
			}
		}
		catch ( \Throwable $t_exception )
		{
			$t_additionalstring = ( ( $this->_ssl_cert_verify ) ? "\n" . 'This could possibly be because SSL certificate verification failed.' : '' );
			$t_additionalstring .= ' ' . ( ( $p_mailbox_auth_method === 'XOAUTH2' ) ? "\n" . 'This could possibly be a permission issue where the application has no permission to access the given mailbox.' : '' );
			$t_additionalstring = "\n" . trim( $t_additionalstring );
			$this->handleThrowable( $t_exception, $t_additionalstring );
			return( FALSE );
		}

		return( $t_connectresult );
	}

	# --------------------
	# Return a list of emails in the mailbox
	public function getListing(): array|FALSE
	{
		if ( $this->_test_only )
		{
			return( array() );
		}

		$this->_messages = NULL;

		$t_foldername = $this->getCurrentMailbox();

		if ( $t_foldername === FALSE )
		{
			return( FALSE );
		}

		try
		{
			$t_folder = $this->_mailserver->getFolderByPath( $t_foldername );

			$this->_messages = $t_folder->messages()->setFetchBody( FALSE )->UNDELETED()->get();

			$t_ListMsgs = array();
			foreach ( $this->_messages->keys() AS $t_key )
			{
				$t_ListMsgs[] = (int) $t_key;
			}

			// No sort or UID's as keys. Webklex should already provide a sorted list.
		}
		catch ( \Throwable $t_exception )
		{
			$this->handleThrowable( $t_exception );
			return( FALSE );
		}

		return( $t_ListMsgs );
	}

	# --------------------
	# Check whether a email is deleted
	# If FALSE is returned, check with hasError whether there was an error or if the state is FALSE (not marked as deleted)
	# Webklex returns only the messages with the flag DELETED not set (see getListing)
	public function isDeleted( int $p_msg_id ): bool
	{
		if ( $this->_test_only )
		{
			return( FALSE );
		}

		$t_flag = 'deleted';

		try
		{
			$t_isDeleted = $this->_messages[ $p_msg_id ]->hasFlag( $t_flag );
		}
		catch ( \Throwable $t_exception )
		{
			$this->handleThrowable( $t_exception );
			return( FALSE );
		}

		return( $t_isDeleted );
	}

	# --------------------
	# Return a single raw email
	public function getMsg( int $p_msg_id ): string|FALSE
	{
		if ( $this->_test_only )
		{
			return( '' );
		}

		try
		{
			// Workaround to avoid Webklex parsing the messagebody. Code based on parseBody()
			$this->_messages[ $p_msg_id ]->getClient()->openFolder( $this->_messages[ $p_msg_id ]->getFolderPath() );

			$t_sequence_id = $this->_messages[ $p_msg_id ]->getSequenceId();
			try
			{
				$t_contents = $this->_messages[ $p_msg_id ]->getClient()->getConnection()->content( array( $t_sequence_id ), $this->_messages[ $p_msg_id ]->getClient()->rfc, $this->_messages[ $p_msg_id ]->getSequence() )->validatedData();
			}
			catch ( \Webklex\PHPIMAP\Exceptions\RuntimeException $e )
			{
				throw new \Webklex\PHPIMAP\Exceptions\MessageContentFetchingException( "failed to fetch content", 0, $e );
			}

			if ( !isset( $t_contents[ $t_sequence_id ] ) )
			{
				throw new \Webklex\PHPIMAP\Exceptions\MessageContentFetchingException( "no content found", 0 );
			}
			$t_content = $t_contents[ $t_sequence_id ];
			// Workaround end.

			$t_rawmessage = rtrim( (string) $this->_messages[ $p_msg_id ]->getHeader()->raw ) . "\r\n\r\n" . ltrim( (string) $t_content );
		}
		catch ( \Throwable $t_exception )
		{
			$this->handleThrowable( $t_exception );
			return( FALSE );
		}

		return( $t_rawmessage );
	}

	# --------------------
	# Delete a single email from a mailbox
	public function deleteMsg( int $p_msg_id ): bool
	{
		if ( $this->_test_only )
		{
			return( TRUE );
		}

		try
		{
			$t_deleteresult = $this->_messages[ $p_msg_id ]->delete( FALSE );
		}
		catch ( \Throwable $t_exception )
		{
			$this->handleThrowable( $t_exception );
			return( FALSE );
		}

		return( $t_deleteresult );
	}

	# --------------------
	# Get the hierarchy delimiter
	#
	# Webklex uses the configured hierarchy delimiter.
	# Most IMAP servers use "/", but some servers may require ".".
	# Webklex does not perform a delimiter detection (last checked on 6.1.0)
	private function getHierarchyDelimiter(): string|FALSE
	{
		if ( $this->_hierarchydelimiter === NULL )
		{
			try
			{
				$t_hierarchydelimiter = $this->_mailserver->getConfig()->get( 'options.delimiter' );
			}
			catch ( \Throwable $t_exception )
			{
				$this->handleThrowable( $t_exception );
				return( FALSE );
			}

			$this->_hierarchydelimiter = $t_hierarchydelimiter;
		}

		return( $this->_hierarchydelimiter );
	}

	# --------------------
	# Prepare foldername
	# All p_foldernames should use / as folder separator
	private function prepareFoldername( string $p_foldername ): string|FALSE
	{
		$t_hierarchydelimiter = $this->getHierarchyDelimiter();

		if ( $t_hierarchydelimiter === FALSE )
		{
			return( FALSE );
		}

		$t_foldername = $p_foldername;
		if ( $t_hierarchydelimiter !== '/' )
		{
			$t_foldername = str_replace( '/', $t_hierarchydelimiter, $t_foldername );
		}

		// Webklex handles this
		//$t_foldername = mb_convert_encoding( $t_foldername, "UTF7-IMAP" );

		return( $t_foldername );
	}

	# --------------------
	# Get the current folder for the mailbox
	public function getCurrentMailbox(): string|FALSE
	{
		try
		{
			$t_getCurrentMailbox = $this->_mailserver->getActiveFolder();

			// Need to catch the NULL value since we cannot return it. Happens with _test_only
			if ( $t_getCurrentMailbox === NULL )
			{
				if ( $this->_test_only )
				{
					$t_getCurrentMailbox = 'INBOX';
				}
				else
				{
					$this->setError( 'No current mailbox set.' );
					return( FALSE );
				}
			}
		}
		catch ( \Throwable $t_exception )
		{
			$this->handleThrowable( $t_exception );
			return( FALSE );
		}

		return( $t_getCurrentMailbox );
	}

	# --------------------
	# Check whether a folder exists.
	# If FALSE is returned, check with hasError whether there was an error or if the folder did not exist
	public function mailboxExist( string $p_foldername ): bool
	{
		$t_foldername = $this->prepareFoldername( $p_foldername );

		if ( $t_foldername === FALSE )
		{
			return( FALSE );
		}

		try
		{
			$t_folders = $this->_mailserver->getFolders( FALSE );

			if ( count( $t_folders ) > 0 )
			{
				foreach ( $t_folders AS $t_folder )
				{
					if ( $t_folder->path === $t_foldername )
					{
						return( TRUE );
					}
				}
			}
		}
		catch ( \Throwable $t_exception )
		{
			$this->handleThrowable( $t_exception );
			return( FALSE );
		}

		return( FALSE );
	}

	# --------------------
	# Select a mailbox folder
	public function selectMailbox( string $p_foldername ): bool
	{
		$this->_messages = NULL;

		$t_foldername = $this->prepareFoldername( $p_foldername );

		if ( $t_foldername === FALSE )
		{
			return( FALSE );
		}

		try
		{
			$this->_mailserver->openFolder( $t_foldername );
		}
		catch ( \Throwable $t_exception )
		{
			$this->handleThrowable( $t_exception );
			return( FALSE );
		}

		return( TRUE );
	}

	# --------------------
	# Create the mailbox folder
	public function createMailbox( string $p_foldername ): bool
	{
		if ( $this->_test_only )
		{
			return( TRUE );
		}

		$t_foldername = $this->prepareFoldername( $p_foldername );

		if ( $t_foldername === FALSE )
		{
			return( FALSE );
		}

		try
		{
			$this->_mailserver->createFolder( $t_foldername, FALSE );
		}
		catch ( \Throwable $t_exception )
		{
			$this->handleThrowable( $t_exception );
			return( FALSE );
		}

		return( TRUE );
	}

	# --------------------
	# Expunge deleted email from current folder
	public function expunge(): bool
	{
		if ( $this->_test_only )
		{
			return( TRUE );
		}

		try
		{
			$this->_mailserver->expunge();
		}
		catch ( \Throwable $t_exception )
		{
			$this->handleThrowable( $t_exception );
			return( FALSE );
		}

		return( TRUE );
	}
}

?>
