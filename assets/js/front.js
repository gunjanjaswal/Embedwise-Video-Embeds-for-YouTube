/* AutoEmbed VideoForge: swap the thumbnail for the YouTube player on click. */
( function () {
	'use strict';

	function play( button ) {
		var id = button.getAttribute( 'data-aevf-id' );
		if ( ! /^[A-Za-z0-9_-]{11}$/.test( id || '' ) ) {
			return;
		}
		var iframe = document.createElement( 'iframe' );
		iframe.src = 'https://www.youtube-nocookie.com/embed/' + id + '?autoplay=1&rel=0';
		iframe.title = button.getAttribute( 'data-aevf-title' ) || '';
		iframe.allow = 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share';
		iframe.referrerPolicy = 'strict-origin-when-cross-origin';
		iframe.allowFullscreen = true;
		button.parentNode.replaceChild( iframe, button );
		iframe.focus();
	}

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest ? event.target.closest( '.aevf-lite' ) : null;
		if ( button ) {
			event.preventDefault();
			play( button );
		}
	} );
} )();
