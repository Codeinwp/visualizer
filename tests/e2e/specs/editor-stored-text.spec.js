/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * @typedef {import('@wordpress/e2e-test-utils-playwright').Admin} Admin
 * @typedef {import('@wordpress/e2e-test-utils-playwright').RequestUtils} RequestUtils
 * @typedef {import('@playwright/test').Page} Page
 */

/**
 * Chart content, series, settings and meta stored by the planting route.
 *
 * @typedef {Object} ChartData
 * @property {Array<Array<string|number>>}               [content]  Data rows.
 * @property {Array<{label: string, type: string}>}      [series]   Series.
 * @property {Record<string, unknown>}                   [settings] Settings.
 * @property {Record<string, string>}                    [meta]     `visualizer-*` meta.
 */

// Text that is markup in the HTML contexts the editor prints it in. The empty
// image fails to load, so a parsed copy sets a marker without a dialog.
const MARKUP = `x"'></option></select></textarea><img src="data:," onerror="window.vzMarker=(window.vzMarker||0)+1">`;

/**
 * Creates a chart and stores the given meta, series and settings on it.
 *
 * @param {RequestUtils} requestUtils The request utility.
 * @param {ChartData}    data         The meta, series and settings to store.
 * @return {Promise<number>} The chart ID.
 */
async function createChart( requestUtils, data ) {
	const chart = await requestUtils.rest( {
		method: 'POST',
		path: '/wp/v2/visualizer',
		data: { title: 'Editor text chart', status: 'publish' },
	} );

	await requestUtils.rest( {
		method: 'POST',
		path: `/visualizer-e2e/v1/chart-settings/${ chart.id }`,
		data: {
			content: [ [ 'Jan', 3 ] ],
			series: [
				{ label: 'Month', type: 'string' },
				{ label: 'Sales', type: 'number' },
			],
			settings: {},
			...data,
			meta: {
				'visualizer-chart-type': 'line',
				'visualizer-chart-library': 'GoogleCharts',
				'visualizer-source': 'Visualizer_Source_Csv',
				...( data.meta || {} ),
			},
		},
	} );

	return chart.id;
}

/**
 * Opens the classic editor of a chart and waits for its settings sidebar.
 *
 * @param {Admin}  admin   The admin utility.
 * @param {Page}   page    The page.
 * @param {number} chartId The chart ID.
 */
async function openEditor( admin, page, chartId ) {
	await admin.visitAdminPage(
		`admin-ajax.php?action=visualizer-edit-chart&library=yes&tab=settings&chart=${ chartId }`
	);
	await expect( page.locator( '#settings-form' ) ).toBeAttached( {
		timeout: 30000,
	} );
}

/**
 * Reads the marker that a parsed copy of the markup sets.
 *
 * @param {Page} page The page.
 * @return {Promise<number|undefined>} The marker.
 */
function marker( page ) {
	return page.evaluate( () => window.vzMarker );
}

test.describe( 'Classic editor shows stored chart text as text', () => {
	const chartIds = [];
	let dialogs;

	test.beforeEach( async ( { page } ) => {
		dialogs = [];
		page.on( 'dialog', ( dialog ) => {
			dialogs.push( dialog.message() );
			dialog.dismiss();
		} );
	} );

	test.afterEach( async ( { requestUtils } ) => {
		await Promise.all(
			chartIds.splice( 0 ).map( ( id ) =>
				requestUtils
					.rest( {
						method: 'DELETE',
						path: `/wp/v2/visualizer/${ id }`,
						params: { force: true },
					} )
					.catch( () => {} )
			)
		);
	} );

	test( 'column types, labels, descriptions and chart titles', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const titledId = await createChart( requestUtils, {
			settings: { title: MARKUP },
		} );
		chartIds.push( titledId );

		const chartId = await createChart( requestUtils, {
			series: [
				{ label: 'Month', type: 'string' },
				{ label: MARKUP, type: `number${ MARKUP }` },
			],
			settings: { description: MARKUP },
		} );
		chartIds.push( chartId );

		await openEditor( admin, page, chartId );

		const indexOptions = page.locator(
			'select[name="controls[filterColumnIndex]"] option'
		);
		await expect( indexOptions ).toHaveCount( 3 );
		await expect( indexOptions.nth( 2 ) ).toContainText(
			`Number${ MARKUP }`
		);

		const labelOption = page
			.locator( 'select[name="controls[filterColumnLabel]"] option' )
			.nth( 2 );
		await expect( labelOption ).toHaveAttribute( 'value', MARKUP );
		await expect( labelOption ).toHaveText( MARKUP );

		await expect(
			page.locator( 'textarea[name="description"]' )
		).toHaveValue( MARKUP );

		await expect(
			page.locator( `#chart-id option[value="${ titledId }"]` )
		).toHaveText( MARKUP );

		expect( await page.locator( 'img[src="data:,"]' ).count() ).toBe( 0 );
		expect( await marker( page ) ).toBeUndefined();
		expect( dialogs ).toEqual( [] );
	} );

	test( 'JSON endpoint keys in the root and paging lists', async ( {
		admin,
		page,
		requestUtils,
	} ) => {
		const chartId = await createChart( requestUtils, {} );
		chartIds.push( chartId );

		const { url } = await requestUtils.rest( {
			method: 'POST',
			path: '/visualizer-e2e/v1/json-endpoint',
			data: {
				items: [ { name: 'a', value: 1 } ],
				[ MARKUP ]: [ { name: 'b', value: 2 } ],
				// "$&" would repeat the matched text if the key were used as a replacement pattern.
				[ `next$&${ MARKUP }` ]: 'http://93.184.216.34/visualizer-e2e.json?page=2',
			},
		} );

		await openEditor( admin, page, chartId );

		await page
			.locator( '#json-chart-button' )
			.evaluate( ( button ) => button.click() );
		await expect( page.locator( '#visualizer-json-screen' ) ).toBeVisible();
		await page.locator( '#vz-import-json-url' ).fill( url );

		await Promise.all( [
			page.waitForResponse( ( response ) =>
				response
					.request()
					.postData()
					?.includes( 'action=visualizer-json-get-roots' )
			),
			page
				.locator( '#visualizer-json-fetch' )
				.evaluate( ( button ) => button.click() ),
		] );

		const roots = page.locator( '#vz-import-json-root option' );
		await expect( roots ).toHaveCount( 3 );
		await expect( roots.nth( 2 ) ).toHaveAttribute( 'value', `root>${ MARKUP }` );
		// The separator is shown as the arrow, and the key as text.
		await expect( roots.nth( 2 ) ).toHaveText(
			`root ➤ ${ MARKUP.replace( />/g, ' ➤ ' ) }`
		);

		await page.locator( '#vz-import-json-root' ).selectOption( 'root>items' );
		await Promise.all( [
			page.waitForResponse( ( response ) =>
				response
					.request()
					.postData()
					?.includes( 'action=visualizer-json-get-data' )
			),
			page
				.locator( '#visualizer-json-parse' )
				.evaluate( ( button ) => button.click() ),
		] );

		const paging = page.locator(
			'#vz-import-json-paging option:not(.static)'
		);
		await expect( paging ).toHaveCount( 1 );
		await expect( paging.first() ).toHaveAttribute(
			'value',
			`root>next$&${ MARKUP }`
		);
		await expect( paging.first() ).toHaveText(
			`Get results from the first 5 pages using root ➤ next$&${ MARKUP.replace( />/g, ' ➤ ' ) }`
		);

		expect( await page.locator( 'img[src="data:,"]' ).count() ).toBe( 0 );
		expect( await marker( page ) ).toBeUndefined();
		expect( dialogs ).toEqual( [] );
	} );

	test( 'stored query and its error message', async ( {
		admin,
		baseURL,
		context,
		page,
		requestUtils,
	} ) => {
		await context.addCookies( [
			{
				name: 'visualizer_e2e_database_source',
				value: '1',
				url: baseURL,
			},
		] );

		// The query fails at the second FROM, and the database error repeats
		// the text from there, so the markup is kept short to stay whole.
		const query = `SELECT 1 FROM FROM </textarea><img src="data:," onerror="window.vzMarker=1">`;
		const chartId = await createChart( requestUtils, {
			meta: {
				'visualizer-source': 'Visualizer_Source_Query',
				'visualizer-db-query': query,
			},
		} );
		chartIds.push( chartId );

		await openEditor( admin, page, chartId );

		await expect( page.locator( 'textarea[name="query"]' ) ).toHaveValue(
			query
		);

		await page
			.locator( '#visualizer-db-query .CodeMirror' )
			.waitFor( { state: 'attached', timeout: 30000 } );
		await page
			.locator( '#db-chart-button' )
			.evaluate( ( button ) => button.click() );
		await expect( page.locator( '#visualizer-db-query' ) ).toBeVisible();

		await Promise.all( [
			page.waitForResponse( ( response ) =>
				response
					.request()
					.postData()
					?.includes( 'action=visualizer-fetch-db-data' )
			),
			page.getByRole( 'button', { name: 'Show Results' } ).click(),
		] );

		await expect( page.locator( '.db-wizard-error' ) ).toContainText(
			'<img src="data:," onerror="window.vzMarker=1">'
		);

		expect( await page.locator( 'img[src="data:,"]' ).count() ).toBe( 0 );
		expect( await marker( page ) ).toBeUndefined();
		expect( dialogs ).toEqual( [] );
	} );
} );
