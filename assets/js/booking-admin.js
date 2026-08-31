/**
 * EPA Booking Engine — Booking list table "Copy Reference" row action.
 * Loaded only on the Bookings list screen. Clipboard copy has no
 * server-side equivalent, hence the one small piece of new JS this phase.
 */
( function () {
	'use strict';

	function initCopyReference() {
		var links = document.querySelectorAll( '.epa-copy-reference' );
		var i18n = window.EPA_BOOKING_ADMIN_I18N || { copied: 'Copied!' };

		links.forEach( function ( link ) {
			link.addEventListener( 'click', function ( event ) {
				event.preventDefault();

				var reference = link.getAttribute( 'data-reference' );
				if ( ! reference || ! navigator.clipboard ) {
					return;
				}

				navigator.clipboard.writeText( reference ).then( function () {
					link.setAttribute( 'data-copied-label', i18n.copied );
					link.classList.add( 'is-copied' );
					setTimeout( function () {
						link.classList.remove( 'is-copied' );
					}, 1500 );
				} );
			} );
		} );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', initCopyReference );
	} else {
		initCopyReference();
	}
} )();
