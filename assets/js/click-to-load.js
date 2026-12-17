/**
 * Performant Click-to-Load Embeds: turns each placeholder's link into a button that loads the embed.
 *
 * Plain JavaScript, no dependency (SPEC §7 Script). Every string comes from the placeholder's data-
 * attributes, already translated by the server. Without this script the link still works (Must never 4).
 */
( function () {
	'use strict';

	const ALLOW = 'autoplay; encrypted-media; picture-in-picture; fullscreen';

	// Only an https address goes into the iframe: never javascript:, data: or a relative URL.
	function embedUrl( figure ) {
		const src = figure.getAttribute( 'data-perfembed-src' ) || '';
		return /^https:\/\/[^/\s]/i.test( src ) ? src : '';
	}

	function load( figure, button, src ) {
		const iframe = document.createElement( 'iframe' );
		iframe.className = 'perfembed__iframe';
		iframe.src = src;
		iframe.title = figure.getAttribute( 'data-perfembed-title' ) || '';
		iframe.allow = ALLOW;
		iframe.setAttribute( 'allowfullscreen', '' );
		button.replaceWith( iframe );
		figure.classList.add( 'perfembed--loaded' );
		iframe.focus();
	}

	function upgrade( figure ) {
		const link = figure.querySelector( '.perfembed__link' );
		const src = embedUrl( figure );
		if ( ! link || ! src ) {
			return;
		}
		// The button is complete before the link goes, so an error leaves the link in place.
		const button = document.createElement( 'button' );
		button.type = 'button';
		button.className = 'perfembed__button';
		button.setAttribute(
			'aria-label',
			figure.getAttribute( 'data-perfembed-label' ) ||
				link.getAttribute( 'aria-label' ) ||
				''
		);
		button.addEventListener( 'click', function () {
			load( figure, button, src );
		} );
		button.append( ...link.cloneNode( true ).childNodes );
		link.replaceWith( button );
	}

	const figures = document.querySelectorAll(
		'figure.perfembed[data-perfembed-src]'
	);
	figures.forEach( function ( figure ) {
		try {
			upgrade( figure );
		} catch {
			// Leave this placeholder as a link.
		}
	} );
} )();
