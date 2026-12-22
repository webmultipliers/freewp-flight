/**
 * The Zones screen and the first run. The panes take the room the window has
 * left, so the page itself doesn't scroll. The zone form shows only the
 * fields the chosen place uses; without this script every field shows, and
 * what the place doesn't use is ignored.
 *
 * Plain JavaScript: no build step.
 */
( function () {
	const panes = document.querySelector( '.flight-panes' );
	// Below the panes: WordPress's own footer.
	const FOOTER = 75;

	function fit() {
		const top = panes.getBoundingClientRect().top + window.scrollY;
		panes.style.height = `${ Math.max( 352, window.innerHeight - top - FOOTER ) }px`;
	}

	if ( panes ) {
		fit();
		// In a long list, the chosen zone is in sight.
		const chosen = panes.querySelector( '.flight-panes__list a[aria-current]' );
		if ( chosen ) {
			chosen.scrollIntoView( { block: 'nearest' } );
		}
		window.addEventListener( 'resize', fit );
		// WordPress moves its notices above the panes once the page is ready.
		window.addEventListener( 'load', fit );
	}

	const where = document.getElementById( 'flight-zone-where' );
	const rule = document.getElementById( 'flight-zone-rule' );
	if ( ! where || ! rule ) {
		return;
	}
	const form = where.form;

	function update() {
		form.querySelectorAll( '[data-flight-for]' ).forEach( ( field ) => {
			field.hidden = ! field.dataset.flightFor.split( ' ' ).includes( where.value );
		} );
		form.querySelectorAll( '[data-flight-rule]' ).forEach( ( field ) => {
			field.hidden = '' === rule.value;
		} );
	}

	where.addEventListener( 'change', update );
	rule.addEventListener( 'change', update );
	update();
} )();
