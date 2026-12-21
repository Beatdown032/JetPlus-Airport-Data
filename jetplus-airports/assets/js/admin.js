/* Hero image picker on the airport edit screen. */
jQuery( function ( $ ) {
	var frame;
	$( '#jp-hero-select' ).on( 'click', function ( e ) {
		e.preventDefault();
		if ( ! frame ) {
			frame = wp.media( { title: 'Select airport image', multiple: false, library: { type: 'image' } } );
			frame.on( 'select', function () {
				var att = frame.state().get( 'selection' ).first().toJSON();
				var src = att.sizes && att.sizes.medium ? att.sizes.medium.url : att.url;
				$( '#jp-hero-id' ).val( att.id );
				$( '#jp-hero-preview' ).empty().append( $( '<img>' ).attr( { src: src, alt: '' } ) );
			} );
		}
		frame.open();
	} );
	$( '#jp-hero-remove' ).on( 'click', function ( e ) {
		e.preventDefault();
		$( '#jp-hero-id' ).val( '' );
		$( '#jp-hero-preview' ).empty();
	} );
} );
