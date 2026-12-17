/**
 * Strukturierte Terminblock-Eingabe in der Admin-Meta-Box:
 * Zeilen hinzufügen (aus <template>), entfernen, Indizes neu nummerieren.
 * Reines Vanilla-JS, tastaturbedienbar (native Buttons/Inputs).
 *
 * @package flz_ibf_anmeldung
 */
( function () {
	'use strict';

	document.addEventListener( 'DOMContentLoaded', function () {
		var list = document.getElementById( 'flz-ibf-termin-list' );
		var addBtn = document.getElementById( 'flz-ibf-termin-add' );
		var template = document.getElementById( 'flz-ibf-termin-template' );
		if ( ! list || ! addBtn || ! template ) {
			return;
		}

		function renumber() {
			var rows = list.querySelectorAll( '.flz-ibf-termin-row' );
			rows.forEach( function ( row, i ) {
				row.setAttribute( 'aria-label', 'Terminblock ' + ( i + 1 ) );
				row.querySelectorAll( 'input' ).forEach( function ( input ) {
					var name = input.getAttribute( 'name' ) || '';
					input.setAttribute( 'name', name.replace( /^flz_ibf_termine_rows\[[^\]]*\]/, 'flz_ibf_termine_rows[' + i + ']' ) );
				} );
				var remove = row.querySelector( '.flz-ibf-termin-remove' );
				if ( remove ) {
					remove.setAttribute( 'aria-label', 'Terminblock ' + ( i + 1 ) + ' entfernen' );
				}
			} );
		}

		addBtn.addEventListener( 'click', function () {
			var html = template.innerHTML.replace( /__INDEX__/g, String( list.querySelectorAll( '.flz-ibf-termin-row' ).length ) );
			var holder = document.createElement( 'div' );
			holder.innerHTML = html;
			var row = holder.querySelector( '.flz-ibf-termin-row' );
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
			var btn = event.target.closest( '.flz-ibf-termin-remove' );
			if ( ! btn ) {
				return;
			}
			var row = btn.closest( '.flz-ibf-termin-row' );
			if ( row ) {
				row.remove();
				renumber();
			}
		} );

		renumber();
	} );
} )();
