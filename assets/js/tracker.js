/**
 * FormPulse frontend tracker.
 *
 * Records funnel events (view / start / field interactions) and auto-saves
 * partial entries to the FormPulse REST API every 30s so abandoned forms can
 * be recovered. Sensitive field types are excluded server-side; here we only
 * skip password/file inputs defensively.
 */
( function () {
	'use strict';

	var cfg = window.FormPulseConfig || {};
	if ( ! cfg.rest ) {
		return;
	}

	var INTERVAL = cfg.interval || 30000;

	/**
	 * Get or create a per-tab session id (UUID v4) stored in sessionStorage.
	 */
	function sessionId() {
		var key = 'formpulse_session';
		var id;
		try {
			id = window.sessionStorage.getItem( key );
		} catch ( e ) {
			id = null;
		}
		if ( ! id ) {
			id = uuid();
			try {
				window.sessionStorage.setItem( key, id );
			} catch ( e ) {}
		}
		return id;
	}

	function uuid() {
		if ( window.crypto && window.crypto.randomUUID ) {
			return window.crypto.randomUUID();
		}
		return 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace( /[xy]/g, function ( c ) {
			var r = ( Math.random() * 16 ) | 0;
			var v = c === 'x' ? r : ( r & 0x3 ) | 0x8;
			return v.toString( 16 );
		} );
	}

	function post( path, body, beacon ) {
		var url = cfg.rest + path;
		var payload = JSON.stringify( body );
		if ( beacon && navigator.sendBeacon ) {
			// sendBeacon can't set custom headers; append nonce as query arg.
			var b = new Blob( [ payload ], { type: 'application/json' } );
			navigator.sendBeacon( url + '?_wpnonce=' + encodeURIComponent( cfg.nonce ), b );
			return;
		}
		fetch( url, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': cfg.nonce,
			},
			body: payload,
			credentials: 'same-origin',
			keepalive: true,
		} ).catch( function () {} );
	}

	function isSensitive( input ) {
		var type = ( input.getAttribute( 'type' ) || '' ).toLowerCase();
		if ( type === 'password' || type === 'file' || type === 'hidden' ) {
			return true;
		}
		var name = ( input.name || '' ).toLowerCase();
		return name.indexOf( 'card' ) !== -1 || name.indexOf( 'cvv' ) !== -1;
	}

	/**
	 * Map a GF input DOM node to its GF field/input id (e.g. "3" or "5.1").
	 */
	function fieldIdOf( input ) {
		// GF names inputs like input_FORMID_FIELDID(_INPUTID). Prefer the id attr.
		var id = input.id || '';
		var m = id.match( /^input_\d+_(\d+(?:_\d+)?)$/ );
		if ( m ) {
			return m[ 1 ].replace( '_', '.' );
		}
		return input.name || '';
	}

	function looksLikeEmail( value ) {
		return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( value );
	}

	function initForm( form, formId ) {
		var sid = sessionId();

		// Inject hidden session field so the server can link the entry on submit.
		if ( ! form.querySelector( 'input[name="formpulse_session"]' ) ) {
			var hidden = document.createElement( 'input' );
			hidden.type = 'hidden';
			hidden.name = 'formpulse_session';
			hidden.value = sid;
			form.appendChild( hidden );
		}

		var state = {
			formId: formId,
			sid: sid,
			started: false,
			lastFieldId: null,
			dirty: false,
			data: {},
			email: '',
			changed: {},
		};

		// View event (deduped per session via sessionStorage flag).
		var viewFlag = 'formpulse_view_' + formId;
		try {
			if ( ! window.sessionStorage.getItem( viewFlag ) ) {
				post( '/event', { session_id: sid, form_id: formId, type: 'view' } );
				window.sessionStorage.setItem( viewFlag, '1' );
			}
		} catch ( e ) {
			post( '/event', { session_id: sid, form_id: formId, type: 'view' } );
		}

		function markStart() {
			if ( state.started ) {
				return;
			}
			state.started = true;
			post( '/event', { session_id: sid, form_id: formId, type: 'start' } );
		}

		function collect( input ) {
			markStart();
			var fid = fieldIdOf( input );
			if ( fid ) {
				state.lastFieldId = fid;
			}
			if ( ! isSensitive( input ) && fid ) {
				var val = input.value || '';
				state.data[ fid ] = val;
				if ( ! state.email && looksLikeEmail( val ) ) {
					state.email = val;
				}
				// Emit one field_change event per field once it holds a value.
				if ( val && ! state.changed[ fid ] ) {
					state.changed[ fid ] = true;
					post( '/event', { session_id: sid, form_id: formId, type: 'field_change', field_id: fid } );
				}
			}
			state.dirty = true;
		}

		form.addEventListener(
			'focusin',
			function ( e ) {
				if ( e.target && e.target.name ) {
					markStart();
					var fid = fieldIdOf( e.target );
					if ( fid ) {
						state.lastFieldId = fid;
						post( '/event', { session_id: sid, form_id: formId, type: 'field_focus', field_id: fid } );
					}
				}
			},
			true
		);

		form.addEventListener(
			'change',
			function ( e ) {
				if ( e.target && e.target.name ) {
					collect( e.target );
				}
			},
			true
		);
		form.addEventListener(
			'input',
			function ( e ) {
				if ( e.target && e.target.name ) {
					collect( e.target );
				}
			},
			true
		);

		function autosave( beacon ) {
			if ( ! state.dirty || ! state.started ) {
				return;
			}
			state.dirty = false;
			post(
				'/autosave',
				{
					session_id: sid,
					form_id: formId,
					fields: state.data,
					last_field_id: state.lastFieldId,
					email: state.email,
				},
				beacon
			);
		}

		setInterval( function () {
			autosave( false );
		}, INTERVAL );

		window.addEventListener( 'beforeunload', function () {
			autosave( true );
		} );

		// Stop autosaving once the form is actually submitted.
		form.addEventListener( 'submit', function () {
			state.dirty = false;
		} );
	}

	function boot() {
		var forms = cfg.forms || [];
		forms.forEach( function ( formId ) {
			// GF wraps each form in #gform_FORMID.
			var form = document.getElementById( 'gform_' + formId );
			if ( form && ! form.getAttribute( 'data-formpulse' ) ) {
				form.setAttribute( 'data-formpulse', '1' );
				initForm( form, formId );
			}
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', boot );
	} else {
		boot();
	}

	// GF re-renders forms via AJAX; re-boot on its render event if jQuery present.
	if ( window.jQuery ) {
		window.jQuery( document ).on( 'gform_post_render', boot );
	}
} )();
