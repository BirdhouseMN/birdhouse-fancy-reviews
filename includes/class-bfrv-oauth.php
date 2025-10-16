<?php
if (!defined('ABSPATH')) exit;

final class BFRV_OAuth {
	// Stores client_id, client_secret, refresh_token, access_token, expires_at (unix)
	const OPT_GBP_OAUTH = 'bfrv_gbp_oauth';

	private static $last_error = '';

	public static function get_last_error() {
		return self::$last_error;
	}
	private static function set_error($msg) {
		self::$last_error = is_string($msg) ? trim($msg) : '';
	}

	/**
	 * Return a valid access token, refreshing if needed.
	 * @return string '' if unavailable
	 */
	public static function get_access_token() {
		$opt = get_option(self::OPT_GBP_OAUTH, []);
		$now = time();

		$access  = isset($opt['access_token']) ? (string) $opt['access_token'] : '';
		$expires = isset($opt['expires_at']) ? (int) $opt['expires_at'] : 0;

		// small clock skew safety
		if ($access && $expires > ($now + 60)) {
			return $access;
		}

		// Need to refresh using refresh_token
		if (!self::can_refresh($opt)) {
			self::set_error(__('Missing OAuth refresh credentials.', 'birdhouse-fancy-reviews'));
			return '';
		}

		$refreshed = self::refresh_access_token($opt['client_id'], $opt['client_secret'], $opt['refresh_token']);
		if (!$refreshed) return '';

		$opt['access_token'] = $refreshed['access_token'];
		// pad expiry by -60s to avoid edge expirations
		$opt['expires_at']   = $now + max(60, ((int) $refreshed['expires_in']) - 60);

		update_option(self::OPT_GBP_OAUTH, $opt, false);

		return (string) $opt['access_token'];
	}

	/**
	 * Force a refresh even if we think token is still valid. Returns new token or '' on failure.
	 */
	public static function force_refresh() : string {
		$opt = get_option(self::OPT_GBP_OAUTH, []);
		if (!self::can_refresh($opt)) {
			self::set_error(__('Missing OAuth refresh credentials.', 'birdhouse-fancy-reviews'));
			return '';
		}
		$refreshed = self::refresh_access_token($opt['client_id'], $opt['client_secret'], $opt['refresh_token']);
		if (!$refreshed) return '';
		$opt['access_token'] = (string) $refreshed['access_token'];
		$opt['expires_at']   = time() + max(60, ((int) $refreshed['expires_in']) - 60);
		update_option(self::OPT_GBP_OAUTH, $opt, false);
		return (string) $opt['access_token'];
	}

	/**
	 * Save credentials and optionally refresh immediately.
	 * @param array $creds [client_id, client_secret, refresh_token]
	 * @param bool  $refresh_now
	 * @return array Updated option array
	 */
	public static function save_credentials(array $creds, $refresh_now = false) {
		$opt = get_option(self::OPT_GBP_OAUTH, []);
		$old = $opt;

		$opt['client_id']     = isset($creds['client_id'])     ? trim((string) $creds['client_id'])     : ($opt['client_id']     ?? '');
		$opt['client_secret'] = isset($creds['client_secret']) ? trim((string) $creds['client_secret']) : ($opt['client_secret'] ?? '');
		$opt['refresh_token'] = isset($creds['refresh_token']) ? trim((string) $creds['refresh_token']) : ($opt['refresh_token'] ?? '');

		// If creds changed, clear volatile fields
		if (($opt['client_id']     ?? '') !== ($old['client_id']     ?? '') ||
		    ($opt['client_secret'] ?? '') !== ($old['client_secret'] ?? '') ||
		    ($opt['refresh_token'] ?? '') !== ($old['refresh_token'] ?? '')) {
			unset($opt['access_token'], $opt['expires_at']);
		}

		update_option(self::OPT_GBP_OAUTH, $opt, false);

		if ($refresh_now && self::can_refresh($opt)) {
			// triggers refresh
			self::get_access_token();
		}

		return get_option(self::OPT_GBP_OAUTH, []);
	}

	/**
	 * Disconnect: remove all stored OAuth data.
	 */
	public static function disconnect() {
		delete_option(self::OPT_GBP_OAUTH);
	}

	/**
	 * Clear only the volatile token fields (used on hard failures like invalid_grant).
	 */
	public static function clear_access_token_only() {
		$opt = get_option(self::OPT_GBP_OAUTH, []);
		unset($opt['access_token'], $opt['expires_at']);
		update_option(self::OPT_GBP_OAUTH, $opt, false);
	}

	/**
	 * Minimal sanity check for refresh
	 */
	private static function can_refresh(array $opt) {
		return !empty($opt['client_id']) && !empty($opt['client_secret']) && !empty($opt['refresh_token']);
	}

	/**
	 * Exchange refresh_token -> access_token via Google OAuth endpoint.
	 * @return array|null ['access_token'=>..., 'expires_in'=>...]
	 */
	private static function refresh_access_token($client_id, $client_secret, $refresh_token) {
		self::set_error('');
		$url  = 'https://oauth2.googleapis.com/token';
		$body = [
			'grant_type'    => 'refresh_token',
			'client_id'     => $client_id,
			'client_secret' => $client_secret,
			'refresh_token' => $refresh_token,
		];

		$res = wp_remote_post($url, [
			'timeout' => 15,
			'headers' => [ 'Accept' => 'application/json' ],
			'body'    => $body,
		]);
		if (is_wp_error($res)) { self::set_error($res->get_error_message()); return null; }

		$code = (int) wp_remote_retrieve_response_code($res);
		$json = json_decode(wp_remote_retrieve_body($res), true);

		// On invalid_grant (revoked/expired refresh token), wipe all volatile fields to force reconnect
		if ($code >= 400) {
			$err = is_array($json) && !empty($json['error']) ? (string)$json['error'] : '';
			if ($err === 'invalid_grant') {
				self::clear_access_token_only();
			}
			self::set_error(is_array($json) && !empty($json['error_description'])
				? (string)$json['error_description']
				: sprintf(__('OAuth HTTP %d', 'birdhouse-fancy-reviews'), $code));
			return null;
		}

		if (!is_array($json) || empty($json['access_token']) || empty($json['expires_in'])) {
			self::set_error(__('OAuth response missing access_token or expires_in', 'birdhouse-fancy-reviews'));
			return null;
		}

		return [
			'access_token' => (string) $json['access_token'],
			'expires_in'   => (int) $json['expires_in'],
		];
	}

	/**
	 * Optional: return info about the access token owner (email, scope), if available.
	 * @return array ['email'=>..., 'scope'=>..., 'expires_in'=>..., 'audience'=>...] or []
	 */
	public static function token_info() : array {
		$token = self::get_access_token();
		if ($token === '') return [];

		$info = [];
		$res = wp_remote_get('https://oauth2.googleapis.com/tokeninfo?access_token=' . rawurlencode($token), [
			'timeout' => 10,
			'headers' => ['Accept' => 'application/json']
		]);

		if (is_wp_error($res)) return [];
		$code = (int) wp_remote_retrieve_response_code($res);
		if ($code < 200 || $code >= 300) return [];

		$json = json_decode(wp_remote_retrieve_body($res), true);
		if (!is_array($json)) return [];

		foreach (['email','scope','expires_in','audience'] as $k) {
			if (isset($json[$k])) $info[$k] = $json[$k];
		}
		return $info;
	}
}
