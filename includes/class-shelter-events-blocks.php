<?php
/**
 * Block registration for Shelter Events.
 *
 * Registers a server-rendered "Shelter Event List" block that displays
 * upcoming events for a given program, delegating to TEC's ORM for queries.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Registers the plugin's blocks and their server-side render callbacks.
 */
class Shelter_Events_Blocks {

	/**
	 * Hook block registration into init.
	 */
	public function __construct() {
		add_action( 'init', array( $this, 'register_blocks' ) );
	}

	/**
	 * Register all plugin blocks.
	 */
	public function register_blocks(): void {
		register_block_type(
			SHELTER_EVENTS_DIR . 'blocks/shelter-event-list',
			array(
				'render_callback' => array( $this, 'render_event_list' ),
				'attributes'      => array(
					'program'     => array(
						'type'    => 'string',
						'default' => '',
					),
					'count'       => array(
						'type'    => 'number',
						'default' => 5,
					),
					'showCost'    => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'showVenue'   => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'showDetails' => array(
						'type'    => 'boolean',
						'default' => true,
					),
					'layout'      => array(
						'type'    => 'string',
						'default' => 'list',
						'enum'    => array( 'list', 'card', 'compact' ),
					),
				),
			)
		);
	}

	/**
	 * Server-side render callback for shelter-event-list block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string Rendered HTML.
	 */
	public function render_event_list( array $attributes ): string {
		if ( ! function_exists( 'tribe_events' ) ) {
			return '<p class="shelter-events-error">' .
				esc_html__( 'The Events Calendar is required.', 'shelterkit-events' ) .
				'</p>';
		}

		$program = $attributes['program'] ?? '';
		$count   = (int) ( $attributes['count'] ?? 5 );
		$layout  = $attributes['layout'] ?? 'list';

		$query = tribe_events()
			->where( 'starts_after', 'now' )
			->per_page( $count )
			->order( 'ASC' );

		$events = array();

		if ( $program ) {
			// The attribute stores a slug; events are linked by program post ID.
			// A slug no program has now matches nothing, rather than everything.
			$program_id = \Shelter_Events\Core\Program_CPT::find_id_by_slug( (string) $program );
			if ( $program_id ) {
				$events = $query->where( 'meta_equals', '_shelter_program_post_id', $program_id )->all();
			}
		} else {
			$events = $query->all();
		}

		// A published replacement takes its original's place; an unpublished
		// one leaves the original showing as cancelled.
		$events = \Shelter_Events\Core\Replacements::apply_to_list( $events );

		if ( empty( $events ) ) {
			return '<p class="shelter-events-empty">' .
				esc_html__( 'No upcoming events scheduled.', 'shelterkit-events' ) .
				'</p>';
		}

		$wrapper_class = 'shelter-event-list shelter-event-list--' . esc_attr( $layout );

		ob_start();
		?>
		<div class="<?php echo esc_attr( $wrapper_class ); ?>">
			<?php
			foreach ( $events as $event ) :
				$event_id = $event->ID;
				$start_dt = \Shelter_Events\Core\Event_Generator::get_event_start( $event_id );
				$end_dt   = \Shelter_Events\Core\Event_Generator::get_event_end( $event_id );

				// Skip events with missing or malformed date meta.
				if ( ! $start_dt || ! $end_dt ) {
					continue;
				}

				$cancelled    = \Shelter_Events\Core\Cancellation::is_cancelled( $event_id );
				$cancel_note  = $cancelled ? \Shelter_Events\Core\Cancellation::reason( $event_id ) : '';
				$program_slug = get_post_meta( $event_id, '_shelter_program_slug', true );
				?>
				<article class="shelter-event-item<?php echo $cancelled ? ' shelter-event-item--cancelled' : ''; ?>"
					data-program="<?php echo esc_attr( $program_slug ); ?>">

					<div class="shelter-event-item__date">
						<span class="shelter-event-item__day"><?php echo esc_html( \Shelter_Events\Core\Dates::format( 'D', $start_dt ) ); ?></span>
						<span class="shelter-event-item__month-day">
							<?php
							/* translators: PHP date format for the short month and day on an event's date badge, e.g. "Jan 5". See https://www.php.net/manual/datetime.format.php */
							echo esc_html( \Shelter_Events\Core\Dates::format( _x( 'M j', 'event list date badge', 'shelterkit-events' ), $start_dt ) );
							?>
						</span>
					</div>

					<div class="shelter-event-item__details">
						<h3 class="shelter-event-item__title">
							<a href="<?php echo esc_url( get_permalink( $event_id ) ); ?>">
								<?php echo esc_html( get_the_title( $event_id ) ); ?>
							</a>
						</h3>

						<div class="shelter-event-item__meta">
							<span class="shelter-event-item__time">
								<?php
								echo esc_html(
									\Shelter_Events\Core\Dates::time( $start_dt ) . ' – ' . \Shelter_Events\Core\Dates::time( $end_dt )
								);
								?>
							</span>

							<?php if ( ! empty( $attributes['showVenue'] ) ) : ?>
								<span class="shelter-event-item__venue">
									<?php echo esc_html( tribe_get_venue( $event_id ) ); ?>
								</span>
							<?php endif; ?>

							<?php
							if ( ! empty( $attributes['showCost'] ) ) :
								$variable     = get_post_meta( $event_id, '_shelter_variable_pricing', true );
								$cost_display = ( 'yes' === $variable )
									? __( 'Varies', 'shelterkit-events' )
									: tribe_get_cost( $event_id, true );
								?>
								<span class="shelter-event-item__cost">
									<?php echo esc_html( $cost_display ); ?>
								</span>
							<?php endif; ?>
						</div>

						<?php
						if ( ! empty( $attributes['showDetails'] ) ) {
							echo wp_kses(
								Shelter_Events_Details::render( Shelter_Events_Details::for_event( $event_id ) ),
								Shelter_Events_Details::allowed_html()
							);
						}
						?>

						<?php if ( $cancelled ) : ?>
							<span class="shelter-event-item__badge shelter-event-item__badge--cancelled">
								<?php esc_html_e( 'Cancelled', 'shelterkit-events' ); ?>
							</span>
							<?php if ( '' !== $cancel_note ) : ?>
								<p class="shelter-event-item__cancel-reason"><?php echo esc_html( $cancel_note ); ?></p>
							<?php endif; ?>
						<?php endif; ?>
					</div>
				</article>
			<?php endforeach; ?>
		</div>
		<?php
		return ob_get_clean();
	}
}
