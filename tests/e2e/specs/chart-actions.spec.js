/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Internal dependencies
 */
const { deleteAllCharts, createChartWithAdmin } = require( '../utils/common' );

test.describe( 'Chart action buttons (frontend)', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await deleteAllCharts( requestUtils );
	} );

	/**
	 * Publish a post with the chart, its CSV and print buttons, and an action link whose chart ID is not a number.
	 *
	 * @param {import('@wordpress/e2e-test-utils-playwright').Admin}        admin        Admin utils.
	 * @param {import('@playwright/test').Page}                             page         The page.
	 * @param {import('@wordpress/e2e-test-utils-playwright').RequestUtils} requestUtils Request utils.
	 * @return {Promise<{chartId: string, post: {id: number}}>} The chart ID and the post.
	 */
	async function publishChartWithActions( admin, page, requestUtils ) {
		const chartId = await createChartWithAdmin( admin, page );
		const chart = await requestUtils.rest( {
			path: `/wp/v2/visualizer/${ chartId }`,
			params: { context: 'edit' },
		} );
		const settings = chart.chart_data[ 'visualizer-settings' ] || {};
		await requestUtils.rest( {
			method: 'POST',
			path: `/visualizer-e2e/v1/chart-settings/${ chartId }`,
			data: { settings: { ...settings, actions: [ 'csv;application/csv', 'print' ] } },
		} );

		const post = await requestUtils.createPost( {
			title: 'Chart actions',
			status: 'publish',
			content: `[visualizer id="${ chartId }" lazy="no" class=""]
<a href="#" id="other-action" class="visualizer-action" data-visualizer-type="csv" data-visualizer-chart-id="${ chartId }abc">Other</a>`,
		} );

		return { chartId, post };
	}

	test( 'an action link without a numeric chart ID sends no request, and the chart buttons still work', async ( { admin, page, requestUtils } ) => {
		const { chartId, post } = await publishChartWithActions( admin, page, requestUtils );

		const actionRequests = [];
		page.on( 'request', ( request ) => {
			if ( request.url().includes( '/visualizer/v1/action/' ) ) {
				actionRequests.push( request.url() );
			}
		} );

		await page.goto( `/?p=${ post.id }` );
		// Lazy rendering is forced on by an mu-plugin, and its loader starts on the first user interaction.
		await page.evaluate( () => window.dispatchEvent( new Event( 'scroll' ) ) );
		await expect( page.locator( `.visualizer-front-${ chartId }` ).first() ).toHaveClass( /visualizer-chart-loaded/, { timeout: 15000 } );

		await page.locator( '#other-action' ).click();
		// Give a request that should not happen the time to start.
		await page.waitForTimeout( 1000 );
		expect( actionRequests ).toEqual( [] );

		for ( const type of [ 'csv', 'print' ] ) {
			const response = page.waitForResponse( ( r ) => r.url().includes( `/visualizer/v1/action/${ chartId }/${ type }` ) );
			await page.locator( `a.visualizer-action-${ type }[data-visualizer-chart-id="${ chartId }"]` ).click();
			expect( ( await response ).status() ).toBe( 200 );
		}
	} );
} );
