/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * External dependencies
 */
const { execFileSync } = require( 'child_process' );
const path = require( 'path' );

const CONTRIBUTOR = { username: 'viz_renew_contributor', password: 'viz-renew-contributor-pass', email: 'viz-renew-contributor@example.com' };
const LICENSE_KEY = 'E2E-LICENSE-KEY-0000';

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

test.describe( 'Library renew license notice', () => {
	let contributorId;

	test.beforeAll( async ( { requestUtils } ) => {
		const contributor = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/users',
			data: { ...CONTRIBUTOR, roles: [ 'contributor' ] },
		} );
		contributorId = contributor.id;

		// A license that was activated once and is no longer valid.
		wpCli( [ 'eval', `update_option( 'visualizer_pro_license_data', (object) array( 'license' => 'expired', 'key' => '${ LICENSE_KEY }', 'download_id' => 111 ) );` ] );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		wpCli( [ 'option', 'delete', 'visualizer_pro_license_data' ] );
		if ( contributorId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/users/${ contributorId }`, params: { force: true, reassign: 1 } } );
		}
	} );

	test( 'only an administrator gets the renew link with the license', async ( { browser, admin, page } ) => {
		const baseURL = test.info().project.use.baseURL;
		const contributor = await loginAs( browser, baseURL, CONTRIBUTOR );

		await contributor.page.goto( '/wp-admin/admin.php?page=visualizer' );

		const contributorLink = contributor.page.locator( '.vizualizer-renew-notice-popup a' ).first();
		await expect( contributorLink ).toHaveAttribute( 'href', /store\.themeisle\.com/ );
		expect( await contributor.page.content() ).not.toContain( LICENSE_KEY );
		await contributor.context.close();

		await admin.visitAdminPage( 'admin.php?page=visualizer' );

		const adminLink = page.locator( '.vizualizer-renew-notice-popup a' ).first();
		await expect( adminLink ).toHaveAttribute( 'href', new RegExp( `edd_license_key=${ LICENSE_KEY }` ) );
	} );
} );
