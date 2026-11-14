/* Twurn 360° spins on product pages: keeps the spin and WooCommerce's gallery out of each other's way. */
( function () {
	'use strict';

	function stop( e ) { e.stopPropagation(); }

	function setup() {
		// "Below the product images": move the spin under the gallery.
		document.querySelectorAll( '.twurn-below' ).forEach( function ( el ) {
			var gallery = el.parentNode && el.parentNode.querySelector( '.woocommerce-product-gallery' );
			if ( gallery && ! gallery.contains( el ) ) gallery.appendChild( el );
		} );

		document.querySelectorAll( '.twurn-slide' ).forEach( function ( slide ) {
			var spin = slide.querySelector( 'twurn-spin' );
			var gallery = slide.closest( '.woocommerce-product-gallery' );
			if ( spin ) {
				// Dragging the spin turns the product; it shouldn't also swipe the gallery.
				[ 'touchstart', 'touchmove', 'touchend', 'mousedown', 'pointerdown', 'MSPointerDown' ].forEach( function ( type ) {
					spin.addEventListener( type, stop, { passive: true } );
				} );
				// If the spin can't load, take its slide out so the gallery shows the photos.
				spin.addEventListener( 'twurn-error', function () {
					slide.parentNode && slide.parentNode.removeChild( slide );
					var thumb = gallery && gallery.querySelector( '.flex-control-thumbs li.twurn-thumb' );
					if ( thumb ) thumb.parentNode.removeChild( thumb );
					if ( window.jQuery && gallery ) window.jQuery( window ).trigger( 'resize' );
				} );
			}
			if ( ! gallery ) return;
			var poster = slide.getAttribute( 'data-thumb' );
			// Mark the spin's thumbnail, and hide the lightbox button while the spin is showing.
			// Only touch classes when they actually change: setting a class counts as a change even
			// when it's already there, and would wake this observer again.
			var update = function () {
				var onSpin = slide.classList.contains( 'flex-active-slide' ) || ( ! gallery.querySelector( '.flex-viewport' ) && slide === gallery.querySelector( '.woocommerce-product-gallery__image' ) );
				if ( gallery.classList.contains( 'twurn-on-spin' ) !== onSpin ) gallery.classList.toggle( 'twurn-on-spin', onSpin );
				gallery.querySelectorAll( '.flex-control-thumbs li' ).forEach( function ( li ) {
					var img = li.querySelector( 'img' );
					if ( img && img.getAttribute( 'src' ) === poster && ! li.classList.contains( 'twurn-thumb' ) ) li.classList.add( 'twurn-thumb' );
				} );
			};
			// Watch only the slide's own class (which slide is showing) and the gallery's children
			// (when WooCommerce adds the thumbnails), not every change inside the gallery.
			var observer = new MutationObserver( update );
			observer.observe( slide, { attributes: true, attributeFilter: [ 'class' ] } );
			observer.observe( gallery, { childList: true } );
			update();
		} );
	}

	if ( document.readyState === 'loading' ) document.addEventListener( 'DOMContentLoaded', setup );
	else setup();
} )();
