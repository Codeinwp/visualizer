/**
 * External dependencies
 */
import { v4 as uuidv4 } from 'uuid';

/**
 * WordPress dependencies
 */
const {
	Component,
	Fragment,
	createRef
} = wp.element;

// CSS colour keywords: the named colours, transparent and currentcolor (same list as the PHP side).
const COLOR_KEYWORDS = [
	'aliceblue', 'antiquewhite', 'aqua', 'aquamarine', 'azure', 'beige', 'bisque', 'black',
	'blanchedalmond', 'blue', 'blueviolet', 'brown', 'burlywood', 'cadetblue', 'chartreuse',
	'chocolate', 'coral', 'cornflowerblue', 'cornsilk', 'crimson', 'cyan', 'darkblue', 'darkcyan',
	'darkgoldenrod', 'darkgray', 'darkgreen', 'darkgrey', 'darkkhaki', 'darkmagenta', 'darkolivegreen',
	'darkorange', 'darkorchid', 'darkred', 'darksalmon', 'darkseagreen', 'darkslateblue',
	'darkslategray', 'darkslategrey', 'darkturquoise', 'darkviolet', 'deeppink', 'deepskyblue',
	'dimgray', 'dimgrey', 'dodgerblue', 'firebrick', 'floralwhite', 'forestgreen', 'fuchsia',
	'gainsboro', 'ghostwhite', 'gold', 'goldenrod', 'gray', 'green', 'greenyellow', 'grey', 'honeydew',
	'hotpink', 'indianred', 'indigo', 'ivory', 'khaki', 'lavender', 'lavenderblush', 'lawngreen',
	'lemonchiffon', 'lightblue', 'lightcoral', 'lightcyan', 'lightgoldenrodyellow', 'lightgray',
	'lightgreen', 'lightgrey', 'lightpink', 'lightsalmon', 'lightseagreen', 'lightskyblue',
	'lightslategray', 'lightslategrey', 'lightsteelblue', 'lightyellow', 'lime', 'limegreen', 'linen',
	'magenta', 'maroon', 'mediumaquamarine', 'mediumblue', 'mediumorchid', 'mediumpurple',
	'mediumseagreen', 'mediumslateblue', 'mediumspringgreen', 'mediumturquoise', 'mediumvioletred',
	'midnightblue', 'mintcream', 'mistyrose', 'moccasin', 'navajowhite', 'navy', 'oldlace', 'olive',
	'olivedrab', 'orange', 'orangered', 'orchid', 'palegoldenrod', 'palegreen', 'paleturquoise',
	'palevioletred', 'papayawhip', 'peachpuff', 'peru', 'pink', 'plum', 'powderblue', 'purple',
	'rebeccapurple', 'red', 'rosybrown', 'royalblue', 'saddlebrown', 'salmon', 'sandybrown', 'seagreen',
	'seashell', 'sienna', 'silver', 'skyblue', 'slateblue', 'slategray', 'slategrey', 'snow',
	'springgreen', 'steelblue', 'tan', 'teal', 'thistle', 'tomato', 'turquoise', 'violet', 'wheat',
	'white', 'whitesmoke', 'yellow', 'yellowgreen', 'transparent', 'currentcolor',
];
// Hex, rgb()/rgba()/hsl()/hsla() with three components and an optional alpha, as the colour pickers save them (same rules as the PHP side).
const COLOR_PART = '[-+]?(?:\\d+|\\d*\\.\\d+)(?:e[-+]?\\d+)?(?:%|deg|grad|rad|turn)?';
const COLOR_COMMAS = `${ COLOR_PART }\\s*,\\s*${ COLOR_PART }\\s*,\\s*${ COLOR_PART }(?:\\s*,\\s*${ COLOR_PART })?`;
const COLOR_SPACES = `${ COLOR_PART }\\s+${ COLOR_PART }\\s+${ COLOR_PART }(?:\\s*/\\s*${ COLOR_PART })?`;
const COLOR_FUNCTION_PATTERN = new RegExp( `^(?:#(?:[0-9a-f]{3,4}|[0-9a-f]{6}|[0-9a-f]{8})|(?:rgba?|hsla?)\\(\\s*(?:${ COLOR_COMMAS }|${ COLOR_SPACES })\\s*\\))$`, 'i' );
const isColor = ( value ) => COLOR_FUNCTION_PATTERN.test( value ) || COLOR_KEYWORDS.includes( value.toLowerCase() );
// A number as the rotation field (an HTML number input) saves it, e.g. 45, -12.5, .5 or 1e2.
const NUMBER_PATTERN = /^-?(?:\d+|\d*\.\d+)(?:e[-+]?\d+)?$/i;

/**
 * Build the declarations for one customcss element, keeping only well-formed values.
 *
 * @param {{color?: string, 'background-color'?: string, transform?: (string|number)}} element The customcss element.
 * @return {string} CSS declarations.
 */
const cssDeclarations = ( element ) => {
	const valueOf = ( value, isValid ) => {
		if ( 'string' !== typeof value && 'number' !== typeof value ) {
			return '';
		}
		value = String( value ).trim();
		return isValid( value ) ? value : '';
	};
	const color = valueOf( element.color, isColor );
	const background = valueOf( element['background-color'], isColor );
	const transform = valueOf( element.transform, ( value ) => NUMBER_PATTERN.test( value ) );

	return `
								${ color ? `color: ${ color } !important;` : '' }
								${ background ? `background-color: ${ background } !important;` : '' }
								${ transform ? `transform: rotate( ${ transform }deg ) !important;` : '' }
	`;
};

class DataTables extends Component {
	constructor() {
		super( ...arguments );

		this.initDataTable = this.initDataTable.bind( this );
		this.dataRenderer = this.dataRenderer.bind( this );

		this.table;
		this.tableRef = createRef();
		this.uniqueId = uuidv4();
	}

	componentDidMount() {
		this.initDataTable( this.props.columns, this.props.rows );
	};

	componentWillUnmount() {
		this.table.destroy();
	}

	componentDidUpdate( prevProps ) {
		if ( this.props !== prevProps ) {
			if ( this.props.options.responsive_bool !== prevProps.options.responsive_bool ) {
				if ( 'true' === prevProps.options.responsive_bool ) {
					this.tableRef.current.classList.remove( 'collapsed' );
				}
			}

			this.table.destroy();
			this.tableRef.current.innerHTML = '';
			this.initDataTable( this.props.columns, this.props.rows );
		}
	}

	initDataTable( tableColumns, tableRow ) {
		const settings = this.props.options;
		const columns = tableColumns.map( ( i, index ) => {
			let type = i.type;

			switch ( i.type ) {
                case 'number':
                    type = 'num';
                    break;
                case 'date':
                case 'datetime':
                case 'timeofday':
                    type = 'date';
                    break;
			}

			return {
				title: i.label,
				data: i.label,
				type: type,
				render: this.dataRenderer( type, index )
			};
		});

		const data = tableRow.map( i => {
			const row = {};

			columns.forEach( ( j, n ) => {
                var datum = i[n];

                // datum could be undefined for dynamic data (e.g. through json).
                if ( 'undefined' === typeof datum ) {
                    datum = i[j.data];
                }
				row[j.data] = datum;
			});

			return row;
		});

		const responsive = !! this.props.chartsScreen || 'true' === settings.responsive_bool;

		this.table = jQuery( this.tableRef.current ).DataTable({
			destroy: true,
			data: data,
			columns: columns,
			paging: 'true' === settings.paging_bool ? true : false,
			pageLength: settings.pageLength_int || 10,
			pagingType: settings.pagingType,
			ordering: 'false' === settings.ordering_bool ? false : true,
			fixedHeader: 'true' === settings.fixedHeader_bool ? true : false,
			scrollCollapse: !! this.props.chartsScreen || 'true' === settings.scrollCollapse_bool ? true : false,
			scrollY: this.props.chartsScreen && 180 || ( 'true' === settings.scrollCollapse_bool && Number( settings.scrollY_int ) || false ),
			responsive,
			searching: false,
			select: false,
			lengthChange: false,
			bFilter: false,
			bInfo: false,

			// DataTables 2 does not add odd / even classes, which the customcss row rules target.
			rowCallback: ( row, rowData, displayNum ) => {
				row.classList.remove( 'odd', 'even' );
				row.classList.add( 0 === displayNum % 2 ? 'odd' : 'even' );
			}
		});

		// Responsive starts from a handler on the global document, which a table in the editor iframe never reaches.
		if ( responsive && ! this.table.settings()[0]._responsive ) {
			new jQuery.fn.dataTable.Responsive( this.table, {} );
		}
	}

	dataRenderer( type, index ) {
		const settings = this.props.options;

        let renderer = null;
		if ( 'undefined' === typeof settings.series || 'undefined' === typeof settings.series[index] || 'undefined' === typeof settings.series[index].format ) {
            return renderer;
        }

        switch ( type ) {
            case 'date':
            case 'datetime':
            case 'timeofday':
                if ( settings.series[index].format && settings.series[index].format.from && settings.series[index].format.to ) {
                    renderer = jQuery.fn.dataTable.render.moment( settings.series[index].format.from, settings.series[index].format.to );
                } else {
                    renderer = jQuery.fn.dataTable.render.moment( 'MM-DD-YYYY' );
                }
                break;
            case 'num':
                const parts = [ '', '', '', '', '' ];
                if ( settings.series[index].format.thousands ) {
                    parts[0] = settings.series[index].format.thousands;
                }
                if ( settings.series[index].format.decimal ) {
                    parts[1] = settings.series[index].format.decimal;
                }
                if ( settings.series[index].format.precision && 0 < parseInt( settings.series[index].format.precision ) ) {
                    parts[2] = settings.series[index].format.precision;
                }
                if ( settings.series[index].format.prefix ) {
                    parts[3] = settings.series[index].format.prefix;
                }
                if ( settings.series[index].format.suffix ) {
                    parts[4] = settings.series[index].format.suffix;
                }
                renderer = jQuery.fn.dataTable.render.number( ...parts );
                break;
            case 'boolean':
                jQuery.fn.dataTable.render.extra = function( data, type, row ) {
                    if ( ( true === data || 'true' === data ) && '' !== settings.series[index].format.truthy ) {
                        return settings.series[index].format.truthy.replace( /<script\b[^<]*(?:(?!<\/script>)<[^<]*)*<\/script>/gi, '' );
                    }
                    if ( ( false === data || 'false' === data ) && '' !== settings.series[index].format.falsy ) {
                        return settings.series[index].format.falsy.replace( /<script\b[^<]*(?:(?!<\/script>)<[^<]*)*<\/script>/gi, '' );
                    }
                    return data;
                };
                renderer = jQuery.fn.dataTable.render.extra;
                break;
		}

		return renderer;
	}

	render() {
		const settings = this.props.options;

		return (
			<Fragment>
				{ settings.customcss && (
					<style>
						{ settings.customcss.oddTableRow && (
							`#dataTable-instances-${ this.props.id }-${ this.uniqueId } tr.odd {${ cssDeclarations( settings.customcss.oddTableRow ) }}`
						)}

						{ settings.customcss.evenTableRow && (
							`#dataTable-instances-${ this.props.id }-${ this.uniqueId } tr.even {${ cssDeclarations( settings.customcss.evenTableRow ) }}`
						)}

						{ settings.customcss.tableCell && (
							`#dataTable-instances-${ this.props.id }-${ this.uniqueId } tr td,
							#dataTable-instances-${ this.props.id }-${ this.uniqueId }_wrapper tr th {${ cssDeclarations( settings.customcss.tableCell ) }}`
						)}

						{ settings.customcss.headerRow && (
							`#dataTable-instances-${ this.props.id }-${ this.uniqueId }_wrapper thead tr {${ cssDeclarations( settings.customcss.headerRow ) }}`
						)}
					</style>
				) }

				<table id={ `dataTable-instances-${ this.props.id }-${ this.uniqueId }` } ref={ this.tableRef }></table>
			</Fragment>
		);
	}
}

export default DataTables;
