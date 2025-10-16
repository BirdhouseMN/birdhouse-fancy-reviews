<?php
if (!defined('ABSPATH')) exit;

/**
 * GBP fetcher: pulls reviews via Google Business Profile API.
 * - Lists accounts/locations with v1 endpoints when needed (for mapping)
 * - Fetches reviews from v4 endpoint
 * Uses BFRV_OAuth to obtain an access token, unless a token is provided via filter.
 */
class BFRV_Fetcher_GBP {
	private static $last_error = '';

	public static function get_last_error() {
		return self::$last_error;
	}
	private static function set_error($msg) {
		self::$last_error = is_string($msg) ? trim($msg) : '';
	}

	/** Public v1 helpers (for admin UIs) */
	public static function list_accounts_v1_public() : array {
		$token = (string) apply_filters('bfrv_gbp_access_token', '');
		if ($token === '') {
			if (!class_exists('BFRV_OAuth')) {
				$oauth_file = dirname(__FILE__) . '/class-bfrv-oauth.php';
				if (file_exists($oauth_file)) require_once $oauth_file;
			}
			if (!class_exists('BFRV_OAuth')) { self::set_error('oauth_unavailable'); return []; }
			$token = (string) BFRV_OAuth::get_access_token();
		}
		if ($token === '') { self::set_error('no_access_token'); return []; }
		return self::list_accounts_v1($token);
	}

	public static function list_locations_v1_public($account_name) : array {
		$account_name = (string) $account_name;
		if ($account_name === '' || strpos($account_name, 'accounts/') !== 0) return [];

		$token = (string) apply_filters('bfrv_gbp_access_token', '');
		if ($token === '') {
			if (!class_exists('BFRV_OAuth')) {
				$oauth_file = dirname(__FILE__) . '/class-bfrv-oauth.php';
				if (file_exists($oauth_file)) require_once $oauth_file;
			}
			if (!class_exists('BFRV_OAuth')) { self::set_error('oauth_unavailable'); return []; }
			$token = (string) BFRV_OAuth::get_access_token();
		}
		if ($token === '') { self::set_error('no_access_token'); return []; }
		return self::list_locations_v1($token, $account_name);
	}

	/**
	 * Fetch reviews for a GBP location.
	 * Args: ['location' => 'accounts/{acc}/locations/{loc}' OR 'locations/{loc}', 'lang'=> 'en', 'page_size'=> N, 'min_rating'=> float]
	 * Returns: ['place_name'=> string, 'source_uri'=> string, 'reviews'=> array, 'fetched_at'=> int]
	 */
	public function get_reviews(array $args) {
		self::set_error('');

		$location   = isset($args['location']) ? (string) $args['location'] : '';
		$lang       = isset($args['lang']) ? trim((string) $args['lang']) : '';
		$page_size  = isset($args['page_size']) && (int) $args['page_size'] > 0 ? min(100, (int) $args['page_size']) : 100;
		$min_rating = isset($args['min_rating']) ? (float) $args['min_rating'] : 0.0;

		if ($location === '') { self::set_error(__('GBP location is missing.', 'birdhouse-fancy-reviews')); return null; }

		// cache key widened to reuse identical requests safely
		$ckey = 'bfrv_gbp:' . md5(serialize([$location, $lang, $page_size, $min_rating]));
		$cached = get_transient($ckey);
		if (is_array($cached) && !empty($cached['reviews'])) {
			return $cached;
		}

		// Token: filter override → stored OAuth
		$token = (string) apply_filters('bfrv_gbp_access_token', '');
		if ($token === '') {
			$oauth_file = dirname(__FILE__) . '/class-bfrv-oauth.php';
			if (file_exists($oauth_file)) require_once $oauth_file;
			if (!class_exists('BFRV_OAuth')) { self::set_error('oauth_unavailable'); return null; }
			$token = (string) BFRV_OAuth::get_access_token();
		}
		if ($token === '') { self::set_error(__('GBP access token unavailable or expired.', 'birdhouse-fancy-reviews')); return null; }

		// Accept both full and bare location formats
		$resolved = $this->normalize_location_resource($location, $token);
		if ($resolved === '') return null;

		$api_base = rtrim((string) apply_filters('bfrv_gbp_api_base', 'https://mybusiness.googleapis.com'), '/');
		$endpoint = $api_base . '/v4/' . $resolved . '/reviews';

		// v4 Reviews API does NOT support languageCode; omit it.
		$params = ['pageSize' => $page_size, 'orderBy' => 'updateTime desc'];

		$reviews   = [];
		$pageToken = '';
		$tries     = 0;

		// Backoff parameters
		$max_attempts = 4;
		$base_delay   = 1.0; // seconds

		do {
			$tries++;
			$query = array_filter($params + ['pageToken' => $pageToken], function($v){ return $v !== '' && $v !== null; });
			$url   = $endpoint . '?' . http_build_query($query);

			$res = wp_remote_get($url, [
				'timeout' => 20,
				'headers' => [
					'Authorization' => 'Bearer ' . $token,
					'Accept'        => 'application/json',
				],
			]);

			if (is_wp_error($res)) {
				self::set_error('GBP request error: ' . $res->get_error_message());
				break;
			}

			$code     = (int) wp_remote_retrieve_response_code($res);
			$headers  = wp_remote_retrieve_headers($res);
			$body_raw = wp_remote_retrieve_body($res);
			$body     = $body_raw !== '' ? json_decode($body_raw, true) : null;

			// Handle 401/403: try a single forced refresh then retry once
			if (($code === 401 || $code === 403) && $tries === 1) {
				if (class_exists('BFRV_OAuth') || (file_exists(dirname(__FILE__) . '/class-bfrv-oauth.php') && require_once dirname(__FILE__) . '/class-bfrv-oauth.php')) {
					if (method_exists('BFRV_OAuth', 'force_refresh')) {
						$new = BFRV_OAuth::force_refresh();
						if ($new !== '') {
							$token = $new;
							// retry immediately without counting toward pagination tries
							$tries = 0;
							continue;
						}
					}
					// If we got here, hard failure — clear volatile token to force reconnect UX
					if (method_exists('BFRV_OAuth', 'clear_access_token_only')) {
						BFRV_OAuth::clear_access_token_only();
					}
				}
				$msg = __('GBP authorization failed', 'birdhouse-fancy-reviews');
				if (is_array($body) && isset($body['error']['message'])) $msg .= ': ' . $body['error']['message'];
				self::set_error($msg);
				break;
			}

			// 429 and 5xx: exponential backoff + Retry-After
			if ($code === 429 || ($code >= 500 && $code <= 599)) {
				$retry_after = 0.0;
				if (is_object($headers) && isset($headers['retry-after'])) {
					$retry_after = (float) $headers['retry-after'];
				} elseif (is_array($headers) && !empty($headers['retry-after'])) {
					$retry_after = (float) $headers['retry-after'];
				}
				$attempt = min($tries, $max_attempts);
				$delay   = $retry_after > 0 ? $retry_after : ($base_delay * pow(2, $attempt - 1));
				$delay  += mt_rand(0, 200) / 1000; // small jitter
				usleep((int) round($delay * 1e6));
				if ($tries < $max_attempts) {
					// retry same pageToken
					continue;
				}
				self::set_error(sprintf(__('GBP rate limit or server error (HTTP %d).', 'birdhouse-fancy-reviews'), $code));
				break;
			}

			if ($code === 404) {
				self::set_error(__('Unable to access this location with the current token (account mismatch).', 'birdhouse-fancy-reviews'));
				break;
			}
			if ($code < 200 || $code >= 300) {
				$msg = 'GBP HTTP ' . $code;
				if (is_array($body) && isset($body['error']['message'])) $msg .= ': ' . $body['error']['message'];
				self::set_error($msg);
				break;
			}
			if (!is_array($body)) { self::set_error(__('Invalid GBP JSON response.', 'birdhouse-fancy-reviews')); break; }

			if (!empty($body['reviews']) && is_array($body['reviews'])) {
				foreach ($body['reviews'] as $item) {
					$norm = $this->normalize_review($item);
					if ($norm && ($min_rating <= 0 || (float) $norm['rating'] >= $min_rating)) {
						$reviews[] = $norm;
					}
				}
			}

			$pageToken = isset($body['nextPageToken']) ? (string) $body['nextPageToken'] : '';
			if ($page_size && count($reviews) >= $page_size) $pageToken = '';
		} while ($pageToken !== '');

		if (empty($reviews)) {
			self::set_error(self::$last_error !== '' ? self::$last_error : __('No GBP reviews returned.', 'birdhouse-fancy-reviews'));
			return null;
		}

		$place_name = (string) apply_filters('bfrv_gbp_place_name', '', $resolved);
		$source_uri = (string) apply_filters('bfrv_gbp_source_uri', '', $resolved);

		$out = [
			'place_name' => $place_name,
			'source_uri' => $source_uri,
			'reviews'    => array_values($reviews),
			'fetched_at' => time(),
		];

		// TTL with jitter; don't cache hard errors (we only set cache on success here).
		$ttl_base = (int) apply_filters('bfrv_gbp_cache_ttl', 15 * MINUTE_IN_SECONDS, $resolved);
		$jitter   = mt_rand(0, 120); // 0-120s to avoid stampede
		set_transient($ckey, $out, max(60, $ttl_base + $jitter));

		self::set_error('');
		return $out;
	}

	/** Accepts accounts/{acc}/locations/{loc} OR locations/{loc} and resolves */
	private function normalize_location_resource($raw, $token) {
		$raw = trim((string) $raw);

		if (preg_match('#^accounts/\d+/locations/\d+$#', $raw)) {
			return $raw;
		}
		if (preg_match('#^locations/(\d+)$#', $raw, $m)) {
			$loc_id = $m[1];
			$accs = $this->list_accounts_v1($token);
			if (!$accs) { self::set_error(__('Could not list GBP accounts to resolve location.', 'birdhouse-fancy-reviews')); return ''; }

			$v4 = 'https://mybusiness.googleapis.com/v4';
			foreach ($accs as $acc_name) {
				$probe = $v4 . '/' . $acc_name . '/locations/' . $loc_id . '/reviews?pageSize=1';
				$res = wp_remote_get($probe, [
					'timeout' => 12,
					'headers' => [
						'Authorization' => 'Bearer ' . $token,
						'Accept'        => 'application/json',
					],
				]);
				if (is_wp_error($res)) continue;
				$code = (int) wp_remote_retrieve_response_code($res);
				if ($code >= 200 && $code < 300) {
					return $acc_name . '/locations/' . $loc_id;
				}
			}
			self::set_error(sprintf(__('Unable to map %s to an accessible account.', 'birdhouse-fancy-reviews'), $raw));
			return '';
		}

		self::set_error(__('GBP location format not recognized. Expected accounts/{acc}/locations/{loc} or locations/{loc}.', 'birdhouse-fancy-reviews'));
		return '';
	}

	/** v1 Accounts list (internal) */
	private static function list_accounts_v1($token) {
		$acc_base = 'https://mybusinessaccountmanagement.googleapis.com';
		$url = $acc_base . '/v1/accounts?pageSize=100';

		$cache_key = 'bfrv_gbp_accs_' . md5($token);
		$cached = get_transient($cache_key);
		if (is_array($cached)) return $cached;

		$out = []; $next = ''; $tries = 0;
		do {
			$tries++;
			$u = $url . ($next ? '&pageToken=' . rawurlencode($next) : '');
			$res = wp_remote_get($u, [
				'timeout' => 20,
				'headers' => [
					'Authorization' => 'Bearer ' . $token,
					'Accept'        => 'application/json',
				],
			]);
			if (is_wp_error($res)) break;

			$code = (int) wp_remote_retrieve_response_code($res);
			$body_raw = wp_remote_retrieve_body($res);
			$body = $body_raw !== '' ? json_decode($body_raw, true) : null;

			if ($code < 200 || $code >= 300 || !is_array($body)) break;

			if (!empty($body['accounts']) && is_array($body['accounts'])) {
				foreach ($body['accounts'] as $acc) {
					if (!empty($acc['name']) && is_string($acc['name'])) $out[] = $acc['name'];
				}
			}
			$next = isset($body['nextPageToken']) ? (string) $body['nextPageToken'] : '';
		} while ($next !== '' && $tries < 10);

		set_transient($cache_key, $out, 10 * MINUTE_IN_SECONDS);
		return $out;
	}

	/** v1 Locations list (internal) */
	private static function list_locations_v1($token, $account_name) {
		$account_name = (string) $account_name;
		if ($account_name === '' || strpos($account_name, 'accounts/') !== 0) return [];

		$loc_base = 'https://mybusinessbusinessinformation.googleapis.com';
		$url = $loc_base . '/v1/' . $account_name . '/locations?pageSize=100&readMask=name,title';

		$cache_key = 'bfrv_gbp_locs_' . md5($token . '|' . $account_name);
		$cached = get_transient($cache_key);
		if (is_array($cached)) return $cached;

		$out = []; $next = ''; $tries = 0;
		do {
			$tries++;
			$u = $url . ($next ? '&pageToken=' . rawurlencode($next) : '');
			$res = wp_remote_get($u, [
				'timeout' => 20,
				'headers' => [
					'Authorization' => 'Bearer ' . $token,
					'Accept'        => 'application/json',
				],
			]);
			if (is_wp_error($res)) break;

			$code = (int) wp_remote_retrieve_response_code($res);
			$body_raw = wp_remote_retrieve_body($res);
			$body = $body_raw !== '' ? json_decode($body_raw, true) : null;

			if ($code < 200 || $code >= 300 || !is_array($body)) break;

			if (!empty($body['locations']) && is_array($body['locations'])) {
				foreach ($body['locations'] as $loc) {
					if (!empty($loc['name']) && is_string($loc['name'])) {
						$parts  = explode('/', $loc['name']);
						$loc_id = trim(end($parts));
						$out[]  = [
							'id'      => $loc_id,
							'v1_name' => $loc['name'],
							'title'   => isset($loc['title']) ? (string)$loc['title'] : '',
						];
					}
				}
			}
			$next = isset($body['nextPageToken']) ? (string) $body['nextPageToken'] : '';
		} while ($next !== '' && $tries < 10);

		set_transient($cache_key, $out, 10 * MINUTE_IN_SECONDS);
		return $out;
	}

	private static function parse_star_rating($v) : ?float {
		if ($v === null || $v === '') return null;
		if (is_numeric($v)) {
			$f = (float) $v;
			return is_finite($f) ? max(1.0, min(5.0, $f)) : null;
		}
		if (is_string($v)) {
			switch (strtoupper(trim($v))) {
				case 'ONE':   return 1.0;
				case 'TWO':   return 2.0;
				case 'THREE': return 3.0;
				case 'FOUR':  return 4.0;
				case 'FIVE':  return 5.0;
			}
		}
		return null;
	}

	private function normalize_review($item) {
		if (!is_array($item)) return null;

		$id = '';
		if (!empty($item['name']) && is_string($item['name'])) {
			$parts = explode('/', $item['name']);
			$id    = trim(end($parts));
		}

		$rating = self::parse_star_rating($item['starRating'] ?? null);
		$text   = isset($item['comment']) && is_string($item['comment']) ? $item['comment'] : null;

		$author_name  = null;
		$author_photo = null;
		if (!empty($item['reviewer']) && is_array($item['reviewer'])) {
			if (!empty($item['reviewer']['displayName']))     $author_name  = (string) $item['reviewer']['displayName'];
			if (!empty($item['reviewer']['profilePhotoUrl'])) $author_photo = (string) $item['reviewer']['profilePhotoUrl'];
		}

		$response = null;
		if (!empty($item['reviewReply']['comment'])) $response = (string) $item['reviewReply']['comment'];

		$created_at = !empty($item['createTime']) && is_string($item['createTime']) ? $item['createTime'] : null;

		return [
			'id'           => $id,
			'author_name'  => $author_name,
			'author_photo' => $author_photo,
			'rating'       => $rating,
			'text'         => $text,
			'created_at'   => $created_at,
			'response'     => $response,
			'source_url'   => null,
		];
	}
}
