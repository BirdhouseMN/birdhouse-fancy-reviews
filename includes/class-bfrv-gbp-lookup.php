<?php
if (!defined('ABSPATH')) exit;

/**
 * Admin-side GBP account/location lookup (v1 list APIs) with explicit error messages.
 * Adds fallback verification for pasted locations/{id} or accounts/{a}/locations/{l}.
 * Returns accounts and can return locations; also supports fetching locations for a specific account.
 */
final class BFRV_GBP_Lookup {
	public static function register() {
		add_action('wp_ajax_bfrv_gbp_lookup', [__CLASS__, 'ajax_lookup']);
	}

	private static function json($ok, $data = [], $error = '') {
		wp_send_json([
			'ok'    => (bool) $ok,
			'data'  => $data,
			'error' => $error ? (string) $error : '',
		]);
	}

	public static function ajax_lookup() {
		// Capability + nonce (Item 6)
		if (!current_user_can('edit_posts')) self::json(false, [], 'forbidden');
		check_ajax_referer('bfrv_gbp_lookup', 'nonce');

		// Accept only POST
		if (strtoupper($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
			self::json(false, [], 'method_not_allowed');
		}

		$current_input = isset($_POST['current']) ? sanitize_text_field((string) $_POST['current']) : '';
		$account_param = isset($_POST['account']) ? sanitize_text_field((string) $_POST['account']) : '';

		// Ensure OAuth
		if (!class_exists('BFRV_OAuth')) {
			$oauth_file = dirname(__FILE__) . '/class-bfrv-oauth.php';
			if (file_exists($oauth_file)) require_once $oauth_file;
		}
		if (!class_exists('BFRV_OAuth')) self::json(false, [], 'oauth_unavailable');

		$token = (string) BFRV_OAuth::get_access_token();
		if ($token === '') {
			self::json(false, [], 'no_access_token: set Client ID/Secret/Refresh Token (scope https://www.googleapis.com/auth/business.manage)');
		}

		// v1 endpoints for listing (reviews still use v4 elsewhere)
		$acc_base = 'https://mybusinessaccountmanagement.googleapis.com';
		$loc_base = 'https://mybusinessbusinessinformation.googleapis.com';

		// ===== Branch 1: account-specific locations request (two-step guided flow) =====
		if ($account_param !== '') {
			if (strpos($account_param, 'accounts/') !== 0) {
				self::json(false, [], 'invalid_account_param');
			}
			// IMPORTANT: do NOT url-encode the whole account path (keeps slashes)
			$locations = self::paged_get(
				$loc_base . '/v1/' . $account_param . '/locations?pageSize=100&readMask=name,title',
				$token,
				'locations'
			);
			if ($locations === null) {
				self::json(false, [], self::$last_http_error ?: 'locations_fetch_failed');
			}

			$out = [];
			foreach ($locations as $loc) {
				if (!is_array($loc)) continue;
				$v1_name = isset($loc['name']) ? (string) $loc['name'] : '';
				if ($v1_name === '') continue;
				$parts = explode('/', $v1_name);
				$loc_id = trim(end($parts));
				if ($loc_id === '') continue;

				$out[] = [
					'resource' => $account_param . '/locations/' . $loc_id,
					'title'    => isset($loc['title']) ? (string) $loc['title'] : ($account_param . '/locations/' . $loc_id),
					'account'  => $account_param,
				];
			}
			if (empty($out)) {
				self::json(false, [], 'no_locations_visible_for_selected_account');
			}
			self::json(true, ['locations' => $out], '');
		}

		// ===== Branch 2: initial request — list accounts; try to resolve pasted input if needed =====
		$accounts_raw = self::paged_get(
			$acc_base . '/v1/accounts?pageSize=100',
			$token,
			'accounts'
		);
		if ($accounts_raw === null) {
			self::json(false, [], self::$last_http_error ?: 'accounts_fetch_failed');
		}

		$accounts = [];
		foreach ($accounts_raw as $acc) {
			if (!is_array($acc)) continue;
			$acc_name  = isset($acc['name']) ? (string) $acc['name'] : '';
			if ($acc_name === '') continue;
			$acc_label = isset($acc['accountName']) ? (string) $acc['accountName'] : $acc_name;
			$accounts[] = ['name' => $acc_name, 'label' => $acc_label];
		}

		// If there are accounts, return them so UI can build step 1.
		$payload = ['accounts' => $accounts];

		// If we already have a valid, resolvable current input, try to verify/resolve it:
		//  A) full accounts/{a}/locations/{l}
		//  B) bare locations/{l} → probe each account to discover the correct account
		$resolved = '';
		$err = '';

		if ($current_input !== '') {
			if (preg_match('#^accounts/\d+/locations/\d+$#', $current_input)) {
				$ok = self::probe_v4_reviews($token, $current_input);
				if ($ok) {
					$resolved = $current_input;
				} else {
					$err = self::$last_http_error ?: 'verify_failed_for_resource';
				}
			} elseif (preg_match('#^locations/(\d+)$#', $current_input, $m)) {
				$loc_id = $m[1];
				foreach ($accounts as $a) {
					$candidate = $a['name'] . '/locations/' . $loc_id;
					if (self::probe_v4_reviews($token, $candidate)) {
						$resolved = $candidate;
						break;
					}
				}
				if ($resolved === '') {
					$err = self::$last_http_error ?: 'no_account_matches_locations_id';
				}
			}
		}

		if ($resolved !== '') {
			$payload['locations'] = [[
				'resource' => $resolved,
				'title'    => $resolved,
				'account'  => '',
			]];
			self::json(true, $payload, '');
		}

		// No immediate resolution; just return accounts. UI will let user pick an account next.
		if (!empty($accounts)) {
			self::json(true, $payload, '');
		}

		// Truly nothing visible
		self::json(false, [], 'no_accounts_visible_with_this_token');
	}

	private static $last_http_error = '';

	/**
	 * GET with simple pagination.
	 */
	private static function paged_get($url, $token, $list_key) {
		self::$last_http_error = '';
		$items = [];
		$tries = 0;
		$next  = '';

		do {
			$tries++;
			$u = $url . ($next ? (strpos($url, '?') === false ? '?' : '&') . 'pageToken=' . rawurlencode($next) : '');
			$res = wp_remote_get($u, [
				'timeout' => 20,
				'headers' => [
					'Authorization' => 'Bearer ' . $token,
					'Accept'        => 'application/json',
				],
			]);

			if (is_wp_error($res)) { self::$last_http_error = 'network:' . $res->get_error_message(); return null; }

			$code = (int) wp_remote_retrieve_response_code($res);
			$body_raw = wp_remote_retrieve_body($res);
			$body = $body_raw !== '' ? json_decode($body_raw, true) : null;

			if ($code === 401) { self::$last_http_error = '401: invalid/expired token (check refresh token & scope)'; return null; }
			if ($code === 403) { self::$last_http_error = '403: insufficient permission to view accounts/locations'; return null; }
			if ($code < 200 || $code >= 300) {
				$msg = (is_array($body) && isset($body['error']['message'])) ? $body['error']['message'] : ('http_' . $code);
				self::$last_http_error = $msg; return null;
			}
			if (!is_array($body)) { self::$last_http_error = 'invalid_json'; return null; }

			if (!empty($body[$list_key]) && is_array($body[$list_key])) {
				$items = array_merge($items, $body[$list_key]);
			}
			$next = isset($body['nextPageToken']) ? (string) $body['nextPageToken'] : '';
		} while ($next !== '' && $tries < 10);

		return $items;
	}

	/**
	 * Probe v4 reviews endpoint for a given resource, pageSize=1.
	 * Sets last_http_error on failure; returns true on 2xx.
	 */
	private static function probe_v4_reviews($token, $resource) {
		self::$last_http_error = '';
		// IMPORTANT: do NOT url-encode the whole resource (keeps slashes)
		$base = 'https://mybusiness.googleapis.com/v4/';
		$url  = $base . $resource . '/reviews?pageSize=1';

		$res = wp_remote_get($url, [
			'timeout' => 12,
			'headers' => [
				'Authorization' => 'Bearer ' . $token,
				'Accept'        => 'application/json',
			],
		]);

		if (is_wp_error($res)) { self::$last_http_error = 'network:' . $res->get_error_message(); return false; }
		$code = (int) wp_remote_retrieve_response_code($res);
		$body_raw = wp_remote_retrieve_body($res);
		$body = $body_raw !== '' ? json_decode($body_raw, true) : null;

		if ($code >= 200 && $code < 300) return true;

		if ($code === 401 || $code === 403) {
			self::$last_http_error = 'authorization_failed' . (is_array($body) && isset($body['error']['message']) ? ': ' . $body['error']['message'] : '');
			return false;
		}
		if ($code === 404) {
			self::$last_http_error = '404: account/loc mismatch or location not found for this token';
			return false;
		}
		self::$last_http_error = 'http_' . $code;
		return false;
	}
}
BFRV_GBP_Lookup::register();
