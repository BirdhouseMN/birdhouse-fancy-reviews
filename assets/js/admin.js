(function($){
	'use strict';

	// Panels
	var SEL_TYPE   = 'input[name="_bfrv_source_type"]';
	var SEL_PLACES = '#bfrv-panel-places';
	var SEL_GBP    = '#bfrv-panel-gbp';

	function togglePanels(val){
		if (val === 'gbp') { $(SEL_PLACES).hide(); $(SEL_GBP).show(); }
		else { $(SEL_GBP).hide(); $(SEL_PLACES).show(); }
	}
	$(document).on('change', SEL_TYPE, function(){ togglePanels(this.value); });
	$(function(){ togglePanels($(SEL_TYPE + ':checked').val() || 'places'); });

	// ========== GBP lookup (guided) ==========
	$(document).on('click', '#bfrv-lookup-btn', function(e){
		e.preventDefault();
		var $btn  = $(this);
		var $msg  = $('#bfrv-lookup-msg');
		var nonce = $btn.data('nonce');
		var $wrap = $('#bfrv-lookup-chooser');

		$msg.text('Checking your Google Business Profile access…');
		$wrap.empty();

		// Step 1: fetch accounts (also tries to resolve current input if pasted)
		var current = $('input[name="_bfrv_gbp_location"]').val() || '';
		$.post(ajaxurl, { action: 'bfrv_gbp_lookup', nonce: nonce, current: current })
		 .done(function(resp){
			if (!resp || !resp.ok) {
				var err = (resp && resp.error) ? String(resp.error) : 'unknown_error';
				if (err.indexOf('no_access_token') === 0) {
					$msg.text('Please connect Google first (enter Client ID, Secret, Refresh Token), then Save.');
				} else if (err === 'no_accounts_visible_with_this_token') {
					$msg.text('No GBP accounts are visible for this Google user. Ensure the user is an Owner/Manager on the GBP account.');
				} else {
					$msg.text('Lookup failed: ' + err);
				}
				return;
			}

			// If server resolved a specific resource, autofill and stop.
			var resolved = (resp.data && resp.data.locations && resp.data.locations.length === 1) ? resp.data.locations[0] : null;
			if (resolved && resolved.resource) {
				$('input[name="_bfrv_gbp_location"]').val(resolved.resource);
				$msg.text('Filled: ' + resolved.resource);
				return;
			}

			var accounts = (resp.data && resp.data.accounts) ? resp.data.accounts : [];
			if (!accounts.length) {
				$msg.text('No GBP accounts are visible for this Google user.');
				return;
			}

			// Build Accounts select
			var $accSel = $('<select class="regular-text"></select>');
			$accSel.append($('<option value="">Select an account…</option>'));
			accounts.forEach(function(a){
				$accSel.append( $('<option></option>').attr('value', a.name).text(a.label + ' — ' + a.name) );
			});

			var $locSel = $('<select class="regular-text" disabled></select>');
			$locSel.append($('<option value="">Select a location…</option>'));

			$wrap
				.append($('<div style="margin:.3rem 0"></div>').append($accSel))
				.append($('<div style="margin:.3rem 0"></div>').append($locSel));

			$msg.text('Choose your account, then pick a location.');

			// Step 2: when selecting an account, fetch its locations
			$accSel.on('change', function(){
				var acc = this.value;
				$locSel.prop('disabled', true).empty().append($('<option value="">Loading locations…</option>'));
				if (!acc) {
					$locSel.empty().append($('<option value="">Select a location…</option>')).prop('disabled', true);
					return;
				}
				$.post(ajaxurl, { action: 'bfrv_gbp_lookup', nonce: nonce, account: acc })
				 .done(function(resp2){
					$locSel.empty();
					if (!resp2 || !resp2.ok) {
						var err = (resp2 && resp2.error) ? String(resp2.error) : 'unknown_error';
						if (err === 'no_locations_visible_for_selected_account') {
							$locSel.append($('<option value="">No locations under this account.</option>'));
						} else {
							$locSel.append($('<option value="">Locations lookup failed: ' + err + '</option>'));
						}
						return;
					}
					var locs = (resp2.data && resp2.data.locations) ? resp2.data.locations : [];
					if (!locs.length) {
						$locSel.append($('<option value="">No locations under this account.</option>'));
						return;
					}
					$locSel.append($('<option value="">Select a location…</option>'));
					locs.forEach(function(it){
						$locSel.append(
							$('<option></option>')
								.attr('value', it.resource)
								.text((it.title || it.resource) + ' — ' + it.resource + (it.account ? ' (' + it.account + ')' : ''))
						);
					});
					$locSel.prop('disabled', false);
				 })
				 .fail(function(jq){
					$locSel.empty().append($('<option value="">Locations request failed.</option>'));
				 });
			});

			// Final: selecting location fills field
			$locSel.on('change', function(){
				if (this.value) {
					$('input[name="_bfrv_gbp_location"]').val(this.value);
					$msg.text('Filled: ' + this.value);
				}
			});
		 })
		 .fail(function(jq){
			var t = (jq && jq.status) ? ('http_' + jq.status) : 'request_failed';
			$msg.text('Lookup failed: ' + t);
		 });
	});

	/* ===== Admin List: Copy Shortcode buttons ===== */
	function copyToClipboard(text){
		if (navigator.clipboard && navigator.clipboard.writeText) {
			return navigator.clipboard.writeText(text);
		}
		// Fallback
		var ta = document.createElement('textarea');
		ta.value = text;
		document.body.appendChild(ta);
		ta.select();
		try { document.execCommand('copy'); }
		finally { document.body.removeChild(ta); }
		return Promise.resolve();
	}

	function flash(el, msg){
		var $el = $(el);
		var old = $el.text();
		$el.text(msg);
		setTimeout(function(){ $el.text(old); }, 1200);
	}

	$(document).on('click', '.bfrv-copy-shortcode', function(e){
		e.preventDefault();
		var sc = $(this).data('shortcode') || '';
		if (!sc) return;
		var btn = this;
		copyToClipboard(String(sc)).then(function(){
			flash(btn, 'Copied');
		});
	});

	$(document).on('click', '.bfrv-copy-shortcode-link', function(e){
		e.preventDefault();
		var sc = $(this).data('shortcode') || '';
		if (!sc) return;
		var link = this;
		copyToClipboard(String(sc)).then(function(){
			var $pill = $(link).closest('.bfrv-scwrap').find('.bfrv-code');
			if ($pill.length) {
				$pill.text(sc);
				// Also update the main button to copy the currently shown snippet
				$(link).closest('.bfrv-scwrap').find('.bfrv-copy-shortcode').data('shortcode', sc);
			}
			flash(link, 'Copied');
		});
	});

})(jQuery);
