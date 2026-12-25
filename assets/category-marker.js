/* The dealer-category screens: "Choose image" for the marker image, with WordPress's own media dialog (SPEC F13). Vanilla JS, no build. */
( function () {
	const choose = document.getElementById( 'perfdealer-icon-choose' );
	const remove = document.getElementById( 'perfdealer-icon-remove' );
	const input = document.getElementById( 'perfdealer_icon' );
	const preview = document.getElementById( 'perfdealer-icon-preview' );
	if ( ! choose || ! remove || ! input || ! preview || ! window.wp || ! window.wp.media ) {
		return;
	}
	let frame = null;
	choose.addEventListener( 'click', function () {
		if ( ! frame ) {
			frame = window.wp.media( {
				library: { type: 'image' },
				multiple: false,
			} );
			frame.on( 'select', function () {
				const item = frame.state().get( 'selection' ).first().toJSON();
				const size = item.sizes && item.sizes.thumbnail ? item.sizes.thumbnail : item;
				const img = document.createElement( 'img' );
				img.src = size.url;
				img.alt = item.alt || '';
				img.style.height = '32px';
				img.style.width = 'auto';
				preview.replaceChildren( img );
				input.value = item.id;
				remove.hidden = false;
			} );
		}
		frame.open();
	} );
	remove.addEventListener( 'click', function () {
		input.value = '';
		preview.replaceChildren();
		remove.hidden = true;
	} );
	// After "Add New Category" (an AJAX form), clear the image for the next one.
	if ( window.jQuery ) {
		window.jQuery( document ).ajaxSuccess( function ( event, xhr, settings ) {
			if ( settings && typeof settings.data === 'string' && settings.data.indexOf( 'action=add-tag' ) !== -1 ) {
				remove.click();
			}
		} );
	}
} )();
