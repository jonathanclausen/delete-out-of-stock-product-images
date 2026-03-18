/* global dospiData, jQuery */
( function ( $ ) {
	'use strict';

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	function showNotice( type, message ) {
		var $notice = $(
			'<div class="notice notice-' + type + ' is-dismissible dospi-js-notice">' +
				'<p>' + message + '</p>' +
				'<button type="button" class="notice-dismiss"><span class="screen-reader-text">Dismiss</span></button>' +
			'</div>'
		);

		$( '.dospi-wrap h1.wp-heading-inline' ).after( $notice );

		// Wire up WP's dismiss button behaviour.
		$notice.find( '.notice-dismiss' ).on( 'click', function () {
			$notice.fadeOut( 200, function () { $( this ).remove(); } );
		} );

		// Auto-dismiss after 6 s.
		setTimeout( function () {
			$notice.fadeOut( 400, function () { $( this ).remove(); } );
		}, 6000 );
	}

	function removeRow( productId, callback ) {
		var $row = $( '#dospi-row-' + productId );
		$row.addClass( 'is-removing' );
		setTimeout( function () {
			$row.remove();
			if ( typeof callback === 'function' ) {
				callback();
			}
		}, 320 );
	}

	function checkIfTableEmpty() {
		if ( $( '#dospi-pending-table tbody tr' ).length === 0 ) {
			// All rows gone — soft-reload to show the empty state.
			setTimeout( function () {
				window.location.reload();
			}, 600 );
		}
	}

	// -------------------------------------------------------------------------
	// Single-product delete
	// -------------------------------------------------------------------------

	$( document ).on( 'click', '.dospi-delete-btn', function () {
		var $btn       = $( this );
		var productId  = $btn.data( 'product-id' );
		var productName = $btn.data( 'product-name' );

		if ( ! window.confirm( dospiData.confirmOne.replace( '%s', productName ) ) ) {
			return;
		}

		$btn.addClass( 'is-loading' ).text( dospiData.deleting );

		$.post( dospiData.ajaxUrl, {
			action:     'dospi_delete_product_images',
			nonce:      dospiData.nonce,
			product_id: productId,
		} )
		.done( function ( response ) {
			if ( response.success ) {
				removeRow( productId, function () {
					showNotice( 'success', response.data.message );
					checkIfTableEmpty();
				} );
			} else {
				$btn.removeClass( 'is-loading' ).text( dospiData.deleteBtn );
				showNotice( 'error', response.data.message || 'An error occurred.' );
			}
		} )
		.fail( function () {
			$btn.removeClass( 'is-loading' ).text( dospiData.deleteBtn );
			showNotice( 'error', 'Request failed. Please try again.' );
		} );
	} );

	// -------------------------------------------------------------------------
	// Select-all checkbox
	// -------------------------------------------------------------------------

	$( '#dospi-select-all' ).on( 'change', function () {
		$( '.dospi-product-checkbox' ).prop( 'checked', $( this ).is( ':checked' ) );
	} );

	// Keep select-all in sync when individual boxes change.
	$( document ).on( 'change', '.dospi-product-checkbox', function () {
		var total   = $( '.dospi-product-checkbox' ).length;
		var checked = $( '.dospi-product-checkbox:checked' ).length;
		$( '#dospi-select-all' ).prop( 'checked', total > 0 && total === checked );
	} );

	// -------------------------------------------------------------------------
	// Bulk helpers
	// -------------------------------------------------------------------------

	function runBulkDelete( $btn, productIds ) {
		if ( ! window.confirm( dospiData.confirmBulk ) ) {
			return;
		}

		var originalText = $btn.text();
		$btn.prop( 'disabled', true ).text( dospiData.deleting );

		$.post( dospiData.ajaxUrl, {
			action:      'dospi_bulk_delete',
			nonce:       dospiData.nonce,
			product_ids: productIds,
		} )
		.done( function ( response ) {
			if ( response.success ) {
				var removed = 0;

				$.each( productIds, function ( i, pid ) {
					removeRow( parseInt( pid, 10 ), function () {
						removed++;
						if ( removed === productIds.length ) {
							showNotice( 'success', response.data.message );
							checkIfTableEmpty();
						}
					} );
				} );

				$btn.prop( 'disabled', false ).text( originalText );
			} else {
				$btn.prop( 'disabled', false ).text( originalText );
				showNotice( 'error', response.data.message || 'An error occurred.' );
			}
		} )
		.fail( function () {
			$btn.prop( 'disabled', false ).text( originalText );
			showNotice( 'error', 'Request failed. Please try again.' );
		} );
	}

	// -------------------------------------------------------------------------
	// "Delete Selected" — operates on checked rows on the current page only
	// -------------------------------------------------------------------------

	$( '#dospi-bulk-delete-page' ).on( 'click', function () {
		var productIds = [];

		$( '.dospi-product-checkbox:checked' ).each( function () {
			productIds.push( $( this ).val() );
		} );

		if ( productIds.length === 0 ) {
			showNotice( 'error', 'No products selected. Check the boxes next to the products you want to delete.' );
			return;
		}

		runBulkDelete( $( this ), productIds );
	} );

	// -------------------------------------------------------------------------
	// "Delete All Eligible" — operates on ALL eligible products (all pages)
	// -------------------------------------------------------------------------

	$( '#dospi-bulk-delete' ).on( 'click', function () {
		var allIds = $( this ).data( 'ids' );

		if ( ! allIds ) {
			showNotice( 'error', 'No eligible products found.' );
			return;
		}

		runBulkDelete( $( this ), allIds.toString().split( ',' ) );
	} );

} )( jQuery );
