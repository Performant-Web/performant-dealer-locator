( function ( wp ) {
	var el = wp.element.createElement;
	var __ = wp.i18n.__;
	var data = window.perfdealerEditor || { categories: [] };
	var domain = 'performant-dealer-locator';

	wp.blocks.registerBlockType( 'performant/dealer-locator', {
		edit: function ( props ) {
			var attrs = props.attributes;
			var chosen = attrs.categories || [];
			var C = wp.components;

			function toggle( id, on ) {
				var next = chosen.filter( function ( x ) {
					return x !== id;
				} );
				if ( on ) {
					next.push( id );
				}
				props.setAttributes( { categories: next } );
			}

			var radii = [ 10, 25, 50, 100, 250 ].map( function ( r ) {
				return { label: String( r ), value: String( r ) };
			} );
			radii.unshift( { label: __( 'Site default', domain ), value: '' } );

			return el(
				'div',
				wp.blockEditor.useBlockProps(),
				el(
					wp.blockEditor.InspectorControls,
					null,
					el(
						C.PanelBody,
						{ title: __( 'Locator', domain ) },
						el( C.SelectControl, {
							label: __( 'Radius', domain ),
							value: attrs.radius ? String( attrs.radius ) : '',
							options: radii,
							onChange: function ( v ) {
								props.setAttributes( { radius: v ? Number( v ) : undefined } );
							},
						} ),
						el( C.SelectControl, {
							label: __( 'Show the map', domain ),
							value: attrs.showMap || '',
							options: [
								{ label: __( 'Site default', domain ), value: '' },
								{ label: __( 'With a button', domain ), value: 'button' },
								{ label: __( 'With the page', domain ), value: 'page' },
							],
							onChange: function ( v ) {
								props.setAttributes( { showMap: v || undefined } );
							},
						} ),
						el( C.SelectControl, {
							label: __( 'Ticked categories', domain ),
							value: attrs.categoryMatch || '',
							options: [
								{ label: __( 'Site default', domain ), value: '' },
								{ label: __( 'Any', domain ), value: 'any' },
								{ label: __( 'All', domain ), value: 'all' },
							],
							onChange: function ( v ) {
								props.setAttributes( { categoryMatch: v || undefined } );
							},
						} ),
						data.categories.length
							? el(
									C.BaseControl,
									{ label: __( 'Categories', domain ) },
									data.categories.map( function ( c ) {
										return el( C.CheckboxControl, {
											key: c.id,
											label: c.name,
											checked: chosen.indexOf( c.id ) !== -1,
											onChange: function ( on ) {
												toggle( c.id, on );
											},
										} );
									} )
							  )
							: null
					)
				),
				el( wp.serverSideRender, {
					block: 'performant/dealer-locator',
					attributes: attrs,
				} )
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
