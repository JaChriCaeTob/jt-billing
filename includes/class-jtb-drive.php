<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Minimal Google Drive client (OAuth 2.0 web flow + multipart upload) using the WordPress HTTP API.
 * Uses the narrow "drive.file" scope: the plugin can only see files and folders it created itself.
 */
class JTB_Drive {

	const OPTION = 'jtb_google';
	const SCOPE  = 'https://www.googleapis.com/auth/drive.file';

	public static function redirect_uri() {
		return admin_url( 'admin-post.php?action=jtb_oauth_cb' );
	}

	private static function state() {
		$o = get_option( self::OPTION, array() );
		return is_array( $o ) ? $o : array();
	}

	private static function save_state( array $o ) {
		update_option( self::OPTION, $o, false );
	}

	public static function is_configured() {
		$s = JTB_Settings::get();
		return $s['google_client_id'] && $s['google_secret'];
	}

	public static function is_connected() {
		$o = self::state();
		return ! empty( $o['refresh_token'] );
	}

	public static function auth_url() {
		$s     = JTB_Settings::get();
		$state = wp_generate_password( 24, false );
		set_transient( 'jtb_oauth_' . get_current_user_id(), $state, 10 * MINUTE_IN_SECONDS );
		return add_query_arg(
			array(
				'client_id'     => $s['google_client_id'],
				'redirect_uri'  => self::redirect_uri(),
				'response_type' => 'code',
				'scope'         => self::SCOPE,
				'access_type'   => 'offline',
				'prompt'        => 'consent',
				'state'         => $state,
			),
			'https://accounts.google.com/o/oauth2/v2/auth'
		);
	}

	/** Exchange the authorisation code; returns true or a WP_Error. */
	public static function handle_callback( $code, $state ) {
		$expected = get_transient( 'jtb_oauth_' . get_current_user_id() );
		delete_transient( 'jtb_oauth_' . get_current_user_id() );
		if ( ! $expected || ! hash_equals( $expected, (string) $state ) ) {
			return new WP_Error( 'jtb_state', 'Invalid OAuth state. Please try connecting again.' );
		}
		$s    = JTB_Settings::get();
		$resp = self::token_request(
			array(
				'code'          => $code,
				'client_id'     => $s['google_client_id'],
				'client_secret' => $s['google_secret'],
				'redirect_uri'  => self::redirect_uri(),
				'grant_type'    => 'authorization_code',
			)
		);
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		if ( empty( $resp['refresh_token'] ) ) {
			return new WP_Error( 'jtb_norefresh', 'Google did not return a refresh token. Remove the app under myaccount.google.com/permissions and connect again.' );
		}
		self::save_state( array( 'refresh_token' => $resp['refresh_token'], 'folders' => array() ) );
		delete_transient( 'jtb_access_token' );
		return true;
	}

	public static function disconnect() {
		delete_option( self::OPTION );
		delete_transient( 'jtb_access_token' );
	}

	private static function token_request( array $body ) {
		$r = wp_remote_post( 'https://oauth2.googleapis.com/token', array( 'timeout' => 20, 'body' => $body ) );
		return self::decode( $r );
	}

	private static function decode( $r ) {
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		$code = wp_remote_retrieve_response_code( $r );
		$json = json_decode( wp_remote_retrieve_body( $r ), true );
		if ( $code < 200 || $code >= 300 ) {
			$msg = $json['error']['message'] ?? ( $json['error_description'] ?? ( is_string( $json['error'] ?? null ) ? $json['error'] : 'HTTP ' . $code ) );
			return new WP_Error( 'jtb_google', 'Google: ' . $msg );
		}
		return is_array( $json ) ? $json : array();
	}

	private static function access_token() {
		$cached = get_transient( 'jtb_access_token' );
		if ( $cached ) {
			return $cached;
		}
		$o = self::state();
		$s = JTB_Settings::get();
		if ( empty( $o['refresh_token'] ) ) {
			return new WP_Error( 'jtb_notconnected', 'Google Drive is not connected.' );
		}
		$resp = self::token_request(
			array(
				'client_id'     => $s['google_client_id'],
				'client_secret' => $s['google_secret'],
				'refresh_token' => $o['refresh_token'],
				'grant_type'    => 'refresh_token',
			)
		);
		if ( is_wp_error( $resp ) ) {
			return $resp;
		}
		set_transient( 'jtb_access_token', $resp['access_token'], max( 60, (int) $resp['expires_in'] - 120 ) );
		return $resp['access_token'];
	}

	private static function api( $method, $url, array $args = array() ) {
		$token = self::access_token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}
		$args['method']                    = $method;
		$args['timeout']                   = 60;
		$args['headers']['Authorization'] = 'Bearer ' . $token;
		return self::decode( wp_remote_request( $url, $args ) );
	}

	/** Find or create a folder below $parent ('root' for My Drive). Returns the id or WP_Error. */
	private static function folder( $name, $parent ) {
		$o   = self::state();
		$key = $parent . '/' . $name;
		if ( ! empty( $o['folders'][ $key ] ) ) {
			// Verify it still exists and is not trashed.
			$chk = self::api( 'GET', 'https://www.googleapis.com/drive/v3/files/' . rawurlencode( $o['folders'][ $key ] ) . '?fields=id,trashed' );
			if ( ! is_wp_error( $chk ) && empty( $chk['trashed'] ) ) {
				return $o['folders'][ $key ];
			}
		}
		$q   = sprintf( "name='%s' and mimeType='application/vnd.google-apps.folder' and '%s' in parents and trashed=false", str_replace( "'", "\\'", $name ), $parent );
		$res = self::api( 'GET', add_query_arg( array( 'q' => $q, 'fields' => 'files(id)', 'pageSize' => 1 ), 'https://www.googleapis.com/drive/v3/files' ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$id = $res['files'][0]['id'] ?? '';
		if ( ! $id ) {
			$res = self::api(
				'POST',
				'https://www.googleapis.com/drive/v3/files?fields=id',
				array(
					'headers' => array( 'Content-Type' => 'application/json' ),
					'body'    => wp_json_encode( array( 'name' => $name, 'mimeType' => 'application/vnd.google-apps.folder', 'parents' => array( $parent ) ) ),
				)
			);
			if ( is_wp_error( $res ) ) {
				return $res;
			}
			$id = $res['id'];
		}
		$o                  = self::state();
		$o['folders'][ $key ] = $id;
		self::save_state( $o );
		return $id;
	}

	/**
	 * Upload (or replace) a PDF.
	 *
	 * @param string   $path        Local file.
	 * @param string   $name        File name in Drive.
	 * @param string[] $folder_path e.g. array( 'JT Billing', 'Rechnungen', '2026' ).
	 * @param string   $existing_id Drive file id to overwrite, if any.
	 * @return array|WP_Error array( 'id' => ..., 'url' => ... )
	 */
	public static function upload( $path, $name, array $folder_path, $existing_id = '' ) {
		if ( ! self::is_connected() ) {
			return new WP_Error( 'jtb_notconnected', 'Google Drive is not connected.' );
		}
		$parent = 'root';
		foreach ( $folder_path as $f ) {
			$parent = self::folder( $f, $parent );
			if ( is_wp_error( $parent ) ) {
				return $parent;
			}
		}
		$meta = array( 'name' => $name );
		if ( ! $existing_id ) {
			$meta['parents'] = array( $parent );
		}
		$boundary = 'jtb' . wp_generate_password( 16, false );
		$body     = "--$boundary\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n" . wp_json_encode( $meta )
			. "\r\n--$boundary\r\nContent-Type: application/pdf\r\n\r\n" . file_get_contents( $path ) . "\r\n--$boundary--";
		$base     = 'https://www.googleapis.com/upload/drive/v3/files';
		$url      = ( $existing_id ? $base . '/' . rawurlencode( $existing_id ) : $base ) . '?uploadType=multipart&fields=id,webViewLink';
		$res      = self::api(
			$existing_id ? 'PATCH' : 'POST',
			$url,
			array(
				'headers' => array( 'Content-Type' => 'multipart/related; boundary=' . $boundary ),
				'body'    => $body,
			)
		);
		if ( is_wp_error( $res ) ) {
			// The file may have been deleted in Drive: upload as new.
			if ( $existing_id ) {
				return self::upload( $path, $name, $folder_path, '' );
			}
			return $res;
		}
		return array( 'id' => $res['id'], 'url' => $res['webViewLink'] ?? ( 'https://drive.google.com/file/d/' . $res['id'] . '/view' ) );
	}
}
