/**
 * Editor script for the Shelter Event List block.
 *
 * Provides Inspector Controls so editors can pick a program, count,
 * layout, and toggle venue/cost display right in the block sidebar.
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
	Placeholder,
	Spinner,
} = wp.components;
const { createElement: el, useEffect, useState } = wp.element;
const { __ } = wp.i18n;
const apiFetch = wp.apiFetch;

function Edit( { attributes, setAttributes } ) {
	const { program, count, showCost, showVenue, showDetails, layout } =
		attributes;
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
		el(
			Placeholder,
			{
				icon: 'calendar-alt',
				label: __( 'Shelter Event List', 'shelterkit-events' ),
				instructions: program
					? __(
							'Showing upcoming events for: ',
							'shelterkit-events'
					  ) + program
					: __(
							'Showing all upcoming shelter events.',
							'shelterkit-events'
					  ),
			},
			el(
				'p',
				{},
				__(
					'This block renders on the front end.',
					'shelterkit-events'
				)
			)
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
