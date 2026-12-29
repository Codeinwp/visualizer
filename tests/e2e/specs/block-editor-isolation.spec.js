/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Internal dependencies
 */
const { deleteAllCharts } = require( '../utils/common' );

// WordPress 7.2 sends Document-Isolation-Policy on block editor screens in Chrome 137+.
// Playwright's default headless shell ignores that policy, so use the full Chromium build,
// which isolates the editor page the way Chrome does for those users.
test.use( { channel: 'chromium' } );

test.describe( 'Chart window in an isolated block editor', () => {

	test.beforeAll( async ( { requestUtils } ) => {
		await deleteAllCharts( requestUtils );
	} );

	test.beforeEach( async ( { page } ) => {
		page.setDefaultTimeout( 10000 );
	} );

	test( 'the chart window closes after creating and after saving a chart', async ( { admin, editor, page } ) => {
		const pageErrors = [];
		page.on( 'pageerror', ( error ) => pageErrors.push( error.message ) );

		await admin.createNewPost();
		expect( await page.evaluate( () => window.crossOriginIsolated ) ).toBe( true );

		await editor.insertBlock( { name: 'visualizer/chart' } );
		await editor.canvas.locator( 'a.visualizer-settings__content-option' ).filter( { hasText: 'Create a new chart' } ).click( { force: true } );

		const dialog = page.getByRole( 'dialog', { name: 'Visualizer', exact: true } );
		const wizard = page.frameLocator( 'iframe[src*="visualizer-create-chart"]' );
		await wizard.getByRole( 'button', { name: 'Next' } ).click();
		await wizard.getByRole( 'button', { name: 'Create Chart' } ).click();

		await expect( dialog ).toBeHidden();
		await expect( editor.canvas.getByRole( 'button', { name: 'Done' } ) ).toBeVisible();

		await page.getByRole( 'button', { name: 'Edit Chart' } ).first().click();
		await expect( dialog ).toBeVisible();
		await dialog.frameLocator( 'iframe' ).getByRole( 'button', { name: 'Save Chart' } ).click();

		await expect( dialog ).toBeHidden();
		expect( pageErrors ).toEqual( [] );
	} );
} );
