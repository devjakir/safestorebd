/**
 * Checkout: when "Place order" is pressed without the terms box ticked, show
 * the message next to the box and bring it into view (inc/checkout-terms.php).
 *
 * If only the box is missing, the submit stops here. If fields are missing
 * too, WooCommerce answers as before (its list goes to the top of the page)
 * and the hint is waiting at the box. The server still checks the box.
 */
( function ( $ ) {
	'use strict';

	if ( ! $ || ! window.sftTerms ) {
		return;
	}

	var ID = 'sft-terms-hint';
	var wanted = false; // the hint should be on screen until the box is ticked

	function box() {
		return $( 'form.checkout input[name="terms"]' ).filter( ':visible' ).first();
	}

	function clear() {
		wanted = false;
		$( '#' + ID ).remove();
		$( 'form.checkout input[name="terms"]' )
			.removeAttr( 'aria-describedby aria-invalid' )
			.closest( '.form-row' )
			.removeClass( 'sft-terms-missing' );
	}

	function show( $box ) {
		var $row = $box.closest( '.form-row' );
		wanted = true;
		$row.addClass( 'sft-terms-missing' );
		$box.attr( { 'aria-invalid': 'true', 'aria-describedby': ID } );
		if ( ! $( '#' + ID ).length ) {
			$( '<p>', { id: ID, 'class': 'sft-terms-hint', role: 'alert', text: window.sftTerms.message } ).insertAfter( $row );
		}
	}

	function fieldsMissing() {
		return $( 'form.checkout .validate-required' ).find( 'input, select, textarea' ).filter( function () {
			return this.name !== 'terms' && this.type !== 'hidden' && this.type !== 'checkbox' && this.type !== 'radio' &&
				! $( this ).hasClass( 'select2-search__field' ) && $.trim( $( this ).val() || '' ) === '';
		} ).length > 0;
	}

	$( function () {
		$( 'form.checkout' ).on( 'checkout_place_order', function () {
			var $box = box();
			if ( ! $box.length || $box.prop( 'checked' ) ) {
				return;
			}
			show( $box );
			if ( fieldsMissing() ) {
				return;
			}
			$( '.woocommerce-NoticeGroup-checkout' ).remove(); // an answer to an earlier try
			$box.closest( '.form-row' )[ 0 ].scrollIntoView( { block: 'center' } );
			$box[ 0 ].focus( { preventScroll: true } );
			return false;
		} );

		$( document.body )
			.on( 'change', 'form.checkout input[name="terms"]', function () {
				if ( this.checked ) {
					clear();
				}
			} )
			// WooCommerce replaces the payment box, and the hint with it, on every total refresh.
			.on( 'updated_checkout', function () {
				var $box = box();
				if ( wanted && $box.length && ! $box.prop( 'checked' ) ) {
					show( $box );
				}
			} );
	} );
} )( window.jQuery );
