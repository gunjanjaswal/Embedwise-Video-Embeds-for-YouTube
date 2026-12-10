/* AutoEmbed VideoForge admin: bulk progress and the per-post box. */
( function () {
	'use strict';

	var cfg = window.aevfAdmin;
	if ( ! cfg ) {
		return;
	}

	function post( action, data ) {
		var body = new window.FormData();
		body.append( 'action', 'aevf_' + action );
		body.append( 'nonce', cfg.nonce );
		Object.keys( data || {} ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );
		return window.fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body } ).then( function ( r ) {
			return r.json();
		} );
	}

	function $( id ) {
		return document.getElementById( id );
	}

	/* ---------- Bulk tools ---------- */

	var start = $( 'aevf-bulk-start' );
	var stop = $( 'aevf-bulk-stop' );
	var remove = $( 'aevf-bulk-remove' );
	var status = $( 'aevf-bulk-status' );
	var running = false;

	function paint( stats ) {
		if ( ! stats ) {
			return;
		}
		document.querySelectorAll( '[data-aevf-stat]' ).forEach( function ( el ) {
			var key = el.getAttribute( 'data-aevf-stat' );
			if ( key in stats ) {
				el.textContent = Number( stats[ key ] ).toLocaleString();
			}
		} );
		var bar = $( 'aevf-quota-bar' );
		var text = $( 'aevf-quota-text' );
		if ( bar && text ) {
			bar.style.width = Math.min( 100, Math.round( ( 100 * stats.used ) / Math.max( 1, stats.budget ) ) ) + '%';
			text.textContent = Number( stats.used ).toLocaleString() + ' / ' + Number( stats.budget ).toLocaleString();
		}
		if ( stop ) {
			stop.disabled = ! stats.running;
		}
	}

	function step() {
		if ( ! running ) {
			return;
		}
		post( 'bulk_step' ).then( function ( res ) {
			if ( ! res || ! res.success ) {
				running = false;
				status.textContent = ( res && res.data && res.data.message ) || cfg.i18n.error;
				return;
			}
			paint( res.data.stats );
			if ( res.data.done ) {
				running = false;
				status.textContent = cfg.i18n.done;
				start.disabled = false;
				return;
			}
			if ( res.data.halt ) {
				running = false;
				status.textContent = res.data.message || cfg.i18n.paused;
				start.disabled = false;
				return;
			}
			status.textContent = cfg.i18n.working + ' ' + Number( res.data.stats.remaining ).toLocaleString();
			window.setTimeout( step, 400 );
		} ).catch( function () {
			running = false;
			start.disabled = false;
			status.textContent = cfg.i18n.paused;
		} );
	}

	if ( start ) {
		start.addEventListener( 'click', function () {
			start.disabled = true;
			status.textContent = cfg.i18n.working;
			post( 'bulk_start' ).then( function ( res ) {
				paint( res && res.data );
				running = true;
				step();
			} );
		} );
	}

	if ( stop ) {
		stop.addEventListener( 'click', function () {
			running = false;
			post( 'bulk_stop' ).then( function ( res ) {
				paint( res && res.data );
				start.disabled = false;
				status.textContent = '';
			} );
		} );
	}

	if ( remove ) {
		remove.addEventListener( 'click', function () {
			if ( ! window.confirm( cfg.i18n.confirmRemove ) ) {
				return;
			}
			running = false;
			remove.disabled = true;
			post( 'bulk_remove' ).then( function ( res ) {
				paint( res && res.data );
				remove.disabled = false;
				start.disabled = false;
				status.textContent = '';
			} );
		} );
	}

	/* ---------- Test API key ---------- */

	var test = $( 'aevf-test-key' );
	if ( test ) {
		test.addEventListener( 'click', function () {
			var out = $( 'aevf-test-result' );
			test.disabled = true;
			out.className = 'aevf-test-result';
			out.textContent = cfg.i18n.working;
			post( 'test_key' ).then( function ( res ) {
				test.disabled = false;
				out.className = 'aevf-test-result ' + ( res && res.success ? 'is-ok' : 'is-bad' );
				out.textContent = ( res && res.data && res.data.message ) || cfg.i18n.error;
			} ).catch( function () {
				test.disabled = false;
				out.className = 'aevf-test-result is-bad';
				out.textContent = cfg.i18n.error;
			} );
		} );
	}

	/* ---------- Per-post box ---------- */

	var box = document.querySelector( '.aevf-box' );
	if ( box ) {
		var list = box.querySelector( '.aevf-box-list' );
		var msg = box.querySelector( '.aevf-box-msg' );
		var postId = box.getAttribute( 'data-post' );

		box.addEventListener( 'click', function ( event ) {
			var refresh = event.target.closest( '.aevf-refresh' );
			var drop = event.target.closest( '.aevf-drop' );
			if ( refresh ) {
				event.preventDefault();
				refresh.disabled = true;
				msg.textContent = cfg.i18n.working;
				post( 'post_refresh', { post_id: postId, keywords: box.querySelector( '#aevf-keywords' ).value } ).then( function ( res ) {
					refresh.disabled = false;
					if ( res && res.success ) {
						list.innerHTML = res.data.html;
						msg.textContent = '';
					} else {
						msg.textContent = ( res && res.data && res.data.message ) || cfg.i18n.error;
					}
				} );
			}
			if ( drop ) {
				event.preventDefault();
				post( 'post_drop', { post_id: postId, video: drop.getAttribute( 'data-video' ) } ).then( function ( res ) {
					if ( res && res.success ) {
						list.innerHTML = res.data.html;
					}
				} );
			}
		} );
	}
} )();
