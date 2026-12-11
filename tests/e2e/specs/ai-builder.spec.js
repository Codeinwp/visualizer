/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Internal dependencies
 */
const { waitForLibraryToLoad } = require( '../utils/common' );

test.describe( 'AI Chart Builder chooser', () => {
	test.beforeEach( async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php?page=visualizer' );
		await waitForLibraryToLoad( page );
	} );

	test( 'opens chooser modal from Add New', async ( { page } ) => {
		await page.locator( '.add-new-chart' ).first().click();

		const chooser = page.locator( '.viz-chooser-overlay' );
		await expect( chooser ).toBeVisible();
		await expect( page.locator( '#viz-chooser-title' ) ).toHaveText( 'Create a New Chart' );
		await expect( page.locator( '.viz-chooser-option--ai' ) ).toBeVisible();
		await expect( page.locator( '.viz-chooser-option' ).filter( { hasText: 'Classic Builder' } ) ).toBeVisible();
	} );

	test( 'closes chooser modal via close button', async ( { page } ) => {
		await page.locator( '.add-new-chart' ).first().click();
		await expect( page.locator( '.viz-chooser-overlay' ) ).toBeVisible();

		await page.locator( '.viz-chooser-close' ).click();
		await expect( page.locator( '.viz-chooser-overlay' ) ).toHaveCount( 0 );
	} );

	test( 'opens AI builder from chooser and shows key sections', async ( { page } ) => {
		await page.locator( '.add-new-chart' ).first().click();
		await expect( page.locator( '.viz-chooser-overlay' ) ).toBeVisible();

		await page.locator( '.viz-chooser-option--ai' ).click();
		await expect( page.locator( '.viz-ai-builder-modal' ) ).toBeVisible();
		await expect( page.locator( '.viz-ai-builder-header' ) ).toContainText( 'Visualizer' );
		await expect( page.getByText( 'Data source' ) ).toBeVisible();
		await expect( page.getByText('Describe your chart', { exact: true }) ).toBeVisible();

		await page.locator( '.viz-ai-builder-close' ).click();
		await expect( page.locator( '.viz-ai-builder-modal' ) ).toHaveCount( 0 );
	} );
} );

/**
 * Save an AI chart through the builder endpoints. The page must have the builder settings.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @param {string}                          code Chart code.
 * @param {string}                          csv  Chart data: labels, types, rows.
 * @return {Promise<number>} The chart ID.
 */
async function saveAIChart( page, code, csv = 'a,b\nstring,number\nx,1' ) {
	return page.evaluate( async ( [ chartCode, chartCsv ] ) => {
		const { ajaxUrl, nonce } = window.vizAIBuilder;
		const post = async ( fields ) => {
			const response = await fetch( ajaxUrl, { method: 'POST', credentials: 'same-origin', body: new URLSearchParams( fields ) } );
			return ( await response.json() ).data;
		};
		const created = await post( { action: 'visualizer-ai-create', nonce } );
		await post( { action: 'visualizer-ai-upload', nonce: created.upload_nonce, chart_id: created.chart_id, source_type: 'csv_string', csv_data: chartCsv } );
		await post( { action: 'visualizer-ai-save', nonce, chart_id: created.chart_id, title: 'Sandbox check', code: chartCode } );
		return created.chart_id;
	}, [ code, csv ] );
}

/**
 * Hold the frame script of the hidden frames the builder uses to check code, until the test releases them.
 * The visible preview frames load at once.
 *
 * @param {import('@playwright/test').Page} page Page.
 * @return {Promise<Array<import('@playwright/test').Route>>} The held requests, in the order the checks started.
 */
async function holdCodeChecks( page ) {
	const held = [];
	await page.route( '**/D3Renderer/build/iframe.js*', async ( route ) => {
		const frameElement = await route.request().frame().frameElement();
		const hidden = await frameElement.evaluate( ( el ) => !! el.closest( '[style*="-9999px"]' ) );
		if ( hidden ) {
			held.push( route );
		} else {
			await route.continue();
		}
	} );
	return held;
}

/**
 * Hold the builder requests of one AJAX action, until the test releases them.
 *
 * @param {import('@playwright/test').Page} page   Page.
 * @param {string}                          action AJAX action.
 * @return {Promise<Array<import('@playwright/test').Route>>} The held requests, in the order they started.
 */
async function holdAjax( page, action ) {
	const held = [];
	await page.route( '**/admin-ajax.php', async ( route ) => {
		if ( ( route.request().postData() || '' ).includes( action ) ) {
			held.push( route );
		} else {
			await route.fallback();
		}
	} );
	return held;
}

/**
 * Answer the AI generation requests of the builder with finished jobs.
 *
 * @param {import('@playwright/test').Page} page    Page.
 * @param {...Object}                       outputs Job outputs, one for each request in turn; the last one answers
 *                                                  every later request. An output has code, and data_csv when the
 *                                                  job extracted data.
 */
async function mockGeneration( page, ...outputs ) {
	let requests = 0;
	await page.route( '**/admin-ajax.php', async ( route ) => {
		const body = route.request().postData() || '';
		if ( body.includes( 'visualizer-ai-generate' ) ) {
			requests++;
			await route.fulfill( { json: { success: true, data: { workflow_id: 'e2e' } } } );
			return;
		}
		if ( body.includes( 'visualizer-ai-status' ) ) {
			const output = outputs[ Math.min( requests, outputs.length ) - 1 ];
			await route.fulfill( { json: { success: true, data: { status: 'completed', output } } } );
			return;
		}
		await route.fallback();
	} );
}

/**
 * Ask the builder for a new chart.
 *
 * @param {import('@playwright/test').Locator} modal Builder modal.
 */
async function regenerate( modal ) {
	const prompt = modal.getByPlaceholder( 'e.g. Create a grouped bar chart' );
	await prompt.fill( 'Count the rows' );
	await prompt.press( 'Enter' );
}

// Chart code that writes the number of data rows, so a test can see which data the preview used.
const ROW_COUNT_CODE = 'd3.select( container ).append( "p" ).attr( "class", "rows" ).text( "rows: " + data.length );';
// Chart code of a generation: it writes the row count and a mark, so a test can tell it from the saved code.
const GENERATED_CODE = ROW_COUNT_CODE + ' d3.select( container ).append( "p" ).attr( "class", "generated" );';
// The answer of the server to an import of two rows, and the CSV the editor shows for it.
const IMPORTED = { success: true, data: { series: [ { label: 'a', type: 'string' }, { label: 'b', type: 'number' } ], data: [ [ 'x', 1 ], [ 'y', 2 ] ] } };
const IMPORTED_CSV = 'a,b\nstring,number\nx,1\ny,2';
const IMPORT_URL = 'https://example.com/data.csv';

/**
 * Start a URL import in the builder. The URL source belongs to the Pro plan, so the page gets its flag.
 *
 * @param {import('@playwright/test').Page}    page  Page.
 * @param {import('@playwright/test').Locator} modal Builder modal.
 */
async function importUrl( page, modal ) {
	await page.evaluate( () => {
		window.vizAIBuilder.isPro = true;
	} );
	await modal.getByText( 'URL', { exact: true } ).click();
	await modal.getByPlaceholder( IMPORT_URL ).fill( IMPORT_URL );
	await modal.getByText( 'Import URL', { exact: true } ).click();
}

// The same chart code, failing with more than one row.
const TOO_MANY_ROWS_CODE = 'if ( data.length > 1 ) { throw new Error( "too many rows" ); } ' + ROW_COUNT_CODE;
// A generation and a repair each wait two seconds for their job, so their result needs more than the default wait.
const REPAIR_TIMEOUT_MS = 15000;
// The same chart code, failing with one row.
const TOO_FEW_ROWS_CODE = 'if ( data.length < 2 ) { throw new Error( "too few rows" ); } ' + ROW_COUNT_CODE;

/**
 * Save an AI chart with one row and open it in the builder. The chart code must write the row count.
 *
 * @param {import('@wordpress/e2e-test-utils-playwright').Admin} admin Admin utilities.
 * @param {import('@playwright/test').Page}                      page  Page.
 * @param {string}                                               code  Chart code.
 * @return {Promise<{modal: import('@playwright/test').Locator, preview: import('@playwright/test').FrameLocator, chartId: number}>} The builder modal and its preview frame, after the preview shows the row, and the chart ID.
 */
async function openSavedChart( admin, page, code ) {
	await admin.visitAdminPage( 'admin.php?page=visualizer' );
	await waitForLibraryToLoad( page );
	const chartId = await saveAIChart( page, code );

	await admin.visitAdminPage( 'admin.php?page=visualizer' );
	await waitForLibraryToLoad( page );
	await page.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` ).click();
	const modal = page.locator( '.viz-ai-builder-modal' );
	const preview = modal.frameLocator( 'iframe[sandbox="allow-scripts"]' );
	await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 1' );
	return { modal, preview, chartId };
}

/**
 * Open a chart whose code fails with its one saved row, and upload two rows before the builder repairs the code.
 * The check of the two rows stays held, so the test decides when it answers. The repair job can stay held too.
 *
 * @param {import('@wordpress/e2e-test-utils-playwright').Admin} admin      Admin utilities.
 * @param {import('@playwright/test').Page}                      page       Page.
 * @param {string}                                               savedCode  Chart code that fails with one row.
 * @param {string}                                               repairCode Chart code that the repair returns.
 * @param {boolean}                                              holdRepair Whether to hold the status request of the repair job.
 * @return {Promise<{modal: import('@playwright/test').Locator, preview: import('@playwright/test').FrameLocator, checks: Array<import('@playwright/test').Route>, repairs: Array<import('@playwright/test').Route>}>} The builder modal, its preview frame, the held check of the two rows and the held repair status requests.
 */
async function repairWithPendingData( admin, page, savedCode, repairCode, holdRepair = false ) {
	await admin.visitAdminPage( 'admin.php?page=visualizer' );
	await waitForLibraryToLoad( page );
	const chartId = await saveAIChart( page, savedCode );

	await admin.visitAdminPage( 'admin.php?page=visualizer' );
	await waitForLibraryToLoad( page );

	// Hold the first preview, so the saved code does not fail before the new data arrives. Hold each code check.
	const checks = [];
	let firstPreview = null;
	await page.route( '**/D3Renderer/build/iframe.js*', async ( route ) => {
		const frameElement = await route.request().frame().frameElement();
		const hidden = await frameElement.evaluate( ( el ) => !! el.closest( '[style*="-9999px"]' ) );
		if ( hidden ) {
			checks.push( route );
		} else if ( ! firstPreview ) {
			firstPreview = route;
		} else {
			await route.continue();
		}
	} );
	await mockGeneration( page, { code: repairCode } );
	// The hold must exist before the repair starts, or its job can finish first.
	const repairs = holdRepair ? await holdAjax( page, 'visualizer-ai-status' ) : [];

	await page.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` ).click();
	const modal = page.locator( '.viz-ai-builder-modal' );
	await expect.poll( () => firstPreview ).not.toBeNull();

	// New data starts a check of the saved code.
	await modal.locator( 'textarea' ).first().fill( 'a,b\nstring,number\nx,1\ny,2' );
	await expect.poll( () => checks.length ).toBe( 1 );

	// The saved code fails in the preview with the one saved row. That starts the repair.
	await firstPreview.continue();
	return { modal, preview: modal.frameLocator( 'iframe[sandbox="allow-scripts"]' ), checks, repairs };
}

/**
 * Open a chart and start a generation while an upload of two rows runs. The upload finishes during the
 * generation, so the saved code gets the check of the two rows. Then the generation returns its output.
 *
 * @param {import('@wordpress/e2e-test-utils-playwright').Admin} admin  Admin utilities.
 * @param {import('@playwright/test').Page}                      page   Page.
 * @param {{code: string, data_csv?: string}}                    output    Job output of the generation.
 * @param {string}                                               savedCode Chart code of the saved chart. The default fails with more than one row.
 * @return {Promise<{modal: import('@playwright/test').Locator, preview: import('@playwright/test').FrameLocator}>} The builder modal and its preview frame.
 */
async function generateDuringUpload( admin, page, output, savedCode = TOO_MANY_ROWS_CODE ) {
	const { modal, preview } = await openSavedChart( admin, page, savedCode );
	await mockGeneration( page, output );
	const uploads = await holdAjax( page, 'visualizer-ai-upload' );
	const jobs = await holdAjax( page, 'visualizer-ai-status' );

	await modal.locator( 'textarea' ).first().fill( 'a,b\nstring,number\nx,1\ny,2' );
	await expect.poll( () => uploads.length ).toBe( 1 );
	await regenerate( modal );
	await expect.poll( () => jobs.length, { timeout: REPAIR_TIMEOUT_MS } ).toBe( 1 );

	await uploads[ 0 ].continue();
	if ( savedCode === TOO_MANY_ROWS_CODE ) {
		await expect( modal ).toContainText( 'These data changes do not match the current chart' );
	} else {
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
	}
	await jobs[ 0 ].fallback();
	return { modal, preview };
}

/**
 * Open a chart whose saved code fails with each data. Its first preview and the status of each AI job stay held,
 * so the test decides when the saved code fails and when a job answers. The test must release the preview soon:
 * the builder counts a preview without an answer as failed. A job returns code that writes the row count.
 *
 * @param {import('@wordpress/e2e-test-utils-playwright').Admin} admin Admin utilities.
 * @param {import('@playwright/test').Page}                      page  Page.
 * @return {Promise<{modal: import('@playwright/test').Locator, preview: import('@playwright/test').FrameLocator, firstPreview: import('@playwright/test').Route, jobs: Array<import('@playwright/test').Route>}>} The builder modal, its preview frame, the held first preview and the held job status requests.
 */
async function openFailingChart( admin, page ) {
	await admin.visitAdminPage( 'admin.php?page=visualizer' );
	await waitForLibraryToLoad( page );
	const chartId = await saveAIChart( page, 'throw new Error( "boom" );' );

	await admin.visitAdminPage( 'admin.php?page=visualizer' );
	await waitForLibraryToLoad( page );

	let firstPreview = null;
	await page.route( '**/D3Renderer/build/iframe.js*', async ( route ) => {
		if ( firstPreview ) {
			await route.continue();
		} else {
			firstPreview = route;
		}
	} );
	await mockGeneration( page, { code: ROW_COUNT_CODE } );
	const jobs = await holdAjax( page, 'visualizer-ai-status' );

	await page.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` ).click();
	const modal = page.locator( '.viz-ai-builder-modal' );
	await expect.poll( () => firstPreview ).not.toBeNull();
	return { modal, preview: modal.frameLocator( 'iframe[sandbox="allow-scripts"]' ), firstPreview, jobs };
}

test.describe( 'AI Chart Builder preview', () => {
	test( 'runs saved chart code in the sandbox, not in the admin page', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php?page=visualizer' );
		await waitForLibraryToLoad( page );

		// The code changes the title of the top window when it can reach it. The sandbox refuses that access.
		const chartId = await saveAIChart( page, 'd3.select( container ).append( "svg" ).append( "rect" ); try { window.top.document.title = "code ran in the admin page"; } catch ( e ) {}' );

		await admin.visitAdminPage( 'admin.php?page=visualizer' );
		await waitForLibraryToLoad( page );
		const title = await page.title();
		// A library without a D3 chart does not load the settings of the library renderer. The builder has its own.
		await page.evaluate( () => {
			delete window.vizD3Renderer;
		} );
		await page.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` ).click();

		const preview = page.frameLocator( '.viz-ai-builder-modal iframe[sandbox="allow-scripts"]' );
		await expect( preview.locator( 'svg rect' ) ).toHaveCount( 1 );
		expect( await page.title() ).toBe( title );
		// The frame script carries the plugin version, so a browser does not answer with the script of an older version.
		expect( await page.evaluate( () => window.vizAIBuilder.iframeJsUrl ) ).toMatch( /[?&]ver=\d/ );
	} );

	test( 'shows the error that the chart code throws', async ( { admin, page } ) => {
		// The builder asks the AI to fix a failing chart. Answer that request with a failure, so the test stays offline.
		await page.route( '**/admin-ajax.php', async ( route ) => {
			if ( ( route.request().postData() || '' ).includes( 'visualizer-ai-generate' ) ) {
				await route.fulfill( { json: { success: false, data: { message: 'offline' } } } );
				return;
			}
			await route.continue();
		} );
		await admin.visitAdminPage( 'admin.php?page=visualizer' );
		await waitForLibraryToLoad( page );
		const chartId = await saveAIChart( page, 'throw new Error( "boom" );' );

		await admin.visitAdminPage( 'admin.php?page=visualizer' );
		await waitForLibraryToLoad( page );
		await page.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` ).click();

		await expect( page.locator( '.viz-ai-builder-modal' ) ).toContainText( 'Chart error: boom' );
	} );

	test( 'renders in the sandbox when opened from the block editor', async ( { admin, page, requestUtils } ) => {
		await admin.visitAdminPage( 'admin.php?page=visualizer' );
		await waitForLibraryToLoad( page );
		const chartId = await saveAIChart( page, 'd3.select( container ).append( "svg" ).append( "rect" );' );

		// The test site starts with the Classic Editor plugin active.
		await requestUtils.deactivatePlugin( 'classic-editor' );
		try {
			await admin.createNewPost();
			// The Edit control of a D3 chart block calls this function.
			await page.waitForFunction( () => typeof window.vizOpenAIBuilderEdit === 'function' );
			await page.evaluate( ( id ) => window.vizOpenAIBuilderEdit( id ), chartId );

			const preview = page.frameLocator( '.viz-ai-builder-modal iframe[sandbox="allow-scripts"]' );
			await expect( preview.locator( 'svg rect' ) ).toHaveCount( 1 );
			await expect( page.locator( '.viz-ai-builder-modal' ) ).not.toContainText( 'Chart error' );
			expect( await page.evaluate( () => window.vizAIBuilder.iframeJsUrl ) ).toMatch( /[?&]ver=\d/ );
		} finally {
			await requestUtils.activatePlugin( 'classic-editor' );
		}
	} );

	test( 'drops a code save check when newer data arrives during it', async ( { admin, page } ) => {
		const { modal, preview } = await openSavedChart( admin, page, ROW_COUNT_CODE );

		// Hold the upload of the new data, and the code checks.
		const uploads = await holdAjax( page, 'visualizer-ai-upload' );
		const checks = await holdCodeChecks( page );

		await modal.locator( 'textarea' ).first().fill( 'a,b\nstring,number\nx,1\ny,2' );
		await expect.poll( () => uploads.length ).toBe( 1 );

		// Save new code while the upload runs.
		await modal.getByRole( 'button', { name: 'Edit code' } ).click();
		await modal.locator( '.cm-content' ).click();
		await page.keyboard.press( 'ControlOrMeta+a' );
		await page.keyboard.insertText( ROW_COUNT_CODE + ' // edited' );
		await modal.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect.poll( () => checks.length ).toBe( 1 );

		// The upload finishes and starts the check of the new data. That check answers first, then the save check.
		await uploads[ 0 ].continue();
		await expect.poll( () => checks.length ).toBe( 2 );
		await checks[ 1 ].continue();
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
		await checks[ 0 ].continue();
		await expect( page.locator( '[style*="-9999px"]' ) ).toHaveCount( 0 );

		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
	} );

	test( 'drops a data check when code saved with the newer data replaces the chart code', async ( { admin, page } ) => {
		const { modal, preview } = await openSavedChart( admin, page, TOO_MANY_ROWS_CODE );

		const checks = await holdCodeChecks( page );
		// New data starts a check of the saved code.
		await modal.locator( 'textarea' ).first().fill( 'a,b\nstring,number\nx,1\ny,2' );
		await expect.poll( () => checks.length ).toBe( 1 );

		// Code that works with the new data is saved and checked with it, before the data check answers.
		await modal.getByRole( 'button', { name: 'Edit code' } ).click();
		await modal.locator( '.cm-content' ).click();
		await page.keyboard.press( 'ControlOrMeta+a' );
		await page.keyboard.insertText( ROW_COUNT_CODE );
		await modal.getByRole( 'button', { name: 'Save', exact: true } ).click();
		await expect.poll( () => checks.length ).toBe( 2 );
		await checks[ 1 ].continue();
		await expect( modal.getByRole( 'button', { name: 'Edit code' } ) ).toBeVisible();
		await checks[ 0 ].continue();
		await expect( page.locator( '[style*="-9999px"]' ) ).toHaveCount( 0 );

		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
		await expect( modal ).not.toContainText( 'These data changes do not match the current chart' );
	} );

	test( 'drops a data check when a generated chart replaces the chart code', async ( { admin, page } ) => {
		const { modal, preview } = await openSavedChart( admin, page, TOO_MANY_ROWS_CODE );

		const checks = await holdCodeChecks( page );
		await modal.locator( 'textarea' ).first().fill( 'a,b\nstring,number\nx,1\ny,2' );
		await expect.poll( () => checks.length ).toBe( 1 );

		// A chart that works with the new data is generated before the data check answers.
		await mockGeneration( page, { code: ROW_COUNT_CODE } );
		await regenerate( modal );
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
		await checks[ 0 ].continue();
		await expect( page.locator( '[style*="-9999px"]' ) ).toHaveCount( 0 );

		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
		await expect( modal ).not.toContainText( 'These data changes do not match the current chart' );
	} );

	test( 'checks the data a generated chart brings with the generated code', async ( { admin, page } ) => {
		const { modal, preview } = await openSavedChart( admin, page, TOO_MANY_ROWS_CODE );

		// The new chart brings three rows. The saved code fails with them, the new code does not.
		await mockGeneration( page, { code: ROW_COUNT_CODE, data_csv: 'a,b\nstring,number\nx,1\ny,2\nz,3' } );
		await regenerate( modal );

		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 3' );
		await expect( modal ).not.toContainText( 'These data changes do not match the current chart' );
	} );

	test( 'repairs a generated chart that fails with the data it brings', async ( { admin, page } ) => {
		const { modal, preview } = await openSavedChart( admin, page, ROW_COUNT_CODE );

		// The new chart brings three rows and code that fails. The repair request gets code that works.
		await mockGeneration(
			page,
			{ code: 'throw new Error( "boom" );', data_csv: 'a,b\nstring,number\nx,1\ny,2\nz,3' },
			{ code: ROW_COUNT_CODE }
		);
		await regenerate( modal );

		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 3', { timeout: REPAIR_TIMEOUT_MS } );
		await expect( modal ).not.toContainText( 'These data changes do not match the current chart' );
	} );

	test( 'shows data that arrived during a repair with the repaired code', async ( { admin, page } ) => {
		const { modal, preview, checks } = await repairWithPendingData( admin, page, TOO_FEW_ROWS_CODE, ROW_COUNT_CODE );

		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2', { timeout: REPAIR_TIMEOUT_MS } );
		await checks[ 0 ].continue();
		await expect( page.locator( '[style*="-9999px"]' ) ).toHaveCount( 0 );

		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
		await expect( modal ).not.toContainText( 'These data changes do not match the current chart' );
	} );

	test( 'keeps the error of repaired code that fails with data that arrived during the repair', async ( { admin, page } ) => {
		const { modal, checks } = await repairWithPendingData( admin, page, TOO_FEW_ROWS_CODE, TOO_MANY_ROWS_CODE );

		await expect( modal ).toContainText( 'Chart error: too many rows', { timeout: REPAIR_TIMEOUT_MS } );
		await checks[ 0 ].continue();
		await expect( page.locator( '[style*="-9999px"]' ) ).toHaveCount( 0 );

		await expect( modal ).toContainText( 'Chart error: too many rows' );
		await expect( modal.getByRole( 'button', { name: 'Fix', exact: true } ) ).toBeVisible();
	} );

	test( 'shows data whose check failed before the repair finished with the repaired code', async ( { admin, page } ) => {
		// The saved code fails with each data, so the check of the two rows fails while the repair runs.
		const { modal, preview, checks, repairs } = await repairWithPendingData( admin, page, 'throw new Error( "boom" );', ROW_COUNT_CODE, true );
		await checks[ 0 ].continue();
		await expect( modal ).toContainText( 'These data changes do not match the current chart' );
		await expect.poll( () => repairs.length, { timeout: REPAIR_TIMEOUT_MS } ).toBe( 1 );
		await repairs[ 0 ].fallback();

		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
		await expect( modal ).not.toContainText( 'These data changes do not match the current chart' );
	} );

	test( 'shows data that arrived during a generation with the generated chart', async ( { admin, page } ) => {
		const { modal, preview } = await generateDuringUpload( admin, page, { code: ROW_COUNT_CODE } );

		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
		await expect( modal ).not.toContainText( 'These data changes do not match the current chart' );
	} );

	test( 'shows the data of the editor when the generated data cannot be read', async ( { admin, page } ) => {
		const { modal, preview } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		await modal.locator( 'textarea' ).first().fill( 'a,b\nstring,number\nx,1\ny,2' );
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
		await mockGeneration( page, { code: ROW_COUNT_CODE, data_csv: 'a,b\nstring,number\nz,9' } );
		const uploads = await holdAjax( page, 'visualizer-ai-upload' );

		await regenerate( modal );
		await expect.poll( () => uploads.length, { timeout: REPAIR_TIMEOUT_MS } ).toBe( 1 );
		await uploads[ 0 ].fulfill( { json: { success: false, data: { message: 'offline' } } } );

		await expect( modal ).toContainText( 'the extracted data could not be parsed' );
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
	} );

	test( 'keeps data whose check passed during a generation', async ( { admin, page } ) => {
		const { preview } = await generateDuringUpload( admin, page, { code: GENERATED_CODE }, ROW_COUNT_CODE );

		await expect( preview.locator( '.generated' ) ).toHaveCount( 1, { timeout: REPAIR_TIMEOUT_MS } );
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
	} );

	test( 'does not repair the replaced code when its preview fails during a generation', async ( { admin, page } ) => {
		const { modal, preview, firstPreview, jobs } = await openFailingChart( admin, page );
		let generations = 0;
		await page.route( '**/admin-ajax.php', async ( route ) => {
			if ( ( route.request().postData() || '' ).includes( 'visualizer-ai-generate' ) ) {
				generations++;
			}
			await route.fallback();
		} );

		// The job stays held, so the generation runs when the saved code fails.
		await regenerate( modal );
		await firstPreview.continue();
		await expect( modal ).toContainText( 'Chart error: boom' );
		await expect.poll( () => jobs.length, { timeout: REPAIR_TIMEOUT_MS } ).toBe( 1 );
		await jobs[ 0 ].fallback();

		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 1', { timeout: REPAIR_TIMEOUT_MS } );
		expect( generations ).toBe( 1 );
	} );

	test( 'checks data that arrives after a repair with the repaired code', async ( { admin, page } ) => {
		const { modal, preview, firstPreview, jobs } = await openFailingChart( admin, page );
		const uploads = await holdAjax( page, 'visualizer-ai-upload' );
		await modal.locator( 'textarea' ).first().fill( 'a,b\nstring,number\nx,1\ny,2' );
		await expect.poll( () => uploads.length ).toBe( 1 );

		// The saved code fails in the preview. The repair replaces it while the upload runs.
		await firstPreview.continue();
		await expect.poll( () => jobs.length, { timeout: REPAIR_TIMEOUT_MS } ).toBe( 1 );
		await jobs[ 0 ].fallback();
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 1', { timeout: REPAIR_TIMEOUT_MS } );

		await uploads[ 0 ].continue();
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
		await expect( modal ).not.toContainText( 'These data changes do not match the current chart' );
	} );

	test( 'shows data with other column headers that a generated chart brings', async ( { admin, page } ) => {
		const { modal, preview } = await openSavedChart( admin, page, ROW_COUNT_CODE );

		await mockGeneration( page, { code: ROW_COUNT_CODE, data_csv: 'a,b,c\nstring,number,number\nx,1,2\ny,3,4' } );
		await regenerate( modal );

		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
		await expect( modal ).not.toContainText( 'The column headers changed' );
	} );

	test( 'locks the builder until the saved chart loads', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php?page=visualizer' );
		await waitForLibraryToLoad( page );
		const chartId = await saveAIChart( page, ROW_COUNT_CODE );
		await admin.visitAdminPage( 'admin.php?page=visualizer' );
		await waitForLibraryToLoad( page );

		const loads = await holdAjax( page, 'visualizer-ai-fetch' );
		await page.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` ).click();
		const modal = page.locator( '.viz-ai-builder-modal' );
		await expect.poll( () => loads.length ).toBe( 1 );
		const prompt = modal.getByPlaceholder( 'e.g. Create a grouped bar chart' );
		await expect( prompt ).toBeDisabled();

		await loads[ 0 ].continue();
		await expect( prompt ).toBeEnabled();
		await expect( modal.frameLocator( 'iframe[sandbox="allow-scripts"]' ).locator( '.rows' ) ).toHaveText( 'rows: 1' );
	} );

	test( 'locks the code while the chart is published', async ( { admin, page } ) => {
		const { modal } = await openSavedChart( admin, page, ROW_COUNT_CODE );

		const saves = await holdAjax( page, 'visualizer-ai-save' );
		await modal.getByRole( 'button', { name: 'Publish chart' } ).click();
		await expect.poll( () => saves.length ).toBe( 1 );
		await modal.getByText( 'Edit code', { exact: true } ).click();
		await expect( modal.locator( '.cm-content' ) ).toHaveCount( 0 );

		await saves[ 0 ].continue();
		await expect( modal ).toContainText( '[visualizer id=' );
	} );

	test( 'does not repair the chart while it is published', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php?page=visualizer' );
		await waitForLibraryToLoad( page );
		const chartId = await saveAIChart( page, 'throw new Error( "boom" );' );
		await admin.visitAdminPage( 'admin.php?page=visualizer' );
		await waitForLibraryToLoad( page );

		// The automatic repair returns code that fails too, so the builder offers Fix.
		await mockGeneration( page, { code: 'throw new Error( "again" );' } );
		let generations = 0;
		await page.route( '**/admin-ajax.php', async ( route ) => {
			if ( ( route.request().postData() || '' ).includes( 'visualizer-ai-generate' ) ) {
				generations++;
			}
			await route.fallback();
		} );
		await page.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` ).click();
		const modal = page.locator( '.viz-ai-builder-modal' );
		const fix = modal.getByRole( 'button', { name: 'Fix', exact: true } );
		await expect( fix ).toBeVisible( { timeout: REPAIR_TIMEOUT_MS } );
		expect( generations ).toBe( 1 );

		const saves = await holdAjax( page, 'visualizer-ai-save' );
		await modal.getByRole( 'button', { name: 'Publish chart' } ).click();
		await expect.poll( () => saves.length ).toBe( 1 );
		await fix.click();
		await saves[ 0 ].continue();

		await expect( modal ).toContainText( '[visualizer id=' );
		expect( generations ).toBe( 1 );
	} );

	test( 'starts an upload after the upload before it answered', async ( { admin, page } ) => {
		const { modal, preview } = await openSavedChart( admin, page, ROW_COUNT_CODE );

		const uploads = await holdAjax( page, 'visualizer-ai-upload' );
		const csv = modal.locator( 'textarea' ).first();
		await csv.fill( 'a,b\nstring,number\nx,1\ny,2' );
		await expect.poll( () => uploads.length ).toBe( 1 );
		await csv.fill( 'a,b\nstring,number\nx,1\ny,2\nz,3' );
		// The editor waits 700 ms before it uploads an edit.
		await page.waitForTimeout( 1500 );
		expect( uploads.length ).toBe( 1 );

		await uploads[ 0 ].continue();
		await expect.poll( () => uploads.length ).toBe( 2 );
		await uploads[ 1 ].continue();
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 3' );
	} );

	test( 'starts an upload after the upload from before the code editor opened answered', async ( { admin, page } ) => {
		const { modal, preview } = await openSavedChart( admin, page, ROW_COUNT_CODE );

		const uploads = await holdAjax( page, 'visualizer-ai-upload' );
		await modal.locator( 'textarea' ).first().fill( 'a,b\nstring,number\nx,1\ny,2' );
		await expect.poll( () => uploads.length ).toBe( 1 );

		await modal.getByRole( 'button', { name: 'Edit code' } ).click();
		await modal.getByRole( 'button', { name: 'Cancel', exact: true } ).first().click();
		await modal.locator( 'textarea' ).first().fill( 'a,b\nstring,number\nx,1\ny,2\nz,3' );
		// The editor waits 700 ms before it uploads an edit.
		await page.waitForTimeout( 1500 );
		expect( uploads.length ).toBe( 1 );

		await uploads[ 0 ].continue();
		await expect.poll( () => uploads.length ).toBe( 2 );
		await uploads[ 1 ].continue();
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 3' );
	} );

	test( 'keeps an edit that the generation did not get', async ( { admin, page } ) => {
		const { modal, preview } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		await mockGeneration( page, { code: GENERATED_CODE, data_csv: 'a,b\nstring,number\nx,1\ny,2\nz,3' } );
		const jobs = await holdAjax( page, 'visualizer-ai-status' );
		const uploads = await holdAjax( page, 'visualizer-ai-upload' );

		await modal.locator( 'textarea' ).first().fill( 'a,b\nstring,number\nx,1\ny,2' );
		await expect.poll( () => uploads.length ).toBe( 1 );
		await regenerate( modal );
		await expect.poll( () => jobs.length, { timeout: REPAIR_TIMEOUT_MS } ).toBe( 1 );
		const job = page.waitForResponse( ( response ) => response.request() === jobs[ 0 ].request() );
		await jobs[ 0 ].fallback();
		await job;
		// Without an upload before it, the upload of the job starts at once after the job answers.
		await page.waitForTimeout( 1000 );
		expect( uploads.length ).toBe( 1 );

		await uploads[ 0 ].continue();
		await expect( preview.locator( '.generated' ) ).toHaveCount( 1, { timeout: REPAIR_TIMEOUT_MS } );
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
		// The data of the job is older than the edit, so the builder does not upload it.
		expect( uploads.length ).toBe( 1 );
	} );

	test( 'keeps an edit whose upload fails during a generation', async ( { admin, page } ) => {
		const { modal, preview } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		await mockGeneration( page, { code: GENERATED_CODE, data_csv: 'a,b\nstring,number\nx,1\ny,2\nz,3' } );
		const uploads = await holdAjax( page, 'visualizer-ai-upload' );
		const csv = modal.locator( 'textarea' ).first();

		await csv.fill( 'a,b\nstring,number\nx,1\ny,2' );
		await expect.poll( () => uploads.length ).toBe( 1 );
		// A line break changes the text and not the CSV that the upload carries.
		await csv.fill( 'a,b\nstring,number\nx,1\ny,2\n' );
		await regenerate( modal );
		await uploads[ 0 ].fulfill( { json: { success: false, data: { message: 'offline' } } } );

		await expect( preview.locator( '.generated' ) ).toHaveCount( 1, { timeout: REPAIR_TIMEOUT_MS } );
		await expect( csv ).toHaveValue( 'a,b\nstring,number\nx,1\ny,2\n' );
		expect( uploads.length ).toBe( 1 );
	} );

	test( 'uploads the data of a generation after the user removed an edit', async ( { admin, page } ) => {
		const { modal, preview } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		await mockGeneration( page, { code: ROW_COUNT_CODE, data_csv: 'a,b\nstring,number\nx,1\ny,2\nz,3' } );
		const csv = modal.locator( 'textarea' ).first();

		// The empty text follows before the upload of the edit starts.
		await csv.fill( 'a,b\nstring,number\nx,1\ny,2' );
		await csv.fill( '' );
		await regenerate( modal );

		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 3', { timeout: REPAIR_TIMEOUT_MS } );
	} );

	test( 'keeps the first edit of a new chart that the generation did not get', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php?page=visualizer' );
		await waitForLibraryToLoad( page );
		await mockGeneration( page, { code: GENERATED_CODE, data_csv: 'a,b\nstring,number\nx,1\ny,2\nz,3' } );
		const uploads = await holdAjax( page, 'visualizer-ai-upload' );
		await page.locator( '.add-new-chart' ).first().click();
		await page.locator( '.viz-chooser-option--ai' ).click();
		const modal = page.locator( '.viz-ai-builder-modal' );
		await expect.poll( () => uploads.length ).toBe( 1 );

		await modal.locator( 'textarea' ).first().fill( 'a,b\nstring,number\nx,1\ny,2' );
		await regenerate( modal );
		await uploads[ 0 ].continue();
		await expect.poll( () => uploads.length, { timeout: REPAIR_TIMEOUT_MS } ).toBe( 2 );
		await uploads[ 1 ].continue();

		const preview = modal.frameLocator( 'iframe[sandbox="allow-scripts"]' );
		await expect( preview.locator( '.generated' ) ).toHaveCount( 1, { timeout: REPAIR_TIMEOUT_MS } );
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
		expect( uploads.length ).toBe( 2 );
	} );

	test( 'keeps text restored while the upload of an edit waits', async ( { admin, page } ) => {
		const { modal, preview } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		await mockGeneration( page, { code: GENERATED_CODE, data_csv: 'a,b\nstring,number\nx,1\ny,2\nz,3' } );
		const uploads = await holdAjax( page, 'visualizer-ai-upload' );
		const csv = modal.locator( 'textarea' ).first();
		const saved = await csv.inputValue();

		await csv.fill( 'a,b\nstring,number\nx,1\ny,2' );
		await expect.poll( () => uploads.length ).toBe( 1 );
		// The editor has the text of the rows of the builder again, and the upload of the edit still waits.
		await csv.fill( saved );
		await regenerate( modal );
		await uploads[ 0 ].continue();
		await expect.poll( () => uploads.length, { timeout: REPAIR_TIMEOUT_MS } ).toBe( 2 );
		await uploads[ 1 ].continue();

		await expect( preview.locator( '.generated' ) ).toHaveCount( 1, { timeout: REPAIR_TIMEOUT_MS } );
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 1' );
		expect( uploads.length ).toBe( 2 );
	} );

	test( 'keeps an import on a new chart that the generation did not get', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php?page=visualizer' );
		await waitForLibraryToLoad( page );
		await mockGeneration( page, { code: GENERATED_CODE, data_csv: 'a,b\nstring,number\nx,1\ny,2\nz,3' } );
		const imports = await holdAjax( page, 'file_url' );
		const sample = page.waitForResponse( ( response ) => ( response.request().postData() || '' ).includes( 'visualizer-ai-upload' ) );
		await page.locator( '.add-new-chart' ).first().click();
		await page.locator( '.viz-chooser-option--ai' ).click();
		const modal = page.locator( '.viz-ai-builder-modal' );
		await sample;

		await importUrl( page, modal );
		await expect.poll( () => imports.length ).toBe( 1 );
		await regenerate( modal );
		await imports[ 0 ].fulfill( { json: IMPORTED } );

		const preview = modal.frameLocator( 'iframe[sandbox="allow-scripts"]' );
		await expect( preview.locator( '.generated' ) ).toHaveCount( 1, { timeout: REPAIR_TIMEOUT_MS } );
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
		await expect( modal.locator( 'textarea' ).first() ).toHaveValue( IMPORTED_CSV );
	} );

	test( 'uploads the data of a generation after an import failed', async ( { admin, page } ) => {
		const { modal, preview } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		await mockGeneration( page, { code: ROW_COUNT_CODE, data_csv: 'a,b\nstring,number\nx,1\ny,2\nz,3' } );
		const imports = await holdAjax( page, 'file_url' );

		await importUrl( page, modal );
		await expect.poll( () => imports.length ).toBe( 1 );
		await imports[ 0 ].fulfill( { json: { success: false, data: { message: 'offline' } } } );
		await expect( modal ).toContainText( 'offline' );
		await regenerate( modal );

		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 3', { timeout: REPAIR_TIMEOUT_MS } );
	} );

	test( 'uploads the data of a generation that started before the sample data loaded', async ( { admin, page } ) => {
		await admin.visitAdminPage( 'admin.php?page=visualizer' );
		await waitForLibraryToLoad( page );
		await mockGeneration( page, { code: ROW_COUNT_CODE, data_csv: 'a,b\nstring,number\nx,1\ny,2\nz,3' } );
		const uploads = await holdAjax( page, 'visualizer-ai-upload' );
		await page.locator( '.add-new-chart' ).first().click();
		await page.locator( '.viz-chooser-option--ai' ).click();
		const modal = page.locator( '.viz-ai-builder-modal' );
		await expect.poll( () => uploads.length ).toBe( 1 );

		await regenerate( modal );
		await uploads[ 0 ].continue();
		await expect.poll( () => uploads.length, { timeout: REPAIR_TIMEOUT_MS } ).toBe( 2 );
		await uploads[ 1 ].continue();
		await expect( modal.frameLocator( 'iframe[sandbox="allow-scripts"]' ).locator( '.rows' ) ).toHaveText( 'rows: 3', { timeout: REPAIR_TIMEOUT_MS } );
	} );

	test( 'uploads text restored while the upload of an edit is pending', async ( { admin, page } ) => {
		const { modal, preview } = await openSavedChart( admin, page, ROW_COUNT_CODE );

		const uploads = await holdAjax( page, 'visualizer-ai-upload' );
		const csv = modal.locator( 'textarea' ).first();
		const saved = await csv.inputValue();
		await csv.fill( IMPORTED_CSV );
		await expect.poll( () => uploads.length ).toBe( 1 );
		await csv.fill( saved );

		await uploads[ 0 ].continue();
		await expect.poll( () => uploads.length ).toBe( 2 );
		await uploads[ 1 ].continue();
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 1' );
	} );

	test( 'uploads the saved text again after an import', async ( { admin, page } ) => {
		const { modal, preview } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		await page.route( '**/admin-ajax.php', async ( route ) => {
			if ( ( route.request().postData() || '' ).includes( 'file_url' ) ) {
				await route.fulfill( { json: IMPORTED } );
			} else {
				await route.fallback();
			}
		} );

		const csv = modal.locator( 'textarea' ).first();
		const saved = await csv.inputValue();
		await importUrl( page, modal );
		await expect( csv ).toHaveValue( IMPORTED_CSV );
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );

		await csv.fill( saved );
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 1' );
	} );

	test( 'locks the data source during an import', async ( { admin, page } ) => {
		const { modal, preview } = await openSavedChart( admin, page, ROW_COUNT_CODE );

		const imports = await holdAjax( page, 'file_url' );
		await importUrl( page, modal );
		await expect.poll( () => imports.length ).toBe( 1 );
		await modal.getByText( 'Manual', { exact: true } ).click();
		await expect( modal.getByPlaceholder( IMPORT_URL ) ).toBeDisabled();

		await imports[ 0 ].fulfill( { json: IMPORTED } );
		await expect( modal.locator( 'textarea' ).first() ).toHaveValue( IMPORTED_CSV );
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
	} );

	test( 'publishes after the upload before it answered', async ( { admin, page } ) => {
		const { modal } = await openSavedChart( admin, page, ROW_COUNT_CODE );

		const uploads = await holdAjax( page, 'visualizer-ai-upload' );
		let saves = 0;
		await page.route( '**/admin-ajax.php', async ( route ) => {
			if ( ( route.request().postData() || '' ).includes( 'visualizer-ai-save' ) ) {
				saves++;
			}
			await route.fallback();
		} );
		await modal.locator( 'textarea' ).first().fill( IMPORTED_CSV );
		await expect.poll( () => uploads.length ).toBe( 1 );
		await modal.getByRole( 'button', { name: 'Publish chart' } ).click();
		// Without a write before it, Publish starts at once.
		await page.waitForTimeout( 1000 );
		expect( saves ).toBe( 0 );

		await uploads[ 0 ].continue();
		await expect( modal ).toContainText( '[visualizer id=' );
		expect( saves ).toBe( 1 );
	} );

	test( 'publishes an edit made just before Publish', async ( { admin, page } ) => {
		const { modal, preview, chartId } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		// Publish comes before the 700 ms wait of the edit ends.
		await modal.locator( 'textarea' ).first().fill( IMPORTED_CSV );
		await modal.getByRole( 'button', { name: 'Publish chart' } ).click();
		await expect( modal ).toContainText( '[visualizer id=' );
		await modal.getByRole( 'button', { name: 'Done' } ).click();
		await waitForLibraryToLoad( page );

		await page.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` ).click();
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
		await expect( modal.locator( 'textarea' ).first() ).toHaveValue( IMPORTED_CSV );
	} );

	test( 'uploads an edit made after Publish when Done closes the builder', async ( { admin, page } ) => {
		const { modal, preview, chartId } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		await modal.getByRole( 'button', { name: 'Publish chart' } ).click();
		await expect( modal ).toContainText( '[visualizer id=' );
		let uploads = 0;
		page.on( 'request', ( request ) => {
			if ( ( request.postData() || '' ).includes( 'visualizer-ai-upload' ) ) uploads++;
		} );
		// Done comes before the 700 ms wait of the edit ends.
		await modal.locator( 'textarea' ).first().fill( IMPORTED_CSV );
		const done = modal.getByRole( 'button', { name: 'Done' } );
		await done.waitFor();
		expect( uploads ).toBe( 0 );
		await done.click();
		await waitForLibraryToLoad( page );

		await page.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` ).click();
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
	} );

	test( 'does not close a builder opened again after Cancel ended a Done that waited', async ( { admin, page } ) => {
		const { modal, chartId } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		await modal.getByRole( 'button', { name: 'Publish chart' } ).click();
		await expect( modal ).toContainText( '[visualizer id=' );
		const held = [];
		await page.route( '**/admin-ajax.php', async ( route ) => {
			if ( ! held.length && ( route.request().postData() || '' ).includes( 'visualizer-ai-upload' ) ) {
				held.push( route );
			} else {
				await route.fallback();
			}
		} );
		await modal.locator( 'textarea' ).first().fill( IMPORTED_CSV );
		await modal.getByRole( 'button', { name: 'Done' } ).click();
		await expect.poll( () => held.length ).toBe( 1 );
		await modal.getByRole( 'button', { name: 'Cancel' } ).click();
		await expect( modal ).toBeHidden();

		await page.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` ).click();
		await expect( modal ).toBeVisible();
		await held[ 0 ].fulfill( { json: IMPORTED } );
		await page.waitForTimeout( 1000 );
		await expect( modal ).toBeVisible();
	} );

	test( 'keeps the builder open on Done when the upload of an edit fails', async ( { admin, page } ) => {
		const { modal, preview, chartId } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		await modal.getByRole( 'button', { name: 'Publish chart' } ).click();
		await expect( modal ).toContainText( '[visualizer id=' );
		let refuseUpload = true;
		await page.route( '**/admin-ajax.php', async ( route ) => {
			if ( refuseUpload && ( route.request().postData() || '' ).includes( 'visualizer-ai-upload' ) ) {
				await route.fulfill( { json: { success: false, data: { message: 'Upload refused.' } } } );
			} else {
				await route.fallback();
			}
		} );
		await modal.locator( 'textarea' ).first().fill( IMPORTED_CSV );
		await modal.getByRole( 'button', { name: 'Done' } ).click();
		await expect( modal ).toContainText( 'Your latest data changes were not saved' );

		refuseUpload = false;
		await modal.getByRole( 'button', { name: 'Done' } ).click();
		await expect( modal ).toBeHidden();
		await waitForLibraryToLoad( page );

		await page.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` ).click();
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
	} );

	test( 'uploads a failed edit on Publish after a switch to the URL tab after the failure', async ( { admin, page } ) => {
		const { modal, preview, chartId } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		await page.evaluate( () => {
			window.vizAIBuilder.isPro = true;
		} );
		const held = [];
		await page.route( '**/admin-ajax.php', async ( route ) => {
			if ( ! held.length && ( route.request().postData() || '' ).includes( 'visualizer-ai-upload' ) ) {
				held.push( route );
			} else {
				await route.fallback();
			}
		} );
		await modal.locator( 'textarea' ).first().fill( IMPORTED_CSV );
		await expect.poll( () => held.length ).toBe( 1 );
		await held[ 0 ].fulfill( { json: { success: false, data: { message: 'Upload refused.' } } } );
		await expect( modal ).toContainText( 'Upload refused.' );
		await modal.getByText( 'URL', { exact: true } ).click();

		await modal.getByRole( 'button', { name: 'Publish chart' } ).click();
		await expect( modal ).toContainText( '[visualizer id=' );
		await modal.getByRole( 'button', { name: 'Done' } ).click();
		await waitForLibraryToLoad( page );

		await page.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` ).click();
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
	} );

	test( 'uploads a failed edit on Publish after a switch to the URL tab before the failure', async ( { admin, page } ) => {
		const { modal, preview, chartId } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		await page.evaluate( () => {
			window.vizAIBuilder.isPro = true;
		} );
		const held = [];
		await page.route( '**/admin-ajax.php', async ( route ) => {
			if ( ! held.length && ( route.request().postData() || '' ).includes( 'visualizer-ai-upload' ) ) {
				held.push( route );
			} else {
				await route.fallback();
			}
		} );
		await modal.locator( 'textarea' ).first().fill( IMPORTED_CSV );
		await expect.poll( () => held.length ).toBe( 1 );
		await modal.getByText( 'URL', { exact: true } ).click();
		await held[ 0 ].fulfill( { json: { success: false, data: { message: 'Upload refused.' } } } );
		await expect( modal ).toContainText( 'Upload refused.' );

		await modal.getByRole( 'button', { name: 'Publish chart' } ).click();
		await expect( modal ).toContainText( '[visualizer id=' );
		await modal.getByRole( 'button', { name: 'Done' } ).click();
		await waitForLibraryToLoad( page );

		await page.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` ).click();
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
	} );

	test( 'reports an edit whose upload failed on Publish and uploads it on the next Publish', async ( { admin, page } ) => {
		const { modal, preview, chartId } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		let refuseUpload = true;
		await page.route( '**/admin-ajax.php', async ( route ) => {
			if ( refuseUpload && ( route.request().postData() || '' ).includes( 'visualizer-ai-upload' ) ) {
				await route.fulfill( { json: { success: false, data: { message: 'Upload refused.' } } } );
			} else {
				await route.fallback();
			}
		} );
		await modal.locator( 'textarea' ).first().fill( IMPORTED_CSV );
		await modal.getByRole( 'button', { name: 'Publish chart' } ).click();

		await expect( modal ).toContainText( 'your latest data changes were not saved' );
		await expect( modal ).not.toContainText( '[visualizer id=' );

		refuseUpload = false;
		await modal.getByRole( 'button', { name: 'Publish chart' } ).click();
		await expect( modal ).toContainText( '[visualizer id=' );
		await modal.getByRole( 'button', { name: 'Done' } ).click();
		await waitForLibraryToLoad( page );

		await page.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` ).click();
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
	} );

	test( 'does not upload an older edit again on Publish after a newer edit was uploaded', async ( { admin, page } ) => {
		const { modal, preview, chartId } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		const held = [];
		await page.route( '**/admin-ajax.php', async ( route ) => {
			if ( ! held.length && ( route.request().postData() || '' ).includes( 'visualizer-ai-upload' ) ) {
				held.push( route );
			} else {
				await route.fallback();
			}
		} );
		const csv = modal.locator( 'textarea' ).first();
		await csv.fill( 'a,b\nstring,number\nx,1\ny,2\nz,3' );
		await expect.poll( () => held.length ).toBe( 1 );
		// The newer edit waits in the queue behind the older upload, which then fails.
		await csv.fill( IMPORTED_CSV );
		await page.waitForTimeout( 1000 );
		await held[ 0 ].fulfill( { json: { success: false, data: { message: 'Upload refused.' } } } );
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );

		await modal.getByRole( 'button', { name: 'Publish chart' } ).click();
		await expect( modal ).toContainText( '[visualizer id=' );
		await modal.getByRole( 'button', { name: 'Done' } ).click();
		await waitForLibraryToLoad( page );

		await page.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` ).click();
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
	} );

	test( 'uploads the newer edit on Publish after the uploads of both edits failed', async ( { admin, page } ) => {
		const { modal, preview, chartId } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		const held = [];
		let refuseUpload = true;
		await page.route( '**/admin-ajax.php', async ( route ) => {
			if ( refuseUpload && ( route.request().postData() || '' ).includes( 'visualizer-ai-upload' ) ) {
				held.push( route );
			} else {
				await route.fallback();
			}
		} );
		const csv = modal.locator( 'textarea' ).first();
		await csv.fill( 'a,b\nstring,number\nx,1\ny,2\nz,3' );
		await expect.poll( () => held.length ).toBe( 1 );
		// The newer edit waits in the queue behind the older upload, and both fail.
		await csv.fill( IMPORTED_CSV );
		await page.waitForTimeout( 1000 );
		await held[ 0 ].fulfill( { json: { success: false, data: { message: 'Upload refused.' } } } );
		await expect.poll( () => held.length ).toBe( 2 );
		await held[ 1 ].fulfill( { json: { success: false, data: { message: 'Upload refused.' } } } );

		refuseUpload = false;
		await modal.getByRole( 'button', { name: 'Publish chart' } ).click();
		await expect( modal ).toContainText( '[visualizer id=' );
		await modal.getByRole( 'button', { name: 'Done' } ).click();
		await waitForLibraryToLoad( page );

		await page.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` ).click();
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
	} );

	test( 'uploads an edit once on Publish when it came back while its failed upload ran', async ( { admin, page } ) => {
		const { modal } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		const held = [];
		let uploads = 0;
		await page.route( '**/admin-ajax.php', async ( route ) => {
			if ( ( route.request().postData() || '' ).includes( 'csv_string' ) ) {
				uploads++;
				if ( ! held.length ) {
					held.push( route );
					return;
				}
			}
			await route.fallback();
		} );
		const csv = modal.locator( 'textarea' ).first();
		await csv.fill( IMPORTED_CSV );
		await expect.poll( () => held.length ).toBe( 1 );
		// The other edit waits in the queue, then the first text comes back and its upload fails during the debounce.
		await csv.fill( 'a,b\nstring,number\nx,1\ny,2\nz,3' );
		await page.waitForTimeout( 1000 );
		await csv.fill( IMPORTED_CSV );
		await held[ 0 ].fulfill( { json: { success: false, data: { message: 'Upload refused.' } } } );
		// Publish must follow the failure, within the debounce of the reverted edit.
		await expect( modal ).toContainText( 'Upload refused.' );

		await modal.getByRole( 'button', { name: 'Publish chart' } ).click();
		await expect( modal ).toContainText( '[visualizer id=' );
		await page.waitForTimeout( 1000 );
		expect( uploads ).toBe( 3 );
	} );

	test( 'does not upload an edit again on Publish when its text came back and uploaded after its failure', async ( { admin, page } ) => {
		const { modal } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		const held = [];
		let uploads = 0;
		await page.route( '**/admin-ajax.php', async ( route ) => {
			if ( ( route.request().postData() || '' ).includes( 'csv_string' ) ) {
				uploads++;
				if ( ! held.length ) {
					held.push( route );
					return;
				}
			}
			await route.fallback();
		} );
		const csv = modal.locator( 'textarea' ).first();
		await csv.fill( IMPORTED_CSV );
		await expect.poll( () => held.length ).toBe( 1 );
		// The other edit and the first text again both wait in the queue behind the first upload, which then fails.
		await csv.fill( 'a,b\nstring,number\nx,1\ny,2\nz,3' );
		await page.waitForTimeout( 1000 );
		await csv.fill( IMPORTED_CSV );
		await page.waitForTimeout( 1000 );
		await held[ 0 ].fulfill( { json: { success: false, data: { message: 'Upload refused.' } } } );
		await expect.poll( () => uploads ).toBe( 3 );

		await modal.getByRole( 'button', { name: 'Publish chart' } ).click();
		await expect( modal ).toContainText( '[visualizer id=' );
		expect( uploads ).toBe( 3 );
	} );

	test( 'uploads an edit again on Publish when only whitespace changed during its failed upload', async ( { admin, page } ) => {
		const { modal } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		const held = [];
		await page.route( '**/admin-ajax.php', async ( route ) => {
			if ( ! held.length && ( route.request().postData() || '' ).includes( 'visualizer-ai-upload' ) ) {
				held.push( route );
			} else {
				await route.fallback();
			}
		} );
		const csv = modal.locator( 'textarea' ).first();
		await csv.fill( IMPORTED_CSV );
		await expect.poll( () => held.length ).toBe( 1 );
		await csv.fill( IMPORTED_CSV + '\n' );
		await held[ 0 ].fulfill( { json: { success: false, data: { message: 'Upload refused.' } } } );

		await modal.getByRole( 'button', { name: 'Publish chart' } ).click();
		await expect( modal ).toContainText( '[visualizer id=' );
	} );

	test( 'does not upload a failed edit on Publish after an import replaced it', async ( { admin, page } ) => {
		const { modal } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		const held = [];
		let uploads = 0;
		await page.route( '**/admin-ajax.php', async ( route ) => {
			const body = route.request().postData() || '';
			if ( body.includes( 'file_url' ) ) {
				await route.fulfill( { json: IMPORTED } );
			} else if ( body.includes( 'csv_string' ) ) {
				uploads++;
				if ( ! held.length ) {
					held.push( route );
				} else {
					await route.fallback();
				}
			} else {
				await route.fallback();
			}
		} );
		await modal.locator( 'textarea' ).first().fill( 'a,b\nstring,number\nx,1\ny,2\nz,3' );
		await expect.poll( () => held.length ).toBe( 1 );
		// The import waits in the queue behind the edit, which then fails.
		await importUrl( page, modal );
		await held[ 0 ].fulfill( { json: { success: false, data: { message: 'Upload refused.' } } } );
		await expect( modal.locator( 'textarea' ).first() ).toHaveValue( IMPORTED_CSV );

		await modal.getByRole( 'button', { name: 'Publish chart' } ).click();
		await expect( modal ).toContainText( '[visualizer id=' );
		expect( uploads ).toBe( 1 );
	} );

	test( 'shows the rows of an upload that answered before the builder closed', async ( { admin, page } ) => {
		const { modal, preview, chartId } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		await modal.locator( 'textarea' ).first().fill( IMPORTED_CSV );
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
		await modal.getByRole( 'button', { name: 'Cancel', exact: true } ).click();
		await expect( modal ).toHaveCount( 0 );

		await page.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` ).click();
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
		await expect( modal.locator( 'textarea' ).first() ).toHaveValue( IMPORTED_CSV );
	} );

	test( 'shows the rows of an upload that answers after the builder opened again', async ( { admin, page } ) => {
		const { modal, preview, chartId } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		const uploads = await holdAjax( page, 'visualizer-ai-upload' );
		await modal.locator( 'textarea' ).first().fill( IMPORTED_CSV );
		await expect.poll( () => uploads.length ).toBe( 1 );
		await modal.getByRole( 'button', { name: 'Cancel', exact: true } ).click();
		await expect( modal ).toHaveCount( 0 );

		await page.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` ).click();
		await expect( modal ).toHaveCount( 1 );
		await uploads[ 0 ].continue();
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );
		await expect( modal.locator( 'textarea' ).first() ).toHaveValue( IMPORTED_CSV );
	} );

	test( 'keeps the rows of the data editor when the code editor closes', async ( { admin, page } ) => {
		const { modal, preview } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		const csv = modal.locator( 'textarea' ).first();
		await csv.fill( IMPORTED_CSV );
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );

		await modal.getByRole( 'button', { name: 'Edit code' } ).click();
		await modal.getByRole( 'button', { name: 'Cancel', exact: true } ).first().click();
		await expect( csv ).toHaveValue( IMPORTED_CSV );
	} );

	test( 'does not upload the data of a generation after the builder closes', async ( { admin, page } ) => {
		const { modal } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		await mockGeneration( page, { code: ROW_COUNT_CODE, data_csv: 'a,b\nstring,number\nx,1\ny,2' } );
		const jobs = await holdAjax( page, 'visualizer-ai-status' );
		let uploads = 0;
		await page.route( '**/admin-ajax.php', async ( route ) => {
			if ( ( route.request().postData() || '' ).includes( 'visualizer-ai-upload' ) ) {
				uploads++;
			}
			await route.fallback();
		} );

		await regenerate( modal );
		await expect.poll( () => jobs.length, { timeout: REPAIR_TIMEOUT_MS } ).toBe( 1 );
		await modal.getByRole( 'button', { name: 'Cancel', exact: true } ).click();
		await expect( modal ).toHaveCount( 0 );

		const job = page.waitForResponse( ( response ) => response.request() === jobs[ 0 ].request() );
		await jobs[ 0 ].fallback();
		await job;
		// The upload of a builder that is still open starts at once after the job answers.
		await page.waitForTimeout( 1000 );
		expect( uploads ).toBe( 0 );
	} );

	test( 'uploads an edit after a generation returned the data that the editor has', async ( { admin, page } ) => {
		const { modal, preview } = await openSavedChart( admin, page, ROW_COUNT_CODE );
		const twoRows = 'a,b\nstring,number\nx,1\ny,2';
		const csv = modal.locator( 'textarea' ).first();
		await csv.fill( twoRows );
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 2' );

		await mockGeneration( page, { code: GENERATED_CODE, data_csv: twoRows } );
		await regenerate( modal );
		await expect( preview.locator( '.generated' ) ).toHaveCount( 1, { timeout: REPAIR_TIMEOUT_MS } );
		await expect( csv ).toBeEnabled();

		await csv.fill( twoRows + '\nz,3' );
		await expect( preview.locator( '.rows' ) ).toHaveText( 'rows: 3' );
	} );
} );
