/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Charts on AMP pages, with the AMP plugin active.
 */
test.describe( 'AMP chart view', () => {
	let chartId;
	let pageId;
	let pageLink;
	// What to undo for the AMP plugin: nothing, 'deactivate', or 'delete'.
	let ampCleanup = null;

	test.beforeAll( async ( { requestUtils } ) => {
		const plugins = await requestUtils.rest( { path: '/wp/v2/plugins' } );
		const amp = plugins.find( ( plugin ) => plugin.plugin === 'amp/amp' );
		if ( ! amp ) {
			await requestUtils.rest( {
				method: 'POST',
				path: '/wp/v2/plugins',
				data: { slug: 'amp', status: 'active' },
			} );
			ampCleanup = 'delete';
		} else if ( amp.status !== 'active' ) {
			await requestUtils.activatePlugin( 'amp' );
			ampCleanup = 'deactivate';
		}

		const chart = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/visualizer',
			data: { title: 'AMP chart', status: 'publish' },
		} );
		chartId = chart.id;

		const page = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: 'AMP chart page', status: 'publish', content: `[visualizer id="${ chartId }"]` },
		} );
		pageId = page.id;
		pageLink = page.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		if ( chartId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/visualizer/${ chartId }`, params: { force: true } } );
		}
		if ( pageId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } );
		}
		if ( ampCleanup ) {
			await requestUtils.rest( { method: 'PUT', path: '/wp/v2/plugins/amp/amp', data: { status: 'inactive' } } );
		}
		if ( 'delete' === ampCleanup ) {
			await requestUtils.rest( { method: 'DELETE', path: '/wp/v2/plugins/amp/amp' } );
		}
	} );

	/**
	 * Open the AMP version of the chart page as a visitor.
	 *
	 * @param {import('playwright/test').Browser} browser The browser.
	 * @param {string}                            view    The view parameter.
	 */
	async function openAsVisitor( browser, view ) {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		const url = new URL( pageLink );
		url.searchParams.set( 'amp', '1' );
		url.searchParams.set( 'view', view );
		await page.goto( url.toString() );
		return { context, page };
	}

	test( 'only an image in the view parameter is added to the page', async ( { browser } ) => {
		const markup = await openAsVisitor( browser, '<b id="viz-amp-marker">marker</b>' );

		const chart = markup.page.locator( `[id^="visualizer-${ chartId }-"]` );
		await expect( chart ).toHaveCount( 1 );
		await expect( markup.page.locator( '#viz-amp-marker' ) ).toHaveCount( 0 );
		expect( await chart.innerHTML() ).not.toContain( 'viz-amp-marker' );
		await markup.context.close();

		const image = await openAsVisitor( browser, 'https://example.org/images/chart.png' );

		// The AMP plugin turns the image into amp-img and may keep a fallback img inside it.
		const img = image.page.locator( `[id^="visualizer-${ chartId }-"] [src="https://example.org/images/chart.png"]` );
		await expect( img.first() ).toBeAttached();
		await image.context.close();
	} );
} );
