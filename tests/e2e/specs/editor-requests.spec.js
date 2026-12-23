/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Internal dependencies
 */
const { createChartWithAdmin, deleteAllCharts, waitForLibraryToLoad } = require( '../utils/common' );

const OTHER_SITE = 'http://other-site.test/';

/**
 * Serve a page from another origin that runs the given script.
 *
 * @param {import('playwright/test').Page} page   The Playwright page object.
 * @param {string}                         script The page script.
 */
async function openPageOnOtherSite( page, script ) {
	await page.route( OTHER_SITE, ( route ) =>
		route.fulfill( {
			contentType: 'text/html',
			body: `<!doctype html><html><body><script>${ script }</script></body></html>`,
		} )
	);
	await page.goto( OTHER_SITE );
}

/**
 * The ids of every chart.
 *
 * @param {import('@wordpress/e2e-test-utils-playwright').RequestUtils} requestUtils The request utility.
 * @return {Promise<number[]>} The chart ids.
 */
async function chartIds( requestUtils ) {
	const posts = await requestUtils.rest( {
		path: '/wp/v2/visualizer',
		params: { per_page: 100, status: 'publish,draft,pending,private,future' },
	} );
	return posts.map( ( post ) => post.id ).sort();
}

test.describe( 'Chart editor requests', () => {
	test.beforeEach( async ( { requestUtils } ) => {
		await deleteAllCharts( requestUtils );
	} );

	test( 'an editor link without a nonce asks before copying a chart', async ( { admin, page, requestUtils } ) => {
		const chartId = await createChartWithAdmin( admin, page );
		const before = await chartIds( requestUtils );
		const target = `${ process.env.WP_BASE_URL }/wp-admin/admin-ajax.php?action=visualizer-create-chart&lang=fr&parent_chart_id=${ chartId }`;

		const response = page.waitForResponse( ( r ) => r.url().startsWith( target ) );
		await openPageOnOtherSite( page, `location.href = ${ JSON.stringify( target ) };` );
		expect( ( await response ).status() ).toBe( 403 );

		await expect( page.getByRole( 'heading', { name: 'This link has expired' } ) ).toBeVisible();
		await expect( page.getByText( `Create a fr translation of chart ${ chartId }?` ) ).toBeVisible();
		expect( await chartIds( requestUtils ) ).toEqual( before );

		// The person can still go ahead on purpose.
		await page.getByRole( 'link', { name: 'Continue' } ).click();
		await expect( page.getByRole( 'heading', { name: 'This link has expired' } ) ).toHaveCount( 0 );
		await expect.poll( async () => ( await chartIds( requestUtils ) ).length ).toBe( before.length + 1 );
	} );

	test( 'the library opens the editor only from its own links', async ( { admin, page } ) => {
		const chartId = await createChartWithAdmin( admin, page );
		const library = `${ process.env.WP_BASE_URL }/wp-admin/admin.php?page=visualizer&vaction=edit&chart=${ chartId }`;

		// A link from another site shows the library without opening the editor.
		await openPageOnOtherSite( page, `location.href = ${ JSON.stringify( library ) };` );
		await waitForLibraryToLoad( page );
		await expect( page.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` ) ).toBeVisible();
		await expect( page.locator( 'iframe[src*="visualizer-edit-chart"]' ) ).toHaveCount( 0 );

		// The library's own buttons open the editor, which saves and cancels.
		for ( const button of [ 'Save Chart', 'Cancel' ] ) {
			await page.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` ).click();
			const editor = page.frameLocator( 'iframe' );
			await expect( editor.locator( '#visualizer-chart-id' ) ).toHaveAttribute( 'data-id', chartId );
			await expect( editor.getByRole( 'heading', { name: 'This link has expired' } ) ).toHaveCount( 0 );
			await editor.getByRole( 'button', { name: button, exact: true } ).click();
			await waitForLibraryToLoad( page );
		}
	} );
} );
