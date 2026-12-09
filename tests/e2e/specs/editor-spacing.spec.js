const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

let classicEditorWasActive;

test.beforeAll( async ( { requestUtils } ) => {
	const plugin = await requestUtils.rest( { path: '/wp/v2/plugins/classic-editor/classic-editor' } );
	classicEditorWasActive = plugin.status === 'active';
	await requestUtils.deactivatePlugin( 'classic-editor' );
} );

test.afterAll( async ( { requestUtils } ) => {
	if ( classicEditorWasActive ) {
		await requestUtils.activatePlugin( 'classic-editor' );
	}
} );

async function expectHorizontalPadding( locator ) {
	await expect( locator ).toBeVisible();
	for ( const property of [ 'paddingInlineStart', 'paddingInlineEnd' ] ) {
		await expect.poll( () => locator.evaluate( ( element, name ) =>
			parseFloat( getComputedStyle( element )[ name ] ), property
		) ).toBeGreaterThan( 0 );
	}
}

for ( const [ postType, label ] of [ [ 'post', 'Post' ], [ 'page', 'Page' ] ] ) {
	test.describe( `Core editor spacing for ${ postType }s`, () => {
		const endpoint = `/wp/v2/${ postType === 'page' ? 'pages' : 'posts' }`;
		let postId;

		test.beforeEach( async ( { admin, page, requestUtils } ) => {
			// Empty pages can open the starter-pattern dialog after the editor loads.
			await page.addLocatorHandler( page.getByRole( 'dialog', { name: 'Choose a pattern', exact: true } ), async ( dialog ) => {
				await dialog.getByRole( 'button', { name: 'Close', exact: true } ).click();
			} );
			const post = await requestUtils.rest( {
				method: 'POST',
				path: endpoint,
				data: { title: 'Editor spacing', status: 'draft', content: '' },
			} );
			postId = post.id;
			await admin.editPost( postId );
			await page.waitForFunction( () => typeof window.vizOpenAIBuilderNew === 'function' );
		} );

		test.afterEach( async ( { requestUtils } ) => {
			await requestUtils.rest( { method: 'DELETE', path: `${ endpoint }/${ postId }`, params: { force: true } } );
		} );

		test( 'keeps sidebar tab padding without a chart', async ( { page } ) => {
			for ( const name of [ label, 'Block' ] ) {
				const tab = page.getByRole( 'tab', { name, exact: true } );
				await expectHorizontalPadding( tab );
			}
		} );

		test( 'keeps footer breadcrumb padding without a chart', async ( { page } ) => {
			const breadcrumb = page.locator(
				'.block-editor-block-breadcrumb [aria-current="true"], .block-editor-block-breadcrumb button'
			).filter( { hasText: new RegExp( `^${ label }$` ) } );
			await expectHorizontalPadding( breadcrumb );
		} );
	} );
}
