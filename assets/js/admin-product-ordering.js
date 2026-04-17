/* global universalProductSortOrdering */

/**
 * Category-aware product ordering script.
 */
jQuery( function( $ ) {
	if ( ! universalProductSortOrdering || ! universalProductSortOrdering.categorySlug ) {
		return;
	}

	$( 'table.widefat tbody th, table.widefat tbody td' ).css( 'cursor', 'move' );

	$( 'table.widefat tbody' ).sortable( {
		items: 'tr:not(.inline-edit-row)',
		cursor: 'move',
		axis: 'y',
		containment: 'table.widefat',
		scrollSensitivity: 40,
		helper: function( event, ui ) {
			ui.each( function() {
				$( this ).width( $( this ).width() );
			} );

			return ui;
		},
		start: function( event, ui ) {
			ui.item.css( 'background-color', '#ffffff' );
			ui.item.children( 'td, th' ).css( 'border-bottom-width', '0' );
			ui.item.css( 'outline', '1px solid #dfdfdf' );
		},
		stop: function( event, ui ) {
			ui.item.removeAttr( 'style' );
			ui.item.children( 'td,th' ).css( 'border-bottom-width', '1px' );
		},
		update: function( event, ui ) {
			$( 'table.widefat tbody th, table.widefat tbody td' ).css( 'cursor', 'default' );
			$( 'table.widefat tbody' ).sortable( 'disable' );

			var postId = ui.item.find( '.check-column input' ).val();
			var prevPostId = ui.item.prev().find( '.check-column input' ).val();
			var nextPostId = ui.item.next().find( '.check-column input' ).val();

			ui.item
				.find( '.check-column input' )
				.hide()
				.after( '<img alt="processing" src="images/wpspin_light.gif" class="waiting" style="margin-left: 6px;" />' );

			$.post(
				universalProductSortOrdering.ajaxUrl,
				{
					action: 'universal_product_sort_ordering',
					security: universalProductSortOrdering.nonce,
					product_cat: universalProductSortOrdering.categorySlug,
					id: postId,
					previd: prevPostId,
					nextid: nextPostId
				},
				function( response ) {
					var menuOrders = response && response.success && response.data ? response.data.menu_orders : null;

					if ( menuOrders ) {
						$.each( menuOrders, function( key, value ) {
							$( '#inline_' + key + ' .menu_order' ).html( value );
						} );
					}

					ui.item.find( '.check-column input' ).show().siblings( 'img' ).remove();
					$( 'table.widefat tbody th, table.widefat tbody td' ).css( 'cursor', 'move' );
					$( 'table.widefat tbody' ).sortable( 'enable' );
				}
			);

			$( 'table.widefat tbody tr' ).each( function() {
				var index = $( 'table.widefat tbody tr' ).index( this );
				if ( index % 2 === 0 ) {
					$( this ).addClass( 'alternate' );
				} else {
					$( this ).removeClass( 'alternate' );
				}
			} );
		},
		sort: function( e, ui ) {
			ui.placeholder.find( 'td' ).each( function( key ) {
				if ( ui.helper.find( 'td' ).eq( key ).is( ':visible' ) ) {
					$( this ).show();
				} else {
					$( this ).hide();
				}
			} );
		}
	} );
} );
