/* Airport search autocomplete (uses /wp-json/jetplus/v1/airports). */
( function () {
	'use strict';
	if ( ! window.jpAirports || ! window.fetch ) {
		return;
	}
	document.querySelectorAll( '.jp-search' ).forEach( function ( form ) {
		var input = form.querySelector( '.jp-search__input' );
		var list = form.querySelector( '.jp-search__results' );
		var timer = null;
		var ctrl = null;
		var active = -1;

		function close() {
			list.hidden = true;
			list.innerHTML = '';
			active = -1;
			input.setAttribute( 'aria-expanded', 'false' );
		}

		function render( items ) {
			list.innerHTML = '';
			active = -1;
			if ( ! items.length ) {
				var li = document.createElement( 'li' );
				li.className = 'jp-search__empty';
				li.textContent = window.jpAirports.noResult;
				list.appendChild( li );
			}
			items.forEach( function ( a ) {
				var li = document.createElement( 'li' );
				var link = document.createElement( 'a' );
				link.href = a.url;
				link.setAttribute( 'role', 'option' );
				var name = document.createElement( 'strong' );
				name.textContent = a.name;
				var meta = document.createElement( 'span' );
				meta.textContent = [ a.icao || a.ident, a.iata ].filter( Boolean ).join( ' / ' ) +
					( a.municipality ? ' · ' + a.municipality : '' ) + ( a.country ? ', ' + a.country : '' );
				link.appendChild( name );
				link.appendChild( meta );
				li.appendChild( link );
				list.appendChild( li );
			} );
			list.hidden = false;
			input.setAttribute( 'aria-expanded', 'true' );
		}

		input.setAttribute( 'role', 'combobox' );
		input.setAttribute( 'aria-autocomplete', 'list' );
		input.setAttribute( 'aria-expanded', 'false' );

		input.addEventListener( 'input', function () {
			clearTimeout( timer );
			var q = input.value.trim();
			if ( q.length < 2 ) {
				close();
				return;
			}
			timer = setTimeout( function () {
				if ( ctrl ) {
					ctrl.abort();
				}
				ctrl = window.AbortController ? new AbortController() : null;
				var url = window.jpAirports.endpoint + ( window.jpAirports.endpoint.indexOf( '?' ) > -1 ? '&' : '?' ) +
					'search=' + encodeURIComponent( q ) + '&limit=8';
				fetch( url, ctrl ? { signal: ctrl.signal } : {} )
					.then( function ( r ) { return r.ok ? r.json() : []; } )
					.then( render )
					.catch( function () {} );
			}, 200 );
		} );

		input.addEventListener( 'keydown', function ( e ) {
			var links = list.querySelectorAll( 'a' );
			if ( list.hidden || ! links.length ) {
				return;
			}
			if ( 'ArrowDown' === e.key || 'ArrowUp' === e.key ) {
				e.preventDefault();
				active = ( active + ( 'ArrowDown' === e.key ? 1 : -1 ) + links.length ) % links.length;
				links.forEach( function ( l, i ) { l.classList.toggle( 'is-active', i === active ); } );
			} else if ( 'Enter' === e.key && active > -1 ) {
				e.preventDefault();
				window.location.href = links[ active ].href;
			} else if ( 'Escape' === e.key ) {
				close();
			}
		} );

		document.addEventListener( 'click', function ( e ) {
			if ( ! form.contains( e.target ) ) {
				close();
			}
		} );
	} );
}() );
