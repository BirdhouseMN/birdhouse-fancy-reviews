<?php
if (!defined('ABSPATH')) exit;

/**
 * Default renderer for Birdhouse Fancy Reviews.
 * Themes/plugins may override via 'bfrv_render_reviews' filter with priority < 10.
 *
 * $ctx = ['place_name','reviews','source_uri','atts','kind','meta'=>['avg','count']]
 */
final class BFRV_Render {

	public static function register() {
		add_filter('bfrv_render_reviews', [__CLASS__, 'render'], 10, 2);
	}

	public static function render($html, $ctx) {
		if (is_string($html) && $html !== '') return $html;
		if (!is_array($ctx) || empty($ctx['reviews']) || !is_array($ctx['reviews'])) return '';

		$place_name = isset($ctx['place_name']) ? (string) $ctx['place_name'] : '';
		$source_uri_in = isset($ctx['source_uri']) ? (string) $ctx['source_uri'] : '';
		$atts       = is_array($ctx['atts'] ?? null) ? $ctx['atts'] : [];
		$kind       = isset($ctx['kind']) ? (string) $ctx['kind'] : 'list';
		$reviews    = array_values(array_filter($ctx['reviews'], 'is_array')); // arrays only
		if (!$reviews) return '';

		// Options for summary & stars
		$show_summary     = self::boolish($atts['show_summary'] ?? 'true');
		$show_stars       = self::boolish($atts['show_stars'] ?? 'true');
		$rating_format    = in_array(($atts['rating_format'] ?? 'both'), ['numeric','stars','both'], true) ? $atts['rating_format'] : 'both';
		$summary_position = in_array(($atts['summary_position'] ?? 'top'), ['top','bottom'], true) ? $atts['summary_position'] : 'top';
		$enable_schema    = self::boolish($atts['schema'] ?? 'true');

		// Allow header above/below review body
		$header_position  = in_array(($atts['header_position'] ?? 'top'), ['top','bottom'], true) ? $atts['header_position'] : 'top';

		// Compute aggregate
		$meta = self::compute_aggregate($reviews);

		// Keep ALL classes from shortcode (multi-class safe).
		$extra_cls  = self::sanitize_class_list($atts['class'] ?? '');

		// Derive a best-effort source/profile URL for attribution if missing
		$source_uri = $source_uri_in !== '' ? $source_uri_in : self::infer_source_uri($reviews);

		// SINGLE card
		if ($kind === 'single') {
			self::enqueue_frontend_css();
			$item = self::normalize_review($reviews[0]);
			ob_start();
			self::open_wrap('bfrv bfrv-single' . ($extra_cls ? ' ' . $extra_cls : ''), $place_name ?: __('Review', 'birdhouse-fancy-reviews'));
			if ($show_summary && $summary_position === 'top') self::summary_bar($place_name, $meta, $show_stars, $rating_format);
			self::item($item, $show_stars, $rating_format, $header_position);
			self::attrib_bar($source_uri);
			if ($show_summary && $summary_position === 'bottom') self::summary_bar($place_name, $meta, $show_stars, $rating_format);
			if ($enable_schema) self::schema_aggregate($place_name, $meta);
			self::close_wrap();
			return (string) ob_get_clean();
		}

		/* ---------------- Slider/Filmstrip inputs ---------------- */
		$use_slider = self::boolish($atts['slider'] ?? 'false');
		$autoplay   = self::boolish($atts['autoplay'] ?? '');
		$interval   = max(1500, (int)($atts['interval'] ?? 4000));

		$view = isset($atts['view']) && is_string($atts['view']) ? strtolower($atts['view']) : '';
		$thumbs = self::boolish($atts['thumbs'] ?? ($view === 'filmstrip' ? 'true' : 'false'));
		$thumbs_visible = isset($atts['thumbs_visible']) ? max(1, (int)$atts['thumbs_visible']) : 6;
		$thumbs_click   = self::boolish($atts['thumbs_click'] ?? 'true');
		$thumbs_pos     = in_array(($atts['thumbs_position'] ?? 'bottom'), ['top','bottom'], true) ? $atts['thumbs_position'] : 'bottom';
		$thumbs_size    = in_array(($atts['thumbs_size'] ?? 'sm'), ['sm','md','lg'], true) ? $atts['thumbs_size'] : 'sm';

		// Back-compat: slider="true" + thumbs="true" implies filmstrip view.
		$is_filmstrip = ($view === 'filmstrip') || ($use_slider && $thumbs);

		// FILMSTRIP (1-up with thumbnails)
		if ($is_filmstrip && count($reviews) > 0) {
			self::enqueue_frontend();
			ob_start();

			$classes = 'bfrv bfrv-filmstrip' . ($extra_cls ? ' ' . $extra_cls : '');
			$label   = $place_name ?: __('Customer reviews', 'birdhouse-fancy-reviews');

			echo '<div class="' . esc_attr($classes) . '" role="region" aria-label="' . esc_attr($label) . '"'
			   . ' data-autoplay="' . esc_attr($autoplay ? 'true' : 'false') . '"'
			   . ' data-interval="' . (int)$interval . '"'
			   . ' data-thumbs-visible="' . (int)$thumbs_visible . '"'
			   . ' data-thumbs-click="' . esc_attr($thumbs_click ? 'true' : 'false') . '"'
			   . ' data-thumbs-size="' . esc_attr($thumbs_size) . '"'
			   . ' data-thumbs-position="' . esc_attr($thumbs_pos) . '"'
			   . ' data-header-position="' . esc_attr($header_position) . '"'
			   . '>';

			if ($show_summary && $summary_position === 'top') self::summary_bar($place_name, $meta, $show_stars, $rating_format);

			if ($thumbs && $thumbs_pos === 'top') self::thumb_bar($reviews, $thumbs_size);

			echo '<div class="bfrv-viewport"><div class="bfrv-track">';
			foreach ($reviews as $r) {
				if (!is_array($r)) continue;
				$r = self::normalize_review($r);
				echo '<div class="bfrv-slide">';
				self::slide_card($r, $show_stars, $rating_format, $header_position);
				echo '</div>';
			}
			echo '</div></div>';

			echo '<button type="button" class="bfrv-prev" aria-label="' . esc_attr__('Previous', 'birdhouse-fancy-reviews') . '">&#10094;</button>';
			echo '<button type="button" class="bfrv-next" aria-label="' . esc_attr__('Next', 'birdhouse-fancy-reviews') . '">&#10095;</button>';

			if ($thumbs && $thumbs_pos === 'bottom') self::thumb_bar($reviews, $thumbs_size);

			if ($show_summary && $summary_position === 'bottom') self::summary_bar($place_name, $meta, $show_stars, $rating_format);
			self::attrib_bar($source_uri);
			if ($enable_schema) self::schema_aggregate($place_name, $meta);

			echo '</div>'; // .bfrv-filmstrip
			return (string) ob_get_clean();
		}

		// SLIDER (classic)
		if ($use_slider && count($reviews) > 0) {
			self::enqueue_frontend();
			ob_start();
			self::open_slider_wrap(
				'bfrv bfrv-slider' . ($extra_cls ? ' ' . $extra_cls : ''),
				$place_name ?: __('Customer reviews', 'birdhouse-fancy-reviews'),
				$autoplay ? 'true' : 'false',
				$interval
			);
			if ($show_summary && $summary_position === 'top') self::summary_bar($place_name, $meta, $show_stars, $rating_format);
			echo '<div class="bfrv-viewport"><div class="bfrv-track">';
			foreach ($reviews as $r) {
				if (!is_array($r)) continue;
				$r = self::normalize_review($r);
				echo '<div class="bfrv-slide">';
				self::slide_card($r, $show_stars, $rating_format, $header_position);
				echo '</div>';
			}
			echo '</div></div>';
			echo '<button type="button" class="bfrv-prev" aria-label="' . esc_attr__('Previous', 'birdhouse-fancy-reviews') . '">&#10094;</button>';
			echo '<button type="button" class="bfrv-next" aria-label="' . esc_attr__('Next', 'birdhouse-fancy-reviews') . '">&#10095;</button>';
			if ($show_summary && $summary_position === 'bottom') self::summary_bar($place_name, $meta, $show_stars, $rating_format);
			self::attrib_bar($source_uri);
			if ($enable_schema) self::schema_aggregate($place_name, $meta);
			self::close_wrap();
			return (string) ob_get_clean();
		}

		// LIST (non-slider)
		self::enqueue_frontend_css();
		$style_vars = self::inline_grid_vars($atts);
		ob_start();
		self::open_wrap('bfrv bfrv-list' . ($extra_cls ? ' ' . $extra_cls : ''), $place_name ?: __('Reviews', 'birdhouse-fancy-reviews'), $style_vars);
		if ($show_summary && $summary_position === 'top') self::summary_bar($place_name, $meta, $show_stars, $rating_format);
		foreach ($reviews as $item) {
			if (!is_array($item)) continue;
			self::item(self::normalize_review($item), $show_stars, $rating_format, $header_position);
		}
		self::attrib_bar($source_uri);
		if ($show_summary && $summary_position === 'bottom') self::summary_bar($place_name, $meta, $show_stars, $rating_format);
		if ($enable_schema) self::schema_aggregate($place_name, $meta);
		self::close_wrap();
		return (string) ob_get_clean();
	}

	/* ---------- Thumbnails (filmstrip) ---------- */

	private static function thumb_bar(array $reviews, string $size) {
		$size = in_array($size, ['sm','md','lg'], true) ? $size : 'sm';
		echo '<div class="bfrv-thumbs bfrv-thumbs-' . esc_attr($size) . '" role="tablist" aria-label="' . esc_attr__('Review thumbnails', 'birdhouse-fancy-reviews') . '">';
		$idx = 0;
		foreach ($reviews as $r) {
			if (!is_array($r)) continue;
			$r = self::normalize_review($r);
			$avatar = $r['author_photo'];
			$author = $r['author_name'];
			$text   = $r['text'];
			echo '<button type="button" class="bfrv-thumb" role="tab" aria-selected="false" aria-controls="" data-index="' . (int)$idx . '">';
			if ($avatar) {
				echo '<span class="bfrv-thumb-avatar" aria-hidden="true"><img src="' . esc_url($avatar) . '" alt="" loading="lazy" decoding="async" /></span>';
			}
			echo '<span class="bfrv-thumb-meta">';
			if ($author) {
				echo '<span class="bfrv-thumb-author">' . esc_html($author) . '</span>';
			}
			if ($text) {
				echo '<span class="bfrv-thumb-teaser">' . esc_html(mb_substr($text, 0, 60)) . '</span>';
			}
			echo '</span>';
			echo '</button>';
			$idx++;
		}
		echo '</div>';
	}

	/* ---------- Summary, attribution & schema ---------- */

	private static function summary_bar($place_name, array $meta, $show_stars, $rating_format) {
		$avg   = $meta['avg'];
		$count = $meta['count'];
		if ($count < 1) return;
		echo '<div class="bfrv-summary" role="note" aria-label="' . esc_attr__('Review summary', 'birdhouse-fancy-reviews') . '">';
		if ($rating_format === 'numeric' || $rating_format === 'both') {
			echo '<span class="bfrv-summary-num">' . esc_html(number_format_i18n($avg, 1)) . '</span>';
		}
		if ($show_stars && ($rating_format === 'stars' || $rating_format === 'both')) {
			echo self::stars_visual($avg);
		}
		echo '<span class="bfrv-summary-count">' . sprintf(esc_html__('%d review(s)', 'birdhouse-fancy-reviews'), (int)$count) . '</span>';
		if ($place_name) {
			echo '<span class="bfrv-summary-name">' . esc_html($place_name) . '</span>';
		}
		echo '</div>';
	}

	/**
	 * Attribution bar:
	 * - "See all reviews" -> $source_uri (if present)
	 * - "Leave a review" -> best-effort write link derived from $source_uri (GBP shortlinks / Maps)
	 * - "Source: Google" -> word "Google" links to $source_uri
	 */
	private static function attrib_bar($source_uri) {
		$has_src  = is_string($source_uri) && $source_uri !== '';
		$write_url = $has_src ? self::build_write_review_url($source_uri) : '';

		echo '<div class="bfrv-attrib">';

		if ($has_src) {
			echo '<a class="bfrv-morelink" href="' . esc_url($source_uri) . '" target="_blank" rel="noopener nofollow">' . esc_html__('See all reviews', 'birdhouse-fancy-reviews') . '</a>';
			echo '<span class="bfrv-sep" aria-hidden="true">·</span>';
			if ($write_url !== '') {
				echo '<a class="bfrv-morelink" href="' . esc_url($write_url) . '" target="_blank" rel="noopener nofollow">' . esc_html__('Leave a review', 'birdhouse-fancy-reviews') . '</a>';
				echo '<span class="bfrv-sep" aria-hidden="true">·</span>';
			}
		}

		echo '<span class="bfrv-src">' . esc_html__('Source: ', 'birdhouse-fancy-reviews');
		if ($has_src) {
			echo '<a href="' . esc_url($source_uri) . '" target="_blank" rel="noopener nofollow">Google</a>';
		} else {
			echo 'Google';
		}
		echo '</span>';

		echo '</div>';
	}

	/**
	 * Try to infer a usable public profile URL from the first review's source_url
	 * when $source_uri is not provided by the provider.
	 */
	private static function infer_source_uri(array $reviews) : string {
		foreach ($reviews as $r) {
			if (!is_array($r)) continue;
			$u = isset($r['source_url']) ? (string)$r['source_url'] : (isset($r['url']) ? (string)$r['url'] : '');
			$u = trim($u);
			if ($u === '') continue;

			$parsed = wp_parse_url($u);
			if (!is_array($parsed) || empty($parsed['host'])) continue;

			$host = strtolower($parsed['host']);
			$path = isset($parsed['path']) ? $parsed['path'] : '';

			// For Google Maps deep review URLs, strip to the /maps place path when possible
			if (strpos($host, 'google.') !== false && strpos((string)$path, '/maps') === 0) {
				// Keep scheme/host + path; drop query/fragment
				return self::build_url($parsed, ['query' => '', 'fragment' => '']);
			}

			// Accept g.page short links and return as-is
			if ($host === 'g.page' || substr($host, -7) === '.g.page') {
				return self::build_url($parsed, ['query' => '', 'fragment' => '']);
			}
		}
		return '';
	}

	/**
	 * Build a best-effort "write a review" URL from a GBP/Maps public profile URL.
	 * No Place ID required. Supports:
	 * - g.page short links → append '/review'
	 * - google.* /maps URLs → add '?review=1' as a hint
	 * Filter: 'bfrv_write_review_url' to override with a canonical URL.
	 */
	private static function build_write_review_url($source_uri) {
		$url = trim((string)$source_uri);
		if ($url === '') return '';

		$parsed = wp_parse_url($url);
		if (!is_array($parsed) || empty($parsed['host'])) {
			return apply_filters('bfrv_write_review_url', '', $url);
		}
		$host  = strtolower($parsed['host']);
		$path  = isset($parsed['path']) ? $parsed['path'] : '';
		$query = isset($parsed['query']) ? $parsed['query'] : '';

		// Case 1: g.page short link → append /review
		if ($host === 'g.page' || substr($host, -7) === '.g.page') {
			if (!preg_match('~/(?:review|reviews?)/?$~i', (string)$path)) {
				$path = rtrim((string)$path, '/') . '/review';
			}
			$rebuilt = self::build_url($parsed, ['path' => $path, 'query' => '']);
			return apply_filters('bfrv_write_review_url', $rebuilt, $url);
		}

		// Case 2: google.* /maps URL → add ?review=1
		if (strpos($host, 'google.') !== false && strpos((string)$path, '/maps') === 0) {
			$qp = [];
			parse_str((string)$query, $qp);
			$qp['review'] = '1';
			$rebuilt = self::build_url($parsed, ['query' => http_build_query($qp)]);
			return apply_filters('bfrv_write_review_url', $rebuilt, $url);
		}

		// Fallback: unknown host/shape → return original profile URL
		return apply_filters('bfrv_write_review_url', $url, $url);
	}

	private static function build_url(array $parsed, array $overrides = []) {
		$scheme = $overrides['scheme'] ?? ($parsed['scheme'] ?? 'https');
		$host   = $overrides['host']   ?? $parsed['host'];
		$port   = isset($overrides['port']) ? ':' . $overrides['port'] : (isset($parsed['port']) ? ':' . $parsed['port'] : '');
		$user   = $overrides['user']   ?? ($parsed['user'] ?? '');
		$pass   = $overrides['pass']   ?? ($parsed['pass'] ?? '');
		$auth   = $user !== '' ? $user . ($pass !== '' ? ':' . $pass : '') . '@' : '';
		$path   = $overrides['path']   ?? ($parsed['path'] ?? '');
		$query  = $overrides['query']  ?? ($parsed['query'] ?? '');
		$frag   = $overrides['fragment'] ?? ($parsed['fragment'] ?? '');

		return $scheme . '://' . $auth . $host . $port
			. ($path ?? '')
			. ($query !== '' ? '?' . $query : '')
			. ($frag  !== '' ? '#' . $frag  : '');
	}

	private static function stars_visual($avg) {
		$percent = max(0, min(100, ($avg / 5) * 100));
		return '<span class="bfrv-stars" aria-hidden="true"><span class="bfrv-stars-fill" style="width:' . (float)$percent . '%"></span></span>';
	}

	private static function schema_aggregate($place_name, array $meta) {
		$avg = (float) ($meta['avg'] ?? 0);
		$count = (int) ($meta['count'] ?? 0);
		if ($count < 1 || $avg <= 0) return;

		$name = $place_name ?: '';
		if ($name === '') return;

		$payload = [
			'@context' => 'https://schema.org',
			'@type'    => 'Organization',
			'name'     => $name,
			'aggregateRating' => [
				'@type'       => 'AggregateRating',
				'ratingValue' => (float) number_format($avg, 1, '.', ''),
				'reviewCount' => (int) $count,
				'bestRating'  => 5,
				'worstRating' => 1,
			],
		];
		echo '<script type="application/ld+json">' . wp_json_encode($payload) . '</script>';
	}

	private static function compute_aggregate(array $reviews) : array {
		$sum = 0.0; $n = 0;
		foreach ($reviews as $r) {
			if (!is_array($r)) continue;
			$v = $r['rating'] ?? null;
			if ($v === null || $v === '' || !is_numeric($v)) continue;
			$sum += (float)$v;
			$n++;
		}
		$avg = $n > 0 ? ($sum / $n) : 0.0;
		return ['avg' => $avg, 'count' => $n];
	}

	/* ---------- HTML helpers (list/single) ---------- */

	private static function open_wrap($class, $label, $inline_style = '') {
		echo '<div class="' . esc_attr($class) . '" aria-label="' . esc_attr($label) . '"'
		   . ($inline_style !== '' ? ' style="' . esc_attr($inline_style) . '"' : '')
		   . '>';
	}
	private static function close_wrap() { echo '</div>'; }

	/**
	 * Per-review card for list/single.
	 * Renders numeric rating + five-star visual; header can be top or bottom.
	 */
	private static function item(array $r, $show_stars = true, $rating_format = 'both', $header_position = 'top') {
		$author   = self::coerce_string($r['author_name']  ?? '');
		$avatar   = self::coerce_string($r['author_photo'] ?? '');
		$rating   = self::coerce_rating($r['rating'] ?? null);
		$text     = self::coerce_review_text($r['text'] ?? '');
		$response = self::coerce_review_text($r['response'] ?? '');
		$dateIso  = self::coerce_string($r['created_at'] ?? '');
		$permalink= self::coerce_string($r['source_url'] ?? '');

		echo '<article class="bfrv-item" itemscope itemtype="https://schema.org/Review">';

		if ($header_position === 'top') self::header_block($avatar, $author, $rating, $dateIso, $show_stars, $rating_format);

		if ($text !== '') {
			echo '<div class="bfrv-text" itemprop="reviewBody">' . esc_html($text) . '</div>';
		}
		if ($response !== '') {
			echo '<div class="bfrv-response"><em>' . esc_html($response) . '</em></div>';
		}

		if ($header_position === 'bottom') self::header_block($avatar, $author, $rating, $dateIso, $show_stars, $rating_format);

		if ($permalink !== '') {
			echo '<p class="bfrv-permalink"><a href="' . esc_url($permalink) . '" target="_blank" rel="noopener nofollow">'
				. esc_html__('View review', 'birdhouse-fancy-reviews') . '</a></p>';
		}

		echo '</article>';
	}

	/* ---------- Slider HTML (also used by filmstrip for 1-up) ---------- */

	private static function open_slider_wrap($class, $label, $autoplay, $interval) {
		echo '<div class="' . esc_attr($class) . '" role="region" aria-label="' . esc_attr($label) . '"'
		   . ' data-autoplay="' . esc_attr($autoplay) . '"'
		   . ' data-interval="' . (int)$interval . '">';
	}

	private static function slide_card(array $r, $show_stars = true, $rating_format = 'both', $header_position = 'top') {
		$author   = self::coerce_string($r['author_name']  ?? '');
		$avatar   = self::coerce_string($r['author_photo'] ?? '');
		$rating   = self::coerce_rating($r['rating'] ?? null);
		$text     = self::coerce_review_text($r['text'] ?? '');
		$response = self::coerce_review_text($r['response'] ?? '');
		$dateIso  = self::coerce_string($r['created_at'] ?? '');
		$permalink= self::coerce_string($r['source_url'] ?? '');

		$teaser = $text;
		$body   = '';
		if (mb_strlen($text) > 220) {
			$teaser = mb_substr($text, 0, 220) . '…';
			$body   = mb_substr($text, 220);
		}

		echo '<article class="bfrv-card" itemscope itemtype="https://schema.org/Review">';

		if ($header_position === 'top') self::header_block($avatar, $author, $rating, $dateIso, $show_stars, $rating_format);

		echo '<input class="bfrv-tchk" type="checkbox" hidden />';
		echo '<div class="bfrv-teaser" itemprop="reviewBody">' . esc_html($teaser) . '</div>';
		if ($body !== '') {
			echo '<div class="bfrv-body">' . esc_html($body) . '</div>';
			echo '<p class="bfrv-toggle-wrap"><button type="button" class="bfrv-toggle-btn" aria-expanded="false">'
			   . esc_html__('Read more', 'birdhouse-fancy-reviews') . '</button></p>';
		}
		if ($response !== '') {
			echo '<div class="bfrv-response"><em>' . esc_html($response) . '</em></div>';
		}

		if ($header_position === 'bottom') self::header_block($avatar, $author, $rating, $dateIso, $show_stars, $rating_format);

		if ($permalink !== '') {
			echo '<p class="bfrv-permalink"><a href="' . esc_url($permalink) . '" target="_blank" rel="noopener nofollow">'
				. esc_html__('View review', 'birdhouse-fancy-reviews') . '</a></p>';
		}
		echo '</article>';
	}

	/* Shared header markup (author + rating + optional date & stars) */
	private static function header_block($avatar, $author, $rating, $dateIso, $show_stars, $rating_format) {
		echo '<div class="bfrv-header">';
		if ($avatar !== '') {
			echo '<img class="bfrv-avatar" src="' . esc_url($avatar) . '" alt="" loading="lazy" decoding="async" />';
		}
		if ($author !== '') {
			echo '<strong class="bfrv-author" itemprop="author" itemscope itemtype="https://schema.org/Person"><span itemprop="name">'
				. esc_html($author) . '</span></strong>';
		}
		if ($rating !== null) {
			echo '<span class="bfrv-rating" itemprop="reviewRating" itemscope itemtype="https://schema.org/Rating" aria-label="' . esc_attr($rating) . '">'
				. '<meta itemprop="worstRating" content="1" />'
				. '<meta itemprop="bestRating" content="5" />'
				. '<span itemprop="ratingValue">' . esc_html(number_format_i18n($rating, 1)) . '</span>'
				. '</span>';
			if ($show_stars && ($rating_format === 'stars' || $rating_format === 'both')) {
				echo self::stars_visual($rating);
			}
		}
		if ($dateIso !== '') {
			echo '<time class="bfrv-date" itemprop="datePublished" datetime="' . esc_attr($dateIso) . '"></time>';
		}
		echo '</div>';
	}

	/* ---------- Assets ---------- */

	private static function enqueue_frontend() {
		$base_path = plugin_dir_path(dirname(__FILE__));
		$base_url  = defined('BFRV_URL') ? BFRV_URL : plugin_dir_url(dirname(__FILE__));
		$css_rel   = 'assets/css/frontend.css';
		$js_rel    = 'assets/js/frontend.js';

		$ver = defined('BFRV_VERSION') ? BFRV_VERSION : (
			(file_exists($base_path . $js_rel) ? (string) filemtime($base_path . $js_rel) : '1.0')
		);

		wp_register_style('bfrv-frontend', $base_url . $css_rel, [], $ver);
		wp_register_script('bfrv-frontend', $base_url . $js_rel, [], $ver, true);

		wp_enqueue_style('bfrv-frontend');
		wp_enqueue_script('bfrv-frontend');
	}

	private static function enqueue_frontend_css() {
		$base_path = plugin_dir_path(dirname(__FILE__));
		$base_url  = defined('BFRV_URL') ? BFRV_URL : plugin_dir_url(dirname(__FILE__));
		$css_rel   = 'assets/css/frontend.css';
		$ver = defined('BFRV_VERSION') ? BFRV_VERSION : (file_exists($base_path . $css_rel) ? (string) filemtime($base_path . $css_rel) : '1.0');
		if (!wp_style_is('bfrv-frontend', 'registered')) {
			wp_register_style('bfrv-frontend', $base_url . $css_rel, [], $ver);
		}
		if (!wp_style_is('bfrv-frontend', 'enqueued')) {
			wp_enqueue_style('bfrv-frontend');
		}
	}

	/* ---------- Normalization helpers ---------- */

	private static function normalize_review(array $r) : array {
		$r['author_name']  = self::coerce_string($r['author_name']  ?? ($r['author']['name'] ?? ''));
		$r['author_photo'] = self::coerce_string($r['author_photo'] ?? ($r['author']['photo'] ?? ''));
		$r['rating']       = self::coerce_rating($r['rating'] ?? ($r['score'] ?? null));
		$r['text']         = self::coerce_review_text($r['text'] ?? ($r['content'] ?? ($r['body'] ?? '')));
		$r['response']     = self::coerce_review_text($r['response'] ?? ($r['owner_response'] ?? ''));
		$r['created_at']   = self::coerce_string($r['created_at'] ?? ($r['time'] ?? ''));
		$r['source_url']   = self::coerce_string($r['source_url'] ?? ($r['url'] ?? ''));
		return $r;
	}

	private static function coerce_string($v) : string {
		if (is_string($v)) return $v;
		if (is_numeric($v)) return (string)$v;
		if (is_array($v)) {
			foreach (['full','text','body','content','value','name','url','display','description'] as $k) {
				if (isset($v[$k]) && (is_string($v[$k]) || is_numeric($v[$k]))) return (string)$v[$k];
			}
			foreach ($v as $vv) {
				if (is_string($vv) || is_numeric($vv)) return (string)$vv;
			}
		}
		return '';
	}

	private static function coerce_review_text($v) : string {
		$s = self::coerce_string($v);
		return trim((string)$s);
	}

	private static function coerce_rating($v) : ?float {
		if ($v === null || $v === '') return null;
		if (is_array($v)) $v = self::coerce_string($v);
		if ($v === '') return null;
		$val = (float)$v;
		if (!is_finite($val)) return null;
		$val = max(0.0, min(5.0, $val));
		return $val;
	}

	private static function boolish($v) {
		if (is_bool($v)) return $v;
		$v = strtolower(trim((string)$v));
		return in_array($v, ['1','true','yes','on'], true);
	}

	/* ---------- Utility: multi-class safe sanitizer ---------- */

	private static function sanitize_class_list($classes) : string {
		$classes = is_string($classes) ? trim($classes) : '';
		if ($classes === '') return '';
		$out = [];
		foreach (preg_split('~\s+~', $classes) as $c) {
			$c = sanitize_html_class($c, '');
			if ($c !== '') $out[] = $c;
		}
		return implode(' ', array_unique($out));
	}

	/* ---------- Utility: inline grid vars from shortcode atts ---------- */

	private static function inline_grid_vars(array $atts) : string {
		$cols    = isset($atts['cols'])    ? (int)$atts['cols']    : 0;
		$cols_md = isset($atts['cols_md']) ? (int)$atts['cols_md'] : 0;
		$cols_sm = isset($atts['cols_sm']) ? (int)$atts['cols_sm'] : 0;
		$gap     = isset($atts['gap'])     ? (string)$atts['gap']  : '';
		$cardmin = isset($atts['card_min'])? (string)$atts['card_min'] : '';

		$parts = [];
		if ($cols_sm > 0) $parts[] = '--bfrv-cols-sm:' . $cols_sm;
		if ($cols_md > 0) $parts[] = '--bfrv-cols-md:' . $cols_md;
		if ($cols    > 0) $parts[] = '--bfrv-cols:'    . $cols;
		if ($gap !== '')  $parts[] = '--bfrv-gap:'     . $gap;
		if ($cardmin !== '') $parts[] = '--bfrv-card-min:' . $cardmin;

		return $parts ? implode(';', $parts) : '';
	}
}

BFRV_Render::register();
