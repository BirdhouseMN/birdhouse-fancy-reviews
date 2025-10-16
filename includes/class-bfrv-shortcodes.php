<?php
if (!defined('ABSPATH')) exit;

/**
 * Shortcodes for Birdhouse Fancy Reviews.
 * - [bfrv_reviews]
 * - [bfrv_review]
 */
final class BFRV_Shortcodes {
	private static $last_error = '';

	public static function register() {
		add_shortcode('bfrv_reviews', [__CLASS__, 'reviews']);
		add_shortcode('bfrv_review',  [__CLASS__, 'single']);
	}

	/** [bfrv_reviews] */
	public static function reviews($atts = [], $content = null) {
		$atts = shortcode_atts([
			'source'           => '',
			'provider'         => '',   // informational only
			'place_id'         => '',
			'location_id'      => '',
			'lang'             => '',
			'limit'            => 6,
			'min_rating'       => 0,

			// NEW: manual public Google profile URL override (used for "See all" / "Leave a review")
			'profile_url'      => '',

			// Views
			'slider'           => 'false',
			'view'             => '',
			'thumbs'           => '',
			'thumbs_visible'   => 6,
			'thumbs_click'     => 'true',
			'thumbs_position'  => 'bottom',
			'thumbs_size'      => 'sm',

			// Slider controls
			'autoplay'         => '',
			'interval'         => '',

			'class'            => '',

			// Presentation controls
			'show_summary'     => 'true',
			'show_stars'       => 'true',
			'rating_format'    => 'both',
			'summary_position' => 'top',
			'header_position'  => 'top',
			'schema'           => 'true',

			// Grid controls for non-slider list view
			'cols'             => 3,
			'cols_md'          => 2,
			'cols_sm'          => 1,
			'gap'              => '16px',
			'card_min'         => '',

			// Client-side pagination for list view
			'paginate'         => 'false',
			'page_size'        => 9,
		], $atts, 'bfrv_reviews');

		$atts = self::sanitize_atts($atts);

		// Resolve view
		$view = $atts['view'];
		if ($view === '') {
			$view = ($atts['slider'] === 'true') ? 'slider' : 'list';
			if ($atts['slider'] === 'true' && $atts['thumbs'] === 'true') $view = 'filmstrip';
		}
		$atts['view'] = $view;

		$ctx = self::resolve_context($atts);
		if (!$ctx) return self::admin_notice();

		[$place_name, $reviews, $source_uri, $atts_norm] = $ctx;
		$atts_norm['view'] = $view;

		$html = apply_filters('bfrv_render_reviews', '', [
			'place_name' => $place_name,
			'reviews'    => $reviews,
			'source_uri' => $source_uri,
			'atts'       => $atts_norm,
			'kind'       => 'list',
			'meta'       => self::compute_meta($reviews),
		]);
		if (is_string($html) && $html !== '') return $html;

		// Fallback minimal LIST
		$extra_data = '';
		if ($atts_norm['paginate'] === 'true' && $view === 'list') {
			$extra_data = ' data-bfrv-pagination data-page-size="' . (int) $atts_norm['page_size'] . '"';
		}

		ob_start(); ?>
		<div class="bfrv bfrv-list<?php echo $atts_norm['class'] ? ' ' . esc_attr($atts_norm['class']) : '';?>"
		     <?php echo $extra_data; ?>
		     style="--bfrv-cols:<?php echo (int) $atts_norm['cols'];?>;--bfrv-cols-md:<?php echo (int) $atts_norm['cols_md'];?>;--bfrv-cols-sm:<?php echo (int) $atts_norm['cols_sm'];?>;--bfrv-gap:<?php echo esc_attr($atts_norm['gap']);?><?php echo $atts_norm['card_min']!==''?';--bfrv-card-min:'.esc_attr($atts_norm['card_min']):'';?>"
		     aria-label="<?php echo esc_attr($place_name ?: __('Reviews', 'birdhouse-fancy-reviews')); ?>">
			<?php foreach ($reviews as $r): if (!is_array($r)) continue; ?>
				<div class="bfrv-item">
					<div class="bfrv-header">
						<?php if (!empty($r['author_photo'])): ?>
							<img class="bfrv-avatar" src="<?php echo esc_url($r['author_photo']); ?>" alt="" loading="lazy" decoding="async" />
						<?php endif; ?>
						<strong class="bfrv-author"><?php echo esc_html((string) ($r['author_name'] ?? '')); ?></strong>
						<?php if (isset($r['rating']) && is_numeric($r['rating'])): ?>
							<span class="bfrv-rating" aria-label="<?php echo esc_attr((string) $r['rating']); ?>">
								<?php echo esc_html(number_format_i18n((float) $r['rating'], 1)); ?>★
							</span>
						<?php endif; ?>
					</div>
					<?php if (!empty($r['text'])): ?>
						<div class="bfrv-text"><?php echo esc_html((string) $r['text']); ?></div>
					<?php endif; ?>
					<?php if (!empty($r['response'])): ?>
						<div class="bfrv-response"><em><?php echo esc_html((string) $r['response']); ?></em></div>
					<?php endif; ?>
				</div>
			<?php endforeach; ?>
			<?php if (!empty($source_uri)): ?>
				<p class="bfrv-more">
					<a href="<?php echo esc_url($source_uri); ?>" rel="noopener nofollow" target="_blank">
						<?php esc_html_e('See all reviews', 'birdhouse-fancy-reviews'); ?>
					</a>
				</p>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/** [bfrv_review] */
	public static function single($atts = [], $content = null) {
		$atts = shortcode_atts([
			'source'           => '',
			'provider'         => '',
			'place_id'         => '',
			'location_id'      => '',
			'lang'             => '',
			'index'            => 0,
			'min_rating'       => 0,

			// NEW: manual profile URL override
			'profile_url'      => '',

			// Accept view flags but ignore for single
			'slider'           => 'false',
			'view'             => '',
			'thumbs'           => '',
			'thumbs_visible'   => 6,
			'thumbs_click'     => 'true',
			'thumbs_position'  => 'bottom',
			'thumbs_size'      => 'sm',

			'autoplay'         => '',
			'interval'         => '',
			'class'            => '',
			// presentation
			'show_summary'     => 'true',
			'show_stars'       => 'true',
			'rating_format'    => 'both',
			'summary_position' => 'top',
			'header_position'  => 'top',
			'schema'           => 'true',
		], $atts, 'bfrv_review');

		$atts = self::sanitize_atts($atts);
		$atts['index'] = max(0, (int) $atts['index']);
		$atts['limit'] = max(1, $atts['index'] + 1);

		$ctx = self::resolve_context($atts);
		if (!$ctx) return self::admin_notice();

		[$place_name, $reviews, $source_uri, $atts_norm] = $ctx;

		$index = max(0, (int) $atts_norm['index']);
		$item  = isset($reviews[$index]) && is_array($reviews[$index]) ? $reviews[$index] : null;
		if (!$item) return self::admin_notice();

		$html = apply_filters('bfrv_render_reviews', '', [
			'place_name' => $place_name,
			'reviews'    => [$item],
			'source_uri' => $source_uri,
			'atts'       => $atts_norm,
			'kind'       => 'single',
			'meta'       => self::compute_meta([$item]),
		]);
		if (is_string($html) && $html !== '') return $html;

		// Fallback minimal
		ob_start(); ?>
		<div class="bfrv bfrv-single<?php echo $atts_norm['class'] ? ' ' . esc_attr($atts_norm['class']) : '';?>"
		     aria-label="<?php echo esc_attr($place_name ?: __('Review', 'birdhouse-fancy-reviews')); ?>">
			<div class="bfrv-item">
				<div class="bfrv-header">
					<?php if (!empty($item['author_photo'])): ?>
						<img class="bfrv-avatar" src="<?php echo esc_url($item['author_photo']); ?>" alt="" loading="lazy" decoding="async" />
					<?php endif; ?>
					<strong class="bfrv-author"><?php echo esc_html((string) ($item['author_name'] ?? '')); ?></strong>
					<?php if (isset($item['rating']) && is_numeric($item['rating'])): ?>
						<span class="bfrv-rating" aria-label="<?php echo esc_attr((string) $item['rating']); ?>">
							<?php echo esc_html(number_format_i18n((float) $item['rating'], 1)); ?>★
						</span>
					<?php endif; ?>
				</div>
				<?php if (!empty($item['text'])): ?>
					<div class="bfrv-text"><?php echo esc_html((string) $item['text']); ?></div>
				<?php endif; ?>
				<?php if (!empty($item['response'])): ?>
					<div class="bfrv-response"><em><?php echo esc_html((string) $item['response']); ?></em></div>
				<?php endif; ?>
			</div>
			<?php if (!empty($source_uri)): ?>
				<p class="bfrv-more">
					<a href="<?php echo esc_url($source_uri); ?>" rel="noopener nofollow" target="_blank">
						<?php esc_html_e('See all reviews', 'birdhouse-fancy-reviews'); ?>
					</a>
				</p>
			<?php endif; ?>
		</div>
		<?php
		return (string) ob_get_clean();
	}

	/**
	 * Resolve data for rendering.
	 * Returns [ $placeName, $reviews[], $sourceUri, $atts_norm ] or null on failure, sets self::$last_error.
	 */
	private static function resolve_context(array $atts) {
		self::$last_error = '';

		// ===== Direct-mode =====
		$no_source = empty($atts['source']);
		$place_id  = trim((string) ($atts['place_id'] ?? ''));
		$gbp_loc   = trim((string) ($atts['location_id'] ?? ''));

		if ($no_source && ($place_id !== '' || $gbp_loc !== '')) {
			$lang       = (string) ($atts['lang'] ?? 'en');
			$limit      = max(1, (int) ($atts['limit'] ?? 6));
			$min_rating = (float) ($atts['min_rating'] ?? 0);

			// GBP direct
			if ($gbp_loc !== '') {
				if (!class_exists('BFRV_Fetcher_GBP')) {
					$path = dirname(__FILE__) . '/class-bfrv-fetcher-gbp.php';
					if (file_exists($path)) require_once $path;
				}
				if (!class_exists('BFRV_Fetcher_GBP')) {
					self::$last_error = __('GBP fetcher unavailable.', 'birdhouse-fancy-reviews');
					return null;
				}
				$fetcher = new BFRV_Fetcher_GBP();
				$data = $fetcher->get_reviews([
					'location'   => $gbp_loc,
					'lang'       => $lang,
					'page_size'  => $limit,
					'min_rating' => $min_rating,
				]);
				if (!$data) {
					self::$last_error = method_exists('BFRV_Fetcher_GBP', 'get_last_error') ? (BFRV_Fetcher_GBP::get_last_error() ?: __('Unable to fetch GBP reviews.', 'birdhouse-fancy-reviews')) : __('Unable to fetch GBP reviews.', 'birdhouse-fancy-reviews');
					return null;
				}
				$place_name = (string) ($data['place_name'] ?? '');
				$source_uri = (string) ($data['source_uri'] ?? '');
				$reviews    = is_array($data['reviews'] ?? null) ? array_values($data['reviews']) : [];
				if (!$reviews) {
					self::$last_error = __('No reviews available.', 'birdhouse-fancy-reviews');
					return null;
				}

				// NEW fallback: manual profile_url override when provider didn't supply a source URI
				if ($source_uri === '') {
					$manual_profile = (string) ($atts['profile_url'] ?? '');
					if ($manual_profile === '' && !empty($atts['source'])) {
						// no CPT here in direct-mode
					}
					if ($manual_profile !== '') $source_uri = esc_url_raw($manual_profile);
				}

				$atts_norm = $atts;
				$atts_norm['limit']      = $limit;
				$atts_norm['min_rating'] = $min_rating;
				return [$place_name, $reviews, $source_uri, $atts_norm];
			}

			// Places direct
			if ($place_id !== '') {
				if (!class_exists('BFRV_Fetcher')) {
					$path = dirname(__FILE__) . '/class-bfrv-fetcher.php';
					if (file_exists($path)) require_once $path;
				}
				if (!class_exists('BFRV_Fetcher')) {
					self::$last_error = __('Places fetcher unavailable.', 'birdhouse-fancy-reviews');
					return null;
				}
				$data = BFRV_Fetcher::get_reviews_data($place_id, $lang, $limit, $min_rating, true);
				if (!$data) {
					self::$last_error = method_exists('BFRV_Fetcher', 'get_last_error') ? (BFRV_Fetcher::get_last_error() ?: __('Unable to fetch Places reviews.', 'birdhouse-fancy-reviews')) : __('Unable to fetch Places reviews.', 'birdhouse-fancy-reviews');
					return null;
				}
				$place_name = (string) ($data[0] ?? '');
				$source_uri = (string) ($data[2] ?? ''); // googleMapsUri
				$reviews    = is_array($data[1] ?? null) ? array_values($data[1]) : [];
				if (!$reviews) {
					self::$last_error = __('No reviews available.', 'birdhouse-fancy-reviews');
					return null;
				}

				// Allow manual override even in Places direct
				if ($source_uri === '' && !empty($atts['profile_url'])) {
					$source_uri = esc_url_raw((string)$atts['profile_url']);
				}

				$atts_norm = $atts;
				$atts_norm['limit']      = $limit;
				$atts_norm['min_rating'] = $min_rating;
				return [$place_name, $reviews, $source_uri, $atts_norm];
			}
		}
		// ===== End direct-mode =====

		$post = self::resolve_source_post($atts['source'] ?? '');
		if (!$post) {
			self::$last_error = __('Source not found.', 'birdhouse-fancy-reviews');
			return null;
		}

		// Effective IDs (allow shortcode overrides)
		$place_id = trim((string) ($atts['place_id'] ?? ''));
		if ($place_id === '') $place_id = (string) get_post_meta($post->ID, BFRV_CPT::MK_PLACE_ID, true);

		$gbp_loc  = trim((string) ($atts['location_id'] ?? ''));
		if ($gbp_loc === '') $gbp_loc = (string) get_post_meta($post->ID, BFRV_CPT::MK_GBP_LOCATION, true);

		$lang       = (string) ($atts['lang'] ?? (get_post_meta($post->ID, BFRV_CPT::MK_LANG, true) ?: 'en'));
		$limit      = max(1, (int) ($atts['limit'] ?? 6));
		$min_rating = (float) ($atts['min_rating'] ?? (get_post_meta($post->ID, BFRV_CPT::MK_MIN_RATING, true) ?: 0));

		// Decide provider from CPT meta via factory
		if (!class_exists('BFRV_Source')) {
			$path = dirname(__FILE__) . '/class-bfrv-source.php'; // FIX: '.' not '+'
			if (file_exists($path)) require_once $path;
		}
		if (!class_exists('BFRV_Source')) {
			self::$last_error = __('Provider loader unavailable.', 'birdhouse-fancy-reviews');
			return null;
		}

		$type     = get_post_meta($post->ID, BFRV_CPT::MK_SOURCE_TYPE, true) ?: 'places';
		$provider = BFRV_Source::for_post($post);

		// Identifier the provider expects:
		$source_identifier = ($type === 'gbp') ? $gbp_loc : $post->ID;

		$data = $provider->fetch_reviews($source_identifier, $lang, $limit, $min_rating);
		if (empty($data)) {
			self::$last_error = self::provider_last_error($type);
			return null;
		}

		$place_name = (string) (get_post_meta($post->ID, BFRV_CPT::MK_BUSINESS_NAME, true) ?: $post->post_title);
		$reviews    = [];
		$source_uri = '';

		// Accept shape: ['place_name'=>..,'reviews'=>[...],'source_uri'=>..]
		if (is_array($data) && array_keys($data) !== range(0, count($data)-1) && isset($data['reviews'])) {
			$place_name = (string) ($data['place_name'] ?? $place_name);
			$source_uri = (string) ($data['source_uri'] ?? '');
			$reviews    = is_array($data['reviews']) ? array_values($data['reviews']) : [];
		}
		// Accept shape: [$placeName, $reviews, $sourceUri]
		elseif (is_array($data) && isset($data[1]) && is_array($data[1])) {
			$place_name = (string) ($data[0] ?? $place_name);
			$reviews    = array_values($data[1]);
			$source_uri = (string) ($data[2] ?? '');
		}
		// Accept plain list
		elseif (is_array($data)) {
			$reviews = array_values($data);
		}

		$reviews = array_values(array_filter($reviews, 'is_array'));
		if (!$reviews) {
			self::$last_error = __('No reviews available.', 'birdhouse-fancy-reviews');
			return null;
		}

		// Build a deep-link when using Places and we have a Place ID
		if (!$source_uri && $type !== 'gbp' && $place_id) {
			$source_uri = 'https://maps.google.com/?q=place_id:' . rawurlencode($place_id);
		}

		// NEW: profile_url override from shortcode or CPT meta
		if (!$source_uri) {
			$profile_sc = (string) ($atts['profile_url'] ?? '');
			$profile_mt = (string) get_post_meta($post->ID, BFRV_CPT::MK_PROFILE_URL, true);
			$source_uri = esc_url_raw($profile_sc ?: $profile_mt);
		}

		$atts_norm = $atts;
		$atts_norm['limit']      = $limit;
		$atts_norm['min_rating'] = $min_rating;

		return [$place_name, $reviews, $source_uri, $atts_norm];
	}

	private static function provider_last_error($type) {
		if ($type === 'gbp' && class_exists('BFRV_Fetcher_GBP') && method_exists('BFRV_Fetcher_GBP','get_last_error')) {
			$e = (string) BFRV_Fetcher_GBP::get_last_error();
			if ($e !== '') return $e;
		}
		if ($type !== 'gbp' && class_exists('BFRV_Fetcher') && method_exists('BFRV_Fetcher','get_last_error')) {
			$e = (string) BFRV_Fetcher::get_last_error();
			if ($e !== '') return $e;
		}
		return __('Unable to fetch reviews for this source.', 'birdhouse-fancy-reviews');
	}

	/** ID or slug → WP_Post */
	private static function resolve_source_post($source) {
		$source = trim((string) $source);
		if ($source === '') return null;

		if (ctype_digit($source)) {
			$p = get_post((int) $source);
			return ($p && $p->post_type === BFRV_CPT::CPT_SOURCE) ? $p : null;
		}
		$p = get_page_by_path(sanitize_title($source), OBJECT, BFRV_CPT::CPT_SOURCE);
		return ($p && $p->post_type === BFRV_CPT::CPT_SOURCE) ? $p : null;
	}

	/** Editor-only message when nothing renders */
	private static function admin_notice() {
		if (is_user_logged_in() && current_user_can('edit_posts')) {
			$msg = self::$last_error ?: __('No reviews to display.', 'birdhouse-fancy-reviews');
			return '<div class="bfrv bfrv-empty" data-role="admin-note" style="border:1px solid #ccd0d4;padding:10px;border-radius:6px;background:#fff">'
				. esc_html($msg) . '</div>';
		}
		return '';
	}

	/* ---------- Helpers ---------- */

	private static function sanitize_atts(array $atts) : array {
		$san = [];

		// IDs / slugs
		$san['source']      = is_scalar($atts['source']) ? (string) $atts['source'] : '';
		$san['source']      = preg_replace('~[^a-zA-Z0-9\-_]~', '-', $san['source']);
		$san['provider']    = is_scalar($atts['provider']) ? sanitize_text_field((string) $atts['provider']) : '';
		$san['place_id']    = is_scalar($atts['place_id']) ? sanitize_text_field((string) $atts['place_id']) : '';
		$san['location_id'] = is_scalar($atts['location_id']) ? sanitize_text_field((string) $atts['location_id']) : '';

		// NEW: profile_url (accept only http/https)
		$san['profile_url'] = '';
		if (isset($atts['profile_url']) && is_scalar($atts['profile_url'])) {
			$u = esc_url_raw((string)$atts['profile_url'], ['http','https']);
			if ($u !== '') $san['profile_url'] = $u;
		}

		// Lang
		$tmp_lang = is_scalar($atts['lang']) ? (string) $atts['lang'] : '';
		$san['lang'] = preg_match('~^[a-zA-Z_-]{2,10}$~', $tmp_lang) ? $tmp_lang : 'en';

		// Numerics
		$san['limit']      = max(1, (int) ($atts['limit'] ?? 6));
		$san['min_rating'] = max(0.0, min(5.0, (float) ($atts['min_rating'] ?? 0)));

		// View flags
		$san['slider'] = self::boolish($atts['slider'] ?? 'false') ? 'true' : 'false';

		$allowed_view = ['list','slider','filmstrip',''];
		$view_in = is_scalar($atts['view'] ?? null) ? strtolower((string)$atts['view']) : '';
		$san['view'] = in_array($view_in, $allowed_view, true) ? $view_in : '';

		$san['thumbs']          = self::boolish($atts['thumbs'] ?? '') ? 'true' : 'false';
		$san['thumbs_visible']  = self::clamp_int($atts['thumbs_visible'] ?? 6, 1, 20);
		$san['thumbs_click']    = self::boolish($atts['thumbs_click'] ?? 'true') ? 'true' : 'false';
		$san['thumbs_position'] = in_array(($atts['thumbs_position'] ?? 'bottom'), ['top','bottom'], true) ? (string)$atts['thumbs_position'] : 'bottom';
		$san['thumbs_size']     = in_array(($atts['thumbs_size'] ?? 'sm'), ['sm','md','lg'], true) ? (string)$atts['thumbs_size'] : 'sm';

		// Slider controls
		$san['autoplay'] = self::boolish($atts['autoplay'] ?? '') ? 'true' : 'false';
		$san['interval'] = max(1500, (int) ($atts['interval'] ?? 4000));

		// Class list
		$san['class'] = self::sanitize_class_list((string) ($atts['class'] ?? ''));

		// Presentation enums
		$allowed_rating_format    = ['numeric','stars','both'];
		$allowed_summary_position = ['top','bottom'];
		$allowed_header_position  = ['top','bottom'];
		$rf = is_scalar($atts['rating_format'] ?? null) ? strtolower((string)$atts['rating_format']) : 'both';
		$sp = is_scalar($atts['summary_position'] ?? null) ? strtolower((string)$atts['summary_position']) : 'top';
		$hp = is_scalar($atts['header_position'] ?? null) ? strtolower((string)$atts['header_position']) : 'top';
		$san['show_summary']     = self::boolish($atts['show_summary'] ?? 'true') ? 'true' : 'false';
		$san['show_stars']       = self::boolish($atts['show_stars'] ?? 'true') ? 'true' : 'false';
		$san['rating_format']    = in_array($rf, $allowed_rating_format, true) ? $rf : 'both';
		$san['summary_position'] = in_array($sp, $allowed_summary_position, true) ? $sp : 'top';
		$san['header_position']  = in_array($hp, $allowed_header_position, true) ? $hp : 'top';
		$san['schema']           = self::boolish($atts['schema'] ?? 'true') ? 'true' : 'false';

		// Grid attributes
		$san['cols']    = self::clamp_int($atts['cols']    ?? 3, 1, 8);
		$san['cols_md'] = self::clamp_int($atts['cols_md'] ?? 2, 1, 8);
		$san['cols_sm'] = self::clamp_int($atts['cols_sm'] ?? 1, 1, 8);
		$san['gap']     = self::sanitize_length($atts['gap'] ?? '16px', '16px');
		$san['card_min']= self::sanitize_length($atts['card_min'] ?? '', '');

		// Pagination
		$san['paginate']  = self::boolish($atts['paginate'] ?? 'false') ? 'true' : 'false';
		$san['page_size'] = self::clamp_int($atts['page_size'] ?? 9, 1, 100);

		// Single shortcode extra
		if (isset($atts['index'])) $san['index'] = max(0, (int) $atts['index']);

		return $san;
	}

	private static function clamp_int($v, $min, $max) : int {
		$n = (int) $v; if ($n < $min) $n = $min; if ($n > $max) $n = $max; return $n;
	}

	private static function sanitize_length($v, $fallback) : string {
		$s = is_scalar($v) ? trim((string)$v) : '';
		if ($s === '') return $fallback;
		if (preg_match('~^\d+(\.\d+)?(px|rem|em|%|ch|vw|vh)$~i', $s)) return $s;
		if (preg_match('~^\d+(\.\d+)?$~', $s)) return $s . 'px';
		return $fallback;
	}

	private static function sanitize_class_list(string $classes) : string {
		$classes = trim($classes);
		if ($classes === '') return '';
		$out = [];
		foreach (preg_split('~\s+~', $classes) as $c) {
			$c = sanitize_html_class($c, '');
			if ($c !== '') $out[] = $c;
		}
		return implode(' ', array_unique($out));
	}

	private static function boolish($v) {
		if (is_bool($v)) return $v;
		$v = strtolower(trim((string)$v));
		return in_array($v, ['1','true','yes','on'], true);
	}

	private static function compute_meta(array $reviews) : array {
		$sum = 0.0; $n = 0;
		foreach ($reviews as $r) {
			if (!is_array($r)) continue;
			if (isset($r['rating']) && is_numeric($r['rating'])) { $sum += (float) $r['rating']; $n++; }
		}
		return ['avg' => $n ? $sum / $n : 0.0, 'count' => $n];
	}
}

BFRV_Shortcodes::register();
