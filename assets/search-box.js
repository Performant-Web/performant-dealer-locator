/**
 * The search box (SPEC F15): sends the query in the address's fragment, which the browser never sends
 * to a server, so no log sees what was typed. The locator's script reads it on the other page.
 */
document.querySelectorAll( 'form.perfdealer-search-box' ).forEach( ( form ) => {
	form.addEventListener( 'submit', ( event ) => {
		event.preventDefault();
		const query = form.elements.perfdealer_q.value.trim();
		const target = new URL( form.action );
		const hash = query
			? '#perfdealer_q=' + encodeURIComponent( query )
			: '';
		const here = window.location;
		if (
			target.origin + target.pathname + target.search ===
			here.origin + here.pathname + here.search
		) {
			// The locator is on this page: hand it the query without a reload.
			if ( query ) {
				here.hash = hash;
				window.dispatchEvent(
					new window.HashChangeEvent( 'hashchange' )
				);
			}
			return;
		}
		target.hash = '';
		here.assign( target.href + hash );
	} );
} );
