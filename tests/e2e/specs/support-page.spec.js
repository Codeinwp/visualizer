/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * External dependencies
 */
const { execFileSync } = require( 'child_process' );
const path = require( 'path' );

const CONTRIBUTOR = { username: 'viz_support_contributor', password: 'viz-support-contributor-pass', email: 'viz-support-contributor@example.com' };

/**
 * Run a WP-CLI command against the tests instance.
 *
 * @param {string[]} args The WP-CLI arguments.
 * @return {string} The command output.
 */
function wpCli( args ) {
	return execFileSync( 'npx', [ 'wp-env', 'run', 'tests-cli', 'wp', ...args ], {
		cwd: path.resolve( __dirname, '../../..' ),
		stdio: [ 'ignore', 'pipe', 'pipe' ],
	} ).toString().trim();
}

/**
 * Log in via wp-login in a fresh context and return the page.
 *
 * @param {import('playwright/test').Browser} browser     The browser.
 * @param {string}                            baseURL     The site URL.
 * @param {{username: string, password: string}} credentials The user to log in as.
 */
async function loginAs( browser, baseURL, credentials ) {
	const context = await browser.newContext( {
		baseURL,
		storageState: { cookies: [], origins: [] },
	} );
	const response = await context.request.post( '/wp-login.php', {
		form: {
			log: credentials.username,
			pwd: credentials.password,
			'wp-submit': 'Log In',
		},
		maxRedirects: 0,
	} );
	if ( response.status() !== 302 ) {
		throw new Error( `Login as ${ credentials.username } failed with status ${ response.status() }` );
	}
	const page = await context.newPage();
	return { context, page };
}

test.describe( 'Support page usage data setting', () => {
	let contributorId;

	test.beforeAll( async ( { requestUtils } ) => {
		const contributor = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/users',
			data: { ...CONTRIBUTOR, roles: [ 'contributor' ] },
		} );
		contributorId = contributor.id;
	} );

	test.beforeEach( () => {
		wpCli( [ 'option', 'update', 'visualizer_logger_flag', 'no' ] );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		wpCli( [ 'option', 'delete', 'visualizer_logger_flag' ] );
		if ( contributorId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ contributorId }`, params: { force: true, reassign: 1 } } );
		}
	} );

	test( 'only an administrator sees and changes the setting', async ( { browser, admin, page } ) => {
		const baseURL = test.info().project.use.baseURL;
		const contributor = await loginAs( browser, baseURL, CONTRIBUTOR );

		await contributor.page.goto( '/wp-admin/admin.php?page=viz-support' );

		await expect( contributor.page.getByRole( 'heading', { name: 'Need help?' } ) ).toBeVisible();
		await expect( contributor.page.getByRole( 'heading', { name: 'Feature Usage' } ) ).toHaveCount( 0 );
		await expect( contributor.page.locator( 'input[name="visualizer_logger_flag"]' ) ).toHaveCount( 0 );
		expect( wpCli( [ 'option', 'get', 'visualizer_logger_flag' ] ) ).toBe( 'no' );
		await contributor.context.close();

		await admin.visitAdminPage( 'admin.php?page=viz-support' );
		const checkbox = page.locator( '#visualizer_feature_usage' );
		await expect( checkbox ).not.toBeChecked();

		await checkbox.check();
		await page.getByRole( 'button', { name: 'Save' } ).click();
		await expect( page.locator( '#visualizer_feature_usage' ) ).toBeChecked();
		expect( wpCli( [ 'option', 'get', 'visualizer_logger_flag' ] ) ).toBe( 'yes' );

		await page.locator( '#visualizer_feature_usage' ).uncheck();
		await page.getByRole( 'button', { name: 'Save' } ).click();
		await expect( page.locator( '#visualizer_feature_usage' ) ).not.toBeChecked();
		expect( wpCli( [ 'option', 'get', 'visualizer_logger_flag' ] ) ).toBe( 'no' );
	} );
} );
