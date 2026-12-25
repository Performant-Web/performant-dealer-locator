( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var domain = 'performant-dealer-locator';

	wp.blocks.registerBlockType( 'performant/dealer-search', {
		edit: function ( props ) {
			var attrs = props.attributes;
			var C = wp.components;
			var pages = wp.data.useSelect( function ( select ) {
				return select( 'core' ).getEntityRecords( 'postType', 'page', {
					per_page: 100,
					status: 'publish',
				} );
			}, [] );
			var options = [ { label: __( '— Choose a page —', domain ), value: '' } ].concat(
				( pages || [] ).map( function ( p ) {
					return {
						label: ( p.title && p.title.rendered ) || '#' + p.id,
						value: String( p.id ),
					};
				} )
			);

			return el(
				'div',
				wp.blockEditor.useBlockProps(),
				el(
					wp.blockEditor.InspectorControls,
					null,
					el(
						C.PanelBody,
						{ title: __( 'Search box', domain ) },
						el( C.SelectControl, {
							label: __( 'Locator page', domain ),
							value: attrs.page ? String( attrs.page ) : '',
							options: options,
							onChange: function ( v ) {
								props.setAttributes( { page: v ? Number( v ) : undefined } );
							},
						} ),
						el( C.TextControl, {
							label: __( 'Label', domain ),
							value: attrs.label || '',
							placeholder: __( 'Find a dealer', domain ),
							maxLength: 100,
							onChange: function ( v ) {
								props.setAttributes( { label: v || undefined } );
							},
						} ),
						el( C.TextControl, {
							label: __( 'Button text', domain ),
							value: attrs.button || '',
							placeholder: __( 'Search', domain ),
							maxLength: 100,
							onChange: function ( v ) {
								props.setAttributes( { button: v || undefined } );
							},
						} )
					)
				),
				attrs.page
					? el( wp.serverSideRender, {
							block: 'performant/dealer-search',
							attributes: attrs,
					  } )
					: el( C.Placeholder, {
							icon: 'search',
							label: __( 'Dealer Search Box', domain ),
							instructions: __( 'Choose the page that has the locator', domain ),
					  } )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
