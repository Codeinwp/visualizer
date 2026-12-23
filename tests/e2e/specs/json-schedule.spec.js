/**
 * WordPress dependencies
 */
const { test, expect } = require( '@wordpress/e2e-test-utils-playwright' );

/**
 * Internal dependencies
 */
const {
	CHART_JS_LABELS,
	deleteAllCharts,
	selectChartAdmin,
} = require( '../utils/common' );

async function chooseSchedule( chartEditor, select, hours ) {
	await chartEditor
		.locator( select )
		.evaluate( ( node, value ) => {
			node.value = value;
		}, hours );
}

// Press a Save Schedule button and return the schedule it sent.
async function saveSchedule( page, chartEditor, button ) {
	const [ request ] = await Promise.all( [
		page.waitForRequest(
			( candidate ) =>
				candidate.url().includes( '/wp-admin/admin-ajax.php' ) &&
				candidate.method() === 'POST' &&
				new URLSearchParams( candidate.postData() || '' ).get(
					'action'
				) === 'visualizer-json-set-schedule'
		),
		chartEditor
			.locator( button )
			.evaluate( ( node ) => node.click() ),
	] );
	const response = await request.response();
	expect( response.ok() ).toBe( true );

	return new URLSearchParams( request.postData() ).get( 'time' );
}

test.describe( 'JSON schedule', () => {
	test.beforeEach( async ( { requestUtils, page } ) => {
		await deleteAllCharts( requestUtils );
		page.setDefaultTimeout( 30000 );
		page.setDefaultNavigationTimeout( 60000 );
	} );

	test( 'each Save Schedule button saves the schedule of its own tab', async ( {
		admin,
		baseURL,
		context,
		page,
	} ) => {
		test.setTimeout( 180000 );

		await context.addCookies( [
			{
				name: 'visualizer_e2e_woocommerce_schedule',
				value: '1',
				url: baseURL,
			},
		] );

		await admin.visitAdminPage(
			'admin.php?page=visualizer&vaction=addnew'
		);
		await page
			.getByRole( 'button', { name: 'Classic Builder Step-by-step' } )
			.click();

		const chartEditor = page.frameLocator( 'iframe' );
		await selectChartAdmin( chartEditor, CHART_JS_LABELS.table );
		// The buttons work once the editor script has bound its handlers.
		await expect
			.poll(
				() =>
					chartEditor
						.locator( '#woo-chart-save-button' )
						.evaluate(
							( node ) =>
								!! window.jQuery?._data( node, 'events' )?.click
						),
				{ timeout: 30000 }
			)
			.toBe( true );

		await chooseSchedule( chartEditor, '#vz-json-time', '1' );
		await chooseSchedule( chartEditor, '#vz-woo-time', '24' );
		await chartEditor
			.locator( '#vz-woo-source' )
			.evaluate( ( node ) => {
				node.value = 'orders/totals';
				node.click();
			} );

		expect(
			await saveSchedule( page, chartEditor, '#json-chart-save-button' )
		).toBe( '1' );
		expect(
			await saveSchedule( page, chartEditor, '#woo-chart-save-button' )
		).toBe( '24' );

		const chartId = await chartEditor
			.locator( '#visualizer-chart-id' )
			.getAttribute( 'data-id' );
		await chartEditor
			.getByRole( 'button', { name: 'Create Chart' } )
			.click();
		await expect(
			page.getByRole( 'heading', { name: 'Visualizer Library' } )
		).toBeVisible( { timeout: 30000 } );

		// The editor opens with the saved schedule.
		await page
			.locator( `.visualizer-chart-edit[data-chart="${ chartId }"]` )
			.click();
		await chartEditor
			.locator( '#vz-woo-time' )
			.waitFor( { state: 'attached', timeout: 30000 } );
		await expect( chartEditor.locator( '#vz-woo-time' ) ).toHaveValue(
			'24'
		);
	} );
} );
