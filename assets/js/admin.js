/**
 * EPA Booking Engine — admin settings page tab switching.
 * Purely presentational: all tabs live in one <form> and submit together,
 * this only controls which panel is visible.
 */
( function () {
	'use strict';

	function initAdminTabs() {
		var tabs = document.querySelectorAll( '.epa-be-admin-tab' );
		var panels = document.querySelectorAll( '.epa-be-admin-tab-panel' );

		if ( ! tabs.length || ! panels.length ) {
			return;
		}

		function activate( tabKey ) {
			tabs.forEach( function ( tab ) {
				tab.classList.toggle( 'is-active', tab.dataset.tab === tabKey );
			} );
			panels.forEach( function ( panel ) {
				panel.classList.toggle( 'is-active', panel.dataset.tabPanel === tabKey );
			} );
			window.location.hash = tabKey;
		}

		tabs.forEach( function ( tab ) {
			tab.addEventListener( 'click', function () {
				activate( tab.dataset.tab );
			} );
		} );

		var initial = window.location.hash ? window.location.hash.replace( '#', '' ) : '';
		var hasInitial = Array.prototype.some.call( tabs, function ( tab ) {
			return tab.dataset.tab === initial;
		} );

		activate( hasInitial ? initial : tabs[ 0 ].dataset.tab );
	}

	/**
	 * Meal image picker.
	 *
	 * Stores an attachment ID in a hidden input; the URL is resolved
	 * server-side at render time, so an image that is later re-cropped
	 * or renamed in the library keeps working.
	 */
	function initMediaFields() {
		var fields = document.querySelectorAll( '[data-epa-media]' );

		if ( ! fields.length || ! window.wp || ! window.wp.media ) {
			return;
		}

		fields.forEach( function ( field ) {
			var input = field.querySelector( '[data-epa-media-input]' );
			var preview = field.querySelector( '[data-epa-media-preview]' );
			var choose = field.querySelector( '[data-epa-media-choose]' );
			var remove = field.querySelector( '[data-epa-media-remove]' );
			var frame;

			if ( ! input || ! choose ) {
				return;
			}

			choose.addEventListener( 'click', function () {
				if ( ! frame ) {
					frame = window.wp.media( {
						title: choose.textContent,
						library: { type: 'image' },
						multiple: false
					} );

					frame.on( 'select', function () {
						var item = frame.state().get( 'selection' ).first().toJSON();
						var thumb = item.sizes && item.sizes.thumbnail ? item.sizes.thumbnail.url : item.url;

						input.value = item.id;
						preview.src = thumb;
						preview.hidden = false;
						remove.hidden = false;
					} );
				}

				frame.open();
			} );

			if ( remove ) {
				remove.addEventListener( 'click', function () {
					input.value = '';
					preview.src = '';
					preview.hidden = true;
					remove.hidden = true;
				} );
			}
		} );
	}

	function init() {
		initAdminTabs();
		initMediaFields();
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
