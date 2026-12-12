<?php

class ERP_Mail_Parser
{
	private $_parse_html = FALSE;
	private $_parse_tnef = FALSE;
	private $_process_markdown = FALSE;
	private $_encoding = 'UTF-8';
	private $_add_attachments = TRUE;
	private $_debug = FALSE;
	private $_show_mem_usage = FALSE;
	private $_memory_limit = FALSE;
	private $_mailbox_starttime = NULL;

	private $_file;
	private $_content;

	private $_from = '';
	private $_to = '';
	private $_cc = '';
	private $_subject = '';
	private $_def_charset = 'auto';
	private $_fallback_charset = 'ASCII';
	private $_priority = NULL;
	private $_messageid = '';
	private $_references = array();
	private $_inreplyto = '';
	private $_body = '';
	private $_parts = array();
	private $_ctype = array();
	private $_is_auto_reply = FALSE;
	private $_is_calendar = FALSE;
	private $_signature = array( 'status' => 'none', 'signers' => array() );

	private $_mb_list_encodings = array();

	/**
	* Workaround charsets that don't work with mbstring functions.
	*
	* The keys in this array should be lowercase
	*
	* @access private
	*
	* mbstring functions do not handle the 'ks_c_5601-1987' &
	* 'ks_c_5601-1989' charsets. However, these charsets are used, for
	* example, by various versions of Outlook to send Korean characters.
	* Use UHC (CP949) encoding instead. See, e.g.,
	* http://lists.w3.org/Archives/Public/ietf-charsets/2001AprJun/0030.html */
	private $_mbstring_unsupportedcharsets = array(
    	// Korean KSC aliases
		'ks_c_5601-1987' => 'UHC', // Proper mapping for the way Legacy Outlook uses it 
		'ks_c_5601-1989' => 'EUC-KR',

		// us-ascii missing from older PHP versions 
		'us-ascii'       => 'ASCII',

		// Chinese
		'big5'           => 'BIG-5',
	);

	public function __construct( $options, $mailbox_starttime = NULL )
	{
		foreach ( $options AS $name => $value )
		{
			$t_option_name = '_' . $name;
			if ( isset( $this->$t_option_name ) )
			{
				$this->$t_option_name = $value;
			}
			else
			{
				echo 'Unknown option received: ' . $t_option_name;
			}
		}

		$this->_mailbox_starttime = $mailbox_starttime;

		$this->prepare_mb_list_encodings();

		if ( $this->_debug )
		{
			$this->_memory_limit = ini_get( 'memory_limit' );
		}
	}

	/**
	* Prepare mbstring encodings supported charsets table
	*
	* @access private
	**/
	private function prepare_mb_list_encodings()
	{
		if ( extension_loaded( 'mbstring' ) )
		{
			$this->_encoding = strtolower( $this->_encoding );

			$t_charset_list = mb_list_encodings();

			$t_charset_list = array_diff( $t_charset_list, array( 'BASE64', 'UUENCODE', 'HTML-ENTITIES', 'Quoted-Printable' ) );

			// This function does not exist in version older then PHP 5.3.0
			if ( function_exists( 'mb_encoding_aliases' ) )
			{
				$t_encoding_aliases = array();
				foreach ( $t_charset_list AS $t_value )
				{
					$t_encoding_aliases = array_merge( $t_encoding_aliases, mb_encoding_aliases( $t_value ) );
				}

				$t_charset_list = array_merge( $t_charset_list, $t_encoding_aliases );
			}

			$r_charset_list = array();
			foreach ( $t_charset_list AS $t_value )
			{
				$r_charset_list[ strtolower( $t_value ) ] = $t_value;
			}

			$this->_mb_list_encodings = $r_charset_list + $this->_mbstring_unsupportedcharsets;
			$this->_fallback_charset = strtolower( trim( $this->_fallback_charset ) );
			$this->_def_charset = strtolower( trim( $this->_def_charset ) );
		}
	}

	# Passed by reference to minimise memory usage when
	# handling large amounts of mailbox data.
	public function setInputString( &$content )
	{
		$this->_file = NULL;
		$this->_content = $content;
	}

	public function setInputFile( $file )
	{
		$this->_file = $file;
		$this->_content = file_get_contents( $this->_file );
	}

	/**
	* Convert body encoding as necessary.
	*
	* First try this using mbstring. If that fails attempt iconv.
	*
	* @access private
	**/
	private function process_body_encoding( $encode, $charset )
	{
		if ( extension_loaded( 'mbstring' ) )
		{
			if ( empty( $charset ) || $charset === 'auto' )
			{
				$charset = mb_detect_encoding( $encode, $this->_def_charset );
			}

			if ( $charset === FALSE )
			{
				echo "\n" . 'Message: Charset not detected: ' . "\n";
				$charset = $this->_fallback_charset;
			}

			$charset = strtolower( trim( $charset ) );

			if ( $this->_encoding !== $charset )
			{
				if ( isset( $this->_mb_list_encodings[ $charset ] ) )
				{
					$t_encode = mb_convert_encoding( $encode, $this->_encoding, $this->_mb_list_encodings[ $charset ] );
				}
				elseif ( extension_loaded( 'iconv' ) )
				{
					$t_encode = @iconv( $charset, $this->_encoding . '//TRANSLIT', $encode );
				}
				else
				{
					echo "\n" . 'Message: Charset not supported: ' . string_html_specialchars( $charset ) . "\n";
					$t_encode = FALSE;
				}

				if ( $t_encode !== FALSE )
				{
					$encode = $t_encode;
				}
			}

			// Conversion can fail (e.g. iconv with an unknown charset) leaving the raw bytes, make sure the result is valid
			if ( !mb_check_encoding( $encode, $this->_encoding ) )
			{
				// Destroying any invalid bytes that could cause issues
				$encode = mb_scrub( (string) $encode, $this->_encoding );
			}

			# Should only do this when charset is UTF-8
			if ( $this->_encoding === $charset || ( isset( $t_encode ) && $t_encode !== FALSE ) )
			{
				// Replace non-breakable space with normal space
				$encode = str_replace( "\xC2\xA0" , ' ', $encode );
				// Remove any invisible unicode control format characters
				// https://www.fileformat.info/info/unicode/category/Cf/index.htm
				$encode = preg_replace( '/\p{Cf}+/u', '', $encode );
			}
		}

		return( $encode );
	}

	/**
	* Convert header encoding as necessary
	*
	* First try this using mbstring. If that fails attempt iconv.
	*
	* @access private
	**/
	private function process_header_encoding( $encode )
	{
		$use_fallback = FALSE;
		if ( extension_loaded( 'mbstring' ) )
		{
			$t_encode = $encode;
			// Code based on mimedecode function _decodeHeader
			$encoded_words_regex = "/(=\?([^?]+)\?(q|b)\?([^?]*)\?=)/i";
			while ( preg_match( $encoded_words_regex, $t_encode, $matches ) )
			{
				$encoded  = $matches[1];
				$charset  = $matches[2];
				$encoding = $matches[3];
				$text     = $matches[4];

				if ( isset( $this->_mb_list_encodings[ strtolower( trim( $charset ) ) ] ) )
				{
					$charset = strtolower( trim( $charset ) );
					$charset = $this->_mb_list_encodings[ $charset ];

					// mb_decode_mimeheader leaves underscores where there should be spaces incase of quoted-printable mimeheaders. Applying workaround.
					if ( strtolower( $encoding ) === 'q' )
					{
						$text = str_replace( '_', ' ', $text );
					}

					$encode_part = mb_decode_mimeheader( '=?' . $charset . '?' . $encoding . '?' . $text . '?=' );
				}
				elseif ( extension_loaded( 'iconv' ) )
				{
					$encode_part = @iconv_mime_decode( '=?' . $charset . '?' . $encoding . '?' . $text . '?=', 0, $this->_encoding );
				}
				else
				{
					echo "\n" . 'Message: Charset not supported: ' . string_html_specialchars( $charset ) . "\n";
					$use_fallback = TRUE;
					break;
				}

				if ( $encode_part !== FALSE )
				{
					$t_encode = str_replace( $encoded, $encode_part, $t_encode );
				}
				else
				{
					$use_fallback = TRUE;
					break;
				}
			}

			// If any encoded-words are left then mb_decode_mimeheader did not work as intended. Performing fallback
			if ( preg_match( $encoded_words_regex, $t_encode ) )
			{
				$use_fallback = TRUE;
			}
		}

		if ( !extension_loaded( 'mbstring' ) || $use_fallback === TRUE )
		{
			$decoder = new Mail_mimeDecode( NULL );
			$t_encode = $decoder->_decodeHeader( $encode );

			if ( extension_loaded( 'mbstring' ) && $use_fallback === TRUE )
			{
				// Destroying invalid characters and possibly valid utf8 characters incase of a fallback situation
				$t_encode = $this->process_body_encoding( $t_encode, $this->_fallback_charset );
			}
		}

		if ( extension_loaded( 'mbstring' ) )
		{
			$t_encode = mb_scrub( (string) $t_encode, $this->_encoding );
		}

		return( $t_encode );
	}

	# --------------------
	# Mail_mimeDecode returns repeated headers as an array, reduce these to a single string
	# References and In-Reply-To are merged, for all other headers the first occurrence is used
	private function normalize_headers( &$p_structure )
	{
		if ( !is_object( $p_structure ) )
		{
			return;
		}

		if ( isset( $p_structure->headers ) && is_array( $p_structure->headers ) )
		{
			foreach ( $p_structure->headers AS $t_name => $t_value )
			{
				if ( is_array( $t_value ) )
				{
					$p_structure->headers[ $t_name ] = ( ( $t_name === 'references' || $t_name === 'in-reply-to' ) ? implode( ' ', array_map( 'strval', $t_value ) ) : (string) reset( $t_value ) );
				}
			}
		}

		if ( isset( $p_structure->parts ) && is_array( $p_structure->parts ) )
		{
			foreach ( $p_structure->parts AS $t_key => $t_part )
			{
				if ( is_object( $t_part ) )
				{
					$this->normalize_headers( $p_structure->parts[ $t_key ] );
				}
			}
		}
	}

	# Passed by reference to minimise memory usage when
	# handling large amounts of mailbox data.
	private function decode( &$email )
	{
		$decoder = new Mail_mimeDecode( $email );
		$email = NULL;
		$decoder->_input = NULL;

		$this->show_memory_usage( 'mimeDecode initiated' );

		$params['include_bodies'] = TRUE;
		$params['decode_bodies'] = TRUE;
		$params['decode_headers'] = FALSE;
		$params['rfc_822bodies'] = FALSE;

		$structure = $decoder->decode( $params );
		$this->normalize_headers( $structure );

		$this->show_memory_usage( 'mimeDecode finished' );

		return( $structure );
	}

	# --------------------
	# Passed by reference required for reassigning $structure
	#
	# @TODO Support cryptographic verification of multipart/signed messages.
	# S/MIME (application/pkcs7-signature) requires PKCS#7/CMS verification, -> Implemented
	# OpenPGP/MIME (application/pgp-signature) requires separate handling. -> Not implemented
	# Verification must use the original, unmodified MIME representation.
	private function parse_signed_content( &$structure )
	{
		if ( is_object( $structure ) )
		{
			if ( 'multipart' === strtolower( $structure->ctype_primary ) && 'signed' === strtolower( $structure->ctype_secondary ) && isset( $structure->parts[ 'msg_body' ] ) )
			{
				$structure_signed = $this->decode( $structure->parts[ 'msg_body' ] );
				unset( $structure->parts[ 'msg_body' ], $structure->parts[ 'sig_hdr' ], $structure->parts[ 'sig_body' ] );

				if ( !is_object( $structure_signed ) )
				{
					return( FALSE );
				}

				$t_outer = (array) $structure;
				$t_inner = (array) $structure_signed;
				$t_inner_headers = array_intersect_key(
					( $t_inner[ 'headers' ] ?? array() ),
					array_flip( array( 'content-type', 'content-transfer-encoding', 'content-disposition', 'content-description' ) )
				);
				unset( $t_inner[ 'headers' ] );
				$t_merged = array_replace_recursive( $t_outer, $t_inner ); // body, parts, ctype_*
				$t_merged[ 'headers' ] = array_replace( ( $t_outer[ 'headers' ] ?? array() ), $t_inner_headers );
				$structure = (object) $t_merged;
			}
		}

		return( TRUE );
	}

	# --------------------
	# Verify the signature of a top-level multipart/signed S/MIME message
	# Currently does not affect actual processing
	# status: none, unsupported, unverified, invalid (tampered), untrusted (integrity OK, chain not trusted), valid
	#
	# Passed by reference required for reassigning $structure
	private function verify_signature( $p_structure, &$p_raw )
	{
		$v_result = array( 'status' => 'none', 'signers' => array() );

		if ( !is_object( $p_structure ) || 'multipart' !== strtolower( (string) $p_structure->ctype_primary ) || 'signed' !== strtolower( (string) $p_structure->ctype_secondary ) )
		{
			return( $v_result );
		}

		$t_protocol = strtolower( (string) ( $p_structure->ctype_parameters[ 'protocol' ] ?? '' ) );

		if ( !in_array( $t_protocol, array( 'application/pkcs7-signature', 'application/x-pkcs7-signature' ), TRUE ) || !function_exists( 'openssl_pkcs7_verify' ) )
		{
			$v_result[ 'status' ] = 'unsupported'; // e.g. PGP
			return( $v_result );
		}

		$t_message_file = tempnam( sys_get_temp_dir(), 'erp_smime_' );
		$t_signers_file = tempnam( sys_get_temp_dir(), 'erp_smime_' );

		if ( $t_message_file === FALSE || $t_signers_file === FALSE )
		{
			$v_result[ 'status' ] = 'unverified';
			return( $v_result );
		}

		try
		{
			file_put_contents( $t_message_file, $p_raw );

			// Integrity first (no trust chain), then the full chain check
			$t_integrity = openssl_pkcs7_verify( $t_message_file, PKCS7_NOVERIFY, $t_signers_file );

			if ( $t_integrity === TRUE )
			{
				$v_result[ 'status' ] = ( ( openssl_pkcs7_verify( $t_message_file, 0 ) === TRUE ) ? 'valid' : 'untrusted' );

				preg_match_all( '/-----BEGIN CERTIFICATE-----.+?-----END CERTIFICATE-----/s', (string) file_get_contents( $t_signers_file ), $t_pems );

				foreach ( $t_pems[ 0 ] AS $t_pem )
				{
					$t_cert = openssl_x509_parse( $t_pem );

					if ( $t_cert !== FALSE )
					{
						if ( isset( $t_cert[ 'subject' ][ 'emailAddress' ] ) )
						{
							$v_result[ 'signers' ][] = strtolower( (string) $t_cert[ 'subject' ][ 'emailAddress' ] );
						}

						foreach ( explode( ',', (string) ( $t_cert[ 'extensions' ][ 'subjectAltName' ] ?? '' ) ) AS $t_san )
						{
							if ( stripos( trim( $t_san ), 'email:' ) === 0 )
							{
								$v_result[ 'signers' ][] = strtolower( trim( substr( trim( $t_san ), 6 ) ) );
							}
						}
					}
				}

				$v_result[ 'signers' ] = array_values( array_unique( $v_result[ 'signers' ] ) );
			}
			else
			{
				$v_result[ 'status' ] = ( ( $t_integrity === FALSE ) ? 'invalid' : 'unverified' );
			}
		}
		finally
		{
			@unlink( $t_message_file );
			@unlink( $t_signers_file );
		}

		return( $v_result );
	}

	public function parse()
	{
		if ( empty( $this->_content ) )
		{
			return( FALSE );
		}

		$this->show_memory_usage( 'Start parse' );

		// decode() empties $this->_content (by reference), so keep a copy when the message may be signed
		$t_raw_content = ( ( stripos( $this->_content, 'multipart/signed' ) !== FALSE ) ? $this->_content : NULL );

		$structure = $this->decode( $this->_content );
		$this->_signature = $this->verify_signature( $structure, $t_raw_content );
		unset( $t_raw_content );
		$this->_content = NULL;

		if ( !is_object( $structure ) )
		{
			return( FALSE );
		}

		$t_result = $this->parse_signed_content( $structure );

		if ( $t_result === FALSE || !is_object( $structure ) )
		{
			return( FALSE );
		}

		$this->show_memory_usage( 'Start parse structure' );

		$this->parseStructure( $structure );

		return( TRUE );
	}

	public function from()
	{
		return( $this->_from );
	}

	public function to()
	{
		return( $this->_to );
	}

	public function cc()
	{
		return( $this->_cc );
	}

	public function subject()
	{
		return( $this->_subject );
	}

	public function priority()
	{
		return( (string) $this->_priority );
	}

	public function messageid()
	{
		return( $this->_messageid );
	}

	public function references()
	{
		return( $this->_references );
	}

	public function inreplyto()
	{
		return( $this->_inreplyto );
	}

	public function body()
	{
		return( $this->_body );
	}

	public function parts()
	{
		return( $this->_parts );
	}

	public function is_auto_reply()
	{
		return( $this->_is_auto_reply );
	}

	public function is_calendar()
	{
		return( $this->_is_calendar );
	}

	public function signature()
	{
		return( $this->_signature );
	}

	private function parseStructure( $structure )
	{
		if ( isset( $structure->headers[ 'from' ] ) )
		{
			$this->setFrom( $structure->headers[ 'from' ] );
		}

		if ( isset( $structure->headers[ 'subject' ] ) )
		{
			$this->setSubject( $structure->headers[ 'subject' ] );
		}

		// Clients MAY use a Priority, X-Priority, or X-MSMail-Priority header instead of an Importance header to set the value of the PidTagImportance property. However, if an Importance header is present, MIME readers SHOULD use its value in preference to any of the others.
		// Source: https://learn.microsoft.com/en-us/openspecs/exchange_server_protocols/ms-oxcmail/2bb19f1b-b35e-4966-b1cb-1afd044e83ab
		if ( isset( $structure->headers[ 'importance' ] ) )
		{
			$this->setPriority( $structure->headers[ 'importance' ] );
		}
		elseif ( isset( $structure->headers[ 'priority' ] ) )
		{
			$this->setPriority( $structure->headers[ 'priority' ] );
		}
		elseif ( isset( $structure->headers[ 'x-priority' ] ) )
		{
			$this->setPriority( $structure->headers[ 'x-priority' ] );
		}
		elseif ( isset( $structure->headers[ 'x-msmail-priority' ] ) )
		{
			$this->setPriority( $structure->headers[ 'x-msmail-priority' ] );
		}

		if ( isset( $structure->headers[ 'message-id' ] ) )
		{
			$this->setMessageId( $structure->headers[ 'message-id' ] );
		}

		if ( isset( $structure->headers[ 'references' ] ) )
		{
			$this->setReferences( $structure->headers[ 'references' ] );
		}

		if ( isset( $structure->headers[ 'in-reply-to' ] ) )
		{
			$this->setInReplyTo( $structure->headers[ 'in-reply-to' ] );
		}

		if ( isset( $structure->body ) )
		{
			$t_body_charset = '';
			if ( isset( $structure->ctype_parameters[ 'charset' ] ) )
			{
				$t_body_charset = $structure->ctype_parameters[ 'charset' ];
			}

			$this->setBody( $structure->body, $structure->ctype_primary, $structure->ctype_secondary, $t_body_charset );
		}

		if ( isset( $structure->parts ) )
		{
			$this->setParts( $structure->parts );
		}

		if ( isset( $structure->headers[ 'to' ] ) )
		{
			$this->setTo( $structure->headers[ 'to' ] );
		}

		if ( isset( $structure->headers[ 'cc' ] ) )
		{
			$this->setCc( $structure->headers[ 'cc' ] );
		}

		/*
		 * check if the email is an out of office auto reply:
		 * Based on:
		 * - https://www.jitbit.com/maxblog/18-detecting-outlook-autoreplyout-of-office-emails-and-x-auto-response-suppress-header/
		 * - https://stackoverflow.com/questions/9426801/detect-auto-reply-emails-programmatically
		 * - https://www.arp242.net/autoreply.html
		*/
		if (
			isset( $structure->headers[ 'x-autoreply' ] ) ||
			isset( $structure->headers[ 'x-autorespond' ] ) ||
			isset( $structure->headers[ 'x-ag-autoreply' ] ) ||
			( isset( $structure->headers[ 'auto-submitted' ] ) && strtolower( $structure->headers[ 'auto-submitted' ] ) === 'auto-replied' ) ||
			( isset( $structure->headers[ 'precedence' ] ) && strtolower( $structure->headers[ 'precedence' ] ) === 'auto_reply' )
		)
		{
			$this->setAutoReply( TRUE );
		}

		if ( $this->has_calendar_part( $structure ) )
		{
			$this->setIsCalendar( TRUE );
		}
	}

	/**
	 * Based on work from @janpekar for imatic/EmailReporting fork
	 *
	 * Looks for a text/calendar part that the sending client meant as a calendar
	 * message: one that carries a "method" parameter (text/calendar; method=REPLY),
	 * or an unnamed part that is not an attachment (the inline part clients render
	 * as the invitation).
	 *
	 * An .ics file somebody attached by hand to an ordinary email is a named file or
	 * an attachment, so that email is still processed, unless the part carries a
	 * "method" parameter. Forwarded emails (message/rfc822) are not searched: a
	 * forward is something a person did on purpose.
	 */
	private function has_calendar_part( $p_part )
	{
		$t_primary = ( ( isset( $p_part->ctype_primary ) ) ? strtolower( (string) $p_part->ctype_primary ) : '' );
		$t_secondary = ( ( isset( $p_part->ctype_secondary ) ) ? strtolower( (string) $p_part->ctype_secondary ) : '' );

		if ( $this->_is_calendar === TRUE )
		{
			return( TRUE );
		}

		if ( 'message' === $t_primary )
		{
			return( FALSE );
		}

		if ( 'text' === $t_primary && 'calendar' === $t_secondary )
		{
			if ( isset( $p_part->ctype_parameters[ 'method' ] ) && trim( (string) $p_part->ctype_parameters[ 'method' ] ) !== '' )
			{
				return( TRUE );
			}

			$t_disposition = ( ( isset( $p_part->disposition ) ) ? strtolower( trim( (string) $p_part->disposition ) ) : '' );
			$t_has_filename = ( isset( $p_part->ctype_parameters[ 'name' ] ) || isset( $p_part->d_parameters[ 'filename' ] ) );

			return( 'attachment' !== $t_disposition && !$t_has_filename );
		}

		return( FALSE );
	}

	private function setFrom( $from )
	{
		$this->_from = $this->process_header_encoding( $from );
	}

	private function setTo( $to )
	{
		$this->_to = $this->process_header_encoding( $to );
	}

	private function setCc( $cc )
	{
		$this->_cc = $this->process_header_encoding( $cc );
	}

	private function setSubject( $subject )
	{
		$this->_subject = $this->process_header_encoding( $subject );
	}

	private function setMessageId( $p_messageid )
	{
		$t_messageid = $this->extractMessageIds( $p_messageid );

		$t_count = count( $t_messageid );
		if ( $t_count === 1 )
		{
			$this->_messageid = $t_messageid[ 0 ];
			return;
		}

		if ( $t_count > 1 )
		{
			$this->setReferences( $p_messageid );
			return;
		}

		$this->_messageid = trim( (string) $p_messageid );
	}

	private function setReferences( $p_references )
	{
		$t_references = $this->extractMessageIds( $p_references );

		$this->_references = array_merge( $this->_references, $t_references );
	}

	private function setInReplyTo( $p_inreplyto )
	{
		$t_inreplyto = $this->extractMessageIds( $p_inreplyto );

		$t_count = count( $t_inreplyto );
		if ( $t_count === 1 )
		{
			$this->_inreplyto = $t_inreplyto[ 0 ];
			return;
		}

		if ( $t_count > 1 )
		{
			$this->setReferences( $p_inreplyto );
			return;
		}

		$this->_inreplyto = trim( (string) $p_inreplyto );
	}

	private function setPriority( $priority )
	{
		if ( $this->_priority === NULL )
		{
			$this->_priority = $priority;
		}
	}

	private function setContentType( $primary, $secondary )
	{
		$this->_ctype['primary'] = strtolower( $primary );
		$this->_ctype['secondary'] = strtolower( $secondary );
	}

	private function setAutoReply( $isAutoReply )
	{
		$this->_is_auto_reply = (bool) $isAutoReply;
	}

	private function setIsCalendar( $isCalendar )
	{
		if ( $this->_is_calendar === TRUE )
		{
			return;
		}

		$this->_is_calendar = (bool) $isCalendar;
	}

	private function setBody( $body, $ctype_primary, $ctype_secondary, $charset )
	{
		if ( is_blank( $body ) )
		{
			return( NULL );
		}

		if ( !is_blank( $this->_body ) )
		{
			return( FALSE );
		}

		$this->setContentType( $ctype_primary, $ctype_secondary );

		$body = str_replace(array("\r\n", "\r"), "\n", $body);
		$body = $this->process_body_encoding( $body, $charset );

		if ( 'text' === $this->_ctype['primary'] && 'plain' === $this->_ctype['secondary'] )
		{
			// We need to escape any markdown characters present for plaintext emails
			if ( $this->_process_markdown )
			{
				$escapemarkdown = new Markdownify\Converter();
				$escapeInText = $escapemarkdown->getescapeInText();
				$body = preg_replace( $escapeInText['search'], $escapeInText['replace'], $body );
			}

			$this->_body = $body;
		}
		elseif ( $this->_parse_html && 'text' === $this->_ctype['primary'] && 'html' === $this->_ctype['secondary'] )
		{
			if ( $this->_process_markdown )
			{
				$html2markdown = new Markdownify\ConverterExtra();
				$html2markdown->setKeepHTML( FALSE );
				$html2markdown->setaddCssClass( FALSE );
				$html2markdown->setLinkPosition($html2markdown::LINK_IN_PARAGRAPH); 
				$body = $html2markdown->parseString( $body );
				$this->_body = $body;
			}
			else
			{
				$htmlToText = new PHPCore\SimpleHtmlDom\HtmlDocument( NULL, TRUE, TRUE, $this->_encoding, FALSE );
				$htmlToText->load( $body, TRUE, FALSE );

				// extract text from HTML
				$this->_body = $htmlToText->plaintext;
			}
		}
		else
		{
			return( FALSE );
		}

		$this->_body = trim( (string)$this->_body );

		return( TRUE );
	}

	private function setParts( $parts, $attachment = FALSE, $p_attached_email_subject = NULL )
	{
		if ( empty( $parts ) )
		{
			return;
		}

		if ( !array_key_exists( 0, $parts ) )
		{
			echo "\n" . 'EmailReporting can\'t handle this mime part. Please report this to the EmailReporting project developers' . "\n" . 'Array key: ' . key( $parts ) . "\n";

			return;
		}
	
		$i = 0;
		$i_fallback = 1;

		if ( $attachment === TRUE && $p_attached_email_subject === NULL && !empty( $parts[ $i ]->headers[ 'subject' ] ) )
		{
			$p_attached_email_subject = $parts[ $i ]->headers[ 'subject' ];
		}

		$parts[ $i ]->ctype_primary = strtolower( $parts[ $i ]->ctype_primary );
		$parts[ $i ]->ctype_secondary = strtolower( $parts[ $i ]->ctype_secondary );
		if ( 'text' === $parts[ $i ]->ctype_primary && in_array( $parts[ $i ]->ctype_secondary, array( 'plain', 'html' ), TRUE ) )
		{
			$t_stop_part = FALSE;

			// We prefer the plaintext body if markdown is disabled. We prefer the html body if markdown is enabled
			// It must only have 2 parts. Most likely one is text/html and one is text/plain
			if ( count( $parts ) === 2 )
			{
				$parts[ $i + 1 ]->ctype_primary = strtolower( $parts[ $i + 1 ]->ctype_primary );
				$parts[ $i + 1 ]->ctype_secondary = strtolower( $parts[ $i + 1 ]->ctype_secondary );
				if (
					!isset( $parts[ $i ]->parts ) && !isset( $parts[ $i + 1 ]->parts ) &&
					'text' === $parts[ $i + 1 ]->ctype_primary &&
					in_array( $parts[ $i + 1 ]->ctype_secondary, array( 'plain', 'html' ), TRUE ) &&
					$parts[ $i ]->ctype_secondary !== $parts[ $i + 1 ]->ctype_secondary
				)
				{
					if ( ( $parts[ $i ]->ctype_secondary === 'plain' && $this->_parse_html && $this->_process_markdown ) ||
						( $parts[ $i ]->ctype_secondary === 'html' && !$this->_process_markdown ) )
					{
						$i++;
						$i_fallback--;
					}

					$t_stop_part = TRUE;
				}
			}

			if ( $attachment === TRUE )
			{
				$this->addPart( $parts[ $i ], $p_attached_email_subject );
			}
			else
			{
				$t_body_charset = '';
				if ( isset( $parts[ $i ]->ctype_parameters[ 'charset' ] ) )
				{
					$t_body_charset = $parts[ $i ]->ctype_parameters[ 'charset' ];
				}

				$t_result = $this->setBody( $parts[ $i ]->body, $parts[ $i ]->ctype_primary, $parts[ $i ]->ctype_secondary, $t_body_charset );

				if ( $t_result === NULL )
				{
					$t_body_charset = '';
					if ( isset( $parts[ $i_fallback ]->ctype_parameters[ 'charset' ] ) )
					{
						$t_body_charset = $parts[ $i_fallback ]->ctype_parameters[ 'charset' ];
					}

					$t_result = $this->setBody( $parts[ $i_fallback ]->body, $parts[ $i_fallback ]->ctype_primary, $parts[ $i_fallback ]->ctype_secondary, $t_body_charset );
				}

				if ( $t_result === FALSE )
				{
					$this->addPart( $parts[ $i ], $p_attached_email_subject );
				}
			}

			if ( $t_stop_part === TRUE )
			{
				return;
			}

			$i++;
		}

		for ( $i; $i < count( $parts ); $i++ )
		{
			if ( 'multipart' === strtolower( $parts[ $i ]->ctype_primary ) )
			{
				if ( 'signed' === strtolower( $parts[ $i ]->ctype_secondary ) )
				{
					$this->parse_signed_content( $parts[ $i ] );
				}

				$this->setParts( $parts[ $i ]->parts, $attachment, $p_attached_email_subject );
			}
			elseif ( $this->_add_attachments && 'message' === strtolower( $parts[ $i ]->ctype_primary ) && 'rfc822' === strtolower( $parts[ $i ]->ctype_secondary ) )
			{
				$this->setParts( $parts[ $i ]->parts, TRUE );
			}
			elseif ( 'application' === strtolower( $parts[ $i ]->ctype_primary ) && ( 'ms-tnef' === strtolower( $parts[ $i ]->ctype_secondary ) || 'vnd.ms-tnef' === strtolower( $parts[ $i ]->ctype_secondary ) ) )
			{
				$this->ParseTNEF( $parts[ $i ] );
			}
			else
			{
				if ( $attachment === FALSE && $this->has_calendar_part( $parts[ $i ] ) )
				{
					$this->setIsCalendar( TRUE );
				}

				$this->addPart( $parts[ $i ] );
			}
		}
	}

	private function ParseTNEF( $TNEFpart )
	{
		if ( $this->_add_attachments && $this->_parse_tnef )
		{
			$TNEFattachment = new TNEFDecoder\TNEFAttachment();
			try
			{
				$TNEFattachment->decodeTnef( $TNEFpart->body );
				$TNEFfiles = $TNEFattachment->getFiles();
			}
			catch ( \Throwable $e )
			{
				$TNEFfiles = array();
				$this->addPart( $TNEFpart, 'winmail CORRUPT.dat' );
			}
			unset( $TNEFattachment );

			while ( !empty( $TNEFfiles ) )
			{
				$TNEFfile = array_shift( $TNEFfiles );

				if ( empty( $TNEFfile ) )
				{
					continue;
				}

				list( $ctype_primary, $ctype_secondary ) = array_pad( explode( '/', $TNEFfile->type, 2 ), 2, '' );

				$part = new class{
					public string $ctype_primary;
					public string $ctype_secondary;
					public array $ctype_parameters;
					public string $body;
				};

				$part->ctype_primary    = $ctype_primary;
				$part->ctype_secondary  = $ctype_secondary;
				$part->ctype_parameters = array( 'name' => $TNEFfile->name );
				$part->body             = $TNEFfile->content;

				$this->addPart( $part );
			}
		}
		else
		{
			$this->addPart( $TNEFpart );
		}
	}

	private function addPart( $part, $p_alternative_name = NULL )
	{
		if ( $this->_add_attachments )
		{
			$p[ 'ctype' ] = $part->ctype_primary . "/" . $part->ctype_secondary;

			if ( isset( $part->ctype_parameters[ 'name' ] ) )
			{
				$p[ 'name' ] = $part->ctype_parameters[ 'name' ];
			}
			elseif ( isset( $part->ctype_parameters[ 'filename' ] ) )
			{
				$p[ 'name' ] = $part->ctype_parameters[ 'filename' ];
			}
			elseif ( isset( $part->headers[ 'content-disposition' ] ) && preg_match( '/(?:^|;)\s*filename="([^"]*)"/i', $part->headers[ 'content-disposition' ], $t_matches ) )
			{
				$p[ 'name' ] = $t_matches[1];
			}
			elseif ( isset( $part->headers[ 'content-type' ] ) && preg_match( '/(?:^|;)\s*name="([^"]*)"/i', $part->headers[ 'content-type' ], $t_matches ) )
			{
				$p[ 'name' ] = $t_matches[1];
			}
			elseif ( 'text' == strtolower( $part->ctype_primary ) && in_array( strtolower( $part->ctype_secondary ), array( 'plain', 'html' ), TRUE ) && !empty( $p_alternative_name ) )
			{
				$p[ 'name' ] = $p_alternative_name . ( ( strtolower( $part->ctype_secondary ) === 'plain' ) ? '.txt' : '.html' );
			}

			if ( extension_loaded( 'mbstring' ) && !empty( $p[ 'name' ] ) )
			{
				// Based on work from matejbrodziansky
				// An RFC 2231 name (name*=iso-8859-2''Obr%E1zek.png) or a raw 8-bit one arrives in its
				// source charset, and PostgreSQL rejects the file name query on such bytes (0069375)
				$t_name_charset = $part->ctype_parameters[ 'name-charset' ] ?? $part->d_parameters[ 'filename-charset' ] ?? NULL;
				if ( $t_name_charset !== NULL )
				{
					$p[ 'name' ] = $this->process_body_encoding( $p[ 'name' ], $t_name_charset );
				}

				$p[ 'name' ] = $this->process_header_encoding( $p[ 'name' ] );
			}

			if ( $this->_parse_tnef && isset( $p[ 'name' ] ) && strtolower( $p[ 'name' ] ) === 'winmail.dat' )
			{
				if ( $p_alternative_name === NULL )
				{
					$this->ParseTNEF( $part );
					return;
				}

				$p[ 'name' ] = $p_alternative_name;
			}

			$p[ 'body' ] = ( ( isset( $part->body ) ) ? $part->body : '' );

			$this->_parts[] = $p;
		}
	}

	private function extractMessageIds( $p_message_ids )
	{
		// Some email servers mishandle the references header and split one ID over multiple lines causing an extra space
		$t_value = str_replace( array( ' ', "\r\n", "\r", "\n" ), '', $p_message_ids );
		preg_match_all( '/<\S*?>/m', $t_value, $t_matches );
		$t_message_ids = array_map( 'trim', $t_matches[ 0 ] );

		return( $t_message_ids );
	}

	# --------------------
	# Show memory usage in debug mode
	private function show_memory_usage( $p_location )
	{
		if ( $this->_debug && $this->_show_mem_usage )
		{
			$t_current_runtime = ( ( $this->_mailbox_starttime !== NULL ) ? round( ERP_get_timestamp() - $this->_mailbox_starttime, 4 ) : 0 );
			echo 'Debug output memory usage' . "\n" .
				'Location: Mail Parser - ' . $p_location . "\n" .
				'Runtime in seconds: ' . $t_current_runtime . "\n" .
				'Current memory usage: ' . ERP_formatbytes( memory_get_usage( FALSE ) ) . ' / ' . $this->_memory_limit . "\n" .
				'Peak memory usage: ' . ERP_formatbytes( memory_get_peak_usage( FALSE ) ) . ' / ' . $this->_memory_limit . "\n" .
				'Current real memory usage: ' . ERP_formatbytes( memory_get_usage( TRUE ) ) . ' / ' . $this->_memory_limit . "\n" .
				'Peak real memory usage: ' . ERP_formatbytes( memory_get_peak_usage( TRUE ) ) . ' / ' . $this->_memory_limit . "\n\n";
		}
	}
}

?>
