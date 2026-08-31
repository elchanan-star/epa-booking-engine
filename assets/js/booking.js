/**
 * EPA Booking Engine — front-end booking flow.
 * Loaded only on pages containing the [epa_booking_engine] shortcode.
 */
( function () {
	'use strict';

	var TOTAL_STEPS = 6;

	// Flip to true to log phone-field diagnostics to the console (selected
	// country, raw input, E.164 value, validity, utils.js readiness) on
	// every keystroke, and confirmation of whether utils.js loaded. Safe
	// to leave in place — no-ops entirely when false. Toggle back on if a
	// customer ever reports a phone-validation issue in the field.
	var PHONE_DEBUG = false;

	var ERROR_TARGET_SELECTORS = {
		shabbat: '#epa-be-shabbat-options',
		branch: '#epa-be-branch-options',
		meals: '.epa-be-meal-cards',
		guests: '#epa-be-diners-container',
		first_name: '#epa-be-first-name',
		last_name: '#epa-be-last-name',
		email: '#epa-be-email',
		phone: '#epa-be-phone',
		submit: '.epa-be-payment-placeholder',
	};

	var config = null;
	var root = null;
	var form = null;
	var els = {};
	var calendarCache = {};
	var iti = null; // intl-tel-input instance, null if the library failed to load.

	var state = {
		currentStep: 1,
		shabbat: '',
		shabbatLabel: '',
		// Whether the chosen date is a festival, which decides the meal
		// names and prices shown. The server decides this again for
		// itself from the date before it charges anything.
		isHoliday: false,
		branch: '',
		branchLabel: '',
		meals: [],
		// Per-meal guest counts, keyed by meal key: { adults, children }.
		// When only one meal is selected this holds a single entry; when
		// two are selected, each meal gets its own independent count.
		guests: {},
		total: 0,
		/*
		 * Every date the guest has finished configuring, in the order
		 * they chose them. Each entry is a complete booking:
		 * { iso, label, isHoliday, meals, guests, total }.
		 *
		 * The fields above (shabbat, meals, guests, isHoliday) stay the
		 * working copy for the ONE date currently being edited. Keeping
		 * them means every step of the wizard, the meal cards and the
		 * pricing all carry on operating on a single date exactly as
		 * they did before multi-date existed; only the summary and the
		 * submit step know there is a list.
		 */
		dates: [],
		editingIndex: 0,
		firstName: '',
		lastName: '',
		email: '',
		phone: '',
		countryCode: '',
	};

	function initBooking() {
		config = window.EPA_BOOKING_ENGINE;
		root = document.getElementById( 'epa-booking-engine' );

		if ( ! config || ! root ) {
			return;
		}

		form = root.querySelector( '.epa-be-form' );

		cacheElements();
		initPhoneField();
		bindBranchCards();
		bindMealCards();
		bindIdentificationInputs();
		bindNav();
		loadShabbatOptions();
		updateStepUI();
		updateSummary();
	}

	/**
	 * Sets up intl-tel-input on the phone field. If the library script
	 * didn't load for any reason, iti stays null and every call site
	 * below falls back to treating the field as a plain text input —
	 * same behavior as before this field existed.
	 */
	function initPhoneField() {
		if ( typeof window.intlTelInput !== 'function' ) {
			return;
		}

		iti = window.intlTelInput( els.phoneInput, {
			initialCountry: guessInitialCountry(),
			utilsScript: config.settings.phoneUtilsScriptUrl,
		} );

		// Confirms utils.js actually finished loading (vs. a 404 or network
		// failure) instead of assuming it. Gated behind PHONE_DEBUG.
		if ( PHONE_DEBUG && iti.promise && typeof iti.promise.then === 'function' ) {
			iti.promise
				.then( function () {
					console.log( '[EPA phone debug] utils.js loaded OK. window.intlTelInputUtils =', window.intlTelInputUtils );
				} )
				.catch( function ( err ) {
					console.warn( '[EPA phone debug] utils.js FAILED to load (check the URL/404):', config.settings.phoneUtilsScriptUrl, err );
				} );
		}

		// Per-keystroke diagnostic. Gated behind PHONE_DEBUG.
		els.phoneInput.addEventListener( 'input', function () {
			if ( ! PHONE_DEBUG ) {
				return;
			}
			var ready = isPhoneUtilsReady();
			console.log( {
				country: iti.getSelectedCountryData(),
				inputValue: els.phoneInput.value,
				utilsReady: ready,
				e164: ready ? iti.getNumber() : '(utils.js not ready yet)',
				valid: ready ? iti.isValidNumber() : '(utils.js not ready yet)',
				validationError: ready ? iti.getValidationError() : '(utils.js not ready yet)',
			} );
		} );
	}

	/**
	 * window.intlTelInputUtils is set (by utils.js finishing execution)
	 * some time after the library itself loads — it's an async script.
	 * Every call to iti.isValidNumber()/getNumber()/getValidationError()
	 * must check this first: the library itself returns null / "" / -99
	 * from those methods (not a real answer, not a throw) when it isn't
	 * ready yet, confirmed directly in intlTelInput.min.js's own source.
	 */
	function isPhoneUtilsReady() {
		return typeof window.intlTelInputUtils !== 'undefined';
	}

	/**
	 * Browser-language-based hint only — no IP lookup, no third-party
	 * geolocation service, nothing beyond what the browser already
	 * exposes. Falls back to the configured default (Georgia) whenever
	 * the browser doesn't expose a usable region.
	 */
	function guessInitialCountry() {
		var lang = navigator.language || navigator.userLanguage || '';
		var region = lang.split( '-' )[ 1 ];
		return ( region && /^[a-z]{2}$/i.test( region ) ) ? region.toLowerCase() : config.settings.phoneDefaultCountry;
	}

	function cacheElements() {
		els.stepSections = root.querySelectorAll( '.epa-be-step' );
		els.stepDots = root.querySelectorAll( '.epa-be-step-dot' );
		els.shabbatOptions = root.querySelector( '#epa-be-shabbat-options' );
		els.branchOptions = root.querySelector( '#epa-be-branch-options' );
		els.mealCards = root.querySelectorAll( '.epa-be-meal-card' );
		els.dinersContainer = root.querySelector( '#epa-be-diners-container' );
		els.firstNameInput = root.querySelector( '#epa-be-first-name' );
		els.lastNameInput = root.querySelector( '#epa-be-last-name' );
		els.emailInput = root.querySelector( '#epa-be-email' );
		els.phoneInput = root.querySelector( '#epa-be-phone' );
		els.summaryBranch = root.querySelector( '#epa-be-summary-branch' );
		els.summaryDates = root.querySelector( '#epa-be-summary-dates' );
		els.summaryTotal = root.querySelector( '#epa-be-summary-total' );
		els.addDateBtn = root.querySelector( '#epa-be-add-date' );
		els.dateHint = root.querySelector( '#epa-be-date-hint' );
		els.branchNote = root.querySelector( '#epa-be-branch-note' );
		els.summaryMedia = root.querySelector( '#epa-be-summary-media' );
		els.confirmation = root.querySelector( '#epa-be-confirmation' );
		els.prevBtn = root.querySelector( '.epa-be-btn-prev' );
		els.nextBtn = root.querySelector( '.epa-be-btn-next' );
		els.submitBtn = root.querySelector( '.epa-be-btn-submit' );
	}

	/* ---------- Step 1: Shabbat options ---------- */

	function loadShabbatOptions() {
		els.shabbatOptions.innerHTML = '<p class="epa-be-loading">' + config.i18n.loadingShabbatot + '</p>';

		var saturdays = getNextSaturdays( config.settings.upcomingCount );
		var years = uniqueYears( saturdays ).concat( holidayYears() );

		years = years.filter( function ( year, index ) {
			return years.indexOf( year ) === index;
		} );

		Promise.all( years.map( fetchCalendar ) )
			.then( function ( calendars ) {
				var combined = { parashot: {}, holidays: {} };

				calendars.forEach( function ( calendar ) {
					Object.assign( combined.parashot, calendar.parashot );
					Object.assign( combined.holidays, calendar.holidays );
				} );

				/*
				 * A festival that falls on a Saturday appears twice: once
				 * from getNextSaturdays(), once from holidayOptions().
				 * Offering it twice would be wrong, so the duplicate is
				 * dropped - but the festival flag has to survive.
				 *
				 * It did not. The Saturday copy is generated first and
				 * carries no isHoliday, so the festival copy was thrown
				 * away flag and all, and the form priced Rosh Hashana
				 * 2026 - a Saturday - as an ordinary Shabbat. It LOOKED
				 * right, because the card's name is read from Hebcal
				 * separately and said "Rosh Hashana" either way.
				 *
				 * The server was never fooled: it re-derives the festival
				 * from the date before charging. So the screen and the
				 * charge disagreed, and only agreed by accident while the
				 * festival prices were left empty and fell back to the
				 * Shabbat ones. Filling those prices in would have turned
				 * this into a customer being shown one number and charged
				 * another.
				 */
				var byDate = {};
				var pairs  = [];

				saturdays.concat( holidayOptions( calendars ) ).forEach( function ( pair ) {
					var iso = toISODate( pair.saturday );

					if ( byDate[ iso ] ) {
						// Seen already: keep the entry, raise the flag.
						byDate[ iso ].isHoliday = byDate[ iso ].isHoliday || !! pair.isHoliday;
						return;
					}

					byDate[ iso ] = pair;
					pairs.push( pair );
				} );

				pairs.sort( function ( a, b ) {
					return a.saturday - b.saturday;
				} );

				var options = pairs.map( function ( pair ) {
					var fridayIso = toISODate( pair.friday );
					var isoDate = toISODate( pair.saturday );
					var title = weekendLabel( combined, fridayIso, isoDate );

					return {
						isoDate: isoDate,
						isHoliday: !! pair.isHoliday,
						label: title + ' (' + formatShabbatDateRange( pair.friday, pair.saturday ) + ')',
					};
				} );

				renderShabbatOptions( options );
			} )
			.catch( function () {
				els.shabbatOptions.innerHTML = '';
				setFieldError( 'shabbat', config.i18n.loadShabbatotError );
			} );
	}

	function getNextSaturdays( count ) {
		var results = [];
		var cursor = new Date();
		cursor.setHours( 0, 0, 0, 0 );
		cursor.setDate( cursor.getDate() + 1 ); // start from tomorrow

		while ( results.length < count ) {
			if ( cursor.getDay() === 6 ) {
				var saturday = new Date( cursor );
				var friday = new Date( cursor );
				friday.setDate( friday.getDate() - 1 );
				results.push( { friday: friday, saturday: saturday } );
			}
			cursor.setDate( cursor.getDate() + 1 );
		}

		return results;
	}

	function uniqueYears( saturdays ) {
		// Both days of the pair, because a Friday can sit in the previous
		// calendar year - and it is the Friday that carries the eve of a
		// holiday whose name the option should show.
		var years = [];

		saturdays.forEach( function ( pair ) {
			years.push( pair.friday.getFullYear(), pair.saturday.getFullYear() );
		} );

		return years.filter( function ( year, index ) {
			return years.indexOf( year ) === index;
		} );
	}

	/**
	 * Civil years the festival window touches - two of them whenever it
	 * crosses a new year, which a six-month window from the autumn
	 * always does.
	 */
	function holidayYears() {
		if ( ! ( config.settings.holidaySlugs || [] ).length ) {
			return [];
		}

		var from = new Date();
		var until = new Date( from );
		until.setMonth( until.getMonth() + ( config.settings.holidayMonths || 6 ) );

		var years = [];

		for ( var year = from.getFullYear(); year <= until.getFullYear(); year++ ) {
			years.push( year );
		}

		return years;
	}

	function fetchCalendar( year ) {
		// Keyed by year AND language: the same year returns different
		// names per locale, and a cache keyed on year alone would serve
		// whichever language happened to be fetched first.
		var locale = config.settings.hebcalLocale || 's';
		var cacheKey = year + ':' + locale;

		if ( calendarCache[ cacheKey ] ) {
			return Promise.resolve( calendarCache[ cacheKey ] );
		}

		var israelFlag = 'israel' === config.settings.shabbatMode ? 'on' : 'off';
		// lg asks Hebcal for the parasha names already in the page's
		// language. Its default is an English transliteration, which no
		// translation layer downstream could sensibly have fixed.
		var url = config.settings.hebcalEndpoint +
			'?cfg=json&v=1&year=' + year +
			// maj=on: major holidays as well as the weekly parasha. They
			// were switched off, which is why the weekend of Rosh Hashana
			// showed up as a plain "Shabbat" with a date after it.
			// min and mod stay off - Chanukah or Yom HaAtzmaut do not
			// change what a Shabbat meal is, and the parasha is the more
			// useful label on those weeks.
			'&i=' + israelFlag + '&maj=on&min=off&mod=off&nx=off&s=on' +
			'&lg=' + encodeURIComponent( locale );

		return fetch( url )
			.then( function ( response ) {
				if ( ! response.ok ) {
					throw new Error( 'Hebcal request failed' );
				}
				return response.json();
			} )
			.then( function ( data ) {
				var calendar = { parashot: {}, holidays: {}, yomtov: {} };

				( data.items || [] ).forEach( function ( item ) {
					if ( 'parashat' === item.category ) {
						calendar.parashot[ item.date ] = item.title;
					} else if ( 'holiday' === item.category ) {
						calendar.holidays[ item.date ] = holidayTitle( item.title );

						// Bookable days are the yomtov ones only.
						if ( item.yomtov ) {
							calendar.yomtov[ item.date ] = slugFromLink( item.link );
						}
					}
				} );

				calendarCache[ cacheKey ] = calendar;
				return calendar;
			} );
	}

	/**
	 * Hebcal's holiday title, without the Hebrew year.
	 *
	 * Rosh Hashana is the one festival whose title carries it - it is
	 * the day the year turns, so Hebcal writes "Rosh Hashana 5787".
	 * Nobody books "ראש השנה 5787"; they book ראש השנה. Only a
	 * four-digit run at the very end is removed, which no other major
	 * festival title has.
	 */
	function holidayTitle( title ) {
		return String( title || '' ).replace( /\s+\d{4}$/, '' );
	}

	/**
	 * Hebcal's own slug for an item, taken from its link.
	 *
	 * The title carries the Hebrew year and is translated, so it cannot
	 * identify a festival; the slug can. Deliberately the same rule as
	 * class-holidays.php uses on the server, so the two agree about
	 * what "pesach" means.
	 */
	function slugFromLink( link ) {
		var match = /\/h\/([a-z0-9-]+?)-\d{4}(?:$|[/?])/.exec( link || '' );
		return match ? match[ 1 ] : '';
	}

	/**
	 * Festival days the site has enabled, within the configured window.
	 *
	 * Only days Hebcal flags as yomtov: that excludes the eves and the
	 * intermediate days, which are not offered. Each one is paired with
	 * the evening before it, exactly as a Saturday is paired with its
	 * Friday - the same two sittings, so nothing downstream needs to
	 * learn a new shape.
	 */
	function holidayOptions( calendars ) {
		var enabled = config.settings.holidaySlugs || [];

		if ( ! enabled.length ) {
			return [];
		}

		var from = new Date();
		from.setHours( 0, 0, 0, 0 );

		var until = new Date( from );
		until.setMonth( until.getMonth() + ( config.settings.holidayMonths || 6 ) );

		var pairs = [];

		calendars.forEach( function ( calendar ) {
			Object.keys( calendar.yomtov ).forEach( function ( isoDate ) {
				if ( enabled.indexOf( calendar.yomtov[ isoDate ] ) === -1 ) {
					return;
				}

				var day = parseISODate( isoDate );

				if ( day <= from || day > until ) {
					return;
				}

				var eve = new Date( day );
				eve.setDate( eve.getDate() - 1 );

				pairs.push( { friday: eve, saturday: day, isHoliday: true } );
			} );
		} );

		return pairs;
	}

	/**
	 * Y-m-d as a local date. new Date('2026-09-12') parses as UTC and
	 * lands on the previous day west of Greenwich.
	 */
	function parseISODate( isoDate ) {
		var parts = isoDate.split( '-' );
		return new Date( +parts[ 0 ], +parts[ 1 ] - 1, +parts[ 2 ] );
	}

	/**
	 * A meal priced and named for the occasion being booked.
	 *
	 * Every meal carries both sets; which one applies is decided by the
	 * date, not stored per meal. The server re-decides this from the
	 * same date when it prices the booking, so an edited request cannot
	 * buy a festival at the Shabbat rate.
	 */
	function mealFor( mealKey, isHoliday ) {
		var meal = config.pricing.meals[ mealKey ];

		if ( ! meal ) {
			return null;
		}

		// Defaults to the date being edited. The summary passes the flag
		// explicitly, because it prices several dates at once and a
		// Shabbat and a festival in the same order cost different money.
		if ( 'undefined' === typeof isHoliday ) {
			isHoliday = state.isHoliday;
		}

		if ( ! isHoliday || ! meal.holiday ) {
			return meal;
		}

		return {
			label: meal.holiday.label,
			adult: meal.holiday.adult,
			child: meal.holiday.child,
			priceLine: meal.holiday.priceLine,
			image: meal.image,
		};
	}

	/**
	 * Step 3 is rendered by PHP with the Shabbat titles and prices, so
	 * choosing a festival in step 1 has to rewrite it.
	 */
	function refreshMealCards() {
		var cards = root.querySelectorAll( '.epa-be-meal-card' );

		Array.prototype.forEach.call( cards, function ( card ) {
			var meal = mealFor( card.dataset.meal );

			if ( ! meal ) {
				return;
			}

			var title = card.querySelector( '.epa-be-meal-title' );
			var price = card.querySelector( '.epa-be-meal-price' );

			if ( title ) {
				title.textContent = meal.label;
			}

			if ( price && meal.priceLine ) {
				price.textContent = meal.priceLine;
			}
		} );
	}

	/**
	 * What to call a given weekend.
	 *
	 * A holiday name says more than a parasha does: someone booking the
	 * weekend of Rosh Hashana is booking Rosh Hashana, not Parashat
	 * Nitzavim. Saturday is checked first because that is the day the
	 * festival is named for; the Friday is the fallback so an eve that
	 * begins the meal is not lost when Saturday itself carries nothing.
	 */
	function weekendLabel( calendar, fridayIso, saturdayIso ) {
		return calendar.holidays[ saturdayIso ]
			|| calendar.parashot[ saturdayIso ]
			|| calendar.holidays[ fridayIso ]
			|| config.i18n.shabbatFallback;
	}

	function renderShabbatOptions( options ) {
		els.shabbatOptions.innerHTML = '';

		options.forEach( function ( option ) {
			var card = document.createElement( 'div' );
			card.className = 'epa-be-shabbat-card';
			card.dataset.date = option.isoDate;

			var label = document.createElement( 'span' );
			label.className = 'epa-be-shabbat-card-label';
			label.textContent = option.label;
			card.appendChild( label );

			card.addEventListener( 'click', function () {
				// Already booked under another date: refusing the click is
				// kinder than accepting it and rejecting it on Continue.
				if ( card.classList.contains( 'is-taken' ) ) {
					return;
				}

				state.shabbat = option.isoDate;
				state.shabbatLabel = option.label;
				state.isHoliday = option.isHoliday;

				syncShabbatSelection();
				refreshMealCards();
				setFieldError( 'shabbat', '' );
				updateSummary();
			} );

			els.shabbatOptions.appendChild( card );
		} );

		syncShabbatSelection();
	}

	/**
	 * Marks the card matching state.shabbat, and only that one.
	 *
	 * This used to be a closure variable holding the last card clicked,
	 * which was enough while a booking had exactly one date. Editing an
	 * earlier date or starting a new one changes state.shabbat without
	 * any click, and the highlight has to follow it.
	 */
	function syncShabbatSelection() {
		var cards = els.shabbatOptions.querySelectorAll( '.epa-be-shabbat-card' );

		Array.prototype.forEach.call( cards, function ( card ) {
			var iso   = card.dataset.date;
			var taken = dateTakenElsewhere( iso );

			card.classList.toggle( 'active', iso === state.shabbat );
			card.classList.toggle( 'is-taken', taken );
			card.setAttribute( 'aria-disabled', taken ? 'true' : 'false' );

			var note = card.querySelector( '.epa-be-shabbat-card-taken' );

			if ( taken && ! note ) {
				note = document.createElement( 'span' );
				note.className = 'epa-be-shabbat-card-taken';
				note.textContent = config.i18n.dateAlreadyChosen;
				card.appendChild( note );
			} else if ( ! taken && note ) {
				note.remove();
			}
		} );
	}

	function clearShabbatSelection() {
		syncShabbatSelection();
	}

	function formatShabbatDateRange( friday, saturday ) {
		var fd = pad2( friday.getDate() );
		var fm = pad2( friday.getMonth() + 1 );
		var sd = pad2( saturday.getDate() );
		var sm = pad2( saturday.getMonth() + 1 );
		var sy = saturday.getFullYear();

		if ( fm === sm ) {
			return fd + '-' + sd + '/' + sm + '/' + sy;
		}

		return fd + '/' + fm + '-' + sd + '/' + sm + '/' + sy;
	}

	function toISODate( date ) {
		return date.getFullYear() + '-' + pad2( date.getMonth() + 1 ) + '-' + pad2( date.getDate() );
	}

	function pad2( n ) {
		return String( n ).padStart( 2, '0' );
	}

	/* ---------- Step 2: Branch ---------- */

	/**
	 * Single-select, same interaction pattern as the Shabbat cards in
	 * Step 1 — but the two branches are static (rendered server-side by
	 * class-shortcodes.php from EPA_Booking_Engine_Plugin::get_branches()),
	 * so there's no async fetch step like there is for Shabbat dates.
	 */
	function bindBranchCards() {
		// Guards against a stale cached copy of the shortcode markup (from
		// before this step existed) still being served alongside this
		// script — without this, a missing #epa-be-branch-options would
		// throw here and silently abort the rest of initBooking(),
		// including loadShabbatOptions() further down.
		if ( ! els.branchOptions ) {
			return;
		}

		var cards = els.branchOptions.querySelectorAll( '.epa-be-branch-card' );

		cards.forEach( function ( card ) {
			card.addEventListener( 'click', function () {
				cards.forEach( function ( other ) {
					other.classList.remove( 'active' );
				} );
				card.classList.add( 'active' );

				state.branch = card.dataset.branch;
				state.branchLabel = card.textContent.trim();

				setFieldError( 'branch', '' );
				updateSummary();
			} );
		} );
	}

	/* ---------- Step 3: Meal cards ---------- */

	function bindMealCards() {
		els.mealCards.forEach( function ( card ) {
			var button = card.querySelector( '.epa-be-meal-select' );
			var mealKey = card.dataset.meal;

			button.addEventListener( 'click', function () {
				var index = state.meals.indexOf( mealKey );

				if ( index === -1 ) {
					state.meals.push( mealKey );
					state.guests[ mealKey ] = { adults: 1, children: 0 };
					card.classList.add( 'active' );
					button.textContent = config.i18n.selectedButton;
				} else {
					state.meals.splice( index, 1 );
					delete state.guests[ mealKey ];
					card.classList.remove( 'active' );
					button.textContent = config.i18n.selectButton;
				}

				renderDinersStep();
				setFieldError( 'meals', '' );
				updateSummary();
			} );
		} );
	}

	/* ---------- Step 4: Diners ---------- */

	/**
	 * Rebuilds the diners step from scratch every time the meal selection
	 * changes (called from bindMealCards()). With one meal selected this
	 * renders a single adults/children pair, identical to the old static
	 * markup. With two meals selected, it renders one pair per meal —
	 * labeled with that meal's title — so the customer can bring a
	 * different number of guests to each sitting.
	 */
	function renderDinersStep() {
		if ( ! els.dinersContainer ) {
			return;
		}

		els.dinersContainer.innerHTML = '';

		var showMealLabel = state.meals.length > 1;

		state.meals.forEach( function ( mealKey ) {
			var meal = config.pricing.meals[ mealKey ];
			var guests = state.guests[ mealKey ] || { adults: 1, children: 0 };

			var group = document.createElement( 'div' );
			group.className = 'epa-be-meal-guest-group';
			group.dataset.meal = mealKey;

			if ( showMealLabel ) {
				var heading = document.createElement( 'h4' );
				heading.className = 'epa-be-meal-guest-group-title';
				heading.textContent = meal ? meal.label : mealKey;
				group.appendChild( heading );
			}

			var row = document.createElement( 'div' );
			row.className = 'epa-be-guests';

			row.appendChild( buildGuestField( mealKey, 'adults', config.i18n.adultLabel, guests.adults ) );
			row.appendChild( buildGuestField( mealKey, 'children', config.i18n.childLabel, guests.children ) );

			group.appendChild( row );
			els.dinersContainer.appendChild( group );
		} );
	}

	function buildGuestField( mealKey, kind, label, currentValue ) {
		var wrapper = document.createElement( 'div' );
		wrapper.className = 'epa-be-guest-field';

		var inputId = 'epa-be-' + kind + '-' + mealKey;

		var labelEl = document.createElement( 'label' );
		labelEl.setAttribute( 'for', inputId );
		labelEl.textContent = label;

		var input = document.createElement( 'input' );
		input.type = 'number';
		input.id = inputId;
		input.min = '0';
		input.step = '1';
		input.value = currentValue;
		input.inputMode = 'numeric';

		input.addEventListener( 'input', function () {
			var value = clampGuestValue( input );
			if ( ! state.guests[ mealKey ] ) {
				state.guests[ mealKey ] = { adults: 0, children: 0 };
			}
			state.guests[ mealKey ][ kind ] = value;
			setFieldError( 'guests', '' );
			updateSummary();
		} );

		wrapper.appendChild( labelEl );
		wrapper.appendChild( input );
		return wrapper;
	}

	function clampGuestValue( input ) {
		var value = parseInt( input.value, 10 );
		if ( isNaN( value ) || value < 0 ) {
			value = 0;
		}
		input.value = value;
		return value;
	}

	/* ---------- Step 5: Identification ---------- */

	function bindIdentificationInputs() {
		els.firstNameInput.addEventListener( 'input', function () {
			setFieldError( 'first_name', '' );
		} );
		els.lastNameInput.addEventListener( 'input', function () {
			setFieldError( 'last_name', '' );
		} );
		els.emailInput.addEventListener( 'input', function () {
			setFieldError( 'email', '' );
		} );
		els.phoneInput.addEventListener( 'input', function () {
			setFieldError( 'phone', '' );
		} );
	}

	function isValidEmail( email ) {
		return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test( email );
	}

	/**
	 * Minimal fallback phone check used only when the library can't
	 * validate for real (missing entirely, or utils.js not loaded yet).
	 * No letters allowed at all (checked before stripping — stripping
	 * first would silently accept "abc1234567" as "1234567"), then at
	 * least 7 digits once punctuation/spaces/+ are removed.
	 */
	function isBasicPhoneValid( phone ) {
		if ( /[a-zA-Z]/.test( phone ) ) {
			return false;
		}
		var digitsOnly = phone.replace( /\D/g, '' );
		return digitsOnly.length >= 7;
	}

	/* ---------- Summary / totals ---------- */

	function calculateTotal() {
		var total = 0;

		state.meals.forEach( function ( mealKey ) {
			var meal = mealFor( mealKey );
			var guests = state.guests[ mealKey ];
			if ( ! meal || ! guests ) {
				return;
			}
			total += ( guests.adults * meal.adult ) + ( guests.children * meal.child );
		} );

		state.total = total;
		return total;
	}

	/* ---------- Multiple dates ---------- */

	/**
	 * Folds the working copy into state.dates at the slot being edited.
	 * Called on the way into the summary, which is the only screen that
	 * reads the list.
	 */
	function commitCurrentDate() {
		if ( ! state.shabbat ) {
			return;
		}

		calculateTotal();

		state.dates[ state.editingIndex ] = {
			iso:       state.shabbat,
			label:     state.shabbatLabel,
			isHoliday: state.isHoliday,
			meals:     state.meals.slice(),
			guests:    JSON.parse( JSON.stringify( state.guests ) ),
			total:     state.total,
		};
	}

	/** The reverse: makes an already-booked date the one being edited. */
	function loadDateIntoBuffer( index ) {
		var entry = state.dates[ index ];

		if ( ! entry ) {
			return;
		}

		state.editingIndex = index;
		state.shabbat      = entry.iso;
		state.shabbatLabel = entry.label;
		state.isHoliday    = entry.isHoliday;
		state.meals        = entry.meals.slice();
		state.guests       = JSON.parse( JSON.stringify( entry.guests ) );

		// Every screen that normally only changes on a click has to be
		// redrawn: the guest reached this state by pressing Edit, not
		// by walking the wizard.
		syncShabbatSelection();
		refreshMealCards();
		syncMealCards();
		renderDinersStep();
	}

	/**
	 * Puts the meal cards into the state described by state.meals.
	 *
	 * refreshMealCards() next to it only rewrites titles and prices,
	 * which is all a Shabbat-to-festival switch needs. This one owns
	 * the selected/unselected look, which until 1.6.0 was only ever
	 * changed by the click that caused it - true while a booking had
	 * one date, wrong the moment an earlier date can be reopened with
	 * a different set of meals.
	 */
	function syncMealCards() {
		els.mealCards.forEach( function ( card ) {
			var button   = card.querySelector( '.epa-be-meal-select' );
			var selected = state.meals.indexOf( card.dataset.meal ) !== -1;

			card.classList.toggle( 'active', selected );

			if ( button ) {
				button.textContent = selected
					? config.i18n.selectedButton
					: config.i18n.selectButton;
			}
		} );
	}

	/** True when this date is already booked under a different slot. */
	function dateTakenElsewhere( iso ) {
		return state.dates.some( function ( entry, index ) {
			return entry && entry.iso === iso && index !== state.editingIndex;
		} );
	}

	/**
	 * Starts a new date, carrying the meals and guest counts over from
	 * the one just finished. A family booking both nights of Rosh
	 * Hashana is the same family at the same table, so making them fill
	 * the identical form twice buys nothing. Anything that IS different
	 * is still editable on the steps that follow.
	 */
	function startAdditionalDate() {
		commitCurrentDate();

		if ( state.dates.length >= maxDates() ) {
			setFieldError( 'submit', config.i18n.maxDatesReached );
			return;
		}

		setFieldError( 'submit', '' );

		state.editingIndex = state.dates.length;
		state.shabbat      = '';
		state.shabbatLabel = '';
		state.isHoliday    = false;
		// state.meals and state.guests are deliberately left as they are.

		clearShabbatSelection();

		state.currentStep = 1;
		updateStepUI();
	}

	/**
	 * The branch belongs to the whole booking, not to one date.
	 *
	 * The step that chooses it looks identical whichever date is being
	 * edited, so changing it there reads like it applies to that date -
	 * and it silently applied to all of them. Saying so is enough; the
	 * choice stays open, because a guest who realises they want the
	 * other branch wants it for the whole trip anyway.
	 */
	function updateBranchNote() {
		if ( ! els.branchNote ) {
			return;
		}

		var shared = state.dates.length > 1;

		els.branchNote.textContent = shared ? config.i18n.branchShared : '';
		els.branchNote.hidden = ! shared;
	}

	function removeDate( index ) {
		// The form always describes at least one booking; the last date
		// is removed by changing it, not by deleting it.
		if ( state.dates.length <= 1 ) {
			return;
		}

		state.dates.splice( index, 1 );

		if ( state.editingIndex >= state.dates.length ) {
			state.editingIndex = state.dates.length - 1;
		}

		loadDateIntoBuffer( state.editingIndex );
		updateSummary();
	}

	function maxDates() {
		var configured = parseInt( config.maxDates, 10 );
		return configured > 0 ? configured : 4;
	}

	function grandTotal() {
		return state.dates.reduce( function ( sum, entry ) {
			return sum + ( entry ? entry.total : 0 );
		}, 0 );
	}

	/* ---------- Summary ---------- */

	function updateSummary() {
		commitCurrentDate();

		els.summaryBranch.textContent = state.branchLabel || '—';

		renderSummaryDates();

		els.summaryTotal.textContent = grandTotal() + config.pricing.currency;

		updateAddDateButton();
		updateBranchNote();
		updateSummaryMedia();
	}

	/**
	 * One block per booked date. Each carries its own meal breakdown and
	 * its own subtotal, because a Shabbat and a festival in the same
	 * order are priced differently and a single combined number would
	 * hide that from the guest confirming it.
	 */
	function renderSummaryDates() {
		var labels = els.summaryDates.dataset;

		els.summaryDates.textContent = '';

		state.dates.forEach( function ( entry, index ) {
			if ( ! entry ) {
				return;
			}

			var block = document.createElement( 'div' );
			block.className = 'epa-be-summary-date';

			var head = document.createElement( 'div' );
			head.className = 'epa-be-summary-row epa-be-summary-date-head';

			// No "Shabbat:" prefix. The label already names the date, and
			// on a festival the fixed prefix read "Shabbat: Rosh Hashana".
			var name = document.createElement( 'span' );
			name.textContent = entry.label || '—';
			head.appendChild( name );

			head.appendChild( buildDateActions( index ) );
			block.appendChild( head );

			entry.meals.forEach( function ( key ) {
				var meal   = mealFor( key, entry.isHoliday );
				var guests = entry.guests[ key ] || { adults: 0, children: 0 };

				/*
				 * The meal name gets its own line and the counts sit
				 * under it. On one line separated by a dot, the text
				 * broke wherever it happened to run out of room - most
				 * often leaving "Children: 0" stranded on a line of its
				 * own. Deciding where it breaks beats letting the width
				 * decide.
				 */
				var line = document.createElement( 'div' );
				line.className = 'epa-be-summary-meal-line';

				var name = document.createElement( 'span' );
				name.className = 'epa-be-summary-meal-name';
				name.textContent = meal ? meal.label : key;

				var counts = document.createElement( 'span' );
				counts.className = 'epa-be-summary-meal-guests';
				counts.textContent = labels.labelAdult + ': ' + guests.adults
					+ ', ' + labels.labelChild + ': ' + guests.children;

				line.appendChild( name );
				line.appendChild( counts );
				block.appendChild( line );
			} );

			var subtotal = document.createElement( 'div' );
			subtotal.className = 'epa-be-summary-row epa-be-summary-subtotal';
			subtotal.appendChild( document.createElement( 'span' ) );

			var amount = document.createElement( 'span' );
			amount.textContent = entry.total + config.pricing.currency;
			subtotal.appendChild( amount );
			block.appendChild( subtotal );

			els.summaryDates.appendChild( block );
		} );
	}

	function buildDateActions( index ) {
		var actions = document.createElement( 'span' );
		actions.className = 'epa-be-summary-date-actions';

		var edit = document.createElement( 'button' );
		edit.type = 'button';
		edit.className = 'epa-be-link-btn';
		edit.textContent = config.i18n.editDate;
		edit.addEventListener( 'click', function () {
			commitCurrentDate();
			loadDateIntoBuffer( index );
			state.currentStep = 1;
			updateStepUI();
		} );
		actions.appendChild( edit );

		// Offered only while removing still leaves a booking behind.
		if ( state.dates.length > 1 ) {
			var remove = document.createElement( 'button' );
			remove.type = 'button';
			remove.className = 'epa-be-link-btn is-destructive';
			remove.textContent = config.i18n.removeDate;
			remove.addEventListener( 'click', function () {
				removeDate( index );
			} );
			actions.appendChild( remove );
		}

		return actions;
	}

	function updateAddDateButton() {
		if ( ! els.addDateBtn ) {
			return;
		}

		els.addDateBtn.textContent = config.i18n.addDate;
		els.addDateBtn.hidden = state.dates.length >= maxDates();
	}

	/**
	 * One picture per selected meal, in selection order. A meal with no
	 * image configured is skipped rather than rendered as a gap, and
	 * the whole block stays hidden when none of the selected meals has
	 * one - so the summary never shows an empty frame.
	 */
	function updateSummaryMedia() {
		if ( ! els.summaryMedia ) {
			return;
		}

		els.summaryMedia.innerHTML = '';

		var rendered = 0;
		var seen     = {};

		// The union of the meals across every booked date, in the order
		// they were chosen. The same meal on two dates is one picture,
		// not two identical ones stacked.
		var keys = [];

		state.dates.forEach( function ( entry ) {
			if ( ! entry ) {
				return;
			}
			entry.meals.forEach( function ( key ) {
				if ( ! seen[ key ] ) {
					seen[ key ] = true;
					keys.push( key );
				}
			} );
		} );

		keys.forEach( function ( key ) {
			var meal = mealFor( key );

			if ( ! meal || ! meal.image ) {
				return;
			}

			var figure = document.createElement( 'figure' );
			figure.className = 'epa-be-summary-figure';

			var img = document.createElement( 'img' );
			img.src = meal.image;
			img.alt = meal.label;
			img.loading = 'lazy';

			var caption = document.createElement( 'figcaption' );
			caption.textContent = meal.label;

			figure.appendChild( img );
			figure.appendChild( caption );
			els.summaryMedia.appendChild( figure );
			rendered++;
		} );

		els.summaryMedia.hidden = rendered === 0;
	}

	/* ---------- Validation ---------- */

	function validateCurrentStep( step ) {
		switch ( step ) {
			case 1:
				if ( ! state.shabbat ) {
					setFieldError( 'shabbat', config.i18n.selectShabbat );
					return false;
				}
				// Two line items for the same night would look to the
				// kitchen like two separate parties.
				if ( dateTakenElsewhere( state.shabbat ) ) {
					setFieldError( 'shabbat', config.i18n.dateAlreadyChosen );
					return false;
				}
				setFieldError( 'shabbat', '' );
				return true;

			case 2:
				if ( ! state.branch ) {
					setFieldError( 'branch', config.i18n.selectBranch );
					return false;
				}
				setFieldError( 'branch', '' );
				return true;

			case 3:
				if ( state.meals.length === 0 ) {
					setFieldError( 'meals', config.i18n.selectMeal );
					return false;
				}
				setFieldError( 'meals', '' );
				return true;

			case 4:
				return validateDinersStep();

			case 5:
				return validateIdentificationStep();

			default:
				return true;
		}
	}

	/**
	 * Every selected meal needs at least one diner of its own — with two
	 * meals selected, a customer could otherwise leave one meal's count
	 * at 0 and still pass a simple "total >= 1" check.
	 */
	function validateDinersStep() {
		var valid = state.meals.every( function ( mealKey ) {
			var guests = state.guests[ mealKey ];
			return !! guests && ( guests.adults + guests.children ) >= 1;
		} );

		setFieldError( 'guests', valid ? '' : config.i18n.atLeastOneDiner );
		return valid;
	}

	function validateIdentificationStep() {
		var valid = true;
		var firstName = els.firstNameInput.value.trim();
		var lastName = els.lastNameInput.value.trim();
		var email = els.emailInput.value.trim();
		var phone = els.phoneInput.value.trim();

		if ( ! firstName ) {
			setFieldError( 'first_name', config.i18n.firstNameRequired );
			valid = false;
		} else {
			setFieldError( 'first_name', '' );
		}

		if ( ! lastName ) {
			setFieldError( 'last_name', config.i18n.lastNameRequired );
			valid = false;
		} else {
			setFieldError( 'last_name', '' );
		}

		if ( ! email || ! isValidEmail( email ) ) {
			setFieldError( 'email', config.i18n.emailInvalid );
			valid = false;
		} else {
			setFieldError( 'email', '' );
		}

		if ( ! phone ) {
			setFieldError( 'phone', config.i18n.phoneRequired );
			valid = false;
		} else if ( iti && isPhoneUtilsReady() ) {
			// Full validation via the library once utils.js has actually
			// loaded — isValidNumber() only returns a real true/false then
			// (it returns null before that, which is not a real answer).
			if ( ! iti.isValidNumber() ) {
				setFieldError( 'phone', config.i18n.phoneInvalid );
				valid = false;
			} else {
				setFieldError( 'phone', '' );
			}
		} else if ( ! isBasicPhoneValid( phone ) ) {
			// Degraded state (library missing entirely, or utils.js hasn't
			// loaded yet): still reject obvious garbage (letters, too few
			// digits) instead of accepting anything non-empty.
			setFieldError( 'phone', config.i18n.phoneInvalid );
			valid = false;
		} else {
			setFieldError( 'phone', '' );
		}

		if ( valid ) {
			state.firstName = firstName;
			state.lastName = lastName;
			state.email = email;
			// E.164 format (e.g. +995...) requires utils.js — getNumber()
			// itself returns "" if it hasn't loaded yet, so fall back to
			// the raw typed value in that case rather than storing "".
			// getSelectedCountryData() has no such dependency (confirmed
			// in the library's own source — it just reads internal state),
			// so the country code is always captured once iti exists.
			state.phone = ( iti && isPhoneUtilsReady() ) ? iti.getNumber() : phone;
			state.countryCode = iti ? iti.getSelectedCountryData().iso2.toUpperCase() : '';
		}

		return valid;
	}

	/**
	 * Single entry point for both showing and clearing a field error.
	 * Pass an empty message to clear.
	 */
	function setFieldError( key, message ) {
		var messageEl = form.querySelector( '[data-error-for="' + key + '"]' );
		if ( messageEl ) {
			messageEl.textContent = message;
		}

		var targetSelector = ERROR_TARGET_SELECTORS[ key ];
		var targetEl = targetSelector ? root.querySelector( targetSelector ) : null;
		if ( targetEl ) {
			targetEl.classList.toggle( 'has-error', !! message );
		}
	}

	/* ---------- Navigation ---------- */

	function bindNav() {
		els.prevBtn.addEventListener( 'click', goToPreviousStep );
		els.nextBtn.addEventListener( 'click', goToNextStep );
		els.submitBtn.addEventListener( 'click', submitBooking );

		if ( els.addDateBtn ) {
			els.addDateBtn.addEventListener( 'click', startAdditionalDate );
		}

		// Said on the date screen, not at the summary. A guest booking
		// two nights decides here whether this form can do what they
		// need, and a screen that only ever offers one date reads like
		// the answer is no.
		if ( els.dateHint && maxDates() > 1 ) {
			els.dateHint.textContent = config.i18n.addDateHint;
		}
	}

	function goToNextStep() {
		if ( ! validateCurrentStep( state.currentStep ) ) {
			return;
		}

		if ( state.currentStep < TOTAL_STEPS ) {
			state.currentStep += 1;
			updateStepUI();
		}

		if ( state.currentStep === TOTAL_STEPS ) {
			updateSummary();
		}
	}

	function goToPreviousStep() {
		if ( state.currentStep > 1 ) {
			state.currentStep -= 1;
			updateStepUI();
		}
	}

	function updateStepUI() {
		els.stepSections.forEach( function ( section ) {
			var step = parseInt( section.dataset.step, 10 );
			section.classList.toggle( 'is-active', step === state.currentStep );
		} );

		els.stepDots.forEach( function ( dot ) {
			var step = parseInt( dot.dataset.stepDot, 10 );
			dot.classList.toggle( 'is-active', step === state.currentStep );
			dot.classList.toggle( 'is-complete', step < state.currentStep );
		} );

		els.prevBtn.hidden = state.currentStep === 1;
		els.nextBtn.hidden = state.currentStep === TOTAL_STEPS;
		els.submitBtn.hidden = state.currentStep !== TOTAL_STEPS;
	}

	/* ---------- Submission (payment placeholder) ---------- */

	/**
	 * One POST per booked date, in order.
	 *
	 * The endpoint stays exactly what it was: one request creates one
	 * booking, validated and priced by the server from its own date.
	 * That is the property worth protecting - a festival cannot be
	 * bought at the Shabbat rate by editing the request - and batching
	 * the dates into a single call would have meant rewriting the
	 * pricing path to keep it.
	 *
	 * Sequential rather than parallel: if the second date fails, the
	 * guest is told before a third one is created.
	 */
	function submitBooking() {
		if ( els.submitBtn.disabled ) {
			return;
		}

		commitCurrentDate();

		if ( ! state.dates.length ) {
			return;
		}

		setFieldError( 'submit', '' );
		els.submitBtn.disabled = true;
		els.submitBtn.classList.add( 'is-loading' );

		var results = [];
		var chain   = Promise.resolve();

		state.dates.forEach( function ( entry ) {
			chain = chain.then( function () {
				return postBooking( entry ).then( function ( data ) {
					results.push( data );
				} );
			} );
		} );

		chain
			.then( function () {
				var url = handoffUrl( results );

				if ( url ) {
					window.location.href = url;
					return;
				}

				showConfirmation( results[ results.length - 1 ] );
			} )
			.catch( function ( error ) {
				setFieldError( 'submit', error.message || config.i18n.submitError );
				els.submitBtn.disabled = false;
				els.submitBtn.classList.remove( 'is-loading' );
			} );
	}

	function postBooking( entry ) {
		return fetch( config.restUrl, {
			method: 'POST',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': config.nonce,
			},
			body: JSON.stringify( {
				shabbat_date: entry.iso,
				shabbat_label: entry.label,
				branch: state.branch,
				meals: entry.meals,
				meal_guests: entry.meals.map( function ( mealKey ) {
					var guests = entry.guests[ mealKey ] || { adults: 0, children: 0 };
					return { meal: mealKey, adults: guests.adults, children: guests.children };
				} ),
				first_name: state.firstName,
				last_name: state.lastName,
				email: state.email,
				phone: state.phone,
				country_code: state.countryCode,
			} ),
		} )
			.then( function ( response ) {
				return response.json().then( function ( data ) {
					return { ok: response.ok, data: data };
				} );
			} )
			.then( function ( result ) {
				if ( ! result.ok || ! result.data || ! result.data.success ) {
					var message = ( result.data && result.data.message ) || config.i18n.submitError;
					throw new Error( message );
				}
				return result.data;
			} );
	}

	/**
	 * Turns the per-booking checkout links into the one URL the browser
	 * follows.
	 *
	 * Each response carries a link signed for its own booking. A single
	 * date keeps that link untouched, which is byte for byte what this
	 * form produced before multi-date existed. Several dates are folded
	 * into one link carrying every id with its own signature, which is
	 * the shape class-checkout-controller.php reads.
	 */
	function handoffUrl( results ) {
		var links = results
			.map( function ( data ) {
				return data && data.checkout_url ? data.checkout_url : '';
			} )
			.filter( Boolean );

		if ( ! links.length ) {
			return '';
		}

		if ( 1 === links.length ) {
			return links[ 0 ];
		}

		var base  = links[ 0 ].split( '?' )[ 0 ];
		var parts = [];

		links.forEach( function ( link ) {
			var pair = handoffParams( link );

			if ( pair.id && pair.token ) {
				parts.push( 'epa_booking%5B%5D=' + encodeURIComponent( pair.id ) );
				parts.push( 'epa_booking_token%5B%5D=' + encodeURIComponent( pair.token ) );
			}
		} );

		return parts.length ? base + '?' + parts.join( '&' ) : links[ 0 ];
	}

	function handoffParams( link ) {
		var query = link.split( '?' )[ 1 ] || '';
		var found = { id: '', token: '' };

		query.split( '&' ).forEach( function ( pair ) {
			var parts = pair.split( '=' );
			var key   = decodeURIComponent( parts[ 0 ] || '' );
			var value = decodeURIComponent( parts[ 1 ] || '' );

			if ( 'epa_booking' === key ) {
				found.id = value;
			} else if ( 'epa_booking_token' === key ) {
				found.token = value;
			}
		} );

		return found;
	}

	function showConfirmation( data ) {
		form.classList.add( 'is-submitted' );
		els.confirmation.hidden = false;
		els.confirmation.textContent = config.i18n.submitSuccess + ' (' + data.reference + ')';
		els.submitBtn.hidden = true;
		els.prevBtn.hidden = true;
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', initBooking );
	} else {
		initBooking();
	}
} )();
