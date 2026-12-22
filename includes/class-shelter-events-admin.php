<?php
/**
 * Admin page for event generation — now reads programs from CPT.
 *
 * The program configuration itself lives in the shelter_program CPT
 * editor. This page just shows an overview and the Generate Now button.
 *
 * @package Shelter_Events
 */

declare( strict_types=1 );

defined( 'ABSPATH' ) || exit;

/**
 * Admin page for event generation, blackout dates, and uninstall settings.
 */
class Shelter_Events_Admin {

	/**
	 * Option key for global blackout dates.
	 *
	 * @var string
	 */
	public const BLACKOUT_OPTION = 'shelter_events_blackout_dates';

	/**
	 * Option key for the uninstall data-removal opt-in.
	 *
	 * @var string
	 */
	public const DELETE_DATA_OPTION = 'shelter_events_delete_data_on_uninstall';

	/**
	 * Transient prefix for a user's last Generate Now result; the user ID
	 * follows, so one admin never sees another's.
	 *
	 * @var string
	 */
	public const LAST_GENERATION = 'shelter_events_last_generation_';

	/**
	 * Hook the admin page, form handlers, assets, and row action.
	 */
	public function __construct() {
		add_action( 'admin_menu', array( $this, 'add_menu_page' ) );
		add_action( 'admin_init', array( $this, 'handle_generate_action' ) );
		add_action( 'admin_init', array( $this, 'handle_blackout_save' ) );
		add_action( 'admin_init', array( $this, 'handle_uninstall_setting_save' ) );
		add_action( 'admin_init', array( $this, 'handle_sample_import' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_post_shelter_replace_event', array( $this, 'handle_replace_action' ) );
		add_action( 'admin_post_shelter_cancel_event', array( $this, 'handle_cancel_action' ) );
		add_filter( 'post_row_actions', array( $this, 'add_replace_row_action' ), 10, 2 );
		add_filter( 'post_row_actions', array( $this, 'add_cancel_row_action' ), 10, 2 );
		add_action( 'admin_notices', array( $this, 'print_replacement_notice' ) );
		add_action( 'admin_notices', array( $this, 'print_cancel_notice' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_replacement_notice' ) );
	}

	/**
	 * Register the Generate Events submenu page under Events.
	 */
	public function add_menu_page(): void {
		add_submenu_page(
			'edit.php?post_type=tribe_events',
			__( 'Generate Events', 'shelterkit-events' ),
			__( 'Generate Events', 'shelterkit-events' ),
			'manage_options',
			'shelter-events-generate',
			array( $this, 'render_page' )
		);
	}

	/**
	 * Handle the Generate Now form submission and redirect back with a notice.
	 */
	public function handle_generate_action(): void {
		if ( ! isset( $_POST['shelter_generate_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['shelter_generate_nonce'] ) );

		if ( ! wp_verify_nonce( $nonce, 'shelter_generate_events' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'shelterkit-events' ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'shelterkit-events' ) );
		}

		// Weeks via intval, not absint: -5 must not become 5. The generator
		// caps the range.
		$program_slug = sanitize_text_field( wp_unslash( $_POST['program'] ?? '' ) );
		$weeks        = isset( $_POST['weeks'] ) ? intval( wp_unslash( $_POST['weeks'] ) ) : 8;
		$dry_run      = ! empty( $_POST['dry_run'] );

		$args = array(
			'program' => '' !== $program_slug ? $program_slug : null,
			'weeks'   => $weeks,
			'dry_run' => $dry_run,
		);

		$results = \Shelter_Events\Abilities\Provider::handle_shelter_generate_events( $args );

		set_transient( self::LAST_GENERATION . get_current_user_id(), $results, 300 );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'      => 'shelter-events-generate',
					'generated' => '1',
					'dry_run'   => $dry_run ? '1' : '0',
				),
				admin_url( 'edit.php?post_type=tribe_events' )
			)
		);
		exit;
	}

	/**
	 * Save global blackout dates from the Generate Events page.
	 */
	public function handle_blackout_save(): void {
		if ( ! isset( $_POST['shelter_blackout_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['shelter_blackout_nonce'] ) );

		if ( ! wp_verify_nonce( $nonce, 'shelter_save_blackout_dates' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'shelterkit-events' ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'shelterkit-events' ) );
		}

		$raw   = sanitize_textarea_field( wp_unslash( $_POST['shelter_blackout_dates'] ?? '' ) );
		$dates = \Shelter_Events\Core\Program_CPT::parse_blackout_dates( $raw );

		update_option( self::BLACKOUT_OPTION, $dates );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'             => 'shelter-events-generate',
					'blackout_updated' => '1',
				),
				admin_url( 'edit.php?post_type=tribe_events' )
			)
		);
		exit;
	}

	/**
	 * Save the uninstall data-removal opt-in from the Generate Events page.
	 */
	public function handle_uninstall_setting_save(): void {
		if ( ! isset( $_POST['shelter_uninstall_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['shelter_uninstall_nonce'] ) );

		if ( ! wp_verify_nonce( $nonce, 'shelter_save_uninstall_setting' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'shelterkit-events' ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'shelterkit-events' ) );
		}

		update_option( self::DELETE_DATA_OPTION, ! empty( $_POST['shelter_delete_data_on_uninstall'] ) );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'             => 'shelter-events-generate',
					'settings_updated' => '1',
				),
				admin_url( 'edit.php?post_type=tribe_events' )
			)
		);
		exit;
	}

	/**
	 * Import the sample programs on explicit administrator request.
	 *
	 * Activation creates no content; this is the only path that does.
	 */
	public function handle_sample_import(): void {
		if ( ! isset( $_POST['shelter_sample_import_nonce'] ) ) {
			return;
		}

		$nonce = sanitize_text_field( wp_unslash( $_POST['shelter_sample_import_nonce'] ) );

		if ( ! wp_verify_nonce( $nonce, 'shelter_import_sample_programs' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'shelterkit-events' ) );
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'shelterkit-events' ) );
		}

		$created = \Shelter_Events\Core\Program_Importer::import_from_config();

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'            => 'shelter-events-generate',
					'samples_created' => (string) $created,
				),
				admin_url( 'edit.php?post_type=tribe_events' )
			)
		);
		exit;
	}

	/**
	 * Get the global blackout dates as an array of Y-m-d strings.
	 *
	 * @return string[]
	 */
	public static function get_global_blackout_dates(): array {
		return get_option( self::BLACKOUT_OPTION, array() );
	}

	/**
	 * On the classic editor, say what an unpublished replacement replaces.
	 *
	 * Replace sends staff straight to the new draft. Until it is published
	 * the original stays in event lists, marked cancelled, and a draft left
	 * behind is easy to forget.
	 */
	public function print_replacement_notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || 'post' !== $screen->base || $screen->is_block_editor() ) {
			return;
		}

		$post = get_post();
		$text = $post ? \Shelter_Events\Core\Replacements::editor_notice( $post ) : '';
		if ( '' === $text ) {
			return;
		}

		printf( '<div class="notice notice-warning"><p>%s</p></div>', esc_html( $text ) );
	}

	/**
	 * The same notice in the block editor, which doesn't show admin_notices.
	 */
	public function enqueue_replacement_notice(): void {
		$post = get_post();
		$text = $post ? \Shelter_Events\Core\Replacements::editor_notice( $post ) : '';
		if ( '' === $text ) {
			return;
		}

		wp_add_inline_script(
			'wp-notices',
			sprintf(
				'wp.data.dispatch( "core/notices" ).createNotice( "warning", %s, { id: "shelter-events-replacement", isDismissible: false } );',
				wp_json_encode( $text )
			)
		);
	}

	/**
	 * Add a "Replace" row action to shelter-generated events in the TEC events list.
	 *
	 * @param array    $actions Existing row actions.
	 * @param \WP_Post $post    Post for the current row.
	 * @return array Row actions, with "Replace" added for eligible events.
	 */
	public function add_replace_row_action( array $actions, \WP_Post $post ): array {
		if ( ! self::can_cancel_or_replace( $post ) ) {
			return $actions;
		}

		$url = wp_nonce_url(
			admin_url( 'admin-post.php?action=shelter_replace_event&event_id=' . $post->ID ),
			'shelter_replace_event_' . $post->ID
		);

		$actions['shelter_replace'] = sprintf(
			'<a href="%s" class="shelter-replace-action">%s</a>',
			esc_url( $url ),
			esc_html__( 'Replace', 'shelterkit-events' )
		);

		return $actions;
	}

	/**
	 * Whether staff can cancel or replace an event from the events list or
	 * the Generate page: one this plugin generated, not cancelled or replaced
	 * already, that hasn't started, for a user who can edit others' posts.
	 *
	 * @since 2.4.0
	 *
	 * @param \WP_Post $post Event post.
	 * @return bool
	 */
	public static function can_cancel_or_replace( \WP_Post $post ): bool {
		if ( 'tribe_events' !== $post->post_type || ! current_user_can( 'edit_others_posts' ) ) {
			return false;
		}

		// Only for shelter-generated events.
		if ( ! get_post_meta( $post->ID, '_shelter_program_slug', true ) ) {
			return false;
		}

		// Already replaced or cancelled.
		if ( get_post_meta( $post->ID, '_shelter_replaced_by', true )
			|| \Shelter_Events\Core\Cancellation::is_cancelled( $post->ID ) ) {
			return false;
		}

		// Only events that haven't started, judged in the event's time zone.
		$start = \Shelter_Events\Core\Event_Generator::get_event_start( $post->ID );
		return ! ( $start && $start->getTimestamp() < time() );
	}

	/**
	 * Add a "Cancel" row action to shelter-generated events in the TEC events
	 * list (#2). It opens a confirmation, with a field for the reason, at the
	 * top of the list.
	 *
	 * @since 2.4.0
	 *
	 * @param array    $actions Existing row actions.
	 * @param \WP_Post $post    Post for the current row.
	 * @return array Row actions, with "Cancel" added for eligible events.
	 */
	public function add_cancel_row_action( array $actions, \WP_Post $post ): array {
		if ( ! self::can_cancel_or_replace( $post ) ) {
			return $actions;
		}

		$actions['shelter_cancel'] = sprintf(
			'<a href="%s" class="shelter-cancel-action" aria-label="%s">%s</a>',
			esc_url( self::cancel_url( $post->ID ) ),
			/* translators: %s: event title */
			esc_attr( sprintf( __( 'Cancel “%s”', 'shelterkit-events' ), get_the_title( $post ) ) ),
			esc_html__( 'Cancel', 'shelterkit-events' )
		);

		return $actions;
	}

	/**
	 * The current screen's address with the cancel confirmation for an event.
	 *
	 * A row redrawn after Quick Edit comes from admin-ajax.php, so there the
	 * list's own address is taken from the referer.
	 *
	 * @param int $event_id Event post ID.
	 * @return string
	 */
	private static function cancel_url( int $event_id ): string {
		$base = wp_doing_ajax() ? wp_get_referer() : false;
		$base = $base ? $base : remove_query_arg( array( 'shelter_cancel', 'shelter_cancelled' ) );
		return add_query_arg( 'shelter_cancel', $event_id, remove_query_arg( array( 'shelter_cancel', 'shelter_cancelled' ), $base ) );
	}

	/**
	 * Whether the current screen is the TEC events list or the Generate page,
	 * the two places that offer Cancel.
	 *
	 * @return bool
	 */
	private static function on_cancel_screen(): bool {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		return $screen && ( 'edit-tribe_events' === $screen->id || str_contains( $screen->id, 'shelter-events-generate' ) );
	}

	/**
	 * Print the cancel confirmation, or the notice after cancelling, on the
	 * events list and the Generate page.
	 *
	 * Cancel asks before it acts, so a stray click changes nothing, and takes
	 * the reason TEC shows visitors. The form posts to handle_cancel_action().
	 *
	 * @since 2.4.0
	 */
	public function print_cancel_notice(): void {
		if ( ! self::on_cancel_screen() ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- display only; the form itself carries a nonce.
		$done = isset( $_GET['shelter_cancelled'] ) ? absint( wp_unslash( $_GET['shelter_cancelled'] ) ) : 0;
		$id   = isset( $_GET['shelter_cancel'] ) ? absint( wp_unslash( $_GET['shelter_cancel'] ) ) : 0;
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( $done && get_post( $done ) && \Shelter_Events\Core\Cancellation::is_cancelled( $done ) ) {
			printf(
				'<div class="notice notice-success is-dismissible"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %s: event title */
						__( '“%s” is cancelled. It stays on the calendar, marked as cancelled.', 'shelterkit-events' ),
						get_the_title( $done )
					)
				)
			);
		}

		if ( ! $id ) {
			return;
		}

		$post = get_post( $id );
		if ( ! $post || ! self::can_cancel_or_replace( $post ) ) {
			printf(
				'<div class="notice notice-warning"><p>%s</p></div>',
				esc_html__( 'This event can’t be cancelled here: it has started, or it is cancelled or replaced already.', 'shelterkit-events' )
			);
			return;
		}

		$keep = remove_query_arg( 'shelter_cancel' );
		?>
		<div class="notice notice-warning shelter-cancel-confirm">
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<p>
					<strong>
						<?php
						/* translators: %s: event title */
						echo esc_html( sprintf( __( 'Cancel “%s”?', 'shelterkit-events' ), get_the_title( $post ) ) );
						?>
					</strong>
					<?php esc_html_e( 'It stays on the calendar, marked as cancelled, with the reason below. The program’s other dates aren’t affected, and the event’s Event Status box can undo it.', 'shelterkit-events' ); ?>
				</p>
				<p>
					<label for="shelter-cancel-reason"><?php esc_html_e( 'Reason, shown to visitors (optional)', 'shelterkit-events' ); ?></label><br>
					<input type="text" class="regular-text" id="shelter-cancel-reason" name="reason">
				</p>
				<input type="hidden" name="action" value="shelter_cancel_event">
				<input type="hidden" name="event_id" value="<?php echo esc_attr( (string) $id ); ?>">
				<?php wp_nonce_field( 'shelter_cancel_event_' . $id ); ?>
				<p>
					<button type="submit" class="button button-primary"><?php esc_html_e( 'Cancel event', 'shelterkit-events' ); ?></button>
					<a class="button" href="<?php echo esc_url( $keep ); ?>"><?php esc_html_e( 'Keep event', 'shelterkit-events' ); ?></a>
				</p>
			</form>
		</div>
		<?php
	}

	/**
	 * Handle the cancel confirmation: cancel the event through the
	 * cancel-event ability, with the reason given, and go back to the screen
	 * it came from.
	 *
	 * @since 2.4.0
	 */
	public function handle_cancel_action(): void {
		$event_id = isset( $_POST['event_id'] ) ? absint( wp_unslash( $_POST['event_id'] ) ) : 0;
		$nonce    = sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ?? '' ) );

		if ( ! $event_id
			|| ! wp_verify_nonce( $nonce, 'shelter_cancel_event_' . $event_id ) ) {
			wp_die( esc_html__( 'Security check failed.', 'shelterkit-events' ) );
		}

		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'shelterkit-events' ) );
		}

		// This screen cancels only events the plugin generated.
		if ( 'tribe_events' !== get_post_type( $event_id ) || ! get_post_meta( $event_id, '_shelter_program_slug', true ) ) {
			wp_die( esc_html__( 'Event not found.', 'shelterkit-events' ) );
		}

		$result = \Shelter_Events\Abilities\Provider::handle_shelter_cancel_event(
			array(
				'event_id' => $event_id,
				'reason'   => sanitize_text_field( wp_unslash( $_POST['reason'] ?? '' ) ),
			)
		);

		if ( ! $result['success'] ) {
			wp_die( esc_html( $result['error'] ?? __( 'Cancel failed.', 'shelterkit-events' ) ) );
		}

		$back = wp_get_referer();
		$back = $back ? $back : admin_url( 'edit.php?post_type=tribe_events' );
		wp_safe_redirect( add_query_arg( 'shelter_cancelled', $event_id, remove_query_arg( array( 'shelter_cancel', 'shelter_cancelled' ), $back ) ) );
		exit;
	}

	/**
	 * Handle the "Replace" admin-post action — cancels the original, creates
	 * a draft replacement, and redirects to the TEC block editor.
	 */
	public function handle_replace_action(): void {
		$event_id = isset( $_GET['event_id'] ) ? absint( wp_unslash( $_GET['event_id'] ) ) : 0;
		$nonce    = sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ?? '' ) );

		if ( ! $event_id
			|| ! wp_verify_nonce( $nonce, 'shelter_replace_event_' . $event_id ) ) {
			wp_die( esc_html__( 'Security check failed.', 'shelterkit-events' ) );
		}

		if ( ! current_user_can( 'edit_others_posts' ) ) {
			wp_die( esc_html__( 'Insufficient permissions.', 'shelterkit-events' ) );
		}

		$result = \Shelter_Events\Abilities\Provider::handle_shelter_replace_event(
			array(
				'event_id' => $event_id,
			)
		);

		if ( ! $result['success'] ) {
			wp_die( esc_html( $result['error'] ?? __( 'Replace failed.', 'shelterkit-events' ) ) );
		}

		// Redirect to the block editor for the new replacement event.
		wp_safe_redirect( admin_url( 'post.php?post=' . $result['replacement_event_id'] . '&action=edit' ) );
		exit;
	}

	/**
	 * Enqueue admin CSS on the Generate Events page and the TEC events list.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public function enqueue_admin_assets( string $hook ): void {
		$is_generate_page = str_contains( $hook, 'shelter-events-generate' );
		$is_events_list   = 'edit.php' === $hook
			&& ( get_current_screen()->post_type ?? '' ) === 'tribe_events';

		if ( ! $is_generate_page && ! $is_events_list ) {
			return;
		}

		wp_enqueue_style(
			'shelter-events-admin',
			SHELTER_EVENTS_URL . 'assets/css/admin.css',
			array(),
			SHELTER_EVENTS_VERSION
		);
	}

	/**
	 * Render the Generate Events admin page.
	 */
	public function render_page(): void {
		$programs  = \Shelter_Events\Core\Program_CPT::get_active_programs();
		$gen       = \Shelter_Events\Core\Config::get_item( 'events', 'generation', array() );
		$results   = get_transient( self::LAST_GENERATION . get_current_user_id() );
		$next_cron = wp_next_scheduled( 'shelter_events_generate_recurring' );
		?>
		<div class="wrap shelter-events-admin">
			<h1>
				<?php esc_html_e( 'Generate Shelter Events', 'shelterkit-events' ); ?>
				<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=tribe_events&page=shelter-events-help#staff-guide' ) ); ?>"
					class="page-title-action">
					<?php esc_html_e( 'Staff Guide & Help', 'shelterkit-events' ); ?>
				</a>
			</h1>

			<?php // phpcs:disable WordPress.Security.NonceVerification.Recommended -- display-only success notices after a nonce-verified redirect. ?>
			<?php if ( isset( $_GET['generated'] ) ) : ?>
				<div class="notice notice-success is-dismissible">
					<p>
						<?php
						$was_dry_run = '1' === sanitize_text_field( wp_unslash( $_GET['dry_run'] ?? '0' ) );
						echo esc_html(
							$was_dry_run
								? __( 'Dry run complete — no events were created.', 'shelterkit-events' )
								: __( 'Events generated successfully!', 'shelterkit-events' )
						);
						?>
					</p>
				</div>
			<?php endif; ?>

			<?php if ( isset( $_GET['blackout_updated'] ) ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Global blackout dates saved.', 'shelterkit-events' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( isset( $_GET['settings_updated'] ) ) : ?>
				<div class="notice notice-success is-dismissible">
					<p><?php esc_html_e( 'Settings saved.', 'shelterkit-events' ); ?></p>
				</div>
			<?php endif; ?>

			<?php if ( isset( $_GET['samples_created'] ) ) : ?>
				<?php $samples_created = absint( $_GET['samples_created'] ); ?>
				<div class="notice notice-success is-dismissible">
					<p>
						<?php if ( $samples_created > 0 ) : ?>
							<?php
							printf(
								/* translators: %d: number of sample programs created. */
								esc_html( _n( '%d sample program created. Edit or delete it once you have added your own.', '%d sample programs created. Edit or delete them once you have added your own.', $samples_created, 'shelterkit-events' ) ),
								absint( $samples_created )
							);
							?>
						<?php else : ?>
							<?php esc_html_e( 'No sample programs were created — they already exist.', 'shelterkit-events' ); ?>
						<?php endif; ?>
					</p>
				</div>
			<?php endif; ?>
			<?php // phpcs:enable WordPress.Security.NonceVerification.Recommended ?>

			<!-- Active Programs Overview -->
			<div class="shelter-card">
				<h2>
					<?php esc_html_e( 'Active Programs', 'shelterkit-events' ); ?>
					<a href="<?php echo esc_url( admin_url( 'edit.php?post_type=shelter_program' ) ); ?>"
						class="page-title-action">
						<?php esc_html_e( 'Manage Programs', 'shelterkit-events' ); ?>
					</a>
					<a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=shelter_program' ) ); ?>"
						class="page-title-action">
						<?php esc_html_e( 'Add New', 'shelterkit-events' ); ?>
					</a>
				</h2>

				<?php if ( empty( $programs ) ) : ?>
					<p class="description">
						<?php
						echo wp_kses(
							sprintf(
								/* translators: %s = URL to add new program */
								__( 'No active programs found. <a href="%s">Create one</a> to get started.', 'shelterkit-events' ),
								esc_url( admin_url( 'post-new.php?post_type=shelter_program' ) )
							),
							array( 'a' => array( 'href' => array() ) )
						);
						?>
					</p>

					<?php
					// Offer the bundled examples as a starting point. These are
					// created only on this explicit request, never on activation.
					?>
					<form method="post" class="shelter-sample-import">
						<?php wp_nonce_field( 'shelter_import_sample_programs', 'shelter_sample_import_nonce' ); ?>
						<p class="description">
							<?php esc_html_e( 'Prefer to start from an example? Two sample programs — a weekly fundraiser and a recurring clinic — can be created for you to edit or delete.', 'shelterkit-events' ); ?>
							<?php if ( \Shelter_Events\Core\Program_Importer::has_imported() ) : ?>
								<br />
								<em><?php esc_html_e( 'The samples have been imported on this site before; any you deleted will be recreated.', 'shelterkit-events' ); ?></em>
							<?php endif; ?>
						</p>
						<?php submit_button( __( 'Import sample programs', 'shelterkit-events' ), 'secondary', 'submit', true ); ?>
					</form>
				<?php else : ?>
					<table class="wp-list-table widefat fixed striped">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Program', 'shelterkit-events' ); ?></th>
								<th><?php esc_html_e( 'Days', 'shelterkit-events' ); ?></th>
								<th><?php esc_html_e( 'Time', 'shelterkit-events' ); ?></th>
								<th><?php esc_html_e( 'Cost', 'shelterkit-events' ); ?></th>
								<th><?php esc_html_e( 'Venue', 'shelterkit-events' ); ?></th>
								<th></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $programs as $prog ) : ?>
								<tr>
									<td><strong><?php echo esc_html( $prog['title'] ); ?></strong></td>
									<td>
										<?php
										echo esc_html( \Shelter_Events\Core\Dates::weekdays( (array) $prog['recurrence']['days'] ) );
										?>
									</td>
									<td><?php echo esc_html( \Shelter_Events\Core\Dates::clock_range( (string) $prog['recurrence']['start_time'], (string) $prog['recurrence']['end_time'] ) ); ?></td>
									<td>
										<?php
										$is_variable = ( $prog['meta']['_shelter_variable_pricing'] ?? 'no' ) === 'yes';
										if ( $is_variable ) :
											echo esc_html__( 'Varies', 'shelterkit-events' );
										else :
											$cost = $prog['cost'];
											echo esc_html(
												( '0' === $cost || '' === $cost )
													? __( 'Free', 'shelterkit-events' )
													: ( $prog['currency_symbol'] ?? '$' ) . $cost
											);
										endif;
										?>
									</td>
									<td><?php echo esc_html( $prog['venue']['venue'] ?? '—' ); ?></td>
									<td>
										<a href="<?php echo esc_url( get_edit_post_link( $prog['post_id'] ) ); ?>">
											<?php esc_html_e( 'Edit', 'shelterkit-events' ); ?>
										</a>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				<?php endif; ?>
			</div>

			<!-- Upcoming Generated Events -->
			<?php
			if ( function_exists( 'tribe_events' ) && current_user_can( 'edit_others_posts' ) ) :
				$global_blackout_set = array_flip( self::get_global_blackout_dates() );
				$program_blackouts   = array();
				$upcoming            = get_posts(
					array(
						'post_type'   => 'tribe_events',
						'post_status' => 'any',
						'numberposts' => 20,
						'orderby'     => 'meta_value',
						'meta_key'    => '_EventStartDate', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin-only overview of 20 events, ordered by TEC's start-date meta.
						'order'       => 'ASC',
						'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- admin-only overview; generated events are only identifiable via meta.
							'relation' => 'AND',
							array(
								'key'     => '_shelter_program_slug',
								'compare' => 'EXISTS',
							),
							array(
								'key'     => '_EventStartDate',
								'value'   => current_time( 'Y-m-d 00:00:00' ),
								'compare' => '>=',
								'type'    => 'DATETIME',
							),
						),
					)
				);
				?>
				<?php if ( ! empty( $upcoming ) ) : ?>
					<div class="shelter-card">
						<h2><?php esc_html_e( 'Upcoming Generated Events', 'shelterkit-events' ); ?></h2>
						<table class="wp-list-table widefat fixed striped shelter-upcoming-events">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Event', 'shelterkit-events' ); ?></th>
									<th><?php esc_html_e( 'Program', 'shelterkit-events' ); ?></th>
									<th><?php esc_html_e( 'Date', 'shelterkit-events' ); ?></th>
									<th><?php esc_html_e( 'Status', 'shelterkit-events' ); ?></th>
									<th><?php esc_html_e( 'Actions', 'shelterkit-events' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php
								foreach ( $upcoming as $event ) :
									$start_dt = \Shelter_Events\Core\Event_Generator::get_event_start( $event->ID );

									// Skip events with missing or malformed date meta.
									if ( ! $start_dt ) {
										continue;
									}

									$programme   = get_post_meta( $event->ID, '_shelter_program_slug', true );
									$cancelled   = \Shelter_Events\Core\Cancellation::is_cancelled( $event->ID );
									$replaced_by = (int) get_post_meta( $event->ID, '_shelter_replaced_by', true );
									$replacement = $replaced_by ? get_post( $replaced_by ) : null;
									$replaced_by = $replacement ? $replaced_by : 0;
									$is_live     = $replaced_by && \Shelter_Events\Core\Replacements::published_replacement( $event->ID );
									$event_ymd   = $start_dt->format( 'Y-m-d' );
									$program_id  = (int) get_post_meta( $event->ID, '_shelter_program_post_id', true );
									if ( $program_id > 0 && ! isset( $program_blackouts[ $program_id ] ) ) {
										$program_blackouts[ $program_id ] = array_flip( \Shelter_Events\Core\Program_CPT::get_blackout_dates( $program_id ) );
									}
									$on_blackout = isset( $global_blackout_set[ $event_ymd ] ) || isset( $program_blackouts[ $program_id ][ $event_ymd ] );
									?>
									<tr>
										<td><strong><?php echo esc_html( $event->post_title ); ?></strong></td>
										<td><?php echo esc_html( $programme ); ?></td>
										<td><?php echo esc_html( \Shelter_Events\Core\Dates::date_time( $start_dt ) ); ?></td>
										<td>
											<?php if ( $is_live ) : ?>
												<span class="shelter-status shelter-status--replaced">
													<?php esc_html_e( 'Replaced', 'shelterkit-events' ); ?>
												</span>
											<?php elseif ( $replaced_by ) : ?>
												<span class="shelter-status shelter-status--cancelled">
													<?php esc_html_e( 'Replacement not published', 'shelterkit-events' ); ?>
												</span>
											<?php elseif ( $cancelled ) : ?>
												<span class="shelter-status shelter-status--cancelled">
													<?php esc_html_e( 'Cancelled', 'shelterkit-events' ); ?>
												</span>
											<?php elseif ( $on_blackout ) : ?>
												<span class="shelter-status shelter-status--blackout">
													<?php esc_html_e( 'Blackout', 'shelterkit-events' ); ?>
												</span>
											<?php else : ?>
												<span class="shelter-status shelter-status--active">
													<?php esc_html_e( 'Active', 'shelterkit-events' ); ?>
												</span>
											<?php endif; ?>
										</td>
										<td class="shelter-event-actions">
											<?php if ( $replaced_by ) : ?>
												<a href="<?php echo esc_url( get_edit_post_link( $replaced_by ) ); ?>">
													<?php esc_html_e( 'Edit Replacement', 'shelterkit-events' ); ?>
												</a>
											<?php elseif ( ! $cancelled ) : ?>
												<?php
												$replace_url = wp_nonce_url(
													admin_url( 'admin-post.php?action=shelter_replace_event&event_id=' . $event->ID ),
													'shelter_replace_event_' . $event->ID
												);
												?>
												<a href="<?php echo esc_url( $replace_url ); ?>" class="shelter-replace-action">
													<?php esc_html_e( 'Replace', 'shelterkit-events' ); ?>
												</a>
												<a href="<?php echo esc_url( self::cancel_url( $event->ID ) ); ?>" class="shelter-cancel-action">
													<?php esc_html_e( 'Cancel', 'shelterkit-events' ); ?>
												</a>
												<a href="<?php echo esc_url( get_edit_post_link( $event->ID ) ); ?>">
													<?php esc_html_e( 'Edit', 'shelterkit-events' ); ?>
												</a>
											<?php else : ?>
												<?php // A cancelled event: its Event Status box can undo the cancellation. ?>
												<a href="<?php echo esc_url( get_edit_post_link( $event->ID ) ); ?>">
													<?php esc_html_e( 'Edit', 'shelterkit-events' ); ?>
												</a>
											<?php endif; ?>
										</td>
									</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>
				<?php endif; ?>
			<?php endif; ?>

			<!-- Generate Form -->
			<div class="shelter-card">
				<h2><?php esc_html_e( 'Generate Events', 'shelterkit-events' ); ?></h2>
				<?php if ( $next_cron ) : ?>
					<p class="description">
						<?php
						printf(
							/* translators: %s = formatted date and time of the next scheduled generation */
							esc_html__( 'Next automatic generation: %s', 'shelterkit-events' ),
							esc_html( \Shelter_Events\Core\Dates::date_time( ( new \DateTimeImmutable( '@' . $next_cron ) )->setTimezone( wp_timezone() ) ) )
						);
						?>
					</p>
				<?php endif; ?>

				<form method="post">
					<?php wp_nonce_field( 'shelter_generate_events', 'shelter_generate_nonce' ); ?>

					<table class="form-table">
						<tr>
							<th><label for="program"><?php esc_html_e( 'Program', 'shelterkit-events' ); ?></label></th>
							<td>
								<select name="program" id="program">
									<option value=""><?php esc_html_e( '— All Active Programs —', 'shelterkit-events' ); ?></option>
									<?php foreach ( $programs as $prog ) : ?>
										<option value="<?php echo esc_attr( $prog['slug'] ); ?>">
											<?php echo esc_html( $prog['title'] ); ?>
										</option>
									<?php endforeach; ?>
								</select>
							</td>
						</tr>
						<tr>
							<th><label for="weeks"><?php esc_html_e( 'Weeks ahead', 'shelterkit-events' ); ?></label></th>
							<td>
								<input type="number" name="weeks" id="weeks" min="1" max="<?php echo esc_attr( (string) \Shelter_Events\Core\Event_Generator::MAX_WEEKS ); ?>"
									value="<?php echo esc_attr( (string) ( $gen['lookahead_weeks'] ?? 8 ) ); ?>"
									class="small-text" />
							</td>
						</tr>
						<tr>
							<th><?php esc_html_e( 'Options', 'shelterkit-events' ); ?></th>
							<td>
								<label>
									<input type="checkbox" name="dry_run" value="1" />
									<?php esc_html_e( 'Dry run (preview only)', 'shelterkit-events' ); ?>
								</label>
							</td>
						</tr>
					</table>

					<?php submit_button( __( 'Generate Now', 'shelterkit-events' ), 'primary', 'submit', true ); ?>
				</form>
			</div>

			<!-- Global Blackout Dates -->
			<div class="shelter-card">
				<h2><?php esc_html_e( 'Global Blackout Dates', 'shelterkit-events' ); ?></h2>
				<p class="description" style="margin-top:0;">
					<?php esc_html_e( 'Events will not be generated on these dates for any program. Individual programs can also have their own blackout dates in their settings.', 'shelterkit-events' ); ?>
				</p>

				<form method="post">
					<?php wp_nonce_field( 'shelter_save_blackout_dates', 'shelter_blackout_nonce' ); ?>

					<?php
					$global_dates = self::get_global_blackout_dates();
					$dates_text   = ! empty( $global_dates ) ? implode( "\n", $global_dates ) : '';
					?>

					<div class="shelter-blackout-layout">
						<div class="shelter-blackout-layout__input">
							<textarea name="shelter_blackout_dates" rows="8" class="widefat"
								placeholder="<?php esc_attr_e( "2026-12-25\n2026-11-26\n2026-01-01", 'shelterkit-events' ); ?>"
							><?php echo esc_textarea( $dates_text ); ?></textarea>
							<span class="description">
								<?php esc_html_e( 'YYYY-MM-DD format, one date per line.', 'shelterkit-events' ); ?>
							</span>
						</div>

						<?php if ( ! empty( $global_dates ) ) : ?>
							<div class="shelter-blackout-layout__summary">
								<strong><?php esc_html_e( 'Current blackout dates:', 'shelterkit-events' ); ?></strong>
								<ul class="shelter-blackout-list">
									<?php
									foreach ( $global_dates as $d ) :
										$dt = \DateTimeImmutable::createFromFormat( '!Y-m-d', $d, wp_timezone() );
										?>
										<li>
											<?php
											echo $dt
												? esc_html( \Shelter_Events\Core\Dates::long( $dt ) )
												: esc_html( $d );
											?>
										</li>
									<?php endforeach; ?>
								</ul>
							</div>
						<?php endif; ?>
					</div>

					<?php submit_button( __( 'Save Blackout Dates', 'shelterkit-events' ), 'secondary', 'submit', true ); ?>
				</form>
			</div>

			<!-- Uninstall Options -->
			<div class="shelter-card">
				<h2><?php esc_html_e( 'Uninstall Options', 'shelterkit-events' ); ?></h2>

				<form method="post">
					<?php wp_nonce_field( 'shelter_save_uninstall_setting', 'shelter_uninstall_nonce' ); ?>

					<label>
						<input type="checkbox" name="shelter_delete_data_on_uninstall" value="1"
							<?php checked( (bool) get_option( self::DELETE_DATA_OPTION ) ); ?> />
						<?php esc_html_e( 'Delete all data when this plugin is deleted', 'shelterkit-events' ); ?>
					</label>
					<p class="description">
						<?php esc_html_e( 'When enabled, deleting the plugin removes all programs, generated events, blackout dates, and settings. When disabled (default), your data is preserved.', 'shelterkit-events' ); ?>
					</p>

					<?php submit_button( __( 'Save Settings', 'shelterkit-events' ), 'secondary', 'submit', true ); ?>
				</form>
			</div>

			<!-- Results -->
			<?php if ( is_array( $results ) && ! empty( $results['programs'] ?? array() ) ) : ?>
				<div class="shelter-card">
					<h2><?php esc_html_e( 'Last Generation Results', 'shelterkit-events' ); ?></h2>
					<?php foreach ( $results['programs'] as $slug => $events ) : ?>
						<h3><?php echo esc_html( $slug ); ?></h3>
						<?php if ( empty( $events ) ) : ?>
							<p class="description"><?php esc_html_e( 'No new events needed (all dates already exist).', 'shelterkit-events' ); ?></p>
						<?php else : ?>
							<ul class="shelter-results-list">
								<?php foreach ( $events as $event ) : ?>
									<li>
										<?php echo esc_html( $event['date'] ); ?>
										<?php if ( isset( $event['event_id'] ) ) : ?>
											— <a href="<?php echo esc_url( get_edit_post_link( $event['event_id'] ) ); ?>">
												<?php esc_html_e( 'Edit', 'shelterkit-events' ); ?>
											</a>
										<?php else : ?>
											<em><?php esc_html_e( '(dry run)', 'shelterkit-events' ); ?></em>
										<?php endif; ?>
									</li>
								<?php endforeach; ?>
							</ul>
						<?php endif; ?>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}
}
