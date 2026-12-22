/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Internal dependencies
 */
const { createChartWithAdmin, deleteAllCharts, getAssetFilePath, waitForLibraryToLoad } = require( '../utils/common' );

/**
 * Turns a chart into a JSON chart served by the local mock (tests/e2e/config/mu-plugins/remote-json-mock.php).
 *
 * @param {Object}      requestUtils The request utility.
 * @param {string}      chartId      The chart ID.
 * @param {string|null} schedule     Stored refresh schedule, or null for none.
 */
async function makeJsonChart( requestUtils, chartId, schedule = null ) {
	await requestUtils.rest( {
		method: 'POST',
		path: `/visualizer-e2e/v1/json-chart/${ chartId }`,
		data: null === schedule ? {} : { schedule },
	} );
}

/**
 * Reads the fetch count of the mock and the stored state of a chart.
 *
 * @param {Object} requestUtils The request utility.
 * @param {string} chartId      The chart ID.
 * @return {Promise<Object>} The state.
 */
async function chartState( requestUtils, chartId ) {
	return requestUtils.rest( { path: `/visualizer-e2e/v1/chart-state/${ chartId }` } );
}

/**
 * Publishes a post that embeds the chart and returns its URL.
 *
 * @param {Object} requestUtils The request utility.
 * @param {string} chartId      The chart ID.
 * @return {Promise<string>} The post URL.
 */
async function publishChartPost( requestUtils, chartId ) {
	const post = await requestUtils.createPost( {
		title: `Chart ${ chartId }`,
		content: `[visualizer id="${ chartId }"]`,
		status: 'publish',
	} );
	return post.link;
}

/**
 * Loads a URL as a logged-out visitor and returns the HTML.
 *
 * @param {Object} browser The browser.
 * @param {string} url     The URL.
 * @return {Promise<string>} The page HTML.
 */
async function visitAsVisitor( browser, url ) {
	const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
	const page = await context.newPage();
	await page.goto( url );
	const html = await page.content();
	await context.close();
	return html;
}

test.describe( 'Viewing charts does not change them', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await deleteAllCharts( requestUtils );
		await requestUtils.deleteAllPosts();
	} );

	test( 'the library shows stored rows of a JSON chart and fetches nothing', async ( { admin, page, requestUtils } ) => {
		const chartId = await createChartWithAdmin( admin, page );
		await makeJsonChart( requestUtils, chartId );

		await admin.visitAdminPage( 'admin.php?page=visualizer' );
		await waitForLibraryToLoad( page );
		await admin.visitAdminPage( 'admin.php?page=visualizer' );
		await waitForLibraryToLoad( page );

		const state = await chartState( requestUtils, chartId );
		expect( state.fetches ).toBe( 0 );
		expect( state.rows ).toEqual( [ [ 'stored', 1 ] ] );
	} );

	test( 'page views refresh a JSON chart without a schedule at most once per interval', async ( { admin, page, browser, requestUtils } ) => {
		const chartId = await createChartWithAdmin( admin, page );
		const url = await publishChartPost( requestUtils, chartId );
		await makeJsonChart( requestUtils, chartId );

		for ( let i = 0; i < 3; i++ ) {
			expect( await visitAsVisitor( browser, url ) ).toContain( `visualizer-${ chartId }` );
		}

		const state = await chartState( requestUtils, chartId );
		expect( state.fetches ).toBe( 1 );
		expect( state.rows ).toEqual( [ [ 'fetched', 1 ] ] );
	} );

	test( 'page views never fetch a JSON chart saved as One-time', async ( { admin, page, browser, requestUtils } ) => {
		const chartId = await createChartWithAdmin( admin, page );
		const url = await publishChartPost( requestUtils, chartId );
		await makeJsonChart( requestUtils, chartId, '-1' );

		await visitAsVisitor( browser, url );
		await visitAsVisitor( browser, url );

		const state = await chartState( requestUtils, chartId );
		expect( state.fetches ).toBe( 0 );
		expect( state.rows ).toEqual( [ [ 'stored', 1 ] ] );
	} );

	test( 'a deleted chart is no longer shown from the page cache', async ( { admin, page, browser, requestUtils } ) => {
		const chartId = await createChartWithAdmin( admin, page );
		const url = await publishChartPost( requestUtils, chartId );
		expect( await visitAsVisitor( browser, url ) ).toContain( `visualizer-${ chartId }` );

		await requestUtils.rest( {
			method: 'DELETE',
			path: `/wp/v2/visualizer/${ chartId }`,
			params: { force: true },
		} );

		expect( await visitAsVisitor( browser, url ) ).not.toContain( `visualizer-${ chartId }` );
	} );

	test( 'an edit closed without saving is discarded when its editor returns to the library', async ( { admin, page, requestUtils } ) => {
		const chartId = await createChartWithAdmin( admin, page );
		const saved = await chartState( requestUtils, chartId );

		// Open the classic editor, then upload other rows, which the editor writes straight away.
		await page.goto( `/wp-admin/admin-ajax.php?action=visualizer-edit-chart&library=yes&chart=${ chartId }&tab=settings` );
		await page.locator( '#csv-file' ).setInputFiles( getAssetFilePath( 'area.csv' ) );
		const upload = page.waitForResponse( ( response ) => response.url().includes( 'visualizer-upload-data' ) );
		await page.locator( '#vz-csv-file-form' ).evaluate( ( form ) => form.submit() );
		await upload;

		const edited = await chartState( requestUtils, chartId );
		expect( edited.rows ).not.toEqual( saved.rows );

		// Leave the editor without saving, and open the library.
		await admin.visitAdminPage( 'admin.php?page=visualizer' );
		await waitForLibraryToLoad( page );

		const after = await chartState( requestUtils, chartId );
		expect( after.rows ).toEqual( saved.rows );
		expect( after.revisions ).toBe( 0 );
	} );
} );
