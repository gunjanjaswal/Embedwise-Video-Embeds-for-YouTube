/* Embedwise admin: bulk progress and the per-post box. */
( function () {
	'use strict';

	var cfg = window.aevfAdmin;
	if ( ! cfg ) {
		return;
	}

	function post( action, data, signal ) {
		var body = new window.FormData();
		body.append( 'action', 'aevf_' + action );
		body.append( 'nonce', cfg.nonce );
		Object.keys( data || {} ).forEach( function ( key ) {
			body.append( key, data[ key ] );
		} );
		return window.fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: body, signal: signal } ).then( function ( r ) {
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
	var check = $( 'aevf-bulk-check' );
	var status = $( 'aevf-bulk-status' );
	var refill = $( 'aevf-refill' );
	var scope = $( 'aevf-scope' );
	var number = $( 'aevf-number' );
	var quote = $( 'aevf-estimate' );
	var progress = $( 'aevf-progress' );
	var retry = $( 'aevf-retry' );
	var job = null;
	var removable = 0;
	var asked = 0;
	var timer;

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
			bar.style.width = Math.min( 100, Math.round( ( 100 * stats.left ) / Math.max( 1, stats.budget ) ) ) + '%';
			text.textContent = Number( stats.left ).toLocaleString() + ' / ' + Number( stats.budget ).toLocaleString();
		}
		if ( refill ) {
			refill.setAttribute( 'data-reset', stats.reset );
			countdown();
		}
	}

	/* Time left until the quota refills. */
	function countdown() {
		var minutes = Math.ceil( ( Number( refill.getAttribute( 'data-reset' ) ) * 1000 - Date.now() ) / 60000 );
		if ( minutes < 0 ) {
			return;
		}
		refill.textContent = cfg.i18n.refill.replace( '%1$s', Math.floor( minutes / 60 ) ).replace( '%2$s', minutes % 60 );
	}

	/* The choices in the bulk form. */
	function choices() {
		return {
			type: scope.value,
			number: number.value || 1,
			videos: $( 'aevf-videos' ).value,
			redo: $( 'aevf-redo' ).checked ? 1 : 0
		};
	}

	/* Show what the chosen run would use before it starts. */
	function estimate() {
		var mine = ++asked;
		quote.textContent = cfg.i18n.checking;
		return post( 'bulk_estimate', choices() ).then( function ( res ) {
			if ( mine !== asked ) {
				return;
			}
			if ( ! res || ! res.success ) {
				quote.textContent = ( res && res.data && res.data.message ) || cfg.i18n.error;
				return;
			}
			quote.textContent = '';
			res.data.lines.forEach( function ( line ) {
				var p = document.createElement( 'p' );
				p.textContent = line;
				quote.appendChild( p );
			} );
			removable = Number( res.data.removable );
			start.textContent = cfg.i18n.add.replace( '%s', Number( res.data.posts ).toLocaleString() );
			remove.textContent = cfg.i18n.remove.replace( '%s', removable.toLocaleString() );
			check.textContent = cfg.i18n.check.replace( '%s', removable.toLocaleString() );
			paint( res.data.stats );
		} ).catch( function () {
			quote.textContent = cfg.i18n.error;
		} );
	}

	/* ---------- Running a bulk job ---------- */

	var TRIES = 3;
	var SLOW = 20000;
	var TIMEOUT = 60000;
	var STUCK = 150000;

	function fill( text, one, two ) {
		return text.replace( '%1$s', Number( one ).toLocaleString() ).replace( '%2$s', Number( two ).toLocaleString() );
	}

	function buttons( busy ) {
		start.disabled = busy || ! cfg.hasKey;
		remove.disabled = busy;
		check.disabled = busy || ! cfg.hasKey;
		stop.disabled = ! busy;
	}

	/* Draw the progress bar for a job. */
	function draw( current ) {
		var done = Math.min( current.done, current.total );
		var pct = current.total ? Math.round( ( 100 * done ) / current.total ) : 0;
		progress.hidden = false;
		$( 'aevf-progress-text' ).textContent = fill( { add: cfg.i18n.adding, check: cfg.i18n.reviewing, remove: cfg.i18n.removing }[ current.type ], done, current.total );
		$( 'aevf-progress-bar' ).style.width = pct + '%';
		$( 'aevf-progress-track' ).setAttribute( 'aria-valuenow', pct );
	}

	function begin( type, total, done, data ) {
		job = { type: type, total: total, done: done, data: data || {}, tries: 0, errors: 0, moved: Date.now() };
		progress.classList.remove( 'is-stuck' );
		progress.classList.remove( 'is-idle' );
		retry.hidden = true;
		status.textContent = '';
		buttons( true );
		draw( job );
		next( job );
	}

	/* End the job and leave the bar showing how far it got. */
	function finish( message ) {
		job = null;
		progress.classList.remove( 'is-stuck' );
		progress.classList.add( 'is-idle' );
		retry.hidden = true;
		status.textContent = message;
		buttons( false );
		estimate();
	}

	/* Nothing has moved for a while: say so and offer to try again. */
	function stuck() {
		progress.classList.add( 'is-stuck' );
		retry.hidden = false;
		status.textContent = cfg.i18n.stuck;
	}

	/* One request. Warns when it is slow, retries when the server does not answer. */
	function next( current ) {
		if ( job !== current ) {
			return;
		}
		var abort = new window.AbortController();
		var slow = window.setTimeout( function () {
			if ( job === current ) {
				status.textContent = cfg.i18n.slow;
			}
		}, SLOW );
		var timeout = window.setTimeout( function () {
			abort.abort();
		}, TIMEOUT );

		post( { add: 'bulk_step', check: 'bulk_check', remove: 'bulk_remove' }[ current.type ], current.data, abort.signal ).then( function ( res ) {
			window.clearTimeout( slow );
			window.clearTimeout( timeout );
			if ( job !== current ) {
				return;
			}
			if ( ! res || ! res.success ) {
				finish( ( res && res.data && res.data.message ) || cfg.i18n.expired );
				return;
			}
			status.textContent = '';
			paint( res.data.stats );
			if ( ! res.data.busy ) {
				current.tries = 0;
				current.moved = Date.now();
			}
			( { add: added, check: checked, remove: removed }[ current.type ] )( current, res.data );
		} ).catch( function () {
			window.clearTimeout( slow );
			window.clearTimeout( timeout );
			if ( job !== current ) {
				return;
			}
			if ( ++current.tries > TRIES ) {
				stuck();
				return;
			}
			status.textContent = fill( cfg.i18n.retrying, current.tries, TRIES );
			window.setTimeout( next, 2000 * current.tries, current );
		} );
	}

	function added( current, data ) {
		current.done = Math.max( current.done, current.total - data.stats.remaining );
		draw( current );
		if ( data.done ) {
			current.done = current.total;
			draw( current );
			finish( cfg.i18n.done );
		} else if ( data.halt ) {
			finish( data.message );
		} else if ( data.busy && Date.now() - current.moved > STUCK ) {
			stuck();
		} else if ( data.busy ) {
			status.textContent = cfg.i18n.busy;
			window.setTimeout( next, 3000, current );
		} else {
			current.errors = data.message ? current.errors + 1 : 0;
			if ( current.errors >= 3 ) {
				post( 'bulk_stop' );
				finish( cfg.i18n.failing.replace( '%s', data.message ) );
				return;
			}
			window.setTimeout( next, 300, current );
		}
	}

	function removed( current, data ) {
		current.done += data.removed;
		current.total = current.done + data.left;
		draw( current );
		if ( ! data.left ) {
			finish( cfg.i18n.removed );
		} else {
			window.setTimeout( next, 100, current );
		}
	}

	function checked( current, data ) {
		current.data.since = data.since;
		current.dropped = ( current.dropped || 0 ) + data.removed;
		current.done += data.posts;
		current.total = current.done + data.left;
		draw( current );
		if ( ! data.left || ! data.posts ) {
			finish( current.dropped ? cfg.i18n.reviewed.replace( '%s', current.dropped.toLocaleString() ) : cfg.i18n.reviewedOk );
		} else {
			window.setTimeout( next, 100, current );
		}
	}

	if ( start ) {
		start.addEventListener( 'click', function () {
			buttons( true );
			status.textContent = cfg.i18n.working;
			post( 'bulk_start', choices() ).then( function ( res ) {
				if ( ! res || ! res.success ) {
					finish( ( res && res.data && res.data.message ) || cfg.i18n.expired );
					return;
				}
				paint( res.data );
				begin( 'add', res.data.total, 0 );
			} ).catch( function () {
				finish( cfg.i18n.error );
			} );
		} );

		stop.addEventListener( 'click', function () {
			var last = job;
			job = null;
			stop.disabled = true;
			post( 'bulk_stop' ).then( function ( res ) {
				paint( res && res.data );
				finish( last ? fill( cfg.i18n.stopped, Math.min( last.done, last.total ), last.total ) : '' );
			} ).catch( function () {
				job = last;
				stop.disabled = false;
				status.textContent = cfg.i18n.error;
			} );
		} );

		remove.addEventListener( 'click', function () {
			if ( window.confirm( cfg.i18n.confirmRemove.replace( '%s', removable.toLocaleString() ) ) ) {
				begin( 'remove', removable, 0, choices() );
			}
		} );

		check.addEventListener( 'click', function () {
			begin( 'check', removable, 0, choices() );
		} );

		retry.addEventListener( 'click', function () {
			if ( job ) {
				job.tries = 0;
				job.moved = Date.now();
				progress.classList.remove( 'is-stuck' );
				retry.hidden = true;
				status.textContent = cfg.i18n.working;
				next( job );
			}
		} );
	}

	if ( scope ) {
		scope.addEventListener( 'change', function () {
			var preset = scope.options[ scope.selectedIndex ].getAttribute( 'data-default' );
			number.hidden = ! preset;
			if ( preset ) {
				number.value = preset;
			}
		} );
		$( 'aevf-bulk-form' ).addEventListener( 'input', function () {
			window.clearTimeout( timer );
			timer = window.setTimeout( estimate, 400 );
		} );
		estimate();
		window.setInterval( countdown, 30000 );

		// A run started earlier is still going: show it and help it along.
		if ( '1' === progress.getAttribute( 'data-running' ) ) {
			var all = Number( progress.getAttribute( 'data-total' ) );
			var rest = Number( progress.getAttribute( 'data-left' ) );
			begin( 'add', Math.max( all, rest ), Math.max( 0, all - rest ) );
		}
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
