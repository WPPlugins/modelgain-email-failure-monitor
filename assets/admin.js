/**
 * Client-side preview toggles and clipboard copy for the sanitized incident handoff.
 *
 * Default view and attribution toggle operate purely on local DOM state.
 * Opting into technical details fetches the sanitized preview over same-origin
 * WordPress admin-ajax (nonce + manage_options); zero external requests are made.
 *
 * @package ModelGainEmailFailureMonitor
 */

( function () {
	'use strict';

	var preview       = document.getElementById( 'mgefm-handoff-preview' );
	var detailsToggle = document.getElementById( 'mgefm-handoff-details' );
	var attrToggle    = document.getElementById( 'mgefm-handoff-attribution' );
	var button        = document.getElementById( 'mgefm-copy-handoff' );
	var status        = document.getElementById( 'mgefm-copy-status' );
	var form          = preview ? preview.parentElement.querySelector( '.mgefm-handoff-form' ) : null;

	if ( ! preview ) {
		return;
	}

	var defaultBaseText = preview.value;
	var detailedText    = null;
	var attribution     = preview.getAttribute( 'data-attribution' ) || '';
	var previewAction   = preview.getAttribute( 'data-preview-action' ) || '';
	var loadingLabel    = preview.getAttribute( 'data-loading-label' ) || 'Updating preview…';
	var errorLabel      = preview.getAttribute( 'data-error-label' ) || 'Could not update preview.';
	var requestSeq      = 0;

	function announce( message ) {
		if ( status ) {
			status.textContent = message;
		}
	}

	function applyAttribution( text, scrollToEnd ) {
		if ( attrToggle && attrToggle.checked && attribution ) {
			var sep = ( text.length > 0 && text.charAt( text.length - 1 ) !== '\n' ) ? '\n' : '';
			preview.value = text + sep + attribution + '\n';
			if ( scrollToEnd ) {
				preview.scrollTop = preview.scrollHeight;
			}
		} else {
			preview.value = text;
		}
	}

	function activeBaseText() {
		if ( detailsToggle && detailsToggle.checked && null !== detailedText ) {
			return detailedText;
		}
		return defaultBaseText;
	}

	function fetchDetailedPreview() {
		var nonceField = form ? form.querySelector( 'input[name="_wpnonce"]' ) : null;
		var endpoint   = typeof window.ajaxurl === 'string' ? window.ajaxurl : '';
		if ( ! endpoint || ! previewAction || ! nonceField || typeof window.fetch !== 'function' ) {
			announce( errorLabel );
			return;
		}

		var seq  = ++requestSeq;
		var body = new window.URLSearchParams();
		body.set( 'action', previewAction );
		body.set( '_wpnonce', nonceField.value );
		body.set( 'modelgain_efm_include_details', '1' );
		body.set( 'modelgain_efm_include_attribution', '0' );

		announce( loadingLabel );
		window.fetch( endpoint, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString()
		} ).then(
			function ( response ) {
				if ( ! response.ok ) {
					throw new Error( 'HTTP ' + response.status );
				}
				return response.json();
			}
		).then(
			function ( payload ) {
				if ( seq !== requestSeq ) {
					return;
				}
				if ( payload && payload.success && payload.data && typeof payload.data.text === 'string' ) {
					detailedText = payload.data.text;
					if ( detailsToggle && detailsToggle.checked ) {
						applyAttribution( detailedText, false );
					}
					announce( '' );
				} else {
					announce( errorLabel );
				}
			},
			function () {
				if ( seq === requestSeq ) {
					announce( errorLabel );
				}
			}
		);
	}

	function fallbackCopy( copiedLabel, fallbackLabel ) {
		preview.focus();
		preview.select();
		try {
			if ( document.execCommand && document.execCommand( 'copy' ) ) {
				announce( copiedLabel );
				return;
			}
		} catch ( e ) {
			// Fall through to manual copy prompt.
		}
		announce( fallbackLabel );
	}

	if ( detailsToggle ) {
		detailsToggle.addEventListener( 'change', function () {
			announce( '' );
			if ( detailsToggle.checked ) {
				if ( null !== detailedText ) {
					applyAttribution( detailedText, false );
				} else {
					fetchDetailedPreview();
				}
			} else {
				++requestSeq;
				applyAttribution( defaultBaseText, false );
			}
		} );
	}

	if ( attrToggle ) {
		attrToggle.addEventListener( 'change', function () {
			applyAttribution( activeBaseText(), true );
			announce( '' );
		} );
		applyAttribution( activeBaseText(), false );
	}

	if ( button ) {
		button.addEventListener( 'click', function () {
			var copiedLabel   = button.getAttribute( 'data-copied-label' ) || 'Copied to clipboard.';
			var fallbackLabel = button.getAttribute( 'data-fallback-label' ) || 'Summary selected. Press Ctrl+C (or Cmd+C) to copy.';
			var text          = preview.value;

			if ( navigator.clipboard && typeof navigator.clipboard.writeText === 'function' ) {
				navigator.clipboard.writeText( text ).then(
					function () {
						announce( copiedLabel );
					},
					function () {
						fallbackCopy( copiedLabel, fallbackLabel );
					}
				);
			} else {
				fallbackCopy( copiedLabel, fallbackLabel );
			}
		} );
	}
}() );
