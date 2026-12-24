/**
 * Editor script for the Shelter Event List block.
 *
 * Provides Inspector Controls so editors can pick a program, count,
 * layout, and toggle venue/cost display right in the block sidebar, and
 * previews the list as the server renders it, so a layout or style choice
 * shows at once.
 *
 * Written with wp.element.createElement (no JSX) so it runs directly
 * in the browser without a build step.
 */

const { registerBlockType } = wp.blocks;
const { InspectorControls, useBlockProps } = wp.blockEditor;
const {
	PanelBody,
	SelectControl,
	RangeControl,
	ToggleControl,
	Disabled,
	Spinner,
} = wp.components;
const ServerSideRender = wp.serverSideRender;
const { createElement: el, useEffect, useState } = wp.element;
const { __ } = wp.i18n;
const apiFetch = wp.apiFetch;

function Edit( { attributes, setAttributes } ) {
	const {
		program,
		count,
		showCost,
		showVenue,
		showDetails,
		layout,
		headingLevel,
	} = attributes;
	const blockProps = useBlockProps();
	const [ programs, setPrograms ] = useState( [] );
	const [ loading, setLoading ] = useState( true );

	// Fetch available programs from our REST endpoint.
	useEffect( () => {
		apiFetch( { path: '/shelter-events/v1/programs' } )
			.then( ( data ) => {
				setPrograms( data || [] );
				setLoading( false );
			} )
			.catch( () => setLoading( false ) );
	}, [] );

	const programOptions = [
		{
			label: __( '— All Programs —', 'shelterkit-events' ),
			value: '',
		},
		...programs.map( ( p ) => ( {
			label: `${ p.title } (${ p.days
				.map( ( d ) => d.charAt( 0 ).toUpperCase() + d.slice( 1 ) )
				.join( ', ' ) })`,
			value: p.slug,
		} ) ),
	];

	const programControl = loading
		? el( Spinner, {} )
		: el( SelectControl, {
				label: __( 'Program', 'shelterkit-events' ),
				value: program,
				options: programOptions,
				onChange: ( val ) => setAttributes( { program: val } ),
		  } );

	return el(
		'div',
		blockProps,
		el(
			InspectorControls,
			{},
			el(
				PanelBody,
				{ title: __( 'Event Settings', 'shelterkit-events' ) },
				programControl,
				el( RangeControl, {
					label: __( 'Number of Events', 'shelterkit-events' ),
					value: count,
					onChange: ( val ) => setAttributes( { count: val } ),
					min: 1,
					max: 20,
				} ),
				el( SelectControl, {
					label: __( 'Layout', 'shelterkit-events' ),
					value: layout,
					options: [
						{
							label: __( 'List', 'shelterkit-events' ),
							value: 'list',
						},
						{
							label: __( 'Card Grid', 'shelterkit-events' ),
							value: 'card',
						},
						{
							label: __( 'Compact', 'shelterkit-events' ),
							value: 'compact',
						},
					],
					onChange: ( val ) => setAttributes( { layout: val } ),
				} ),
				el( SelectControl, {
					label: __(
						'Event title heading level',
						'shelterkit-events'
					),
					help: __(
						'H2 under the page title. Under a section heading, pick one level below it.',
						'shelterkit-events'
					),
					value: headingLevel,
					options: [
						{ label: 'H2', value: '2' },
						{ label: 'H3', value: '3' },
						{ label: 'H4', value: '4' },
						{ label: 'H5', value: '5' },
						{ label: 'H6', value: '6' },
					],
					onChange: ( val ) =>
						setAttributes( { headingLevel: parseInt( val, 10 ) } ),
				} )
			),
			el(
				PanelBody,
				{
					title: __( 'Display Options', 'shelterkit-events' ),
					initialOpen: false,
				},
				el( ToggleControl, {
					label: __( 'Show Cost', 'shelterkit-events' ),
					checked: showCost,
					onChange: ( val ) => setAttributes( { showCost: val } ),
				} ),
				el( ToggleControl, {
					label: __( 'Show Venue', 'shelterkit-events' ),
					checked: showVenue,
					onChange: ( val ) => setAttributes( { showVenue: val } ),
				} ),
				el( ToggleControl, {
					label: __( 'Show Program Details', 'shelterkit-events' ),
					help: __(
						'Appointment, age restriction, capacity, contact email and Facebook page, where the program sets them.',
						'shelterkit-events'
					),
					checked: showDetails,
					onChange: ( val ) => setAttributes( { showDetails: val } ),
				} )
			)
		),
		// The block's own wrapper carries its alignment, spacing and style, so
		// the server leaves them out of the preview rather than repeat them.
		// Disabled keeps a click on an event's link from leaving the editor.
		el(
			Disabled,
			{},
			el( ServerSideRender, {
				block: 'shelter-events/event-list',
				attributes,
				skipBlockSupportAttributes: true,
			} )
		)
	);
}

registerBlockType( 'shelter-events/event-list', {
	edit: Edit,

	save() {
		// Server-rendered block — no save output.
		return null;
	},
} );
