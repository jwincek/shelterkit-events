<?php
/**
 * Shelter Program custom post type.
 *
 * Registers the `shelter_program` CPT and a dedicated "Event Schedule"
 * metabox below the editor where staff configure recurrence days, times,
 * venue, cost, capacity, and contact info.
 *
 * The CPT replaces config/events.json as the source of truth for program
 * definitions. The Event Generator now reads published shelter_program
 * posts instead of JSON.
 *
 * @package Shelter_Events\Core
 */

declare( strict_types=1 );

namespace Shelter_Events\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the shelter_program CPT, its metabox, save handling, and admin columns.
 */
final class Program_CPT {

	/**
	 * Post type slug.
	 *
	 * @var string
	 */
	public const POST_TYPE = 'shelter_program';

	/**
	 * Meta key prefix.
	 *
	 * @var string
	 */
	private const META_PREFIX = '_shelter_prog_';

	/**
	 * Meta field definitions with defaults.
	 *
	 * @var array<string, array>
	 */
	private const FIELDS = array(
		'recurrence_days'      => array(
			'type'    => 'array',
			'default' => array(),
			'label'   => 'Recurrence days',
		),
		'start_time'           => array(
			'type'    => 'string',
			'default' => '18:00',
			'label'   => 'Start time',
		),
		'end_time'             => array(
			'type'    => 'string',
			'default' => '21:00',
			'label'   => 'End time',
		),
		'timezone'             => array(
			'type'    => 'string',
			'default' => '', // The site's time zone.
			'label'   => 'Timezone',
		),
		'venue_name'           => array(
			'type'    => 'string',
			'default' => '',
			'label'   => 'Venue name',
		),
		'venue_address'        => array(
			'type'    => 'string',
			'default' => '',
			'label'   => 'Venue address',
		),
		'venue_city'           => array(
			'type'    => 'string',
			'default' => '',
			'label'   => 'Venue city',
		),
		'venue_state'          => array(
			'type'    => 'string',
			'default' => '',
			'label'   => 'Venue state',
		),
		'venue_zip'            => array(
			'type'    => 'string',
			'default' => '',
			'label'   => 'Venue ZIP',
		),
		'organizer_name'       => array(
			'type'    => 'string',
			'default' => '',
			'label'   => 'Organizer name',
		),
		'organizer_phone'      => array(
			'type'    => 'string',
			'default' => '',
			'label'   => 'Organizer phone',
		),
		'organizer_email'      => array(
			'type'    => 'string',
			'default' => '',
			'label'   => 'Organizer email',
		),
		'organizer_website'    => array(
			'type'    => 'string',
			'default' => '',
			'label'   => 'Organizer website',
		),
		'venue_id'             => array(
			'type'    => 'integer',
			'default' => 0,
			'label'   => 'Venue (The Events Calendar venue ID)',
		),
		'organizer_id'         => array(
			'type'    => 'integer',
			'default' => 0,
			'label'   => 'Organizer (The Events Calendar organizer ID)',
		),
		'cost'                 => array(
			'type'    => 'string',
			'default' => '0',
			'label'   => 'Cost',
		),
		'variable_pricing'     => array(
			'type'    => 'string',
			'default' => 'no',
			'label'   => 'Variable pricing',
		),
		'currency_symbol'      => array(
			'type'    => 'string',
			'default' => '$',
			'label'   => 'Currency symbol',
		),
		'capacity'             => array(
			'type'    => 'string',
			'default' => '',
			'label'   => 'Capacity',
		),
		'contact_email'        => array(
			'type'    => 'string',
			'default' => '',
			'label'   => 'Contact email',
		),
		'requires_appointment' => array(
			'type'    => 'string',
			'default' => 'no',
			'label'   => 'Requires appointment',
		),
		'age_restriction'      => array(
			'type'    => 'string',
			'default' => '',
			'label'   => 'Age restriction',
		),
		'website_url'          => array(
			'type'    => 'string',
			'default' => '',
			'label'   => 'Event website URL',
		),
		'facebook_url'         => array(
			'type'    => 'string',
			'default' => '',
			'label'   => 'Facebook page URL',
		),
		'tags'                 => array(
			'type'    => 'string',
			'default' => '',
			'label'   => 'Event tags (comma-separated)',
		),
		'featured'             => array(
			'type'    => 'string',
			'default' => 'no',
			'label'   => 'Featured event',
		),
		'blackout_dates'       => array(
			'type'    => 'string',
			'default' => '',
			'label'   => 'Blackout dates',
		),
		'active'               => array(
			'type'    => 'string',
			'default' => 'yes',
			'label'   => 'Active (generates events)',
		),
	);

	/**
	 * The values `recurrence_days` may hold.
	 *
	 * @var string[]
	 */
	private const WEEKDAYS = array( 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday' );

	/**
	 * Fields stored as 'yes' or 'no', from a checkbox on the program form.
	 *
	 * @var string[]
	 */
	private const YES_NO_FIELDS = array( 'active', 'requires_appointment', 'featured', 'variable_pricing' );

	/**
	 * Hook into WordPress.
	 */
	public static function init(): void {
		add_action( 'init', array( __CLASS__, 'register_post_type' ), 10 );
		add_action( 'init', array( __CLASS__, 'register_meta' ), 10 );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_meta_boxes' ) );
		add_action( 'save_post_' . self::POST_TYPE, array( __CLASS__, 'save_meta' ), 10, 2 );
		add_filter( 'manage_' . self::POST_TYPE . '_posts_columns', array( __CLASS__, 'admin_columns' ) );
		add_action( 'manage_' . self::POST_TYPE . '_posts_custom_column', array( __CLASS__, 'admin_column_content' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue_admin_assets' ) );
		add_filter( 'redirect_post_location', array( __CLASS__, 'mark_meta_box_save' ), 10, 2 );
	}

	/**
	 * Mark the block editor's background meta box save in its redirect.
	 *
	 * The block editor posts the meta boxes in the background and follows
	 * WordPress's redirect to the edit screen, which renders this metabox
	 * where nobody sees it. That render used up the one-time notices (events
	 * updated, a venue that already existed); render_metabox() leaves them
	 * for the next screen staff do see.
	 *
	 * @param string $location Redirect URL.
	 * @param int    $post_id  Post ID.
	 * @return string The URL, marked for a program's background save.
	 */
	public static function mark_meta_box_save( string $location, int $post_id ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only marks the redirect.
		if ( isset( $_GET['meta-box-loader'] ) && self::POST_TYPE === get_post_type( $post_id ) ) {
			return add_query_arg( 'shelter-meta-box-save', '1', $location );
		}
		return $location;
	}

	/**
	 * Register the CPT.
	 */
	public static function register_post_type(): void {
		if ( post_type_exists( self::POST_TYPE ) ) {
			return;
		}

		register_post_type(
			self::POST_TYPE,
			array(
				'labels'          => array(
					'name'               => __( 'Programs', 'shelterkit-events' ),
					'singular_name'      => __( 'Program', 'shelterkit-events' ),
					'menu_name'          => __( 'Shelter Programs', 'shelterkit-events' ),
					'add_new'            => __( 'Add New Program', 'shelterkit-events' ),
					'add_new_item'       => __( 'Add New Program', 'shelterkit-events' ),
					'edit_item'          => __( 'Edit Program', 'shelterkit-events' ),
					'new_item'           => __( 'New Program', 'shelterkit-events' ),
					'view_item'          => __( 'View Program', 'shelterkit-events' ),
					'search_items'       => __( 'Search Programs', 'shelterkit-events' ),
					'not_found'          => __( 'No programs found.', 'shelterkit-events' ),
					'not_found_in_trash' => __( 'No programs found in trash.', 'shelterkit-events' ),
					'all_items'          => __( 'All Programs', 'shelterkit-events' ),
				),
				'public'          => false,
				'show_ui'         => true,
				'show_in_menu'    => 'edit.php?post_type=tribe_events',
				'show_in_rest'    => true,
				// custom-fields: the REST API adds a post type's registered
				// meta to its responses only with this support. register_meta()
				// keeps the fields to the edit context.
				'supports'        => array( 'title', 'editor', 'thumbnail', 'custom-fields' ),
				'menu_icon'       => 'dashicons-calendar-alt',
				'capability_type' => 'post',
				'has_archive'     => false,
				'rewrite'         => false,
			)
		);
	}

	/**
	 * Register every program field as post meta.
	 *
	 * Registration makes every write go through sanitize_field(), whoever
	 * makes it: the program form, the sample importer, WP-CLI, another plugin
	 * or the REST API. Without it only the form sanitised, and a value of the
	 * wrong shape (an array of blackout dates, say) reached the daily
	 * generation run as it was.
	 *
	 * The fields appear in the REST API only in the `edit` context, which
	 * WordPress allows only to users who can edit the program. Published
	 * programs are readable anonymously at /wp/v2/shelter_program, and the
	 * fields include contact details and capacity that SECURITY.md does not
	 * list as public.
	 */
	public static function register_meta(): void {
		foreach ( self::FIELDS as $field => $def ) {
			$key = self::META_PREFIX . $field;

			if ( registered_meta_key_exists( 'post', $key, self::POST_TYPE ) ) {
				continue;
			}

			$schema = array(
				'description' => $def['label'],
				'context'     => array( 'edit' ),
			);

			if ( 'recurrence_days' === $field ) {
				$schema['items'] = array(
					'type' => 'string',
					'enum' => self::WEEKDAYS,
				);
			} elseif ( in_array( $field, self::YES_NO_FIELDS, true ) ) {
				$schema['enum'] = array( 'yes', 'no' );
			} elseif ( 'integer' === $def['type'] ) {
				$schema['minimum'] = 0;
			}

			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'              => $def['type'],
					'description'       => $def['label'],
					'single'            => true,
					'default'           => $def['default'],
					'sanitize_callback' => static function ( $value ) use ( $field ) {
						return self::sanitize_field( $field, $value );
					},
					'auth_callback'     => array( __CLASS__, 'can_edit_meta' ),
					'show_in_rest'      => array( 'schema' => $schema ),
				)
			);
		}
	}

	/**
	 * Whether the current user may change a program's fields.
	 *
	 * The keys start with an underscore, so WordPress treats them as protected
	 * and refuses every write through the REST API unless an auth callback
	 * allows it. Editing the program is the same permission the form checks.
	 *
	 * @param bool   $allowed   Whether the user may edit the field so far.
	 * @param string $meta_key  Meta key.
	 * @param int    $object_id Program post ID.
	 * @return bool
	 */
	public static function can_edit_meta( $allowed, $meta_key, $object_id ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundBeforeLastUsed -- required by the auth_{$object_type}_meta_{$meta_key} signature.
		return current_user_can( 'edit_post', (int) $object_id );
	}

	/**
	 * Bring a value for one program field to the shape the plugin reads.
	 *
	 * - `recurrence_days`: a list of lowercase weekday names. A
	 *   comma-separated string is accepted, and unknown days are dropped.
	 * - Checkbox fields: 'yes' or 'no'.
	 * - `blackout_dates`: valid YYYY-MM-DD dates, one per line. An array of
	 *   dates is accepted and joined.
	 * - `venue_id`, `organizer_id`: a post ID, or 0 for none. Whether it is a
	 *   usable record is checked where it is used (Linked_Records::get()).
	 * - Everything else: a single line of plain text.
	 *
	 * A value of the wrong type for its field becomes the field's empty value
	 * rather than an error: an array in a text field becomes ''.
	 *
	 * @param string $field Field name, without the meta prefix.
	 * @param mixed  $value Value to store.
	 * @return mixed The value to store: string[] for `recurrence_days`, an int for the two IDs, a string for every other field.
	 */
	public static function sanitize_field( string $field, $value ) {
		if ( 'integer' === ( self::FIELDS[ $field ]['type'] ?? '' ) ) {
			// Not absint(): -12 must not become post 12.
			return is_numeric( $value ) ? max( 0, (int) $value ) : 0;
		}

		if ( 'recurrence_days' === $field ) {
			$days = array();
			foreach ( wp_parse_list( is_array( $value ) || is_string( $value ) ? $value : array() ) as $day ) {
				$day = is_string( $day ) ? strtolower( trim( $day ) ) : '';
				if ( in_array( $day, self::WEEKDAYS, true ) && ! in_array( $day, $days, true ) ) {
					$days[] = $day;
				}
			}
			return $days;
		}

		if ( in_array( $field, self::YES_NO_FIELDS, true ) ) {
			if ( is_string( $value ) ) {
				$value = strtolower( trim( $value ) );
			}
			return in_array( $value, array( 'yes', 'on', '1', 1, true ), true ) ? 'yes' : 'no';
		}

		if ( 'timezone' === $field ) {
			// A time zone identifier, or empty for the site's time zone.
			$value = is_string( $value ) ? trim( $value ) : '';
			return in_array( $value, timezone_identifiers_list(), true ) ? $value : '';
		}

		if ( 'blackout_dates' === $field ) {
			if ( is_array( $value ) ) {
				$value = implode( "\n", array_filter( $value, 'is_string' ) );
			}
			return is_string( $value )
				? implode( "\n", self::parse_blackout_dates( sanitize_textarea_field( $value ) ) )
				: '';
		}

		return is_scalar( $value ) ? sanitize_text_field( (string) $value ) : '';
	}

	/**
	 * Enqueue admin CSS for the metabox.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public static function enqueue_admin_assets( string $hook ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- required by the admin_enqueue_scripts signature.
		$screen = get_current_screen();
		if ( ! $screen || self::POST_TYPE !== $screen->post_type ) {
			return;
		}

		wp_enqueue_style(
			'shelter-events-program-metabox',
			SHELTER_EVENTS_URL . 'assets/css/program-metabox.css',
			array(),
			SHELTER_EVENTS_VERSION
		);

		// Shows the new venue or organizer fields only when "Add a new" is
		// chosen. Without it they stay visible, with a note saying when to
		// fill them in.
		wp_enqueue_script(
			'shelter-events-program-metabox',
			SHELTER_EVENTS_URL . 'assets/js/program-metabox.js',
			array(),
			SHELTER_EVENTS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	// ── Meta Boxes ────────────────────────────────────────────────────────────

	/**
	 * Register the settings metabox below the editor.
	 */
	public static function add_meta_boxes(): void {
		add_meta_box(
			'shelter-program-schedule',
			__( 'Event Schedule Settings', 'shelterkit-events' ),
			array( __CLASS__, 'render_metabox' ),
			self::POST_TYPE,
			'normal',
			'high'
		);
	}

	/**
	 * Render the metabox.
	 *
	 * @param \WP_Post $post The program post being edited.
	 */
	public static function render_metabox( \WP_Post $post ): void {
		wp_nonce_field( 'shelter_program_save', 'shelter_program_nonce' );

		$meta = self::get_all_meta( $post->ID );

		// Not in the block editor's background save; mark_meta_box_save() explains.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only flag.
		$show_notices = ! isset( $_GET['shelter-meta-box-save'] );

		// Show sync feedback if events were just updated, trashed or restored.
		$sync_result = $show_notices ? get_transient( 'shelter_events_sync_result_' . $post->ID ) : false;
		if ( $sync_result ) {
			delete_transient( 'shelter_events_sync_result_' . $post->ID );
			$sync_result = is_array( $sync_result ) ? $sync_result : array( 'updated' => (int) $sync_result );
			$updated     = (int) ( $sync_result['updated'] ?? 0 );
			$trashed     = (int) ( $sync_result['trashed'] ?? 0 );
			$restored    = (int) ( $sync_result['restored'] ?? 0 );
			$lines       = array();
			if ( $updated > 0 ) {
				$lines[] = sprintf(
					/* translators: %d = number of events updated */
					_n(
						'%d existing event was updated to match this program.',
						'%d existing events were updated to match this program.',
						$updated,
						'shelterkit-events'
					),
					$updated
				);
			}
			if ( $trashed > 0 ) {
				$lines[] = sprintf(
					/* translators: %d = number of events moved to the trash */
					_n(
						'%d upcoming event on a day this program no longer runs was moved to the trash.',
						'%d upcoming events on days this program no longer runs were moved to the trash.',
						$trashed,
						'shelterkit-events'
					),
					$trashed
				);
			}
			if ( $restored > 0 ) {
				$lines[] = sprintf(
					/* translators: %d = number of events restored from the trash */
					_n(
						'%d upcoming event on a day this program runs again was restored from the trash.',
						'%d upcoming events on days this program runs again were restored from the trash.',
						$restored,
						'shelterkit-events'
					),
					$restored
				);
			}
			foreach ( $lines as $line ) {
				printf(
					'<div class="notice notice-success inline" style="margin:0 0 12px;"><p>%s</p></div>',
					esc_html( $line )
				);
			}
		}

		// "Add a new venue" with a name that already exists uses that record.
		$reused = $show_notices ? get_transient( 'shelter_events_link_reused_' . $post->ID ) : false;
		if ( is_array( $reused ) ) {
			delete_transient( 'shelter_events_link_reused_' . $post->ID );
			foreach ( $reused as $kind => $name ) {
				if ( 'venue' === $kind ) {
					/* translators: %s: venue name */
					$line = __( 'A venue named “%s” already exists, so this program now uses it. Its details were not changed: edit them on the venue.', 'shelterkit-events' );
				} else {
					/* translators: %s: organizer name */
					$line = __( 'An organizer named “%s” already exists, so this program now uses it. Its details were not changed: edit them on the organizer.', 'shelterkit-events' );
				}
				printf(
					'<div class="notice notice-info inline" style="margin:0 0 12px;"><p>%s</p></div>',
					esc_html( sprintf( $line, (string) $name ) )
				);
			}
		}

		$days_of_week = array(
			'monday'    => __( 'Monday', 'shelterkit-events' ),
			'tuesday'   => __( 'Tuesday', 'shelterkit-events' ),
			'wednesday' => __( 'Wednesday', 'shelterkit-events' ),
			'thursday'  => __( 'Thursday', 'shelterkit-events' ),
			'friday'    => __( 'Friday', 'shelterkit-events' ),
			'saturday'  => __( 'Saturday', 'shelterkit-events' ),
			'sunday'    => __( 'Sunday', 'shelterkit-events' ),
		);
		?>
		<div class="shelter-metabox">

			<!-- Status Banner -->
			<div class="shelter-metabox__status <?php echo 'yes' === $meta['active'] ? 'shelter-metabox__status--active' : 'shelter-metabox__status--paused'; ?>">
				<div>
					<label>
						<input type="checkbox" name="shelter_prog_active" value="yes"
							<?php checked( $meta['active'], 'yes' ); ?> />
						<strong><?php esc_html_e( 'Active', 'shelterkit-events' ); ?></strong>
						— <?php esc_html_e( 'When checked, the daily cron will generate event instances for this program.', 'shelterkit-events' ); ?>
					</label>
				</div>
				<div class="shelter-metabox__sync-option">
					<label>
						<input type="checkbox" name="shelter_sync_include_past" value="1" />
						<?php esc_html_e( 'Also update past events when saving changes', 'shelterkit-events' ); ?>
					</label>
					<span class="description"><?php esc_html_e( '(Leave unchecked to only update future events.)', 'shelterkit-events' ); ?></span>
				</div>
			</div>

			<!-- Section: Schedule -->
			<fieldset class="shelter-metabox__section">
				<legend><?php esc_html_e( 'Schedule', 'shelterkit-events' ); ?></legend>

				<div class="shelter-metabox__field">
					<label><?php esc_html_e( 'Recurring days', 'shelterkit-events' ); ?></label>
					<div class="shelter-metabox__days">
						<?php foreach ( $days_of_week as $value => $label ) : ?>
							<label class="shelter-metabox__day-chip">
								<input type="checkbox" name="shelter_prog_recurrence_days[]"
									value="<?php echo esc_attr( $value ); ?>"
									<?php checked( in_array( $value, (array) $meta['recurrence_days'], true ) ); ?> />
								<span><?php echo esc_html( $label ); ?></span>
							</label>
						<?php endforeach; ?>
					</div>
				</div>

				<div class="shelter-metabox__row">
					<div class="shelter-metabox__field shelter-metabox__field--half">
						<label for="shelter_prog_start_time"><?php esc_html_e( 'Start time', 'shelterkit-events' ); ?></label>
						<input type="time" id="shelter_prog_start_time"
							name="shelter_prog_start_time"
							value="<?php echo esc_attr( $meta['start_time'] ); ?>" />
					</div>
					<div class="shelter-metabox__field shelter-metabox__field--half">
						<label for="shelter_prog_end_time"><?php esc_html_e( 'End time', 'shelterkit-events' ); ?></label>
						<input type="time" id="shelter_prog_end_time"
							name="shelter_prog_end_time"
							aria-describedby="shelter_prog_end_time_help"
							value="<?php echo esc_attr( $meta['end_time'] ); ?>" />
						<p class="description" id="shelter_prog_end_time_help">
							<?php esc_html_e( 'If this is earlier than the start time, each event ends the next day.', 'shelterkit-events' ); ?>
						</p>
					</div>
				</div>

				<div class="shelter-metabox__field">
					<label for="shelter_prog_timezone"><?php esc_html_e( 'Timezone', 'shelterkit-events' ); ?></label>
					<select id="shelter_prog_timezone" name="shelter_prog_timezone">
						<option value="" <?php selected( $meta['timezone'], '' ); ?>>
							<?php
							/* translators: %s: the site's time zone, e.g. America/Chicago. */
							echo esc_html( sprintf( __( 'Site time zone (%s)', 'shelterkit-events' ), wp_timezone_string() ) );
							?>
						</option>
						<?php
						$timezones = timezone_identifiers_list();
						foreach ( $timezones as $tz ) :
							?>
							<option value="<?php echo esc_attr( $tz ); ?>"
								<?php selected( $meta['timezone'], $tz ); ?>>
								<?php echo esc_html( $tz ); ?>
							</option>
						<?php endforeach; ?>
					</select>
				</div>

				<div class="shelter-metabox__field">
					<label for="shelter_prog_blackout_dates"><?php esc_html_e( 'Blackout dates', 'shelterkit-events' ); ?></label>
					<textarea id="shelter_prog_blackout_dates" name="shelter_prog_blackout_dates"
						class="widefat" rows="3"
						placeholder="<?php esc_attr_e( 'One date per line: 2026-12-25', 'shelterkit-events' ); ?>"
					><?php echo esc_textarea( $meta['blackout_dates'] ); ?></textarea>
					<span class="description">
						<?php esc_html_e( 'Dates when this program should not generate events (YYYY-MM-DD, one per line). These are checked in addition to the global blackout dates.', 'shelterkit-events' ); ?>
					</span>
				</div>
			</fieldset>

			<?php self::render_link_section( 'venue', $meta ); ?>

			<?php self::render_link_section( 'organizer', $meta ); ?>

			<!-- Section: Pricing & Logistics -->
			<fieldset class="shelter-metabox__section">
				<legend><?php esc_html_e( 'Pricing & Logistics', 'shelterkit-events' ); ?></legend>
				<div class="shelter-metabox__row">
					<div class="shelter-metabox__field shelter-metabox__field--quarter">
						<label for="shelter_prog_currency_symbol"><?php esc_html_e( 'Currency', 'shelterkit-events' ); ?></label>
						<input type="text" id="shelter_prog_currency_symbol" name="shelter_prog_currency_symbol"
							value="<?php echo esc_attr( $meta['currency_symbol'] ); ?>" style="width:60px;" />
					</div>
					<div class="shelter-metabox__field shelter-metabox__field--quarter">
						<label for="shelter_prog_cost"><?php esc_html_e( 'Cost', 'shelterkit-events' ); ?></label>
						<input type="text" id="shelter_prog_cost" name="shelter_prog_cost"
							value="<?php echo esc_attr( $meta['cost'] ); ?>"
							placeholder="<?php esc_attr_e( '0 = Free', 'shelterkit-events' ); ?>" />
					</div>
					<div class="shelter-metabox__field shelter-metabox__field--quarter">
						<label>
							<input type="checkbox" name="shelter_prog_variable_pricing" value="yes"
								<?php checked( $meta['variable_pricing'], 'yes' ); ?> />
							<?php esc_html_e( 'Variable pricing', 'shelterkit-events' ); ?>
						</label>
						<span class="description"><?php esc_html_e( 'Displays "Varies" instead of a fixed cost.', 'shelterkit-events' ); ?></span>
					</div>
					<div class="shelter-metabox__field shelter-metabox__field--quarter">
						<label for="shelter_prog_capacity"><?php esc_html_e( 'Capacity', 'shelterkit-events' ); ?></label>
						<input type="text" id="shelter_prog_capacity" name="shelter_prog_capacity"
							value="<?php echo esc_attr( $meta['capacity'] ); ?>"
							placeholder="<?php esc_attr_e( 'e.g. 120', 'shelterkit-events' ); ?>" />
					</div>
				</div>
				<div class="shelter-metabox__row">
					<div class="shelter-metabox__field shelter-metabox__field--quarter">
						<label for="shelter_prog_age_restriction"><?php esc_html_e( 'Age restriction', 'shelterkit-events' ); ?></label>
						<input type="text" id="shelter_prog_age_restriction" name="shelter_prog_age_restriction"
							value="<?php echo esc_attr( $meta['age_restriction'] ); ?>"
							placeholder="<?php esc_attr_e( 'e.g. 18+', 'shelterkit-events' ); ?>" />
					</div>
				</div>
				<div class="shelter-metabox__row">
					<div class="shelter-metabox__field shelter-metabox__field--half">
						<label for="shelter_prog_contact_email"><?php esc_html_e( 'Contact email', 'shelterkit-events' ); ?></label>
						<input type="email" id="shelter_prog_contact_email" name="shelter_prog_contact_email"
							value="<?php echo esc_attr( $meta['contact_email'] ); ?>" />
					</div>
					<div class="shelter-metabox__field shelter-metabox__field--half">
						<label>
							<input type="checkbox" name="shelter_prog_requires_appointment" value="yes"
								<?php checked( $meta['requires_appointment'], 'yes' ); ?> />
							<?php esc_html_e( 'Requires appointment', 'shelterkit-events' ); ?>
						</label>
					</div>
				</div>
			</fieldset>

			<!-- Section: Event Links -->
			<fieldset class="shelter-metabox__section">
				<legend><?php esc_html_e( 'Event Links', 'shelterkit-events' ); ?></legend>
				<p class="description" style="margin-top:0;">
					<?php esc_html_e( 'The website URL is written to each generated event\'s "Event Website" field in The Events Calendar.', 'shelterkit-events' ); ?>
				</p>
				<div class="shelter-metabox__field">
					<label for="shelter_prog_website_url"><?php esc_html_e( 'Website / Booking URL', 'shelterkit-events' ); ?></label>
					<input type="url" id="shelter_prog_website_url" name="shelter_prog_website_url"
						value="<?php echo esc_attr( $meta['website_url'] ); ?>" class="widefat"
						placeholder="<?php esc_attr_e( 'e.g. https://www.supersaas.com/schedule/Your_Org/CATS', 'shelterkit-events' ); ?>" />
				</div>
				<div class="shelter-metabox__field">
					<label for="shelter_prog_facebook_url"><?php esc_html_e( 'Facebook Page URL', 'shelterkit-events' ); ?></label>
					<input type="url" id="shelter_prog_facebook_url" name="shelter_prog_facebook_url"
						value="<?php echo esc_attr( $meta['facebook_url'] ); ?>" class="widefat"
						placeholder="<?php esc_attr_e( 'e.g. https://www.facebook.com/YourShelterBingo', 'shelterkit-events' ); ?>" />
				</div>
			</fieldset>

			<!-- Section: Event Display -->
			<fieldset class="shelter-metabox__section">
				<legend><?php esc_html_e( 'Event Display', 'shelterkit-events' ); ?></legend>
				<div class="shelter-metabox__row">
					<div class="shelter-metabox__field shelter-metabox__field--half">
						<label for="shelter_prog_tags"><?php esc_html_e( 'Tags (comma-separated)', 'shelterkit-events' ); ?></label>
						<input type="text" id="shelter_prog_tags" name="shelter_prog_tags"
							value="<?php echo esc_attr( $meta['tags'] ); ?>" class="widefat"
							placeholder="<?php esc_attr_e( 'bingo, fundraiser, community', 'shelterkit-events' ); ?>" />
					</div>
					<div class="shelter-metabox__field shelter-metabox__field--half">
						<label>
							<input type="checkbox" name="shelter_prog_featured" value="yes"
								<?php checked( $meta['featured'], 'yes' ); ?> />
							<?php esc_html_e( 'Mark generated events as Featured', 'shelterkit-events' ); ?>
						</label>
					</div>
				</div>
			</fieldset>

		</div>
		<?php
	}

	/**
	 * Render the Venue or Organizer section: a choice of The Events
	 * Calendar's records, and the fields for adding a new one (#47).
	 *
	 * @param string               $kind 'venue' or 'organizer'.
	 * @param array<string, mixed> $meta The program's fields, from get_all_meta().
	 */
	private static function render_link_section( string $kind, array $meta ): void {
		$id      = (int) $meta[ $kind . '_id' ];
		$record  = $id ? Linked_Records::get( $kind, $id ) : null;
		$choices = Linked_Records::choices( $kind );
		$fields  = Linked_Records::detail_fields( $kind );
		$choice  = $id ? (string) $id : ( '' !== (string) $meta[ $fields[0] ] ? 'new' : '0' );
		// The new-record fields are empty while a record is linked: the
		// program's copy of its details is not for editing.
		$typed     = $id ? array_fill_keys( $fields, '' ) : array_intersect_key( $meta, array_flip( $fields ) );
		$select_id = 'shelter_prog_' . $kind . '_id';
		$new_id    = 'shelter-new-' . $kind;
		$listed    = in_array( $id, array_map( 'intval', wp_list_pluck( $choices, 'ID' ) ), true );

		if ( 'venue' === $kind ) {
			$text = array(
				'legend'  => __( 'Venue', 'shelterkit-events' ),
				'choose'  => __( 'Choose a venue', 'shelterkit-events' ),
				'none'    => __( '— No venue —', 'shelterkit-events' ),
				'add'     => __( 'Add a new venue…', 'shelterkit-events' ),
				'help'    => __( 'A venue from The Events Calendar. Its address is kept on the venue itself, so a change there reaches every program and event that uses it.', 'shelterkit-events' ),
				'edit'    => __( 'Edit this venue', 'shelterkit-events' ),
				'missing' => __( 'Missing venue', 'shelterkit-events' ),
				'gone'    => __( 'The venue this program used is in the trash or was deleted, so new events get no venue. Choose another, or restore it under Events → Venues.', 'shelterkit-events' ),
				'new'     => __( 'New venue', 'shelterkit-events' ),
				'when'    => __( 'Fill these in only when adding a new venue.', 'shelterkit-events' ),
			);
		} else {
			$text = array(
				'legend'  => __( 'Organizer', 'shelterkit-events' ),
				'choose'  => __( 'Choose an organizer', 'shelterkit-events' ),
				'none'    => __( '— No organizer —', 'shelterkit-events' ),
				'add'     => __( 'Add a new organizer…', 'shelterkit-events' ),
				'help'    => __( 'An organizer from The Events Calendar. Its phone, email and website are kept on the organizer itself, so a change there reaches every program and event that uses it.', 'shelterkit-events' ),
				'edit'    => __( 'Edit this organizer', 'shelterkit-events' ),
				'missing' => __( 'Missing organizer', 'shelterkit-events' ),
				'gone'    => __( 'The organizer this program used is in the trash or was deleted, so new events get no organizer. Choose another, or restore it under Events → Organizers.', 'shelterkit-events' ),
				'new'     => __( 'New organizer', 'shelterkit-events' ),
				'when'    => __( 'Fill these in only when adding a new organizer.', 'shelterkit-events' ),
			);
		}
		?>
		<fieldset class="shelter-metabox__section">
			<legend><?php echo esc_html( $text['legend'] ); ?></legend>
			<div class="shelter-metabox__field">
				<label for="<?php echo esc_attr( $select_id ); ?>"><?php echo esc_html( $text['choose'] ); ?></label>
				<select id="<?php echo esc_attr( $select_id ); ?>" name="<?php echo esc_attr( $select_id ); ?>"
					class="shelter-metabox__link-choice"
					data-shelter-new="<?php echo esc_attr( $new_id ); ?>"
					data-shelter-saved="<?php echo esc_attr( (string) $id ); ?>"
					aria-describedby="<?php echo esc_attr( $select_id . '_help' ); ?>">
					<option value="0" <?php selected( $choice, '0' ); ?>><?php echo esc_html( $text['none'] ); ?></option>
					<?php
					foreach ( $choices as $option ) :
						$option_label = $option->post_title;
						if ( 'draft' === $option->post_status ) {
							/* translators: %s: venue or organizer name */
							$option_label = sprintf( __( '%s (draft)', 'shelterkit-events' ), $option->post_title );
						}
						?>
						<option value="<?php echo esc_attr( (string) $option->ID ); ?>" <?php selected( $choice, (string) $option->ID ); ?>>
							<?php echo esc_html( $option_label ); ?>
						</option>
					<?php endforeach; ?>
					<?php if ( $id && ! $listed ) : ?>
						<option value="<?php echo esc_attr( (string) $id ); ?>" selected="selected">
							<?php echo esc_html( $record ? $record->post_title : $text['missing'] ); ?>
						</option>
					<?php endif; ?>
					<option value="new" <?php selected( $choice, 'new' ); ?>><?php echo esc_html( $text['add'] ); ?></option>
				</select>
				<p class="description" id="<?php echo esc_attr( $select_id . '_help' ); ?>"><?php echo esc_html( $text['help'] ); ?></p>
			</div>

			<?php if ( $record ) : ?>
				<?php
				$details = Linked_Records::details( $kind, $record );
				$summary = 'venue' === $kind
					? implode( ', ', array_filter( array( $details['venue_address'], $details['venue_city'], trim( $details['venue_state'] . ' ' . $details['venue_zip'] ) ) ) )
					: implode( ' · ', array_filter( array( $details['organizer_phone'], $details['organizer_email'], $details['organizer_website'] ) ) );
				$edit    = current_user_can( 'edit_post', $record->ID ) ? get_edit_post_link( $record->ID ) : '';
				?>
				<p class="shelter-metabox__linked" data-shelter-linked="<?php echo esc_attr( $select_id ); ?>">
					<?php if ( '' !== $summary ) : ?>
						<span><?php echo esc_html( $summary ); ?></span>
					<?php endif; ?>
					<?php if ( $edit ) : ?>
						<a href="<?php echo esc_url( $edit ); ?>"><?php echo esc_html( $text['edit'] ); ?></a>
					<?php endif; ?>
				</p>
			<?php elseif ( $id ) : ?>
				<div class="notice notice-warning inline shelter-metabox__linked" data-shelter-linked="<?php echo esc_attr( $select_id ); ?>">
					<p><?php echo esc_html( $text['gone'] ); ?></p>
				</div>
			<?php endif; ?>

			<div class="shelter-metabox__new-record" id="<?php echo esc_attr( $new_id ); ?>" role="group" aria-label="<?php echo esc_attr( $text['new'] ); ?>">
				<p class="description shelter-metabox__new-when"><?php echo esc_html( $text['when'] ); ?></p>
				<?php if ( 'venue' === $kind ) : ?>
					<div class="shelter-metabox__field">
						<label for="shelter_prog_venue_name"><?php esc_html_e( 'Venue name', 'shelterkit-events' ); ?></label>
						<input type="text" id="shelter_prog_venue_name" name="shelter_prog_venue_name"
							value="<?php echo esc_attr( $typed['venue_name'] ); ?>" class="widefat"
							placeholder="<?php esc_attr_e( 'e.g. Main Hall', 'shelterkit-events' ); ?>" />
					</div>
					<div class="shelter-metabox__field">
						<label for="shelter_prog_venue_address"><?php esc_html_e( 'Street address', 'shelterkit-events' ); ?></label>
						<input type="text" id="shelter_prog_venue_address" name="shelter_prog_venue_address"
							value="<?php echo esc_attr( $typed['venue_address'] ); ?>" class="widefat" />
					</div>
					<div class="shelter-metabox__row">
						<div class="shelter-metabox__field shelter-metabox__field--third">
							<label for="shelter_prog_venue_city"><?php esc_html_e( 'City', 'shelterkit-events' ); ?></label>
							<input type="text" id="shelter_prog_venue_city" name="shelter_prog_venue_city"
								value="<?php echo esc_attr( $typed['venue_city'] ); ?>" />
						</div>
						<div class="shelter-metabox__field shelter-metabox__field--third">
							<label for="shelter_prog_venue_state"><?php esc_html_e( 'State', 'shelterkit-events' ); ?></label>
							<input type="text" id="shelter_prog_venue_state" name="shelter_prog_venue_state"
								value="<?php echo esc_attr( $typed['venue_state'] ); ?>" />
						</div>
						<div class="shelter-metabox__field shelter-metabox__field--third">
							<label for="shelter_prog_venue_zip"><?php esc_html_e( 'ZIP', 'shelterkit-events' ); ?></label>
							<input type="text" id="shelter_prog_venue_zip" name="shelter_prog_venue_zip"
								value="<?php echo esc_attr( $typed['venue_zip'] ); ?>" />
						</div>
					</div>
				<?php else : ?>
					<div class="shelter-metabox__row">
						<div class="shelter-metabox__field shelter-metabox__field--half">
							<label for="shelter_prog_organizer_name"><?php esc_html_e( 'Name', 'shelterkit-events' ); ?></label>
							<input type="text" id="shelter_prog_organizer_name" name="shelter_prog_organizer_name"
								value="<?php echo esc_attr( $typed['organizer_name'] ); ?>" />
						</div>
						<div class="shelter-metabox__field shelter-metabox__field--half">
							<label for="shelter_prog_organizer_phone"><?php esc_html_e( 'Phone', 'shelterkit-events' ); ?></label>
							<input type="tel" id="shelter_prog_organizer_phone" name="shelter_prog_organizer_phone"
								value="<?php echo esc_attr( $typed['organizer_phone'] ); ?>" />
						</div>
					</div>
					<div class="shelter-metabox__row">
						<div class="shelter-metabox__field shelter-metabox__field--half">
							<label for="shelter_prog_organizer_email"><?php esc_html_e( 'Email', 'shelterkit-events' ); ?></label>
							<input type="email" id="shelter_prog_organizer_email" name="shelter_prog_organizer_email"
								value="<?php echo esc_attr( $typed['organizer_email'] ); ?>" />
						</div>
						<div class="shelter-metabox__field shelter-metabox__field--half">
							<label for="shelter_prog_organizer_website"><?php esc_html_e( 'Website', 'shelterkit-events' ); ?></label>
							<input type="url" id="shelter_prog_organizer_website" name="shelter_prog_organizer_website"
								value="<?php echo esc_attr( $typed['organizer_website'] ); ?>" />
						</div>
					</div>
				<?php endif; ?>
			</div>
		</fieldset>
		<?php
	}

	/**
	 * Save the Venue or Organizer choice (#47).
	 *
	 * - A record: link it, and copy its name and details onto the program.
	 * - "Add a new": the record with the typed name, made from the typed
	 *   details when there is none, then linked as above. An existing record
	 *   keeps its details, and the screen says so.
	 * - None: unlink, and clear the name and details.
	 *
	 * A linked record that is missing or in the trash stays linked, with the
	 * program's copy kept, so restoring it needs nothing more. A form without
	 * the choice saves the typed fields and leaves the link alone.
	 *
	 * @param int    $post_id Program post ID.
	 * @param string $kind    'venue' or 'organizer'.
	 */
	private static function save_link( int $post_id, string $kind ): void {
		// Nonce checked in save_meta(), the only caller.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$typed = array();
		foreach ( Linked_Records::detail_fields( $kind ) as $field ) {
			$typed[ $field ] = isset( $_POST[ 'shelter_prog_' . $field ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'shelter_prog_' . $field ] ) ) : '';
		}
		$choice = isset( $_POST[ 'shelter_prog_' . $kind . '_id' ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'shelter_prog_' . $kind . '_id' ] ) ) : null;
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$save_typed = static function () use ( $post_id, $typed ): void {
			foreach ( $typed as $field => $value ) {
				update_post_meta( $post_id, self::META_PREFIX . $field, wp_slash( $value ) );
			}
		};

		if ( null === $choice ) {
			$save_typed();
			return;
		}

		if ( 'new' === $choice ) {
			$found = Linked_Records::find_or_create( $kind, $typed );
			if ( ! $found['id'] ) {
				// No name, or The Events Calendar could not make the record:
				// keep what was typed, unlinked. Generation tries again.
				update_post_meta( $post_id, self::META_PREFIX . $kind . '_id', 0 );
				$save_typed();
				return;
			}
			// Not when it is the record already linked: Update pressed twice
			// without reloading the screen still holds "Add a new".
			if ( ! $found['created'] && (int) get_post_meta( $post_id, self::META_PREFIX . $kind . '_id', true ) !== $found['id'] ) {
				$reused          = get_transient( 'shelter_events_link_reused_' . $post_id );
				$reused          = is_array( $reused ) ? $reused : array();
				$reused[ $kind ] = $typed[ Linked_Records::detail_fields( $kind )[0] ];
				set_transient( 'shelter_events_link_reused_' . $post_id, $reused, 60 );
			}
			$choice = (string) $found['id'];
		}

		$id = (int) self::sanitize_field( $kind . '_id', $choice );
		update_post_meta( $post_id, self::META_PREFIX . $kind . '_id', $id );

		if ( ! $id ) {
			foreach ( array_keys( $typed ) as $field ) {
				update_post_meta( $post_id, self::META_PREFIX . $field, '' );
			}
			return;
		}

		$record = Linked_Records::get( $kind, $id );
		if ( $record ) {
			Linked_Records::copy_to_program( $post_id, $kind, $record );
		}
	}

	/**
	 * Save metabox data.
	 *
	 * @param int      $post_id Program post ID.
	 * @param \WP_Post $post    Program post object.
	 */
	public static function save_meta( int $post_id, \WP_Post $post ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- required by the save_post_{$post_type} signature.
		$nonce = isset( $_POST['shelter_program_nonce'] )
			? sanitize_text_field( wp_unslash( $_POST['shelter_program_nonce'] ) )
			: '';

		if ( ! $nonce || ! wp_verify_nonce( $nonce, 'shelter_program_save' ) ) {
			return;
		}

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		// Every write below also goes through sanitize_field(), the field's
		// registered sanitize_callback; register_meta() explains why.

		// Recurrence days is a checkbox array.
		$days = isset( $_POST['shelter_prog_recurrence_days'] )
			? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['shelter_prog_recurrence_days'] ) )
			: array();
		update_post_meta( $post_id, self::META_PREFIX . 'recurrence_days', self::sanitize_field( 'recurrence_days', $days ) );

		// Checkbox fields (value="yes" if checked, "no" if not).
		foreach ( self::YES_NO_FIELDS as $field ) {
			$value = isset( $_POST[ 'shelter_prog_' . $field ] ) ? 'yes' : 'no';
			update_post_meta( $post_id, self::META_PREFIX . $field, $value );
		}

		// Text fields.
		$text_fields = array(
			'start_time',
			'end_time',
			'timezone',
			'cost',
			'currency_symbol',
			'capacity',
			'contact_email',
			'age_restriction',
			'tags',
			'website_url',
			'facebook_url',
		);

		foreach ( $text_fields as $field ) {
			$key   = 'shelter_prog_' . $field;
			$value = isset( $_POST[ $key ] ) ? sanitize_text_field( wp_unslash( $_POST[ $key ] ) ) : '';
			update_post_meta( $post_id, self::META_PREFIX . $field, $value );
		}

		// Venue and organizer: a linked record, a new one, or none (#47).
		foreach ( Linked_Records::kinds() as $kind ) {
			self::save_link( $post_id, $kind );
		}

		// Blackout dates — textarea, sanitized to preserve newlines and validate format.
		$raw_dates = isset( $_POST['shelter_prog_blackout_dates'] )
			? sanitize_textarea_field( wp_unslash( $_POST['shelter_prog_blackout_dates'] ) )
			: '';
		update_post_meta( $post_id, self::META_PREFIX . 'blackout_dates', self::sanitize_field( 'blackout_dates', $raw_dates ) );
	}

	/**
	 * A program's own blackout dates, as valid YYYY-MM-DD strings.
	 *
	 * @param int $post_id Program post ID.
	 * @return string[]
	 */
	public static function get_blackout_dates( int $post_id ): array {
		return self::parse_blackout_dates( (string) get_post_meta( $post_id, self::META_PREFIX . 'blackout_dates', true ) );
	}

	/**
	 * Add a date to a program's blackout dates, unless it is there already.
	 *
	 * @param int    $post_id Program post ID.
	 * @param string $date    YYYY-MM-DD.
	 * @return bool Whether the date was added.
	 */
	public static function add_blackout_date( int $post_id, string $date ): bool {
		$dates = self::get_blackout_dates( $post_id );
		if ( in_array( $date, $dates, true ) || array() === self::parse_blackout_dates( $date ) ) {
			return false;
		}

		$dates[] = $date;
		sort( $dates );
		return (bool) update_post_meta( $post_id, self::META_PREFIX . 'blackout_dates', implode( "\n", $dates ) );
	}

	/**
	 * Parse a newline-separated string of dates into an array of valid Y-m-d strings.
	 *
	 * @param string $raw Raw textarea value.
	 * @return string[] Valid date strings.
	 */
	public static function parse_blackout_dates( string $raw ): array {
		if ( trim( $raw ) === '' ) {
			return array();
		}

		$lines = preg_split( '/[\r\n,]+/', $raw );
		$dates = array();

		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line ) {
				continue;
			}
			// Accept YYYY-MM-DD format only.
			if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $line ) ) {
				$dt = \DateTime::createFromFormat( 'Y-m-d', $line );
				if ( $dt && $dt->format( 'Y-m-d' ) === $line ) {
					$dates[] = $line;
				}
			}
		}

		return array_unique( $dates );
	}

	// ── Admin Columns ─────────────────────────────────────────────────────────

	/**
	 * Add custom columns to the programs list table.
	 *
	 * @param array $columns Existing list table columns.
	 * @return array Columns with the schedule columns inserted after the title.
	 */
	public static function admin_columns( array $columns ): array {
		$new = array();
		foreach ( $columns as $key => $label ) {
			$new[ $key ] = $label;
			if ( 'title' === $key ) {
				$new['shelter_days']   = __( 'Days', 'shelterkit-events' );
				$new['shelter_time']   = __( 'Time', 'shelterkit-events' );
				$new['shelter_cost']   = __( 'Cost', 'shelterkit-events' );
				$new['shelter_active'] = __( 'Active', 'shelterkit-events' );
			}
		}
		return $new;
	}

	/**
	 * Render custom column content.
	 *
	 * @param string $column  Column key being rendered.
	 * @param int    $post_id Program post ID for the current row.
	 */
	public static function admin_column_content( string $column, int $post_id ): void {
		$meta = self::get_all_meta( $post_id );

		switch ( $column ) {
			case 'shelter_days':
				echo esc_html( Dates::weekdays( (array) $meta['recurrence_days'] ) );
				break;

			case 'shelter_time':
				echo esc_html( Dates::clock_range( (string) $meta['start_time'], (string) $meta['end_time'] ) );
				break;

			case 'shelter_cost':
				if ( 'yes' === $meta['variable_pricing'] ) {
					echo esc_html__( 'Varies', 'shelterkit-events' );
				} else {
					$cost = $meta['cost'];
					echo esc_html(
						( '0' === $cost || '' === $cost )
							? __( 'Free', 'shelterkit-events' )
							: $meta['currency_symbol'] . $cost
					);
				}
				break;

			case 'shelter_active':
				echo 'yes' === $meta['active']
					? '<span style="color:green;">&#9679; ' . esc_html__( 'Active', 'shelterkit-events' ) . '</span>'
					: '<span style="color:#999;">&#9675; ' . esc_html__( 'Paused', 'shelterkit-events' ) . '</span>';
				break;
		}
	}

	// ── Data Access ───────────────────────────────────────────────────────────

	/**
	 * Get all meta for a program post, with defaults applied.
	 *
	 * @param int $post_id Program post ID.
	 * @return array<string, mixed> Associative array of field values.
	 */
	public static function get_all_meta( int $post_id ): array {
		$data = array();
		foreach ( self::FIELDS as $field => $def ) {
			$raw = get_post_meta( $post_id, self::META_PREFIX . $field, true );

			if ( '' === $raw || false === $raw ) {
				$data[ $field ] = $def['default'];
			} elseif ( is_array( $raw ) !== ( 'array' === $def['type'] ) ) {
				// Stored in the wrong shape, before the field was registered or
				// by a direct database write. Bring it to the right shape here
				// rather than let a string-typed reader meet an array.
				$data[ $field ] = self::sanitize_field( $field, $raw );
			} else {
				$data[ $field ] = $raw;
			}
		}
		return $data;
	}

	/**
	 * The program that has a slug now, by post ID.
	 *
	 * The block's `program` attribute and the REST `program` parameter name a
	 * program by slug, but events are linked to programs by post ID, because a
	 * slug passes to a new program when the old one is trashed. Callers turn
	 * the slug into an ID here and filter on that.
	 *
	 * A trashed program does not count: trashing appends `__trashed` to its
	 * slug, so the name resolves to whichever program holds it now, or to none.
	 *
	 * @param string $slug Program slug.
	 * @return int Program post ID, or 0 when no program has the slug.
	 */
	public static function find_id_by_slug( string $slug ): int {
		if ( '' === $slug ) {
			return 0;
		}

		$ids = get_posts(
			array(
				'post_type'     => self::POST_TYPE,
				'name'          => $slug,
				'post_status'   => 'any',
				'numberposts'   => 1,
				'fields'        => 'ids',
				'no_found_rows' => true,
			)
		);

		return empty( $ids ) ? 0 : (int) $ids[0];
	}

	/**
	 * Get all active program posts with their meta, ready for the generator.
	 *
	 * @return array<int, array> Keyed by post ID, values are program config arrays
	 *                           matching the shape the Event_Generator expects.
	 */
	public static function get_active_programs(): array {
		$posts = get_posts(
			array(
				'post_type'   => self::POST_TYPE,
				'post_status' => 'publish',
				'numberposts' => -1,
			)
		);

		$programs = array();
		foreach ( $posts as $post ) {
			$meta = self::get_all_meta( $post->ID );

			if ( 'yes' !== $meta['active'] ) {
				continue;
			}

			if ( empty( $meta['recurrence_days'] ) ) {
				continue;
			}

			$programs[ $post->ID ] = array(
				'post_id'         => $post->ID,
				'slug'            => $post->post_name,
				'title'           => $post->post_title,
				'description'     => $post->post_content,
				'category'        => '', // Will be set from taxonomy term if assigned.
				'categories'      => array(),
				'recurrence'      => array(
					'days'       => (array) $meta['recurrence_days'],
					'start_time' => $meta['start_time'],
					'end_time'   => $meta['end_time'],
					'timezone'   => $meta['timezone'],
				),
				'venue'           => Linked_Records::config( 'venue', $meta ),
				'organizer'       => Linked_Records::config( 'organizer', $meta ),
				'cost'            => $meta['cost'],
				'currency_symbol' => $meta['currency_symbol'],
				'featured'        => 'yes' === $meta['featured'],
				'tags'            => array_filter( array_map( 'trim', explode( ',', $meta['tags'] ) ) ),
				'website_url'     => $meta['website_url'],
				'facebook_url'    => $meta['facebook_url'],
				'blackout_dates'  => self::parse_blackout_dates( $meta['blackout_dates'] ),
				'meta'            => array(
					'_shelter_capacity'             => $meta['capacity'],
					'_shelter_contact_email'        => $meta['contact_email'],
					'_shelter_requires_appointment' => $meta['requires_appointment'],
					'_shelter_age_restriction'      => $meta['age_restriction'],
					'_shelter_variable_pricing'     => $meta['variable_pricing'],
				),
			);

			// Attach taxonomy terms as categories.
			$categories = self::get_category_terms( $post->ID );
			if ( $categories ) {
				$programs[ $post->ID ]['category']   = $categories[0]['slug'];
				$programs[ $post->ID ]['categories'] = $categories;
			}
		}

		return $programs;
	}

	/**
	 * A program's categories, for copying onto its events.
	 *
	 * Events get the same Program Categories and an Events Calendar category
	 * of the same name (see Event_Generator::assign_terms()).
	 *
	 * @param int $post_id Program post ID.
	 * @return array<int, array{term_id: int, name: string, slug: string}> In the
	 *               order WordPress returns them; empty if none or on error.
	 */
	public static function get_category_terms( int $post_id ): array {
		$terms = wp_get_object_terms( $post_id, 'shelter_program_cat' );
		if ( is_wp_error( $terms ) ) {
			return array();
		}

		$categories = array();
		foreach ( $terms as $term ) {
			$categories[] = array(
				'term_id' => (int) $term->term_id,
				'name'    => $term->name,
				'slug'    => $term->slug,
			);
		}
		return $categories;
	}
}
