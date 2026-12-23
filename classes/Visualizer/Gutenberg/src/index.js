/**
 * Block dependencies
 */
import EditorArea from './Editor.js';

import './style.scss';

/**
 * Internal block libraries
 */
const { __ } = wp.i18n;

const { registerBlockType } = wp.blocks;

// An isolated block editor page (WordPress 7.2+ in Chrome) cannot be called from the chart window,
// so the window messages the page instead; hand that to the open chart window's handler.
window.addEventListener( 'message', ( event ) => {
	if ( event.origin !== window.location.origin || ! event.data || undefined === event.data.visualizerSendToEditor ) {
		return;
	}
	if ( 'function' === typeof window.send_to_editor ) {
		window.send_to_editor( event.data.visualizerSendToEditor );
	}
}, false );

/**
 * Register block
 */
export default registerBlockType( 'visualizer/chart', {

	// Block Title
	title: __( 'Visualizer Chart' ),

	// Block Description
	description: __( 'A simple, easy to use and quite powerful tool to create, manage and embed interactive charts into your WordPress posts and pages.' ),

	// Block Category
	category: 'common',

	// Block Icon
	icon: 'chart-pie',

	// Block Keywords
	keywords: [
		__( 'Visualizer' ),
		__( 'Chart' ),
		__( 'Google Charts' )
	],
	attributes: {
		id: {
			type: 'number'
		},
		lazy: {
            default: '-1',
			type: 'string'
		},
		route: {
			type: 'string'
		}
	},
	supports: {
		customClassName: false
	},

	// Defining the edit interface
	edit: EditorArea,

	// Defining the front-end interface
	save() {

		// Rendering in PHP
		return null;
	}
});
