/**
 * Program screen: the Venue and Organizer choices (#47).
 *
 * Shows the fields for a new venue or organizer only while "Add a new" is
 * chosen, and the linked record's details only while it is still the one
 * chosen. Without this script both stay visible, and a note says when to
 * fill in the new fields.
 */
( function () {
	const choices = document.querySelectorAll(
		'.shelter-metabox__link-choice'
	);

	// The block editor saves meta boxes in the background and leaves this
	// screen as it was. After a save that changed the venue or organizer,
	// reload, so the screen shows the record now linked and any notice.
	const data = window.wp && window.wp.data;
	if ( choices.length && data && data.select( 'core/edit-post' ) ) {
		let saving = false;
		data.subscribe( function () {
			const now = data.select( 'core/edit-post' ).isSavingMetaBoxes();
			const changed = Array.prototype.some.call(
				choices,
				function ( select ) {
					return select.value !== select.dataset.shelterSaved;
				}
			);
			if ( saving && ! now && changed ) {
				window.location.reload();
			}
			saving = now;
		} );
	}

	choices.forEach( function ( select ) {
		const fields = document.getElementById( select.dataset.shelterNew );
		const linked = document.querySelector(
			'[data-shelter-linked="' + select.id + '"]'
		);
		const update = function () {
			if ( fields ) {
				fields.hidden = 'new' !== select.value;
				fields
					.querySelectorAll( '.shelter-metabox__new-when' )
					.forEach( function ( note ) {
						note.hidden = true;
					} );
			}
			if ( linked ) {
				linked.hidden = select.value !== select.dataset.shelterSaved;
			}
		};
		select.addEventListener( 'change', update );
		update();
	} );
} )();
