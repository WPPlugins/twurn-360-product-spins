/* Twurn: the "360° spin" box on the product edit screen. */
( function () {
	'use strict';

	var box = document.getElementById( 'twurn-box' );
	if ( ! box || ! window.twurnAdmin ) return;
	var cfg = window.twurnAdmin;
	var t = cfg.i18n;
	var state = JSON.parse( box.getAttribute( 'data-state' ) );
	var picking = false; // showing the picker while a spin exists ("Make a new spin")
	var pick = { front: null, back: null };
	var pollTimer = null;
	var message = state.error ? { kind: 'error', text: state.error } : null;

	if ( state.images.length ) pick.front = state.images[ 0 ].id;
	if ( state.images.length > 1 ) pick.back = state.images[ 1 ].id;

	function el( tag, attrs, kids ) {
		var e = document.createElement( tag );
		Object.keys( attrs || {} ).forEach( function ( k ) {
			if ( k === 'text' ) e.textContent = attrs[ k ];
			else if ( k === 'class' ) e.className = attrs[ k ];
			else e.setAttribute( k, attrs[ k ] );
		} );
		( kids || [] ).forEach( function ( c ) { if ( c ) e.appendChild( typeof c === 'string' ? document.createTextNode( c ) : c ); } );
		return e;
	}

	function post( action, extra ) {
		var body = new URLSearchParams( Object.assign( { action: 'twurn_' + action, nonce: cfg.nonce, product: state.productId }, extra || {} ) );
		return fetch( cfg.ajaxUrl, { method: 'POST', credentials: 'same-origin', body: body } )
			.then( function ( r ) { return r.json().catch( function () { return { success: false, data: { message: t.error } }; } ); } )
			.then( function ( res ) {
				if ( res && res.data && 'spin' in res.data ) {
					state.spin = res.data.spin;
					state.previous = res.data.previous;
					state.live = res.data.live;
				}
				if ( ! res || ! res.success ) {
					var err = new Error( ( res && res.data && res.data.message ) || t.error );
					err.buyUrl = res && res.data && res.data.buyUrl;
					throw err;
				}
				return res.data;
			} );
	}

	function notice() {
		if ( ! message ) return null;
		var p = el( 'p', {}, [ message.text ] );
		if ( message.buyUrl ) {
			p.appendChild( document.createTextNode( ' ' ) );
			p.appendChild( el( 'a', { href: message.buyUrl, target: '_blank', rel: 'noopener', text: 'Buy spins' } ) );
		}
		return el( 'div', { class: 'notice inline notice-' + message.kind + ' twurn-notice' }, [ p ] );
	}

	function picker() {
		if ( ! state.saved || ! state.images.length ) {
			return document.getElementById( 'twurn-tpl-noimages' ).content.cloneNode( true );
		}
		var frag = document.getElementById( 'twurn-tpl-make' ).content.cloneNode( true );
		frag.querySelectorAll( '.twurn-thumbs' ).forEach( function ( wrap ) {
			var side = wrap.getAttribute( 'data-side' );
			state.images.forEach( function ( img ) {
				var b = el( 'button', { type: 'button', class: 'twurn-thumb' + ( pick[ side ] === img.id ? ' is-picked' : '' ), 'aria-pressed': String( pick[ side ] === img.id ) }, [ el( 'img', { src: img.url, alt: '' } ) ] );
				b.addEventListener( 'click', function () { pick[ side ] = img.id; render(); } );
				wrap.appendChild( b );
			} );
		} );
		var make = frag.querySelector( '.twurn-make' );
		make.disabled = ! pick.front || ! pick.back || pick.front === pick.back;
		make.addEventListener( 'click', function () {
			if ( state.spin && state.spin.status === 'done' && ! window.confirm( t.confirmRemake ) ) return;
			make.disabled = true;
			make.textContent = t.uploading;
			message = null;
			post( 'make', { front: pick.front, back: pick.back } )
				.then( function () { picking = false; render(); poll(); } )
				.catch( function ( e ) { message = { kind: 'error', text: e.message, buyUrl: e.buyUrl }; render(); } );
		} );
		if ( state.spin && state.spin.status === 'done' ) {
			var cancel = el( 'button', { type: 'button', class: 'button-link', text: 'Cancel' } );
			cancel.addEventListener( 'click', function () { picking = false; render(); } );
			frag.querySelector( '.twurn-actions' ).appendChild( cancel );
		}
		return frag;
	}

	function working() {
		var kids = [ el( 'span', { class: 'spinner is-active' } ), el( 'strong', { text: t.making } ) ];
		var wrap = el( 'div', { class: 'twurn-working' }, kids );
		if ( state.previous ) {
			wrap.appendChild( el( 'p', { class: 'description', text: state.previous.published ? 'Your current spin stays on the product page until the new one is ready.' : 'Your current spin is kept until the new one is ready.' } ) );
		}
		return wrap;
	}

	function failed() {
		var retry = el( 'button', { type: 'button', class: 'button', text: 'Try again' } );
		retry.addEventListener( 'click', function () {
			post( 'dismiss' ).then( render ).catch( function ( e ) { message = { kind: 'error', text: e.message }; render(); } );
		} );
		return el( 'div', { class: 'twurn-failed' }, [
			el( 'p', {}, [ el( 'strong', { text: 'That spin didn’t work, so it wasn’t charged.' } ), ' ', state.spin.error || '' ] ),
			el( 'p', { class: 'description', text: 'Photos taken from the same distance and height, on a plain background, work best.' } ),
			el( 'p', {}, [ retry ] ),
		] );
	}

	function done() {
		var s = state.spin;
		var view = el( 'div', { class: 'twurn-preview' } );
		var spin = el( 'twurn-spin', { spin: s.id, alt: 'Spin preview', ratio: String( s.width && s.height ? s.width / s.height : 0.75 ), api: cfg.api } );
		view.appendChild( spin );

		var pub = el( 'button', { type: 'button', class: 'button ' + ( s.published ? '' : 'button-primary' ), text: s.published ? 'Unpublish' : 'Publish' } );
		pub.addEventListener( 'click', function () {
			pub.disabled = true;
			post( 'publish', { publish: s.published ? '0' : '1' } )
				.then( function () { message = { kind: 'success', text: state.spin.published ? 'Published. The spin is now on your product page.' : 'Unpublished. The spin is off your product page.' }; render(); } )
				.catch( function ( e ) { message = { kind: 'error', text: e.message }; render(); } );
		} );
		var remake = el( 'button', { type: 'button', class: 'button', text: 'Make a new spin' } );
		remake.addEventListener( 'click', function () { picking = true; message = null; render(); } );
		var del = el( 'button', { type: 'button', class: 'button-link button-link-delete', text: 'Delete spin' } );
		del.addEventListener( 'click', function () {
			if ( ! window.confirm( t.confirmDelete ) ) return;
			post( 'delete' ).then( function () { message = { kind: 'success', text: 'Spin deleted.' }; render(); } )
				.catch( function ( e ) { message = { kind: 'error', text: e.message }; render(); } );
		} );

		var status = el( 'p', { class: 'twurn-status' }, [
			el( 'span', { class: 'twurn-dot ' + ( s.published ? 'is-on' : '' ) } ),
			s.published ? 'Published: showing on your product page. ' : 'Ready. Not on your product page yet. ',
		] );
		if ( s.published && state.viewUrl ) status.appendChild( el( 'a', { href: state.viewUrl, target: '_blank', rel: 'noopener', text: 'View product' } ) );

		var side = el( 'div', { class: 'twurn-side' }, [
			status,
			s.warning ? el( 'div', { class: 'notice inline notice-warning' }, [ el( 'p', { text: s.warning } ) ] ) : null,
			el( 'p', { class: 'twurn-buttons' }, [ pub, ' ', remake ] ),
			el( 'p', {}, [ del ] ),
			el( 'p', { class: 'description', text: 'Drag the preview to turn it. ' + cfg.where + ' (Change this in WooCommerce → Twurn spins.)' } ),
		] );
		return el( 'div', { class: 'twurn-done' }, [ view, side ] );
	}

	function render() {
		box.innerHTML = '';
		var n = notice();
		if ( n ) box.appendChild( n );
		var s = state.spin;
		if ( picking || ! s ) box.appendChild( picker() );
		else if ( s.status === 'working' ) box.appendChild( working() );
		else if ( s.status === 'failed' ) box.appendChild( failed() );
		else box.appendChild( done() );
	}

	function poll() {
		clearTimeout( pollTimer );
		if ( ! state.spin || state.spin.status !== 'working' ) return;
		pollTimer = setTimeout( function () {
			post( 'status' )
				.then( function () {
					if ( state.spin && state.spin.status === 'done' ) message = { kind: 'success', text: state.spin.published ? 'Your new spin is ready and on your product page.' : 'Your spin is ready. Check the preview, then press Publish.' };
					render();
					poll();
				} )
				.catch( function () { poll(); } );
		}, 5000 );
	}

	render();
	poll();
} )();
