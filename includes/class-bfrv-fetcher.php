<?php
if (!defined('ABSPATH')) exit;

class BFRV_Fetcher {
    private static $last_error = '';

    public static function get_last_error() {
        return self::$last_error;
    }
    private static function set_error($msg) {
        self::$last_error = is_string($msg) ? trim($msg) : '';
    }

    /**
     * Fetch and cache Google reviews (Places API v1).
     *
     * @param int|string $source_or_place  Post ID of bfrv_source OR a raw Place ID when $direct=true.
     * @param string     $lang             IETF language code (e.g. 'en' or 'en-US').
     * @param int        $limit            Max reviews to return (1..10).
     * @param int|float  $min_rating       Minimum star rating filter (0..5).
     * @param bool       $direct           If true, $source_or_place is a Place ID (direct-mode).
     * @return array|null                  [ $placeName, $reviews[], $googleMapsUri ] or null on failure.
     */
    public static function get_reviews_data($source_or_place, $lang, $limit, $min_rating, $direct = false) {
        self::$last_error = '';

        $api_key = self::get_api_key();
        if (!$api_key) { self::set_error(__('Missing API key.', 'birdhouse-fancy-reviews')); return null; }

        // Resolve Place ID
        $place_id = '';
        if ($direct) {
            $place_id = trim((string)$source_or_place);
        } else {
            // If string but numeric-looking, cast; otherwise expect post ID
            $post_id = is_numeric($source_or_place) ? (int)$source_or_place : 0;
            if ($post_id > 0) {
                $place_id = (string) get_post_meta($post_id, BFRV_CPT::MK_PLACE_ID, true);
            } else {
                // If someone passed a Place ID without $direct, best-effort accept it
                $place_id = trim((string)$source_or_place);
            }
        }

        if ($place_id === '') { self::set_error(__('Missing Place ID.', 'birdhouse-fancy-reviews')); return null; }

        $limit      = max(1, min(10, (int)$limit));
        $min_rating = (float)$min_rating;
        $lang       = $lang !== '' ? (string)$lang : 'en';

        // TTL: from CPT when we have a post, else 12h default
        $ttl = 43200;
        if (!$direct && is_numeric($source_or_place) && (int)$source_or_place > 0) {
            $ttl = (int) (get_post_meta((int)$source_or_place, BFRV_CPT::MK_CACHE_TTL, true) ?: 43200);
        }
        $ttl = max(300, $ttl);
        $jitter = mt_rand(0, 300); // avoid stampedes

        $tkey = BFRV_CPT::TRANSIENT_PREFIX . md5(implode('|', [$place_id, $lang, $limit, $min_rating]));
        $cached = get_transient($tkey);
        if ($cached !== false) return $cached;

        // Places API v1 endpoint
        $endpoint = sprintf('https://places.googleapis.com/v1/places/%s', rawurlencode($place_id));
        $fields = implode(',', [
            'displayName',
            'googleMapsUri',
            'rating',
            'userRatingCount',
            'reviews.authorAttribution.displayName',
            'reviews.authorAttribution.photoUri',
            'reviews.authorAttribution.uri',
            'reviews.rating',
            'reviews.text',
            'reviews.publishTime',
        ]);
        $url = add_query_arg([
            'languageCode' => $lang,
            'fields'       => $fields,
        ], $endpoint);

        // Some keys require referrer/origin headers even from server-side calls
        $site_url = home_url('/');
        $origin   = preg_replace('#/$#', '', $site_url);

        // Backoff parameters
        $max_attempts = 4;
        $base_delay   = 1.0; // seconds
        $attempt      = 0;

        do {
            $attempt++;
            $res = wp_remote_get($url, [
                'timeout' => 15,
                'headers' => [
                    'Accept'         => 'application/json',
                    'X-Goog-Api-Key' => $api_key,
                    'Referer'        => $site_url,
                    'Origin'         => $origin,
                ],
            ]);

            if (is_wp_error($res)) {
                // Do not cache hard errors; return with message
                self::$last_error = sprintf(__('Request error: %s', 'birdhouse-fancy-reviews'), $res->get_error_message());
                return null;
            }

            $code    = (int) wp_remote_retrieve_response_code($res);
            $headers = wp_remote_retrieve_headers($res);
            $body    = wp_remote_retrieve_body($res);

            // 429 and 5xx → exponential backoff + Retry-After header
            if ($code === 429 || ($code >= 500 && $code <= 599)) {
                $retry_after = 0.0;
                if (is_object($headers) && isset($headers['retry-after'])) {
                    $retry_after = (float) $headers['retry-after'];
                } elseif (is_array($headers) && !empty($headers['retry-after'])) {
                    $retry_after = (float) $headers['retry-after'];
                }
                $delay = $retry_after > 0 ? $retry_after : ($base_delay * pow(2, $attempt - 1));
                $delay += mt_rand(0, 200) / 1000;
                if ($attempt < $max_attempts) {
                    usleep((int) round($delay * 1e6));
                    continue; // retry
                }
                self::set_error(sprintf(__('Places quota/rate-limiting or server error (HTTP %d).', 'birdhouse-fancy-reviews'), $code));
                return null;
            }

            if ($code !== 200) {
                $decoded = $body ? json_decode($body, true) : null;
                $msg = '';
                if ($code === 403) {
                    $msg = (is_array($decoded) && isset($decoded['error']['message']))
                        ? $decoded['error']['message']
                        : 'Forbidden';
                    $msg .= ' – ' . __('check HTTP referrer restrictions for your API key (origin must match this site), or use server IP restriction.', 'birdhouse-fancy-reviews');
                } else {
                    $msg = (is_array($decoded) && isset($decoded['error']['message']))
                        ? $decoded['error']['message']
                        : ('HTTP ' . $code);
                }
                self::set_error($msg);
                return null; // do not cache failures
            }

            $data = json_decode($body, true);
            if (!is_array($data)) { self::set_error(__('Invalid JSON response.', 'birdhouse-fancy-reviews')); return null; }

            $placeName = $data['displayName']['text'] ?? '';
            $mapUri    = $data['googleMapsUri'] ?? '';

            $list = [];
            if (!empty($data['reviews']) && is_array($data['reviews'])) {
                foreach ($data['reviews'] as $r) {
                    $rv = isset($r['rating']) ? (float)$r['rating'] : 0;
                    if ($rv < $min_rating) continue;
                    $list[] = $r;
                }
                usort($list, function($a, $b) {
                    return strcmp($b['publishTime'] ?? '', $a['publishTime'] ?? '');
                });
                $list = array_slice($list, 0, $limit);
            }

            $packed = [$placeName, $list, $mapUri];

            // Cache only successful payloads; TTL + jitter
            set_transient($tkey, $packed, $ttl + $jitter);
            return $packed;

        } while ($attempt < $max_attempts);

        // Should not reach here; return null with last_error set above
        return null;
    }

    private static function get_api_key() {
        $opts = get_option(BFRV_CPT::OPT_SETTINGS, []);
        return isset($opts['api_key']) ? trim($opts['api_key']) : '';
    }
}
