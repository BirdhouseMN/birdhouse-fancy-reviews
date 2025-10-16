<?php
if (!defined('ABSPATH')) exit;

class BFRV_CPT {
	const OPT_SETTINGS       = 'bfrv_settings';
	const CPT_SOURCE         = 'bfrv_source';
	const TRANSIENT_PREFIX   = 'bfrv_';

	// Meta keys
	const MK_SOURCE_TYPE     = '_bfrv_source_type';      // 'places' | 'gbp'
	const MK_PLACE_ID        = '_bfrv_place_id';
	const MK_GBP_LOCATION    = '_bfrv_gbp_location';
	const MK_BUSINESS_NAME   = '_bfrv_business_name';
	const MK_LANG            = '_bfrv_lang';
	const MK_CACHE_TTL       = '_bfrv_cache_ttl';
	const MK_MIN_RATING      = '_bfrv_min_rating';
	const MK_SLIDER_AUTOPLAY = '_bfrv_slider_autoplay';
	const MK_SLIDER_INTERVAL = '_bfrv_slider_interval';

	// NEW: optional public profile URL (used for "See all" / "Leave a review")
	const MK_PROFILE_URL     = '_bfrv_profile_url';

	// Fallback option key if OAuth class isn't loaded yet
	const OPT_GBP_OAUTH_FALLBACK = 'bfrv_gbp_oauth';

	private $last_test_message = null;
	private $last_test_ok = false;

	public function __construct() {
		add_action('init',                 [$this, 'register_cpt']);
		add_action('add_meta_boxes',       [$this, 'add_meta_boxes']);
		add_action('save_post',            [$this, 'save_meta_boxes']);
		add_action('admin_notices',        [$this, 'maybe_notice']);

		add_filter('manage_' . self::CPT_SOURCE . '_posts_columns',        [$this, 'add_list_columns']);
		add_action('manage_' . self::CPT_SOURCE . '_posts_custom_column',  [$this, 'render_list_columns'], 10, 2);
		add_filter('manage_edit-' . self::CPT_SOURCE . '_sortable_columns',[$this, 'sortable_list_columns']);

		add_action('admin_menu',           [$this, 'add_health_submenu']);
	}

	/* ========= Helpers for admin notices ========= */

	private static function user_notice_key() {
		$user_id = get_current_user_id();
		if (!$user_id) $user_id = 0;
		return self::TRANSIENT_PREFIX . 'admin_notice_' . $user_id;
	}

	private function queue_admin_notice($ok, $msg, $ttl = 180) {
		set_transient(self::user_notice_key(), [
			'ok'  => (bool) $ok,
			'msg' => (string) $msg,
		], (int) $ttl);
	}

	public function maybe_notice() {
		if (!function_exists('get_current_screen')) return;
		$screen = get_current_screen();
		if (!$screen) return;

		$is_sources_list = ($screen->id === 'edit-' . self::CPT_SOURCE);
		$is_source_edit  = ($screen->id === self::CPT_SOURCE);
		$is_health       = ($screen->id === self::CPT_SOURCE . '_page_bfrv-health');
		if (!$is_sources_list && !$is_source_edit && !$is_health) return;

		$data = get_transient(self::user_notice_key());
		if (is_array($data) && isset($data['msg'])) {
			delete_transient(self::user_notice_key());
			$ok  = !empty($data['ok']);
			$msg = (string) $data['msg'];
		} elseif (!empty($this->last_test_message)) {
			$ok  = (bool) $this->last_test_ok;
			$msg = (string) $this->last_test_message;
		} else {
			return;
		}

		$cls = $ok ? 'notice-success' : 'notice-error';
		echo '<div class="notice ' . esc_attr($cls) . ' is-dismissible"><p>';
		echo '<strong>' . ($ok ? esc_html__('Success', 'birdhouse-fancy-reviews') : esc_html__('Problem', 'birdhouse-fancy-reviews')) . ':</strong> ';
		echo esc_html($msg);
		echo '</p></div>';
	}

	/* ========= CPT & Admin UI ========= */

	public function register_cpt() {
		$labels = [
			'name'               => __('Fancy Reviews', 'birdhouse-fancy-reviews'),
			'singular_name'      => __('Review Source', 'birdhouse-fancy-reviews'),
			'add_new_item'       => __('Add New Review Source', 'birdhouse-fancy-reviews'),
			'edit_item'          => __('Edit Review Source', 'birdhouse-fancy-reviews'),
			'new_item'           => __('New Review Source', 'birdhouse-fancy-reviews'),
			'view_item'          => __('View Review Source', 'birdhouse-fancy-reviews'),
			'search_items'       => __('Search Review Sources', 'birdhouse-fancy-reviews'),
			'not_found'          => __('No sources found', 'birdhouse-fancy-reviews'),
			'menu_name'          => __('Fancy Reviews', 'birdhouse-fancy-reviews'),
		];
		register_post_type(self::CPT_SOURCE, [
			'labels'         => $labels,
			'public'         => false,
			'show_ui'        => true,
			'show_in_menu'   => true,
			'menu_icon'      => 'dashicons-star-filled',
			'supports'       => ['title'],
			'capability_type'=> 'post',
			'map_meta_cap'   => true,
		]);
	}

	public function add_meta_boxes() {
		add_meta_box(
			'bfrv_source_box',
			__('Google Reviews (All Settings Here)', 'birdhouse-fancy-reviews'),
			[$this, 'render_source_box'],
			self::CPT_SOURCE,
			'normal',
			'high'
		);
	}

	private function get_setting($key, $default = '') {
		$opts = get_option(self::OPT_SETTINGS, []);
		return isset($opts[$key]) ? $opts[$key] : $default;
	}

	public function render_source_box($post) {
		wp_nonce_field('bfrv_save_source', 'bfrv_source_nonce');

		if (!class_exists('BFRV_OAuth')) {
			$oauth_file = dirname(__FILE__) . '/class-bfrv-oauth.php';
			if (file_exists($oauth_file)) require_once $oauth_file;
		}
		$oauth_option_key = class_exists('BFRV_OAuth') ? BFRV_OAuth::OPT_GBP_OAUTH : self::OPT_GBP_OAUTH_FALLBACK;

		$type     = get_post_meta($post->ID, self::MK_SOURCE_TYPE, true) ?: 'places';
		$api_key  = $this->get_setting('api_key');
		$place    = get_post_meta($post->ID, self::MK_PLACE_ID, true);
		$gbp_loc  = get_post_meta($post->ID, self::MK_GBP_LOCATION, true);
		$biz      = get_post_meta($post->ID, self::MK_BUSINESS_NAME, true);
		$lang     = get_post_meta($post->ID, self::MK_LANG, true) ?: 'en';
		$ttl      = (int)(get_post_meta($post->ID, self::MK_CACHE_TTL, true) ?: 43200);
		$minRate  = (int)(get_post_meta($post->ID, self::MK_MIN_RATING, true) ?: 0);
		$autoplay = (bool)get_post_meta($post->ID, self::MK_SLIDER_AUTOPLAY, true);
		$interval = (int)(get_post_meta($post->ID, self::MK_SLIDER_INTERVAL, true) ?: 4000);

		// NEW:
		$profile = get_post_meta($post->ID, self::MK_PROFILE_URL, true);

		$oauth = get_option($oauth_option_key, []);
		$cid   = isset($oauth['client_id']) ? (string) $oauth['client_id'] : '';
		$csec  = isset($oauth['client_secret']) ? (string) $oauth['client_secret'] : '';
		$rfr   = isset($oauth['refresh_token']) ? (string) $oauth['refresh_token'] : '';
		$atok  = isset($oauth['access_token']) ? (string) $oauth['access_token'] : '';
		$exp   = isset($oauth['expires_at']) ? (int) $oauth['expires_at'] : 0;

		echo '<div class="bfrv-admin-grid">';

		// Provider
		echo '<p class="full"><strong>' . esc_html__('Source Type', 'birdhouse-fancy-reviews') . '</strong><br>';
		printf('<label><input type="radio" name="%s" value="places" %s> %s</label><br>',
			esc_attr(self::MK_SOURCE_TYPE), checked($type, 'places', false),
			esc_html__('Google Places (API key, quick setup, up to 5 reviews)', 'birdhouse-fancy-reviews'));
		printf('<label><input type="radio" name="%s" value="gbp" %s> %s</label>',
			esc_attr(self::MK_SOURCE_TYPE), checked($type, 'gbp', false),
			esc_html__('Google Business Profile (OAuth, full reviews)', 'birdhouse-fancy-reviews'));
		echo '</p>';

		echo '<hr>';

		// Places panel
		echo '<div id="bfrv-panel-places" style="' . ($type === 'places' ? '' : 'display:none') . '">';
		echo '<p class="full"><label><strong>' . esc_html__('Google API Key (server, not browser)', 'birdhouse-fancy-reviews') . '</strong><br/>';
		printf('<input type="password" name="%s[api_key]" value="%s" class="regular-text" autocomplete="off" />',
			esc_attr(self::OPT_SETTINGS), esc_attr($api_key));
		echo '<br/><small>' . esc_html__('Enable Places API v1 on this key. Restrict appropriately.', 'birdhouse-fancy-reviews') . '</small></label></p>';

		echo '<p><label><strong>' . esc_html__('Place ID', 'birdhouse-fancy-reviews') . '</strong><br/>';
		printf('<input type="text" name="%s" value="%s" class="regular-text" />',
			esc_attr(self::MK_PLACE_ID), esc_attr($place));
		echo '<br/><small>Example: ChIJrXbPp8Mn9ocRjBjKYc7XrEA</small></label></p>';
		echo '</div>';

		// GBP panel
		echo '<div id="bfrv-panel-gbp" style="' . ($type === 'gbp' ? '' : 'display:none') . '">';

		echo '<p><label><strong>' . esc_html__('GBP Location Name', 'birdhouse-fancy-reviews') . '</strong><br/>';
		printf('<input type="text" name="%s" value="%s" class="regular-text" placeholder="accounts/{accountId}/locations/{locationId}" />',
			esc_attr(self::MK_GBP_LOCATION), esc_attr($gbp_loc));
		echo '<br/><small>' . esc_html__('Format: accounts/123456789/locations/987654321 (you can also paste locations/987654321)', 'birdhouse-fancy-reviews') . '</small></label></p>';

		// Lookup helpers & OAuth fields (unchanged)
		$nonce = wp_create_nonce('bfrv_gbp_lookup');
		echo '<p><button type="button" id="bfrv-lookup-btn" class="button" data-nonce="' . esc_attr($nonce) . '">'
		   . esc_html__('Find my GBP IDs', 'birdhouse-fancy-reviews') . '</button> ';
		echo '<span id="bfrv-lookup-msg" style="margin-left:8px;color:#555"></span></p>';
		echo '<div id="bfrv-lookup-chooser" style="margin:6px 0 12px 0"></div>';

		echo '<fieldset style="border:1px solid #dcdcde;padding:12px;border-radius:6px;margin:10px 0">';
		echo '<legend><strong>' . esc_html__('Google OAuth (Server Credentials)', 'birdhouse-fancy-reviews') . '</strong></legend>';
		echo '<p><label><strong>Client ID</strong><br/>';
		printf('<input type="text" name="bfrv_gbp_oauth[client_id]" value="%s" class="regular-text" autocomplete="off" />', esc_attr($cid));
		echo '</label></p>';
		echo '<p><label><strong>Client Secret</strong><br/>';
		printf('<input type="password" name="bfrv_gbp_oauth[client_secret]" value="%s" class="regular-text" autocomplete="new-password" />', esc_attr($csec));
		echo '</label></p>';
		echo '<p><label><strong>Refresh Token</strong><br/>';
		printf('<input type="text" name="bfrv_gbp_oauth[refresh_token]" value="%s" class="regular-text" autocomplete="off" />', esc_attr($rfr));
		echo '<br/><small>' . esc_html__('Scope required: https://www.googleapis.com/auth/business.manage', 'birdhouse-fancy-reviews') . '</small></p>';
		wp_nonce_field('bfrv_disconnect', 'bfrv_disconnect_nonce');
		echo '<p><button type="submit" name="bfrv_disconnect" value="1" class="button button-secondary">'
		   . esc_html__('Disconnect Google', 'birdhouse-fancy-reviews') . '</button></p>';
		echo '</fieldset>';
		echo '</div>';

		// Shared fields
		echo '<p><label><strong>' . esc_html__('Business Name (optional display label)', 'birdhouse-fancy-reviews') . '</strong><br/>';
		printf('<input type="text" name="%s" value="%s" class="regular-text" />',
			esc_attr(self::MK_BUSINESS_NAME), esc_attr($biz));
		echo '</label></p>';

		echo '<p><label><strong>' . esc_html__('Language', 'birdhouse-fancy-reviews') . '</strong><br/>';
		printf('<input type="text" name="%s" value="%s" class="small-text" placeholder="en or en-US" />',
			esc_attr(self::MK_LANG), esc_attr($lang));
		echo '</label></p>';

		// NEW: Public Google profile URL (Maps / g.page)
		echo '<p><label><strong>' . esc_html__('Google Profile URL (optional public link)', 'birdhouse-fancy-reviews') . '</strong><br/>';
		printf('<input type="url" name="%s" value="%s" class="regular-text" placeholder="https://maps.google.com/..., or https://g.page/yourname" />',
			esc_attr(self::MK_PROFILE_URL), esc_attr($profile));
		echo '<br/><small>' . esc_html__('Used for “See all reviews”, “Leave a review”, and to link “Google” in Source. Overrides provider when present.', 'birdhouse-fancy-reviews') . '</small></p>';

		echo '<p><label><strong>' . esc_html__('Cache TTL (seconds)', 'birdhouse-fancy-reviews') . '</strong><br/>';
		printf('<input type="number" min="300" step="60" name="%s" value="%d" class="small-text" />',
			esc_attr(self::MK_CACHE_TTL), (int)$ttl);
		echo '</label></p>';

		echo '<p><label><strong>' . esc_html__('Minimum Rating', 'birdhouse-fancy-reviews') . '</strong><br/>';
		printf('<input type="number" min="0" max="5" step="1" name="%s" value="%d" class="small-text" />',
			esc_attr(self::MK_MIN_RATING), (int)$minRate);
		echo '</label></p>';

		echo '<p><label><strong>' . esc_html__('Slider Autoplay', 'birdhouse-fancy-reviews') . '</strong><br/>';
		printf('<input type="checkbox" name="%s" value="1" %s /> <small>%s</small>',
			esc_attr(self::MK_SLIDER_AUTOPLAY), checked($autoplay, true, false), esc_html__('Used when shortcode slider="true"', 'birdhouse-fancy-reviews'));
		echo '</label></p>';

		echo '<p><label><strong>' . esc_html__('Slider Interval (ms)', 'birdhouse-fancy-reviews') . '</strong><br/>';
		printf('<input type="number" min="1500" step="100" name="%s" value="%d" class="small-text" />',
			esc_attr(self::MK_SLIDER_INTERVAL), (int)$interval);
		echo '</label></p>';

		echo '</div>';

		?>
		<script>
		(function(){
			var radios = document.querySelectorAll('input[name="<?php echo esc_js(self::MK_SOURCE_TYPE); ?>"]');
			var places = document.getElementById('bfrv-panel-places');
			var gbp    = document.getElementById('bfrv-panel-gbp');
			function setView(val){
				if(!places || !gbp) return;
				places.style.display = (val === 'places') ? '' : 'none';
				gbp.style.display    = (val === 'gbp')    ? '' : 'none';
			}
			for (var i=0;i<radios.length;i++){
				radios[i].addEventListener('change', function(e){ setView(e.target.value); });
			}
			var checked = document.querySelector('input[name="<?php echo esc_js(self::MK_SOURCE_TYPE); ?>"]:checked');
			setView(checked ? checked.value : 'places');
		})();
		</script>
		<?php

		echo '<p><em>' . esc_html__('Click Update to save. Places will be tested automatically. GBP token will refresh on save when credentials are present.', 'birdhouse-fancy-reviews') . '</em></p>';
	}

	public function save_meta_boxes($post_id) {
		if (!isset($_POST['bfrv_source_nonce']) || !wp_verify_nonce($_POST['bfrv_source_nonce'], 'bfrv_save_source')) return;
		if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) return;
		if (!current_user_can('edit_post', $post_id)) return;
		if (get_post_type($post_id) !== self::CPT_SOURCE) return;

		// Disconnect (unchanged)
		$did_disconnect = false;
		if (isset($_POST['bfrv_disconnect']) && $_POST['bfrv_disconnect'] && isset($_POST['bfrv_disconnect_nonce'])
			&& wp_verify_nonce($_POST['bfrv_disconnect_nonce'], 'bfrv_disconnect')) {
			if (!class_exists('BFRV_OAuth')) {
				$oauth_file = dirname(__FILE__) . '/class-bfrv-oauth.php';
				if (file_exists($oauth_file)) require_once $oauth_file;
			}
			if (class_exists('BFRV_OAuth') && method_exists('BFRV_OAuth','disconnect')) {
				BFRV_OAuth::disconnect();
			} else {
				delete_option(self::OPT_GBP_OAUTH_FALLBACK);
			}
			unset($_POST['bfrv_gbp_oauth']);
			$this->last_test_ok = true;
			$this->last_test_message = __('Disconnected Google OAuth credentials.', 'birdhouse-fancy-reviews');
			$did_disconnect = true;
		}

		// Settings (Places API key)
		if (isset($_POST[self::OPT_SETTINGS]) && is_array($_POST[self::OPT_SETTINGS])) {
			$api_key = sanitize_text_field($_POST[self::OPT_SETTINGS]['api_key'] ?? '');
			update_option(self::OPT_SETTINGS, ['api_key' => $api_key], false);
		}

		// Meta fields
		$fields = [
			self::MK_SOURCE_TYPE     => function($v){ $v = (string)$v; return ($v === 'gbp') ? 'gbp' : 'places'; },
			self::MK_PLACE_ID        => 'sanitize_text_field',
			self::MK_GBP_LOCATION    => 'sanitize_text_field',
			self::MK_BUSINESS_NAME   => 'sanitize_text_field',
			self::MK_LANG            => function($v){ return preg_replace('/[^a-zA-Z\\-]/', '', (string)$v); },
			self::MK_CACHE_TTL       => function($v){ $v=(int)$v; return max(300, $v ?: 43200); },
			self::MK_MIN_RATING      => function($v){ $v=(int)$v; return min(5, max(0,$v)); },
			self::MK_SLIDER_AUTOPLAY => function($v){ return $v ? '1' : ''; },
			self::MK_SLIDER_INTERVAL => function($v){ $v=(int)$v; return max(1500, $v ?: 4000); },
			// NEW:
			self::MK_PROFILE_URL     => function($v){ $u = esc_url_raw((string)$v, ['http','https']); return $u; },
		];

		foreach ($fields as $key => $cb) {
			$val = $_POST[$key] ?? null;
			if ($val === null) { delete_post_meta($post_id, $key); continue; }
			$val = is_callable($cb) ? $cb($val) : call_user_func($cb, $val);
			update_post_meta($post_id, $key, $val);
		}

		// Post-save status messages (unchanged logic)
		$type = get_post_meta($post_id, self::MK_SOURCE_TYPE, true) ?: 'places';
		if ($type === 'places') {
			$lang = get_post_meta($post_id, self::MK_LANG, true) ?: 'en';
			if (!class_exists('BFRV_Fetcher')) {
				$path = dirname(__FILE__) . '/class-bfrv-fetcher.php';
				if (file_exists($path)) require_once $path;
			}
			$result = class_exists('BFRV_Fetcher') ? BFRV_Fetcher::get_reviews_data($post_id, $lang, 1, 0) : null;
			if ($result) {
				$this->last_test_ok = true;
				$this->last_test_message = __('Google Places connection OK. Reviews fetched.', 'birdhouse-fancy-reviews');
			} else {
				$this->last_test_ok = false;
				$err = class_exists('BFRV_Fetcher') ? BFRV_Fetcher::get_last_error() : 'Fetcher unavailable';
				$this->last_test_message = sprintf(__('Google Places connection failed: %s', 'birdhouse-fancy-reviews'), $err ?: __('Unknown error', 'birdhouse-fancy-reviews'));
			}
		} else {
			$ok = '';
			if (!class_exists('BFRV_OAuth')) {
				$oauth_file = dirname(__FILE__) . '/class-bfrv-oauth.php';
				if (file_exists($oauth_file)) require_once $oauth_file;
			}
			if (class_exists('BFRV_OAuth')) {
				$ok = BFRV_OAuth::get_access_token();
			}
			if ($ok) {
				$this->last_test_ok = true;
				$this->last_test_message = __('GBP token ready. Reviews will load on the front end.', 'birdhouse-fancy-reviews');
			} else {
				$this->last_test_ok = false;
				$this->last_test_message = __('GBP token unavailable. Check Client ID/Secret/Refresh Token and save again.', 'birdhouse-fancy-reviews');
			}
		}

		if (!empty($this->last_test_message)) {
			$this->queue_admin_notice($this->last_test_ok, $this->last_test_message);
		}
	}

	public function add_list_columns($cols) {
		$new = [];
		foreach ($cols as $k => $v) {
			$new[$k] = $v;
			if ($k === 'title') {
				$new['bfrv_shortcode'] = __('Shortcode', 'birdhouse-fancy-reviews');
			}
		}
		if (!isset($new['bfrv_shortcode'])) $new['bfrv_shortcode'] = __('Shortcode', 'birdhouse-fancy-reviews');
		return $new;
	}

	public function render_list_columns($col, $post_id) {
		if ($col !== 'bfrv_shortcode') return;

		$post = get_post($post_id);
		if (!$post || $post->post_type !== self::CPT_SOURCE) { echo '&mdash;'; return; }

		$slug = $post->post_name ? sanitize_title($post->post_name) : '';
		$slug_snippet = $slug ? sprintf('[bfrv_reviews source="%s"]', $slug) : '';
		$id_snippet   = sprintf('[bfrv_reviews source="%d"]', (int)$post_id);

		$primary = $slug_snippet ?: $id_snippet;
		$secondary = $slug_snippet ? $id_snippet : '';

		?>
		<div class="bfrv-scwrap" data-post="<?php echo (int) $post_id; ?>">
			<code class="bfrv-code" aria-label="<?php esc_attr_e('Shortcode', 'birdhouse-fancy-reviews'); ?>">
				<?php echo esc_html($primary); ?>
			</code>
			<button type="button" class="button button-small bfrv-copy-shortcode"
			        data-shortcode="<?php echo esc_attr($primary); ?>">
				<?php esc_html_e('Copy', 'birdhouse-fancy-reviews'); ?>
			</button>
			<?php if ($secondary): ?>
				<div class="bfrv-alt">
					<a href="#" class="bfrv-copy-shortcode-link"
					   data-shortcode="<?php echo esc_attr($secondary); ?>">
						<?php esc_html_e('Copy ID version', 'birdhouse-fancy-reviews'); ?>
					</a>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	public function sortable_list_columns($cols) { return $cols; }

	public function add_health_submenu() {
		add_submenu_page(
			'edit.php?post_type=' . self::CPT_SOURCE,
			__('Health', 'birdhouse-fancy-reviews'),
			__('Health', 'birdhouse-fancy-reviews'),
			'manage_options',
			'bfrv-health',
			[$this, 'render_health_page']
		);
	}

	/* health page unchanged except for the class content above */
	/* ... keep your existing render_health_page() implementation ... */

	// (The rest of the file remains identical to your current version,
	//  except for the new MK_PROFILE_URL constant and the added field handling.)
}
