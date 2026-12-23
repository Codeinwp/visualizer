/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

const PROBE = 'viz-e2e-probe';
const BASE_URL = process.env.WP_BASE_URL || 'http://localhost:8889';

const SERIES = [
	{ label: 'Name', type: 'string' },
	{ label: 'Value', type: 'number' },
	{ label: 'Region', type: 'string' },
	{ label: 'Owner', type: 'string' },
	{ label: 'Status', type: 'string' },
	{ label: 'Notes', type: 'string' },
];

const ROWS = [
	[ 'Alpha', 1, 'North', 'Ann', 'Open', 'First row' ],
	[ 'Beta', 2, 'South', 'Bob', 'Closed', 'Second row' ],
	[ 'Gamma', 3, 'East', 'Cid', 'Open', 'Third row' ],
	[ 'Delta', 4, 'West', 'Dee', 'Closed', 'Fourth row' ],
	[ 'Epsilon', 5, 'North', 'Eve', 'Open', 'Fifth row' ],
];

/**
 * Create a published Table (DataTable) chart with the given stored settings.
 *
 * @param {Object} requestUtils Request utils.
 * @param {string} title        Chart title.
 * @param {Object} settings     Stored settings.
 * @return {Promise<number>} Chart id.
 */
async function createTableChart( requestUtils, title, settings ) {
	const chart = await requestUtils.rest( {
		method: 'POST',
		path: '/wp/v2/visualizer',
		data: { title, status: 'publish' },
	} );
	await requestUtils.rest( {
		method: 'POST',
		path: `/visualizer-e2e/v1/chart-settings/${ chart.id }`,
		data: {
			type: 'tabular',
			library: 'DataTable',
			series: SERIES,
			content: ROWS,
			settings,
		},
	} );
	return chart.id;
}

/**
 * Open a published post that embeds the chart and wait for the lazy renderer.
 *
 * @param {Object} page    Playwright page.
 * @param {string} link    Post URL.
 * @param {number} chartId Chart id.
 * @return {Promise<import('@playwright/test').Locator>} The rendered table.
 */
async function openFrontendTable( page, link, chartId ) {
	await page.goto( link );
	await page.mouse.move( 10, 10 );
	await page.mouse.wheel( 0, 200 );
	await page.mouse.move( 50, 50 );
	const table = page.locator( `[id^="visualizer-${ chartId }"] .dt-container` ).first();
	await expect( table.locator( 'tbody tr' ).first() ).toBeVisible();
	return table;
}

test.describe( 'Table chart settings', () => {
	const created = { charts: [], posts: [] };

	test.afterAll( async ( { requestUtils } ) => {
		for ( const id of created.charts ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/visualizer/${ id }`, params: { force: true } } );
		}
		for ( const id of created.posts ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/posts/${ id }`, params: { force: true } } );
		}
	} );

	test( 'uses only the table options the sidebar offers', async ( { admin, page, requestUtils } ) => {
		const chartId = await createTableChart( requestUtils, 'Table options chart', {
			language: { url: `${ BASE_URL }/?${ PROBE }=strings` },
			ajax: `${ BASE_URL }/?${ PROBE }=rows`,
			info_bool: 'true',
		} );
		created.charts.push( chartId );
		const post = await requestUtils.createPost( {
			title: 'Table options post',
			content: `[visualizer id="${ chartId }"]`,
			status: 'publish',
		} );
		created.posts.push( post.id );

		const probes = [];
		page.on( 'request', ( request ) => {
			if ( request.url().includes( PROBE ) ) {
				probes.push( request.url() );
			}
		} );

		await admin.visitAdminPage( 'admin.php?page=visualizer' );
		await expect( page.locator( `#visualizer-${ chartId }` ).getByRole( 'cell', { name: 'Alpha', exact: true } ) ).toBeVisible();

		const frontendTable = await openFrontendTable( page, post.link, chartId );
		await expect( frontendTable.getByRole( 'cell', { name: 'Alpha', exact: true } ) ).toBeVisible();

		expect( probes ).toEqual( [] );
	} );

	test( 'opens collapsed row details without extra attributes', async ( { page, requestUtils } ) => {
		const chartId = await createTableChart( requestUtils, 'Table details chart', {
			responsive_bool: 'true',
			cssClassNames: { tableCell: 'none x" data-probe="1' },
		} );
		created.charts.push( chartId );
		const post = await requestUtils.createPost( {
			title: 'Table details post',
			content: `[visualizer id="${ chartId }"]`,
			status: 'publish',
		} );
		created.posts.push( post.id );

		await page.setViewportSize( { width: 390, height: 800 } );
		const table = await openFrontendTable( page, post.link, chartId );

		await table.locator( 'tbody tr' ).first().locator( 'td' ).first().click();
		await expect( page.locator( 'ul.dtr-details' ).first() ).toBeVisible();
		await expect( page.locator( '[data-probe]' ) ).toHaveCount( 0 );
	} );

	test( 'keeps paging and custom cell colours', async ( { page, requestUtils } ) => {
		const chartId = await createTableChart( requestUtils, 'Table styles chart', {
			paging_bool: 'true',
			pageLength_int: '2',
			customcss: {
				tableCell: { color: '#ff0000', 'background-color': 'rgba(0, 0, 255, 0.5)', transform: '' },
				oddTableRow: { color: '', 'background-color': '#00ff00', transform: '' },
			},
		} );
		created.charts.push( chartId );
		const post = await requestUtils.createPost( {
			title: 'Table styles post',
			content: `[visualizer id="${ chartId }"]`,
			status: 'publish',
		} );
		created.posts.push( post.id );

		const table = await openFrontendTable( page, post.link, chartId );
		await expect( table.locator( 'tbody tr' ) ).toHaveCount( 2 );

		const cell = table.locator( 'tbody td' ).first();
		await expect( cell ).toHaveClass( new RegExp( `visualizer-${ chartId }tableCell` ) );
		await expect( cell ).toHaveCSS( 'color', 'rgb(255, 0, 0)' );
		await expect( cell ).toHaveCSS( 'background-color', 'rgba(0, 0, 255, 0.5)' );

		const firstRow = table.locator( 'tbody tr' ).first();
		await expect( firstRow ).toHaveClass( new RegExp( `visualizer-${ chartId }oddTableRow` ) );
		await expect( firstRow ).toHaveCSS( 'background-color', 'rgb(0, 255, 0)' );
		await expect( table.locator( 'tbody tr' ).nth( 1 ) ).not.toHaveClass( new RegExp( `visualizer-${ chartId }oddTableRow` ) );
	} );

	test( 'block preview prints only the supported cell styles', async ( { admin, editor, requestUtils } ) => {
		const chartId = await createTableChart( requestUtils, 'Table block chart', {
			customcss: {
				tableCell: { color: '#00ff00', 'background-color': 'red} body{outline:3px solid red} .x{color:red', transform: '' },
				oddTableRow: { color: 'url(https://example.org/a.png)', 'background-color': '#00ff00', transform: '15' },
			},
		} );
		created.charts.push( chartId );

		await admin.createNewPost();
		await editor.insertBlock( { name: 'visualizer/chart' } );
		await editor.canvas.locator( 'div' ).filter( { hasText: /^Display an existing chart$/ } ).click();

		const preview = editor.canvas.locator( '.visualizer-settings__charts-single' ).filter( {
			has: editor.canvas.locator( '.visualizer-settings__charts-title', { hasText: new RegExp( `^#${ chartId }$` ) } ),
		} );
		await expect( preview.locator( 'table.dataTable tbody tr' ).first() ).toBeVisible();

		const css = ( await preview.locator( 'style' ).allTextContents() ).join( '\n' );
		expect( css ).toContain( 'color: #00ff00 !important;' );
		expect( css ).toContain( 'transform: rotate( 15deg ) !important;' );
		expect( css ).not.toContain( 'body' );
		expect( css ).not.toContain( 'url(' );

		// The odd row rule applies to the preview's first row.
		await expect( preview.locator( 'table.dataTable tbody tr' ).first() ).toHaveCSS( 'background-color', 'rgb(0, 255, 0)' );
		await expect( preview.locator( 'table.dataTable tbody tr' ).nth( 1 ) ).not.toHaveCSS( 'background-color', 'rgb(0, 255, 0)' );
	} );

	test( 'block preview applies the header colour', async ( { admin, editor, requestUtils } ) => {
		const chartId = await createTableChart( requestUtils, 'Table header chart', {
			customcss: {
				headerRow: { color: '', 'background-color': '#00ff00', transform: '' },
			},
		} );
		created.charts.push( chartId );

		await admin.createNewPost();
		await editor.insertBlock( { name: 'visualizer/chart' } );
		await editor.canvas.locator( 'div' ).filter( { hasText: /^Display an existing chart$/ } ).click();

		const preview = editor.canvas.locator( '.visualizer-settings__charts-single' ).filter( {
			has: editor.canvas.locator( '.visualizer-settings__charts-title', { hasText: new RegExp( `^#${ chartId }$` ) } ),
		} );
		await expect( preview.locator( 'table.dataTable tbody tr' ).first() ).toBeVisible();
		await expect( preview.locator( 'thead tr' ).first() ).toHaveCSS( 'background-color', 'rgb(0, 255, 0)' );
	} );
} );
