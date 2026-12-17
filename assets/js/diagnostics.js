/**
 * Copy diagnostics (CORE C8): shows the button and copies the block. Without this script the
 * textarea is still there to select. No dependency; loaded on the plugin's settings screen only.
 */
( function () {
	const button = document.getElementById( 'perfembed-copy-diagnostics' );
	const area = document.getElementById( 'perfembed-diagnostics' );
	if ( ! button || ! area ) {
		return;
	}
	button.hidden = false;

	function copied() {
		button.textContent = button.dataset.copied;
	}

	// Fallback for browsers or contexts without the async clipboard: select the text for the user.
	function select() {
		area.focus();
		area.select();
	}

	button.addEventListener( 'click', function () {
		if ( navigator.clipboard && navigator.clipboard.writeText ) {
			navigator.clipboard.writeText( area.value ).then( copied, select );
		} else {
			select();
		}
	} );
} )();
