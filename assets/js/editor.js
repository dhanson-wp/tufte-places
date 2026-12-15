( function () {
	var el = wp.element.createElement;
	var useEffect = wp.element.useEffect;
	var useRef = wp.element.useRef;
	var addFilter = wp.hooks.addFilter;
	var createHigherOrderComponent = wp.compose.createHigherOrderComponent;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var PanelBody = wp.components.PanelBody;
	var ToggleControl = wp.components.ToggleControl;
	var useSelect = wp.data.useSelect;
	var useState = wp.element.useState;
	var Button = wp.components.Button;
	var TextControl = wp.components.TextControl;
	var apiFetch = wp.apiFetch;
	var __ = wp.i18n.__;
	var _n = wp.i18n._n;
	var sprintf = wp.i18n.sprintf;

	var EMPTY = [];
	var PHOTO_PLACE_PATH = '/tufte-places/v1/photo-place';

	var MAP_BLOCKS = [ 'core/image', 'core/gallery' ];

	// Mirrors tufte_places_normalize_caption() in includes/render.php.
	function normalize( value ) {
		var html = value ? String( value ) : '';
		if ( ! html ) {
			return '';
		}
		var text = new DOMParser().parseFromString( html, 'text/html' ).body.textContent;
		return ( text || '' ).replace( /\u00A0/g, ' ' ).trim();
	}

	// Prefer the raw caption (edit context). Fall back to the rendered caption
	// (view context) once the edit request has finished without a record.
	function libraryCaption( lookup ) {
		if ( ! lookup ) {
			return '';
		}
		var edit = lookup.edit;
		if ( edit && edit.caption && typeof edit.caption.raw === 'string' ) {
			return normalize( edit.caption.raw );
		}
		if ( ! lookup.editDone ) {
			return '';
		}
		var view = lookup.view;
		return view && view.caption ? normalize( view.caption.rendered ) : '';
	}

	// Places on a block's photos, from the media records, as [ { id, name } ].
	function useSeedPlaces( ids, key ) {
		return useSelect(
			function ( select ) {
				var core = select( 'core' );
				var placeIds = [];
				ids.forEach( function ( id ) {
					var media = core.getMedia( id, { context: 'edit' } );
					( ( media && media.places ) || [] ).forEach( function ( placeId ) {
						if ( placeIds.indexOf( placeId ) === -1 ) {
							placeIds.push( placeId );
						}
					} );
				} );
				if ( ! placeIds.length ) {
					return EMPTY;
				}
				placeIds.sort( function ( a, b ) {
					return a - b;
				} );
				return (
					core.getEntityRecords( 'taxonomy', 'place', {
						include: placeIds,
						per_page: 100,
						_fields: 'id,name',
					} ) || EMPTY
				);
			},
			[ key ]
		);
	}

	// The places across every photo in a route response, once each.
	function placesFromResponse( response ) {
		var seen = {};
		var places = [];
		Object.keys( ( response && response.attachments ) || {} ).forEach( function ( id ) {
			response.attachments[ id ].forEach( function ( place ) {
				if ( ! seen[ place.id ] ) {
					seen[ place.id ] = true;
					places.push( { id: place.id, name: place.name } );
				}
			} );
		} );
		return places;
	}

	function placeName( place ) {
		var name = place.name && place.name.rendered !== undefined ? place.name.rendered : place.name;
		return normalize( name );
	}

	function PlacePicker( props ) {
		var ids = props.ids;
		var key = ids.join( ',' );
		var seed = useSeedPlaces( ids, key );
		var savedState = useState( null );
		var queryState = useState( '' );
		var localState = useState( null );
		var osmState = useState( null );
		var statusState = useState( '' );
		var busyState = useState( false );

		var saved = savedState[ 0 ];
		var query = queryState[ 0 ];
		var local = localState[ 0 ];
		var osm = osmState[ 0 ];
		var busy = busyState[ 0 ];
		var current = saved && saved.key === key ? saved.places : seed;

		function fail( error ) {
			busyState[ 1 ]( false );
			statusState[ 1 ]( ( error && error.message ) || __( 'Something went wrong. Try again.', 'tufte-places' ) );
		}

		function save( method, data, done ) {
			busyState[ 1 ]( true );
			apiFetch( {
				path: PHOTO_PLACE_PATH,
				method: method,
				data: Object.assign( { attachments: ids }, data ),
			} )
				.then( function ( response ) {
					var invalidate = wp.data.dispatch( 'core' ).invalidateResolution;
					ids.forEach( function ( id ) {
						invalidate( 'getMedia', [ id, { context: 'edit' } ] );
					} );
					savedState[ 1 ]( { key: key, places: placesFromResponse( response ) } );
					busyState[ 1 ]( false );
					statusState[ 1 ]( done( response.place ? normalize( response.place.name ) : '' ) );
				} )
				.catch( fail );
		}

		function pick( data ) {
			save( 'POST', data, function ( name ) {
				queryState[ 1 ]( '' );
				localState[ 1 ]( null );
				osmState[ 1 ]( null );
				return ids.length > 1
					? sprintf( __( 'Added %1$s to all %2$d photos.', 'tufte-places' ), name, ids.length )
					: sprintf( __( 'Added %s.', 'tufte-places' ), name );
			} );
		}

		function remove( place ) {
			save( 'DELETE', { place: place.id }, function () {
				return sprintf( __( 'Removed %s.', 'tufte-places' ), placeName( place ) );
			} );
		}

		function searchLocal( event ) {
			event.preventDefault();
			var q = query.trim();
			osmState[ 1 ]( null );
			if ( q.length < 2 ) {
				localState[ 1 ]( null );
				statusState[ 1 ]( __( 'Type at least two letters to search.', 'tufte-places' ) );
				return;
			}
			busyState[ 1 ]( true );
			apiFetch( { path: '/wp/v2/places?search=' + encodeURIComponent( q ) + '&per_page=8&_fields=id,name' } )
				.then( function ( results ) {
					busyState[ 1 ]( false );
					localState[ 1 ]( results );
					statusState[ 1 ](
						results.length
							? ''
							: __( 'None of your places match. Try OpenStreetMap.', 'tufte-places' )
					);
				} )
				.catch( fail );
		}

		function searchOpenStreetMap() {
			busyState[ 1 ]( true );
			apiFetch( { path: '/tufte-places/v1/search?q=' + encodeURIComponent( query.trim() ) } )
				.then( function ( results ) {
					busyState[ 1 ]( false );
					osmState[ 1 ]( results );
					statusState[ 1 ]( results.length ? '' : __( 'OpenStreetMap found nothing for that.', 'tufte-places' ) );
				} )
				.catch( fail );
		}

		if ( ! ids.length ) {
			return el( 'p', { className: 'tufte-places-picker-hint' }, __( 'Add a photo first to give it a place.', 'tufte-places' ) );
		}

		function resultButton( itemKey, label, detail, onPick ) {
			return el(
				'li',
				{ key: itemKey },
				el(
					Button,
					{ variant: 'tertiary', disabled: busy, onClick: onPick, className: 'tufte-places-picker-result' },
					el( 'span', null, label ),
					detail && el( 'span', { className: 'tufte-places-picker-detail' }, ' · ' + detail )
				)
			);
		}

		return el(
			'div',
			{ className: 'tufte-places-picker' },
			current.length > 0 &&
				el(
					'ul',
					{ className: 'tufte-places-picker-current' },
					current.map( function ( place ) {
						var name = placeName( place );
						return el(
							'li',
							{ key: place.id },
							el( 'span', null, name ),
							' ',
							el(
								Button,
								{
									variant: 'link',
									isDestructive: true,
									disabled: busy,
									label: sprintf( __( 'Remove %s', 'tufte-places' ), name ),
									onClick: function () {
										remove( place );
									},
								},
								__( 'Remove', 'tufte-places' )
							)
						);
					} )
				),
			el(
				'form',
				{ onSubmit: searchLocal, className: 'tufte-places-picker-form' },
				el( TextControl, {
					__nextHasNoMarginBottom: true,
					__next40pxDefaultSize: true,
					type: 'search',
					label: __( 'Find a place', 'tufte-places' ),
					help: ids.length > 1
						? sprintf( _n( 'Adds to the %d photo in this gallery.', 'Adds to all %d photos in this gallery.', ids.length, 'tufte-places' ), ids.length )
						: undefined,
					value: query,
					onChange: function ( value ) {
						queryState[ 1 ]( value );
					},
				} ),
				el( Button, { variant: 'secondary', type: 'submit', disabled: busy }, __( 'Search', 'tufte-places' ) )
			),
			el( 'p', { className: 'tufte-places-picker-status', 'aria-live': 'polite' }, statusState[ 0 ] ),
			local !== null &&
				local.length > 0 &&
				el(
					'div',
					null,
					el( 'p', { className: 'tufte-places-picker-heading' }, __( 'Your places', 'tufte-places' ) ),
					el(
						'ul',
						null,
						local.map( function ( place ) {
							return resultButton( 'local-' + place.id, placeName( place ), '', function () {
								pick( { place: place.id } );
							} );
						} )
					)
				),
			local !== null &&
				el(
					Button,
					{
						variant: 'secondary',
						className: 'tufte-places-picker-osm',
						disabled: busy,
						onClick: function () {
							searchOpenStreetMap();
						},
					},
					sprintf( __( 'Search OpenStreetMap for “%s”', 'tufte-places' ), query.trim() )
				),
			osm !== null &&
				osm.length > 0 &&
				el(
					'div',
					null,
					el(
						'ul',
						null,
						osm.map( function ( result, index ) {
							return resultButton( 'osm-' + index, result.name, result.address, function () {
								pick( { result: result } );
							} );
						} )
					),
					el(
						'p',
						{ className: 'tufte-places-picker-credit' },
						__( 'Results from', 'tufte-places' ) + ' ',
						el(
							'a',
							{ href: 'https://www.openstreetmap.org/copyright', target: '_blank', rel: 'noopener' },
							'© OpenStreetMap contributors'
						),
						'.'
					)
				)
		);
	}

	addFilter(
		'blocks.registerBlockType',
		'tufte-places/attributes',
		function ( settings, name ) {
			if ( MAP_BLOCKS.indexOf( name ) === -1 ) {
				return settings;
			}
			settings.attributes = Object.assign( {}, settings.attributes, {
				tufteHideFromMap: { type: 'boolean', default: false },
			} );
			return settings;
		}
	);

	var withPlaceControls = createHigherOrderComponent( function ( BlockEdit ) {
		return function ( props ) {
			var isMapBlock = MAP_BLOCKS.indexOf( props.name ) !== -1;
			var isImage = props.name === 'core/image';
			var attachmentId = isImage ? props.attributes.id : 0;
			var handled = useRef( 0 );
			var isGallery = props.name === 'core/gallery';

			// Photo IDs in a gallery, as a string so the selection stays stable.
			var galleryKey = useSelect(
				function ( select ) {
					if ( ! isGallery ) {
						return '';
					}
					return select( 'core/block-editor' )
						.getBlocks( props.clientId )
						.map( function ( block ) {
							return block.name === 'core/image' && block.attributes.id ? block.attributes.id : 0;
						} )
						.filter( Boolean )
						.join( ',' );
				},
				[ isGallery, props.clientId ]
			);

			var lookup = useSelect(
				function ( select ) {
					if ( ! attachmentId ) {
						return null;
					}
					var core = select( 'core' );
					var editArgs = [ attachmentId, { context: 'edit' } ];
					return {
						edit: core.getMedia( editArgs[ 0 ], editArgs[ 1 ] ),
						editDone: core.hasFinishedResolution( 'getMedia', editArgs ),
						view: core.getMedia( attachmentId, { context: 'view' } ),
					};
				},
				[ attachmentId ]
			);

			var library = libraryCaption( lookup );
			var blockCaption = isImage ? normalize( props.attributes.caption ) : '';

			useEffect(
				function () {
					if ( ! attachmentId || ! library || handled.current === attachmentId ) {
						return;
					}
					handled.current = attachmentId;
					if ( blockCaption && blockCaption === library ) {
						props.setAttributes( { caption: '' } );
					}
				},
				[ attachmentId, library, blockCaption ]
			);

			if ( ! isMapBlock ) {
				return el( BlockEdit, props );
			}

			var showLibraryCaption = isImage && attachmentId && library && ! blockCaption;
			var photoIds = isImage
				? ( attachmentId ? [ attachmentId ] : EMPTY )
				: galleryKey
				? galleryKey.split( ',' ).map( Number )
				: EMPTY;

			var children = [
				el( BlockEdit, Object.assign( { key: 'edit' }, props ) ),
				el(
					InspectorControls,
					{ key: 'place' },
					el(
						PanelBody,
						{ title: __( 'Place', 'tufte-places' ), initialOpen: true },
						showLibraryCaption &&
							el(
								'p',
								{ className: 'tufte-places-library-caption' },
								__( 'Library caption:', 'tufte-places' ) + ' ' + library
							),
						el( PlacePicker, { ids: photoIds } ),
						el( ToggleControl, {
							__nextHasNoMarginBottom: true,
							label: __( 'Keep off the map', 'tufte-places' ),
							help: __( 'Still shows its place on the page.', 'tufte-places' ),
							checked: !! props.attributes.tufteHideFromMap,
							onChange: function ( value ) {
								props.setAttributes( { tufteHideFromMap: !! value } );
							},
						} )
					)
				),
			];

			return el( wp.element.Fragment, null, children );
		};
	}, 'withPlaceControls' );

	addFilter( 'editor.BlockEdit', 'tufte-places/place-controls', withPlaceControls );
}() );
