/**
 * Dynamic Maintenance Mode: countdown and signup form on the maintenance page.
 */
( function () {
	'use strict';

	var cfg = window.dmmrdMaintenance || {};
	var i18n = cfg.i18n || {};
	// Difference between the server clock and this browser's clock, so a wrong local clock does not skew the countdown.
	var skew = cfg.now ? cfg.now * 1000 - Date.now() : 0;

	function pad( n ) {
		return ( n < 10 ? '0' : '' ) + n;
	}

	function initCountdown( el ) {
		var target = parseInt( el.getAttribute( 'data-target' ), 10 ) * 1000;
		if ( ! target ) {
			return;
		}

		var reload = el.getAttribute( 'data-reload' ) === '1';
		var units = {};
		var nodes = el.querySelectorAll( '[data-unit]' );
		for ( var i = 0; i < nodes.length; i++ ) {
			units[ nodes[ i ].getAttribute( 'data-unit' ) ] = nodes[ i ];
		}

		var timer;
		function tick() {
			var left = Math.max( 0, Math.floor( ( target - ( Date.now() + skew ) ) / 1000 ) );
			units.d.textContent = Math.floor( left / 86400 );
			units.h.textContent = pad( Math.floor( ( left % 86400 ) / 3600 ) );
			units.m.textContent = pad( Math.floor( ( left % 3600 ) / 60 ) );
			units.s.textContent = pad( left % 60 );

			if ( left <= 0 ) {
				clearInterval( timer );
				if ( reload ) {
					// Spread reloads out so every open tab does not hit the server in the same second.
					setTimeout( function () {
						window.location.reload();
					}, 3000 + Math.random() * 7000 );
				}
			}
		}

		el.classList.add( 'is-ready' );
		tick();
		timer = setInterval( tick, 1000 );
	}

	function initSignup( form ) {
		if ( ! window.fetch || ! window.FormData || ! cfg.ajaxUrl ) {
			return; // The form still works as a normal post.
		}

		var msg = form.querySelector( '.dmmrd-signup-msg' );
		var button = form.querySelector( 'button[type="submit"]' );

		function show( text, ok ) {
			msg.textContent = text;
			msg.className = 'dmmrd-signup-msg ' + ( ok ? 'is-success' : 'is-error' );
		}

		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			button.disabled = true;

			fetch( cfg.ajaxUrl, {
				method: 'POST',
				body: new FormData( form ),
				credentials: 'same-origin',
			} )
				.then( function ( response ) {
					return response.json();
				} )
				.then( function ( result ) {
					var text = result && result.data && result.data.message ? result.data.message : i18n.error;
					show( text, !! ( result && result.success ) );
					if ( result && result.success ) {
						form.classList.add( 'is-done' );
					}
				} )
				.catch( function () {
					show( i18n.error, false );
				} )
				.then( function () {
					button.disabled = false;
				} );
		} );
	}

	var countdowns = document.querySelectorAll( '.dmmrd-countdown' );
	for ( var c = 0; c < countdowns.length; c++ ) {
		initCountdown( countdowns[ c ] );
	}

	var forms = document.querySelectorAll( '.dmmrd-signup' );
	for ( var f = 0; f < forms.length; f++ ) {
		initSignup( forms[ f ] );
	}
} )();
