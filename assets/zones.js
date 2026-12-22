/**
 * The zone form: shows only the fields the chosen place uses. Without it
 * every field shows, and what the place doesn't use is ignored.
 *
 * Plain JavaScript: no build step.
 */
( function () {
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
