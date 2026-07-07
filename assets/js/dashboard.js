/**
 * FormPulse admin dashboard.
 *
 * Fetches funnel + field drop-off data from the REST API and renders two
 * Chart.js charts plus a detail table.
 */
( function () {
	'use strict';

	var cfg = window.FormPulseDash || {};
	if ( ! cfg.rest || typeof Chart === 'undefined' ) {
		return;
	}

	var funnelChart = null;
	var fieldChart = null;

	function el( id ) {
		return document.getElementById( id );
	}

	function api( path ) {
		return fetch( cfg.rest + path, {
			headers: { 'X-WP-Nonce': cfg.nonce },
			credentials: 'same-origin',
		} ).then( function ( r ) {
			if ( ! r.ok ) {
				throw new Error( 'HTTP ' + r.status );
			}
			return r.json();
		} );
	}

	function currentParams() {
		var formId = el( 'formpulse-form' ).value;
		var from = el( 'formpulse-from' ).value;
		var to = el( 'formpulse-to' ).value;
		return { formId: formId, from: from, to: to };
	}

	function q( p ) {
		return '?form_id=' + encodeURIComponent( p.formId ) +
			'&from=' + encodeURIComponent( p.from ) +
			'&to=' + encodeURIComponent( p.to );
	}

	function renderSummary( funnel ) {
		var t = funnel.totals || {};
		var r = funnel.rates || {};
		var cards = [
			{ label: 'Views', value: t.views || 0 },
			{ label: 'Starts', value: t.starts || 0 },
			{ label: 'Completions', value: t.completions || 0 },
			{ label: 'Abandons', value: t.abandons || 0 },
			{ label: 'Recovered', value: t.recovered || 0 },
			{ label: 'Completion Rate', value: ( r.completion_rate || 0 ) + '%' },
		];
		el( 'formpulse-summary' ).innerHTML = cards.map( function ( c ) {
			return '<div class="formpulse-stat"><span class="formpulse-stat-value">' +
				c.value + '</span><span class="formpulse-stat-label">' + c.label + '</span></div>';
		} ).join( '' );
	}

	function renderFunnel( funnel ) {
		var stages = funnel.stages || [];
		var labels = stages.map( function ( s ) { return s.label; } );
		var data = stages.map( function ( s ) { return s.count; } );

		if ( funnelChart ) {
			funnelChart.destroy();
		}
		funnelChart = new Chart( el( 'formpulse-funnel' ), {
			type: 'bar',
			data: {
				labels: labels,
				datasets: [ {
					label: 'Sessions',
					data: data,
					backgroundColor: [ '#2271b1', '#2e8540', '#d63638' ],
				} ],
			},
			options: {
				indexAxis: 'y',
				responsive: true,
				plugins: { legend: { display: false } },
				scales: { x: { beginAtZero: true, precision: 0 } },
			},
		} );
	}

	function renderFields( fields ) {
		var list = fields.fields || [];
		var labels = list.map( function ( f ) { return 'Field ' + f.field_id; } );
		var data = list.map( function ( f ) { return f.dropoff_rate; } );

		if ( fieldChart ) {
			fieldChart.destroy();
		}
		fieldChart = new Chart( el( 'formpulse-fields' ), {
			type: 'bar',
			data: {
				labels: labels,
				datasets: [ {
					label: 'Drop-off %',
					data: data,
					backgroundColor: '#d63638',
				} ],
			},
			options: {
				responsive: true,
				plugins: { legend: { display: false } },
				scales: { y: { beginAtZero: true, max: 100 } },
			},
		} );

		var tbody = el( 'formpulse-fields-table' ).querySelector( 'tbody' );
		tbody.innerHTML = list.map( function ( f ) {
			return '<tr><td>Field ' + f.field_id + '</td><td>' + f.reached +
				'</td><td>' + f.completed_field + '</td><td>' + f.last_field +
				'</td><td>' + f.dropoff_rate + '%</td></tr>';
		} ).join( '' );
	}

	function load() {
		var p = currentParams();
		if ( ! p.formId ) {
			return;
		}
		Promise.all( [
			api( '/stats/funnel' + q( p ) ),
			api( '/stats/fields' + q( p ) ),
		] ).then( function ( res ) {
			var funnel = res[ 0 ];
			var fields = res[ 1 ];
			var hasData = ( funnel.totals && funnel.totals.views > 0 ) ||
				( fields.fields && fields.fields.length > 0 );
			el( 'formpulse-empty' ).style.display = hasData ? 'none' : 'block';
			renderSummary( funnel );
			renderFunnel( funnel );
			renderFields( fields );
		} ).catch( function ( e ) {
			el( 'formpulse-empty' ).style.display = 'block';
			el( 'formpulse-empty' ).textContent = 'Could not load analytics: ' + e.message;
		} );
	}

	document.addEventListener( 'DOMContentLoaded', function () {
		var btn = el( 'formpulse-refresh' );
		if ( btn ) {
			btn.addEventListener( 'click', load );
		}
		var sel = el( 'formpulse-form' );
		if ( sel ) {
			sel.addEventListener( 'change', load );
		}
		load();
	} );
} )();
