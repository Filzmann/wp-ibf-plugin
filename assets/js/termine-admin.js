/**
 * Strukturierte Terminblock-Eingabe in der Admin-Meta-Box:
 * Zeilen hinzufügen (aus <template>), entfernen, Indizes neu nummerieren.
 * Reines Vanilla-JS, tastaturbedienbar (native Buttons/Inputs).
 *
 * @package flzibf_anmeldung
 */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var list = document.getElementById( 'flzibf-termin-list' );
		var addBtn = document.getElementById( 'flzibf-termin-add' );
		var template = document.getElementById( 'flzibf-termin-template' );
		if ( ! list || ! addBtn || ! template ) {
			return;
		}

		function renumber() {
			var rows = list.querySelectorAll( '.flzibf-termin-row' );
			rows.forEach( function ( row, i ) {
				row.setAttribute( 'aria-label', 'Terminblock ' + ( i + 1 ) );
				row.querySelectorAll( 'input' ).forEach( function ( input ) {
					var name = input.getAttribute( 'name' ) || '';
					input.setAttribute( 'name', name.replace( /^flzibf_termine_rows\[[^\]]*\]/, 'flzibf_termine_rows[' + i + ']' ) );
				} );
				var remove = row.querySelector( '.flzibf-termin-remove' );
				if ( remove ) {
					remove.setAttribute( 'aria-label', 'Terminblock ' + ( i + 1 ) + ' entfernen' );
				}
			} );
		}

		addBtn.addEventListener( 'click', function () {
			var html = template.innerHTML.replace( /__INDEX__/g, String( list.querySelectorAll( '.flzibf-termin-row' ).length ) );
			var holder = document.createElement( 'div' );
			holder.innerHTML = html;
			var row = holder.querySelector( '.flzibf-termin-row' );
			if ( ! row ) {
				return;
			}
			list.appendChild( row );
			renumber();
			var first = row.querySelector( 'input' );
			if ( first ) {
				first.focus();
			}
		} );

		list.addEventListener( 'click', function ( event ) {
			var btn = event.target.closest( '.flzibf-termin-remove' );
			if ( ! btn ) {
				return;
			}
			var row = btn.closest( '.flzibf-termin-row' );
			if ( row ) {
				row.remove();
				renumber();
			}
		} );

		renumber();
	} );
} )();
