/**
 * Place search on the Add and Edit Place screens.
 *
 * Searches only when asked (the Search button or Enter), never as you type,
 * per OpenStreetMap Nominatim's usage policy. Picking a result fills in the
 * address and coordinates, and the name when it's empty.
 */
( function () {
	var __ = wp.i18n.__;
	var sprintf = wp.i18n.sprintf;
	var _n = wp.i18n._n;

	var input = document.getElementById( 'tufte_places_search' );
	var button = document.getElementById( 'tufte_places_search_button' );
	var status = document.getElementById( 'tufte_places_search_status' );
	var list = document.getElementById( 'tufte_places_search_results' );
	if ( ! input || ! button || ! status || ! list ) {
		return;
	}

	var searching = false;

	function field( id ) {
		return document.getElementById( id );
	}

	function clearResults() {
		list.innerHTML = '';
		list.hidden = true;
	}

	function setValue( el, value ) {
		if ( ! el ) {
			return;
		}
		el.value = value;
		el.dispatchEvent( new Event( 'input', { bubbles: true } ) );
		el.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	}

	function pick( result ) {
		// The Add Place screen calls the name field tag-name; Edit Place calls it name.
		var name = field( 'tag-name' ) || field( 'name' );
		if ( name && '' === name.value.trim() && result.name ) {
			setValue( name, result.name );
		}
		var exact = document.querySelector( 'input[name="tufte_places_precision"][value="exact"]' );
		if ( exact && ! exact.checked ) {
			exact.checked = true;
			exact.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}
		setValue( field( 'tufte_places_address' ), result.address );
		setValue( field( 'tufte_places_lat' ), String( result.lat ) );
		setValue( field( 'tufte_places_lng' ), String( result.lng ) );

		clearResults();
		status.textContent = sprintf(
			/* translators: %s: place name. */
			__( 'Filled in from %s. Save the place to keep it.', 'tufte-places' ),
			result.name || result.address
		);
		input.focus();
	}

	function show( results ) {
		clearResults();
		if ( ! results.length ) {
			status.textContent = __( 'No places found. Try adding the town, or paste a Google Maps link.', 'tufte-places' );
			return;
		}
		status.textContent = sprintf(
			/* translators: %d: number of places found. */
			_n( '%d place found. Pick one to fill in the place.', '%d places found. Pick one to fill in the place.', results.length, 'tufte-places' ),
			results.length
		);
		results.forEach( function ( result ) {
			var item = document.createElement( 'li' );
			var choice = document.createElement( 'button' );
			choice.type = 'button';
			choice.className = 'tufte-places-search-result';
			var strong = document.createElement( 'strong' );
			strong.textContent = result.name || result.address;
			choice.appendChild( strong );
			if ( result.address && result.address !== result.name ) {
				var address = document.createElement( 'span' );
				address.textContent = result.address;
				choice.appendChild( address );
			}
			choice.addEventListener( 'click', function () {
				pick( result );
			} );
			item.appendChild( choice );
			list.appendChild( item );
		} );
		list.hidden = false;
	}

	function search() {
		var query = input.value.trim();
		if ( searching ) {
			return;
		}
		if ( query.length < 2 ) {
			status.textContent = __( 'Type at least two letters to search.', 'tufte-places' );
			return;
		}
		searching = true;
		button.disabled = true;
		status.textContent = __( 'Searching OpenStreetMap…', 'tufte-places' );

		wp.apiFetch( { path: '/tufte-places/v1/search?q=' + encodeURIComponent( query ) } )
			.then( show )
			.catch( function ( error ) {
				clearResults();
				status.textContent = ( error && error.message ) || __( 'The search didn\'t work. Try again.', 'tufte-places' );
			} )
			.finally( function () {
				searching = false;
				button.disabled = false;
			} );
	}

	button.addEventListener( 'click', search );

	// Enter searches instead of submitting the whole place form.
	input.addEventListener( 'keydown', function ( event ) {
		if ( 'Enter' === event.key ) {
			event.preventDefault();
			search();
		}
	} );

	// The Add Place form stays on screen after it saves, so start the next place clean.
	function reset() {
		input.value = '';
		status.textContent = '';
		clearResults();
	}
	var form = input.form;
	if ( form ) {
		form.addEventListener( 'reset', reset );
	}
	if ( window.jQuery ) {
		window.jQuery( document ).on( 'ajaxSuccess', function ( event, xhr, settings ) {
			if ( settings && typeof settings.data === 'string' && settings.data.indexOf( 'action=add-tag' ) !== -1 ) {
				reset();
			}
		} );
	}
}() );
