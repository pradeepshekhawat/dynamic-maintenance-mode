/**
 * Dynamic Maintenance Mode: settings screen.
 */
( function ( $ ) {
	'use strict';

	var cfg = window.dmmrdAdmin || {};
	var i18n = cfg.i18n || {};

	$( function () {
		var $form = $( '.dmmrd-form' );

		// Unsaved changes: shown in the save bar, and the browser warns before leaving the page.
		var dirty = false;
		var submitting = false;
		function markDirty() {
			if ( dirty ) {
				return;
			}
			dirty = true;
			$( '.dmmrd-dirty' ).text( i18n.unsaved );
		}
		$form.on( 'change input', ':input', markDirty );
		$( document ).on( 'tinymce-editor-init', function ( event, editor ) {
			editor.on( 'change input undo redo', markDirty );
		} );
		$form.on( 'submit', function () {
			submitting = true;
		} );
		$( window ).on( 'beforeunload', function () {
			if ( dirty && ! submitting ) {
				return i18n.unsaved; // Browsers show their own generic message.
			}
		} );

		// Colour pickers.
		$( '.dmmrd-color' ).wpColorPicker( { change: markDirty, clear: markDirty } );

		// Rows that depend on other fields: data-dmmrd-show="key=value|value;key2=value".
		function fieldValue( key ) {
			var $field = $form.find( '[name="dmmrd[' + key + ']"]' );
			if ( ! $field.length ) {
				return null; // Field is on another tab; do not hide anything because of it.
			}
			if ( $field.is( ':radio' ) ) {
				return $field.filter( ':checked' ).val() || '';
			}
			if ( $field.is( ':checkbox' ) ) {
				return $field.is( ':checked' ) ? '1' : '0';
			}
			return String( $field.val() );
		}

		function refresh() {
			$( '[data-dmmrd-show]' ).each( function () {
				var rules = String( $( this ).data( 'dmmrd-show' ) ).split( ';' );
				var visible = rules.every( function ( rule ) {
					var parts = rule.split( '=' );
					var value = fieldValue( parts[ 0 ] );
					return value === null || parts[ 1 ].split( '|' ).indexOf( value ) !== -1;
				} );
				$( this ).toggle( visible );
			} );
		}

		$form.on( 'change input', ':input', refresh );
		refresh();

		// Media library pickers.
		$( '.dmmrd-media' ).each( function () {
			var $wrap = $( this );
			var $url = $wrap.find( '.dmmrd-media-url' );
			var $img = $wrap.find( '.dmmrd-media-preview' );
			var $remove = $wrap.find( '.dmmrd-media-remove' );
			var frame;

			function update( url ) {
				$url.val( url ).trigger( 'change' );
				$img.attr( 'src', url ).prop( 'hidden', ! url );
				$remove.prop( 'hidden', ! url );
			}

			$wrap.find( '.dmmrd-media-select' ).on( 'click', function ( event ) {
				event.preventDefault();
				if ( ! frame ) {
					frame = wp.media( {
						title: i18n.selectImage,
						button: { text: i18n.useImage },
						library: { type: 'image' },
						multiple: false,
					} );
					frame.on( 'select', function () {
						update( frame.state().get( 'selection' ).first().toJSON().url );
					} );
				}
				frame.open();
			} );

			$remove.on( 'click', function ( event ) {
				event.preventDefault();
				update( '' );
			} );

			$url.on( 'change', function () {
				var url = $url.val();
				$img.attr( 'src', url ).prop( 'hidden', ! url );
				$remove.prop( 'hidden', ! url );
			} );
		} );

		// Day presets for the recurring schedule.
		$( '[data-dmmrd-days]' ).on( 'click', function ( event ) {
			event.preventDefault();
			var days = String( $( this ).data( 'dmmrd-days' ) ).split( ',' );
			$( 'input[name="dmmrd[recurring_days][]"]' ).each( function () {
				this.checked = days.indexOf( this.value ) !== -1;
			} );
		} );

		// Add the current IP to the whitelist.
		$( '[data-dmmrd-add-ip]' ).on( 'click', function ( event ) {
			event.preventDefault();
			var ip = String( $( this ).data( 'dmmrd-add-ip' ) );
			var $area = $( '#dmmrd-ip_whitelist' );
			var lines = $area.val().split( /\r?\n/ ).map( function ( line ) {
				return line.trim();
			} ).filter( Boolean );
			var present = lines.some( function ( line ) {
				return line.split( '#' )[ 0 ].trim() === ip;
			} );
			if ( ! present ) {
				lines.push( ip );
			}
			$area.val( lines.join( '\n' ) ).trigger( 'focus' );
		} );

		// Copy to clipboard.
		$( '[data-dmmrd-copy]' ).on( 'click', function ( event ) {
			event.preventDefault();
			var $button = $( this );
			var $input = $( $button.data( 'dmmrd-copy' ) );
			var label = $button.text();
			function done() {
				$button.text( i18n.copied );
				setTimeout( function () {
					$button.text( label );
				}, 1500 );
			}
			if ( navigator.clipboard && window.isSecureContext ) {
				navigator.clipboard.writeText( $input.val() ).then( done );
			} else {
				$input.trigger( 'select' );
				document.execCommand( 'copy' );
				done();
			}
		} );

		// Live value next to range inputs.
		$( '.dmmrd-range' ).on( 'input', function () {
			$( this ).siblings( '.dmmrd-range-value' ).text( this.value + '%' );
		} );

		// Preview unsaved changes in a new tab: post the same form to the preview handler.
		$( '.dmmrd-preview-btn' ).on( 'click', function ( event ) {
			event.preventDefault();
			var form = $( this ).closest( 'form' )[ 0 ];
			var $action = $( form ).find( 'input[name="action"]' );
			if ( window.tinymce ) {
				window.tinymce.triggerSave();
			}
			$action.val( 'dmmrd_preview' );
			form.target = 'dmmrd_preview';
			// form.submit() skips the submit event, so the unsaved-changes state is kept for the real save.
			form.submit();
			$action.val( 'dmmrd_save_settings' );
			form.removeAttribute( 'target' );
		} );

		// Confirmation for destructive links and forms.
		$( 'a[data-dmmrd-confirm]' ).on( 'click', function ( event ) {
			if ( ! window.confirm( $( this ).data( 'dmmrd-confirm' ) ) ) {
				event.preventDefault();
			}
		} );
		$( 'form[data-dmmrd-confirm]' ).on( 'submit', function ( event ) {
			if ( ! window.confirm( $( this ).data( 'dmmrd-confirm' ) ) ) {
				event.preventDefault();
			}
		} );
	} );
} )( jQuery );
