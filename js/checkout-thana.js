/**
 * Checkout: rebuild the Thana / Upazila select whenever the District changes.
 *
 * Data comes from inc/checkout-thana.php (window.sftThana). The District field
 * is a selectWoo widget, which fires jQuery "change" only, so the listeners are
 * jQuery ones, delegated from body because WooCommerce can re-render the field.
 */
( function ( $ ) {
	'use strict';

	if ( ! $ || ! window.sftThana ) {
		return;
	}

	var map = window.sftThana.map || {};
	var i18n = window.sftThana.i18n || {};

	function hasSelectWoo( $el ) {
		return !! $.fn.selectWoo && $el.hasClass( 'select2-hidden-accessible' );
	}

	function enhance( $city ) {
		if ( ! $.fn.selectWoo ) {
			return;
		}
		if ( hasSelectWoo( $city ) ) {
			$city.selectWoo( 'destroy' );
		}
		$city.selectWoo( {
			width: '100%',
			placeholder: $city.attr( 'data-placeholder' ) || '',
			// Short lists (most districts) need no search box; Dhaka's does.
			minimumResultsForSearch: 10,
		} );
	}

	function render( keepValue ) {
		var $city = $( '#billing_city' );
		if ( ! $city.length || ! $city.is( 'select' ) ) {
			return;
		}

		var district = $( '#billing_state' ).val() || '';
		var list = map[ district ] || [];
		var current = $city.val() || '';
		var placeholder = list.length ? i18n.choose : i18n.districtFirst;

		$city.empty().append( new Option( placeholder, '' ) );
		for ( var i = 0; i < list.length; i++ ) {
			$city.append( new Option( list[ i ], list[ i ] ) );
		}

		$city
			.val( keepValue && list.indexOf( current ) !== -1 ? current : '' )
			.prop( 'disabled', ! list.length )
			.attr( 'data-placeholder', placeholder )
			// selectWoo reads data-* through jQuery's cache, not the attribute.
			.data( 'placeholder', placeholder );

		// A new district invalidates the old thana; drop any stale state classes.
		$city.closest( '.form-row' ).removeClass( 'woocommerce-validated woocommerce-invalid woocommerce-invalid-required-field' );

		enhance( $city );
		hint();
	}

	/* "Now pick your thana" under the field while a district is set and the thana is not. */
	function hint() {
		var $row = $( '#billing_city' ).closest( '.form-row' );
		var needed = !! $( '#billing_state' ).val() && ! $( '#billing_city' ).val();
		var $hint = $row.find( '.sft-thana-hint' );
		if ( needed && ! $hint.length && i18n.next ) {
			$( '<span class="sft-thana-hint" aria-live="polite"></span>' ).text( i18n.next ).appendTo( $row );
		} else if ( ! needed ) {
			$hint.remove();
		}
	}

	/* "Place order" was refused: WooCommerce scrolls to the notice at the top, which on a
	   phone sits half under the header with the empty field far below. Go to the first field
	   that needs fixing instead, and open the thana list if that is the one. */
	function goToFirstInvalid() {
		var $row = $( 'form.checkout .form-row.woocommerce-invalid:visible' ).first();
		if ( ! $row.length ) {
			return; // Payment or server error: the notice is the right place.
		}
		$( 'html, body' ).stop( true );
		var top = $row.offset().top - Math.max( 120, ( window.innerHeight - $row.outerHeight() ) / 3 );
		window.scrollTo( 0, Math.max( 0, top ) );
		var $city = $row.find( '#billing_city' );
		if ( $city.length && hasSelectWoo( $city ) && ! $city.prop( 'disabled' ) ) {
			$city.selectWoo( 'open' );
		} else {
			$row.find( 'input:visible, select:visible, textarea:visible' ).first().trigger( 'focus' );
		}
	}

	// The "Additional information" card (order notes removed) still prints a
	// styled wrapper holding only hidden order-attribution inputs. CSS hides it
	// via :has(); this covers browsers without :has() support.
	function hideEmptyCards() {
		$( '.woocommerce-checkout .woocommerce-additional-fields' ).each( function () {
			var $card = $( this );
			var visible = $card.find( 'h3, .form-row, label, p, textarea, select, button, input:not([type="hidden"])' ).length;
			if ( ! visible && ! $.trim( $card.text() ) ) {
				$card.hide();
			}
		} );
	}

	$( function () {
		render( true );
		hideEmptyCards();

		var lastDistrict = $( '#billing_state' ).val() || '';

		$( document.body ).on( 'change', '#billing_state', function () {
			var district = $( this ).val() || '';
			if ( district === lastDistrict ) {
				return; // Re-fired change (autofill, other scripts): keep the pick.
			}
			lastDistrict = district;
			render( false );
		} );

		$( document.body ).on( 'change', '#billing_city', hint );

		// After WooCommerce has marked the fields and started its own scroll.
		$( document.body ).on( 'checkout_error', function () {
			setTimeout( goToFirstInvalid, 50 );
		} );

		// WooCommerce swaps the District element when the country refreshes.
		$( document.body ).on( 'country_to_state_changed', function () {
			render( true );
		} );
	} );
} )( window.jQuery );
