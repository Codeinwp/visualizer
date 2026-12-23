const assert = require( 'node:assert/strict' );
const path = require( 'path' );
const { afterEach, beforeEach, describe, it } = require( 'node:test' );

describe( 'DataTables nested settings', () => {
	let handlers;
	let capturedSettings;
	let alertCalls;
	let numberArgs;
	let addedClasses;

	beforeEach( () => {
		handlers = {};
		capturedSettings = null;
		alertCalls = 0;
		numberArgs = null;
		addedClasses = [];

		global.window = {};
		global.document = {
			getElementById: () => ( {} ),
		};
		global.alert = () => {
			alertCalls++;
		};

		const collection = {
			length: 0,
			hasClass: () => false,
			children: () => ( { length: 0 } ),
			find: () => ( { length: 0 } ),
			empty() {
				return this;
			},
			append() {
				return this;
			},
			css: () => '400px',
			addClass( className ) {
				addedClasses.push( className );
				return this;
			},
			removeClass() {
				return this;
			},
			remove() {
				return this;
			},
			on( event, callback ) {
				handlers[ event ] = callback;
				return this;
			},
			trigger() {
				return this;
			},
			DataTable( settings ) {
				capturedSettings = settings;
				return this;
			},
		};

		const jquery = () => collection;
		jquery.extend = ( target, ...sources ) => Object.assign( target, ...sources );
		jquery.fn = {
			dataTable: {
				render: {
					number: ( ...args ) => {
						numberArgs = args;
						return null;
					},
				},
			},
		};
		global.jQuery = jquery;

		const renderer = path.resolve( __dirname, '../../js/render-datatables.js' );
		delete require.cache[ renderer ];
		require( renderer );
	} );

	afterEach( () => {
		delete global.alert;
		delete global.document;
		delete global.jQuery;
		delete global.window;
	} );

	function renderWithSettings( settings, series = [ { label: 'Value', type: 'string' } ], data = [ [ 'Example' ] ] ) {
		handlers[ 'visualizer:render:chart:start' ]( {}, {
			charts: {
				chart: {
					library: 'datatables',
					settings,
					series,
					data,
				},
			},
			page_type: 'frontend',
		} );
	}

	it( 'does not execute an unsupported nested setting name', () => {
		assert.doesNotThrow( () => renderWithSettings( { 'alert(1)_x': 'value' } ) );
		assert.equal( alertCalls, 0 );
	} );

	it( 'continues to apply the supported select nested setting', () => {
		renderWithSettings( { select_info: 'true' } );
		assert.equal( capturedSettings.select.info, true );
		assert.equal( capturedSettings.info, true );
	} );

	it( 'ignores setting names the table sidebar does not offer', () => {
		renderWithSettings( {
			language: { url: 'https://example.org/l.json' },
			ajax: 'https://example.org/d.json',
			serverSide: 'true',
			dom: 'lrt',
			layout: { topStart: 'info' },
			buttons: { buttons: [ 'copy' ] },
			columnDefs: [ { targets: 0 } ],
			processing: 'true',
		} );
		assert.equal( capturedSettings.language, undefined );
		assert.equal( capturedSettings.ajax, undefined );
		assert.equal( capturedSettings.serverSide, undefined );
		assert.equal( capturedSettings.layout, undefined );
		assert.equal( capturedSettings.columnDefs, undefined );
		assert.equal( capturedSettings.processing, undefined );
		assert.equal( capturedSettings.dom, 'Bfrtip' );
		assert.equal( capturedSettings.buttons.buttons[ 0 ].extend, 'print' );
	} );

	it( 'applies the options the free and Pro table sidebars write', () => {
		renderWithSettings( {
			paging_bool: 'true',
			pageLength_int: '25',
			pagingType: 'full_numbers',
			scrollX: 'true',
			scrollY_int: '300',
			scrollCollapse_bool: 'true',
			ordering_bool: 'false',
			fixedHeader_bool: 'true',
			responsive_bool: 'true',
			searching_bool: 'true',
			lengthChange_bool: 'true',
			select_style: 'multi',
			select_items: 'cell',
			language: { url: 'https://example.org/l.json' },
		} );
		assert.equal( capturedSettings.language, undefined );
		assert.equal( capturedSettings.paging, true );
		assert.equal( capturedSettings.pageLength, 25 );
		assert.equal( capturedSettings.pagingType, 'full_numbers' );
		assert.equal( capturedSettings.scrollX, true );
		assert.equal( capturedSettings.scrollY, 300 );
		assert.equal( capturedSettings.scrollCollapse, true );
		assert.equal( capturedSettings.ordering, false );
		assert.equal( capturedSettings.fixedHeader, true );
		assert.equal( capturedSettings.responsive, true );
		assert.equal( capturedSettings.searching, true );
		assert.equal( capturedSettings.lengthChange, true );
		assert.equal( capturedSettings.select.style, 'multi' );
		assert.equal( capturedSettings.select.items, 'cell' );
	} );

	it( 'ignores option values outside the sidebar choices', () => {
		renderWithSettings( {
			paging_bool: { url: 'x' },
			responsive_bool: [ 'x' ],
			pagingType: 'x<y',
			select_style: 'x',
			select_items: { x: 1 },
		} );
		assert.equal( capturedSettings.paging, false );
		assert.equal( capturedSettings.responsive, undefined );
		assert.equal( capturedSettings.pagingType, undefined );
		assert.equal( capturedSettings.select.style, undefined );
		assert.equal( capturedSettings.select.items, undefined );
	} );

	it( 'keeps an empty page length at one row, as before', () => {
		renderWithSettings( { pageLength_int: '', language: { url: 'https://example.org/l.json' }, } );
		assert.equal( capturedSettings.language, undefined );
		assert.equal( capturedSettings.pageLength, 1 );
	} );

	it( 'reduces CSS class names to class tokens', () => {
		renderWithSettings( {
			select_style: 'single',
			cssClassNames: {
				tableCell: 'none x" data-x="1',
				oddTableRow: 'odd"><b',
				evenTableRow: 'even\' y',
				selectedTableItem: 'sel" z',
				headerRow: 'head" q',
			},
		} );
		assert.equal( capturedSettings.columns[ 0 ].className, 'none x data-x1' );
		assert.equal( capturedSettings.select.className, 'sel z' );
		assert.deepEqual( addedClasses, [ 'head q' ] );
		addedClasses = [];
		capturedSettings.rowCallback( {}, {}, 0 );
		capturedSettings.rowCallback( {}, {}, 1 );
		assert.deepEqual( addedClasses, [ 'oddb', 'even y' ] );
	} );

	it( 'keeps generated CSS class names unchanged', () => {
		renderWithSettings( {
			cssClassNames: {
				tableCell: 'visualizer-7tableCell',
				oddTableRow: 'visualizer-7oddTableRow',
			},
		} );
		assert.equal( capturedSettings.columns[ 0 ].className, 'visualizer-7tableCell' );
		addedClasses = [];
		capturedSettings.rowCallback( {}, {}, 0 );
		capturedSettings.rowCallback( {}, {}, 1 );
		assert.deepEqual( addedClasses, [ 'visualizer-7oddTableRow', '' ] );
	} );

	it( 'still applies number formats from the column settings', () => {
		renderWithSettings(
			{
				series: [ { format: { thousands: ',', decimal: '.', precision: '2', prefix: '$', suffix: '' } } ],
				language: { url: 'https://example.org/l.json' },
			},
			[ { label: 'Amount', type: 'number' } ],
			[ [ 1234 ] ]
		);
		assert.equal( capturedSettings.language, undefined );
		assert.deepEqual( numberArgs, [ ',', '.', '2', '$', '' ] );
	} );

	it( 'applies the odd and even row classes per displayed row', () => {
		renderWithSettings( {
			cssClassNames: {
				oddTableRow: 'visualizer-7oddTableRow',
				evenTableRow: 'visualizer-7evenTableRow',
			},
		} );
		assert.equal( typeof capturedSettings.rowCallback, 'function' );
		addedClasses = [];
		capturedSettings.rowCallback( {}, {}, 0 );
		capturedSettings.rowCallback( {}, {}, 1 );
		capturedSettings.rowCallback( {}, {}, 2 );
		assert.deepEqual( addedClasses, [ 'visualizer-7oddTableRow', 'visualizer-7evenTableRow', 'visualizer-7oddTableRow' ] );
	} );

	it( 'adds no row callback without row classes', () => {
		renderWithSettings( { language: { url: 'https://example.org/l.json' }, } );
		assert.equal( capturedSettings.language, undefined );
		assert.equal( capturedSettings.rowCallback, undefined );
	} );
} );
