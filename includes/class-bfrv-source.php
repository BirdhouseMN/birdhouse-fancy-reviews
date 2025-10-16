<?php
if (!defined('ABSPATH')) exit;

/**
 * Provider abstraction for review sources.
 *
 * Return shape for fetch_reviews:
 * [
 *   0 => string $placeName,                  // human label for the source/location
 *   1 => array  $reviews,                    // list of normalized reviews
 *   2 => string $sourceUri                   // provider/source URL for "See all"
 * ]
 *
 * Normalized review item (associative array):
 * [
 *   'id'          => string,
 *   'author_name' => string|null,
 *   'author_photo'=> string|null,            // absolute URL
 *   'rating'      => int|float|null,         // 1–5
 *   'text'        => string|null,
 *   'created_at'  => string|null,            // ISO 8601
 *   'response'    => string|null,            // owner reply text (if any)
 *   'source_url'  => string|null             // direct link to this review (if provided)
 * ]
 *
 * Providers should fully sanitize inbound params and escape all output where rendered.
 */
interface BFRV_Source_Provider {
	/**
	 * Fetch reviews for a source/location.
	 *
	 * @param string|int $source_id   Provider-specific identifier (e.g., Place ID or GBP Location name).
	 * @param string     $lang        IETF language tag (e.g., 'en', 'en-US'). May be empty for provider default.
	 * @param int        $limit       Maximum number of reviews to return. 0 means provider default.
	 * @param int|float  $min_rating  Minimum star rating to include. 0 disables filtering.
	 * @return array|null [ $placeName, $reviews[], $sourceUri ] or null on failure.
	 */
	public function fetch_reviews($source_id, $lang, $limit, $min_rating);

	/**
	 * Human label for this provider (e.g., "Google Places", "Google Business Profile").
	 *
	 * @return string
	 */
	public function label();
}

/**
 * Factory for source providers.
 */
final class BFRV_Source {
	const TYPE_PLACES = 'places';
	const TYPE_GBP    = 'gbp'; // reserved/optional; falls back to Places if class file not present

	/**
	 * Resolve provider for a given Source post.
	 * Defaults to Places for backward compatibility and if an unknown/unsupported type is stored.
	 *
	 * @param WP_Post $post
	 * @return BFRV_Source_Provider
	 */
	public static function for_post($post) {
		// Read stored type; default to Places
		$type = get_post_meta($post->ID, BFRV_CPT::MK_SOURCE_TYPE, true);
		$type = self::sanitize_type($type ?: self::TYPE_PLACES);

		/**
		 * Filter the resolved source type before instantiation.
		 * @param string $type
		 * @param WP_Post $post
		 */
		$type = apply_filters('bfrv_source_type_for_post', $type, $post);

		$base = dirname(__FILE__);

		// Provider map can be extended by other modules. Files are required lazily.
		$map = [
			self::TYPE_PLACES => [
				'file'  => $base . '/class-bfrv-source-places.php',
				'class' => 'BFRV_Source_Places',
			],
			// GBP is optional; only used if its class file exists.
			self::TYPE_GBP => [
				'file'  => $base . '/class-bfrv-source-gbp.php',
				'class' => 'BFRV_Source_GBP',
			],
		];

		/**
		 * Filter the provider map to add/override providers.
		 * Each item must be ['file' => '/abs/path.php', 'class' => 'Class_Name'].
		 */
		$map = apply_filters('bfrv_source_provider_map', $map);

		// Attempt to load requested provider.
		if (isset($map[$type]) && self::load_provider($map[$type])) {
			$class = $map[$type]['class'];
			if (class_exists($class)) {
				return new $class();
			}
		}

		// Fallback to Places.
		if (isset($map[self::TYPE_PLACES]) && self::load_provider($map[self::TYPE_PLACES])) {
			$class = $map[self::TYPE_PLACES]['class'];
			if (class_exists($class)) {
				return new $class();
			}
		}

		// Hard-fail fallback (should never hit if Places file exists).
		wp_die(esc_html__('Birdhouse Fancy Reviews: no provider available.', 'birdhouse-fancy-reviews'));
	}

	/**
	 * Best-effort sanitation for stored type key.
	 *
	 * @param mixed $type
	 * @return string
	 */
	private static function sanitize_type($type) {
		$type = is_string($type) ? strtolower($type) : '';
		$type = preg_replace('/[^a-z0-9_\-]/', '', $type ?? '');
		return $type ?: self::TYPE_PLACES;
	}

	/**
	 * Require the provider file if it exists.
	 *
	 * @param array{file:string,class:string} $entry
	 * @return bool
	 */
	private static function load_provider(array $entry) {
		if (!empty($entry['file']) && file_exists($entry['file'])) {
			require_once $entry['file'];
			return true;
		}
		return false;
	}
}
