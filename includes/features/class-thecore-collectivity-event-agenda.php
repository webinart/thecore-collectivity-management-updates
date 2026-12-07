<?php
/**
 * Event agenda feature for posts.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/event-agenda/programme/class-thecore-collectivity-event-programme.php';

final class TheCore_Collectivity_Event_Agenda extends TheCore_Collectivity_Abstract_Module {
	/**
	 * Nonce action name.
	 */
	const NONCE_ACTION = 'bellevue_event_metabox_action';

	/**
	 * Nonce field name.
	 */
	const NONCE_NAME = 'bellevue_event_metabox_nonce';

	/**
	 * Post meta keys.
	 */
	const META_ENABLED  = '_event_enabled';
	const META_START    = '_event_start';
	const META_START_TS = '_event_start_ts';
	const META_END      = '_event_end';
	const META_END_TS   = '_event_end_ts';
	const META_SHOW_START_TIME = '_event_show_start_time';
	const META_SHOW_END_TIME   = '_event_show_end_time';

	/**
	 * Elementor custom query id for upcoming agenda posts.
	 */
	const ELEMENTOR_QUERY_ID = 'diary_posts';

	/**
	 * Query var to identify diary queries for custom ordering.
	 */
	const QUERY_VAR_DIARY = 'bellevue_diary_query';

	/**
	 * Event taxonomies.
	 */
	const TAXONOMY_EVENT_TYPE  = 'bellevue_event_type';
	const TAXONOMY_EVENT_PLACE = 'bellevue_event_place';

	/**
	 * Option key to avoid re-seeding default event type terms.
	 */
	const OPTION_EVENT_TYPE_TERMS_SEEDED = 'bellevue_event_type_terms_seeded';

	/**
	 * Shortcode id for displaying an event date.
	 */
	const SHORTCODE_EVENT_DATE = 'bellevue_event_date';

	/**
	 * Shortcode id for displaying an event time.
	 */
	const SHORTCODE_EVENT_TIME = 'bellevue_event_time';

	/**
	 * Shortcode id for displaying event places.
	 */
	const SHORTCODE_EVENT_PLACES = 'bellevue_event_places';

	/**
	 * Shortcode id for displaying event types.
	 */
	const SHORTCODE_EVENT_TYPES = 'bellevue_event_types';

	/**
	 * Stable module id.
	 *
	 * @return string
	 */
	public function get_id() {
		return 'event-agenda';
	}

	/**
	 * Register hooks.
	 */
	public function register_hooks() {
		TheCore_Collectivity_Event_Programme::register_hooks();
		add_action( 'init', array( $this, 'register_taxonomies' ) );
		add_action( 'admin_init', array( $this, 'maybe_seed_default_event_type_terms' ) );
		add_action( 'add_meta_boxes', array( $this, 'register_metabox' ) );
		add_action( 'save_post', array( $this, 'save_metabox' ), 10, 2 );
		add_action( 'admin_notices', array( $this, 'schedule_notice' ) );
		add_action( 'enqueue_block_editor_assets', array( $this, 'schedule_editor_assets' ) );
		add_action( 'rest_api_init', array( $this, 'register_schedule_field' ) );
		add_filter( 'rest_pre_insert_post', array( $this, 'validate_rest_schedule' ), 10, 2 );
		add_filter( 'wp_insert_post_data', array( $this, 'guard_event_publication' ), 90, 2 );
		add_action( 'elementor/query/' . self::ELEMENTOR_QUERY_ID, array( $this, 'apply_elementor_diary_posts_query' ) );
		add_filter( 'posts_clauses', array( $this, 'filter_diary_query_clauses' ), 10, 2 );
		add_filter( 'wp_kses_allowed_html', array( $this, 'filter_wp_kses_allowed_html' ), 10, 2 );
		add_shortcode( self::SHORTCODE_EVENT_DATE, array( $this, 'shortcode_event_date' ) );
		add_shortcode( self::SHORTCODE_EVENT_TIME, array( $this, 'shortcode_event_time' ) );
		add_shortcode( self::SHORTCODE_EVENT_TYPES, array( $this, 'shortcode_event_types' ) );
		add_shortcode( self::SHORTCODE_EVENT_PLACES, array( $this, 'shortcode_event_places' ) );
		add_action( 'elementor/widgets/register', array( $this, 'register_elementor_widgets' ) );
	}

	/**
	 * Register the agenda widget only while this module is active.
	 *
	 * @param \Elementor\Widgets_Manager $widgets_manager Elementor widgets manager.
	 * @return void
	 */
	public function register_elementor_widgets( $widgets_manager ) {
		require_once THECORE_COLLECTIVITY_MANAGEMENT_DIR . 'includes/features/event-agenda/elementor/class-thecore-collectivity-event-date-widget.php';
		$widgets_manager->register( new TheCore_Collectivity_Event_Date_Widget() );
		TheCore_Collectivity_Event_Programme::register_widget( $widgets_manager );
	}

	/**
	 * Register event taxonomies on posts.
	 */
	public function register_taxonomies() {
		$post_types = array( 'post' );

		register_taxonomy(
			self::TAXONOMY_EVENT_TYPE,
			$post_types,
			array(
				'labels'            => array(
					'name'          => __( 'Types d evenement', 'bellevue' ),
					'singular_name' => __( 'Type d evenement', 'bellevue' ),
					'search_items'  => __( 'Rechercher des types d evenement', 'bellevue' ),
					'all_items'     => __( 'Tous les types d evenement', 'bellevue' ),
					'edit_item'     => __( 'Modifier le type d evenement', 'bellevue' ),
					'update_item'   => __( 'Mettre a jour le type d evenement', 'bellevue' ),
					'add_new_item'  => __( 'Ajouter un type d evenement', 'bellevue' ),
					'new_item_name' => __( 'Nouveau type d evenement', 'bellevue' ),
					'menu_name'     => __( 'Types d evenement', 'bellevue' ),
				),
				'public'            => false,
				'publicly_queryable'=> false,
				'show_ui'           => true,
				'show_in_menu'      => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'hierarchical'      => true,
				'show_tagcloud'     => false,
				'rewrite'           => false,
				'query_var'         => true,
			)
		);

		register_taxonomy(
			self::TAXONOMY_EVENT_PLACE,
			$post_types,
			array(
				'labels'            => array(
					'name'          => __( 'Lieux d evenement', 'bellevue' ),
					'singular_name' => __( 'Lieu d evenement', 'bellevue' ),
					'search_items'  => __( 'Rechercher des lieux', 'bellevue' ),
					'all_items'     => __( 'Tous les lieux', 'bellevue' ),
					'edit_item'     => __( 'Modifier le lieu', 'bellevue' ),
					'update_item'   => __( 'Mettre a jour le lieu', 'bellevue' ),
					'add_new_item'  => __( 'Ajouter un lieu', 'bellevue' ),
					'new_item_name' => __( 'Nouveau lieu', 'bellevue' ),
					'menu_name'     => __( 'Lieux', 'bellevue' ),
				),
				'public'            => false,
				'publicly_queryable'=> false,
				'show_ui'           => true,
				'show_in_menu'      => true,
				'show_admin_column' => true,
				'show_in_rest'      => true,
				'hierarchical'      => true,
				'show_tagcloud'     => false,
				'rewrite'           => false,
				'query_var'         => true,
			)
		);
	}

	/**
	 * Seed default event type terms once.
	 */
	public function maybe_seed_default_event_type_terms() {
		if ( get_option( self::OPTION_EVENT_TYPE_TERMS_SEEDED ) ) {
			return;
		}

		if ( ! taxonomy_exists( self::TAXONOMY_EVENT_TYPE ) ) {
			return;
		}

		$default_terms = array(
			array(
				'name' => 'Fete',
				'slug' => 'fete',
			),
			array(
				'name' => 'Institutionnel',
				'slug' => 'institutionnel',
			),
			array(
				'name' => 'Culture',
				'slug' => 'culture',
			),
			array(
				'name' => 'Jeunesse',
				'slug' => 'jeunesse',
			),
		);

		$has_error = false;

		foreach ( $default_terms as $term ) {
			$term_slug = isset( $term['slug'] ) ? sanitize_title( $term['slug'] ) : '';
			if ( '' === $term_slug ) {
				continue;
			}

			if ( term_exists( $term_slug, self::TAXONOMY_EVENT_TYPE ) ) {
				continue;
			}

			$inserted = wp_insert_term(
				(string) $term['name'],
				self::TAXONOMY_EVENT_TYPE,
				array(
					'slug' => $term_slug,
				)
			);

			if ( is_wp_error( $inserted ) ) {
				$has_error = true;
			}
		}

		if ( ! $has_error ) {
			update_option( self::OPTION_EVENT_TYPE_TERMS_SEEDED, '1', false );
		}
	}

	/**
	 * Register "Agenda" metabox on posts.
	 */
	public function register_metabox() {
		add_meta_box(
			'bellevue-event-settings',
			__( 'Agenda', 'bellevue' ),
			array( $this, 'render_metabox' ),
			'post',
			'side',
			'default'
		);
	}

	/**
	 * Render metabox fields.
	 *
	 * @param WP_Post $post Post object.
	 */
	public function render_metabox( $post ) {
		$enabled = (string) get_post_meta( $post->ID, self::META_ENABLED, true );
		$dedicated = (bool) get_post_meta( $post->ID, '_tccm_event_intent', true );
		if ( $dedicated ) $enabled = '1';
		$start   = (string) get_post_meta( $post->ID, self::META_START, true );
		$end     = (string) get_post_meta( $post->ID, self::META_END, true );
		$show_start_time = (string) get_post_meta( $post->ID, self::META_SHOW_START_TIME, true );
		$show_end_time   = (string) get_post_meta( $post->ID, self::META_SHOW_END_TIME, true );

		if ( '' === $show_start_time ) {
			$show_start_time = '1';
		}

		if ( '' === $show_end_time ) {
			$show_end_time = '1';
		}

		wp_nonce_field( self::NONCE_ACTION, self::NONCE_NAME );
		?>
		<p>
			<label for="bellevue-event-enabled">
				<input
					type="checkbox"
					id="bellevue-event-enabled"
					name="bellevue_event_enabled"
					value="1"
					<?php checked( '1', $enabled ); ?>
					<?php if ( $dedicated ) echo 'onclick="return false" aria-disabled="true"'; ?>
				/>
				<?php esc_html_e( 'Afficher cet article dans l agenda', 'bellevue' ); ?>
			</label>
		</p>

		<p>
			<label for="bellevue-event-start">
				<strong><?php esc_html_e( 'Debut', 'bellevue' ); ?></strong>
			</label><br />
			<input
				type="datetime-local"
				id="bellevue-event-start"
				name="bellevue_event_start"
				value="<?php echo esc_attr( self::datetime_local_input_value( $start ) ); ?>"
				style="width:100%;"
			/>
		</p>

		<p>
			<label for="bellevue-event-show-start-time">
				<input
					type="checkbox"
					id="bellevue-event-show-start-time"
					name="bellevue_event_show_start_time"
					value="1"
					<?php checked( '1', $show_start_time ); ?>
				/>
				<?php esc_html_e( 'Afficher heure de debut', 'bellevue' ); ?>
			</label>
		</p>

		<p>
			<label for="bellevue-event-end">
				<strong><?php esc_html_e( 'Fin (optionnel)', 'bellevue' ); ?></strong>
			</label><br />
			<input
				type="datetime-local"
				id="bellevue-event-end"
				name="bellevue_event_end"
				value="<?php echo esc_attr( self::datetime_local_input_value( $end ) ); ?>"
				style="width:100%;"
			/>
		</p>

		<p>
			<label for="bellevue-event-show-end-time">
				<input
					type="checkbox"
					id="bellevue-event-show-end-time"
					name="bellevue_event_show_end_time"
					value="1"
					<?php checked( '1', $show_end_time ); ?>
				/>
				<?php esc_html_e( 'Afficher heure de fin', 'bellevue' ); ?>
			</label>
		</p>
		<?php
	}

	/**
	 * Save event fields.
	 *
	 * @param int     $post_id Post id.
	 * @param WP_Post $post    Post object.
	 */
	public function save_metabox( $post_id, $post ) {
		if ( 'post' !== $post->post_type ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		$nonce = isset( $_POST[ self::NONCE_NAME ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::NONCE_NAME ] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::NONCE_ACTION ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		if ( $this->event_intended( (int) $post_id ) ) {
			$events = \TheCore\Collectivity\Publications\Events::class;
			if ( class_exists( $events ) && $events::available() ) {
				$mode = $events::mode( (int) $post_id );
				if ( $mode === 'pending' || ( get_post_status( $post_id ) === 'publish' && $mode !== 'direct' ) ) return;
			}
		}

		$enabled = isset( $_POST['bellevue_event_enabled'] ) ? '1' : '0';
		if ( '1' !== $enabled ) {
			if ( $this->event_intended( (int) $post_id ) && get_post_meta( $post_id, '_tccm_event_intent', true ) ) return;
			$this->clear_event_metas( $post_id );
			return;
		}

		$start_raw = isset( $_POST['bellevue_event_start'] ) ? wp_unslash( $_POST['bellevue_event_start'] ) : '';
		$end_raw   = isset( $_POST['bellevue_event_end'] ) ? wp_unslash( $_POST['bellevue_event_end'] ) : '';
		$show_start_time = isset( $_POST['bellevue_event_show_start_time'] ) ? '1' : '0';
		$show_end_time   = isset( $_POST['bellevue_event_show_end_time'] ) ? '1' : '0';

		$dates = self::validate_schedule( $start_raw, $end_raw, true );
		if ( is_wp_error( $dates ) ) {
			if ( 'publish' !== get_post_status( $post_id ) ) update_post_meta( $post_id, '_tccm_event_intent', '1' );
			$this->save_schedule_notice( $dates->get_error_message() );
			return;
		}
		self::store_schedule( $post_id, $dates, $show_start_time === '1', $show_end_time === '1', ! get_post_meta( $post_id, '_tccm_event_cancelled', true ) );
	}

	public static function validate_schedule( $start, $end, bool $required ) {
		if ( ! is_string( $start ) || ! is_string( $end ) ) {
			return new WP_Error( 'event_invalid_date', 'Vérifie les dates de l’événement.', array( 'status' => 400 ) );
		}
		$start_date = self::normalize_local_datetime( $start );
		$end_date = self::normalize_local_datetime( $end );
		$start_ts = self::local_datetime_to_timestamp( $start_date );
		$end_ts = self::local_datetime_to_timestamp( $end_date );
		if ( ( $required || trim( $start ) !== '' || trim( $end ) !== '' ) && $start_ts <= 0 ) {
			return new WP_Error( 'event_start_required', 'Renseigne une date de début valide pour l’événement.', array( 'status' => 400 ) );
		}
		if ( trim( $end ) !== '' && ( $end_ts <= 0 || $end_ts < $start_ts ) ) {
			return new WP_Error( 'event_invalid_end', 'La date de fin doit être valide et postérieure ou égale à la date de début.', array( 'status' => 400 ) );
		}
		return array( 'start' => $start_date, 'end' => $end_date, 'start_ts' => $start_ts, 'end_ts' => $end_ts );
	}

	public static function store_schedule( int $post_id, array $dates, bool $show_start, bool $show_end, bool $enabled = true ): void {
		update_post_meta( $post_id, self::META_START, $dates['start'] );
		update_post_meta( $post_id, self::META_START_TS, $dates['start_ts'] );
		update_post_meta( $post_id, self::META_SHOW_START_TIME, $show_start ? '1' : '0' );
		update_post_meta( $post_id, self::META_SHOW_END_TIME, $show_end ? '1' : '0' );
		if ( $dates['end_ts'] > 0 ) {
			update_post_meta( $post_id, self::META_END, $dates['end'] );
			update_post_meta( $post_id, self::META_END_TS, $dates['end_ts'] );
		} else {
			delete_post_meta( $post_id, self::META_END );
			delete_post_meta( $post_id, self::META_END_TS );
		}
		update_post_meta( $post_id, self::META_ENABLED, $enabled && $dates['start_ts'] > 0 ? '1' : '0' );
		do_action( 'thecore_collectivity_event_saved', $post_id );
	}

	private function event_intended( int $id ): bool {
		return $id && ( get_post_meta( $id, '_tccm_event_intent', true ) || get_post_meta( $id, self::META_ENABLED, true ) === '1' );
	}

	private function publishing_issue( int $id, ?array $dates ): ?WP_Error {
		$events = \TheCore\Collectivity\Publications\Events::class;
		if ( class_exists( $events ) && $events::available() && $events::mode( $id ) !== 'direct' ) {
			return new WP_Error( 'event_review_required', 'Utilise la fiche dans Agenda pour soumettre ou publier cet événement.', array( 'status' => 403 ) );
		}
		if ( ( $dates['start_ts'] ?? (int) get_post_meta( $id, self::META_START_TS, true ) ) <= 0 ) {
			return new WP_Error( 'event_start_required', 'Renseigne une date de début valide pour publier cet événement.', array( 'status' => 400 ) );
		}
		return null;
	}

	private ?array $rest_schedule = null;
	private int $rest_post_id = 0;

	public function register_schedule_field(): void {
		register_rest_field( 'post', 'tccm_event_schedule', array(
			'schema' => array( 'type' => 'object', 'context' => array( 'edit' ), 'additionalProperties' => false, 'properties' => array(
				'enabled' => array( 'type' => 'boolean' ), 'start' => array( 'type' => 'string' ), 'end' => array( 'type' => 'string' ),
				'show_start' => array( 'type' => 'boolean' ), 'show_end' => array( 'type' => 'boolean' ),
			) ),
			'update_callback' => function ( $value, $post ) {
				if ( ! current_user_can( 'edit_post', $post->ID ) ) return new WP_Error( 'event_denied', 'Tu ne peux pas modifier cet événement.', array( 'status' => 403 ) );
				if ( empty( $value['enabled'] ) ) {
					if ( ! get_post_meta( $post->ID, '_tccm_event_intent', true ) ) $this->clear_event_metas( $post->ID );
					return true;
				}
				$dates = self::validate_schedule( $value['start'] ?? '', $value['end'] ?? '', false );
				if ( is_wp_error( $dates ) ) return $dates;
				if ( $dates['start_ts'] <= 0 ) update_post_meta( $post->ID, '_tccm_event_intent', '1' );
				self::store_schedule( $post->ID, $dates, ! empty( $value['show_start'] ), ! empty( $value['show_end'] ), ! get_post_meta( $post->ID, '_tccm_event_cancelled', true ) );
				return true;
			},
		) );
	}

	public function validate_rest_schedule( $post, $request ) {
		if ( is_wp_error( $post ) ) return $post;
		$id = (int) ( $request['id'] ?? 0 );
		$events = \TheCore\Collectivity\Publications\Events::class;
		if ( $this->event_intended( $id ) && class_exists( $events ) && $events::available() && $events::mode( $id ) === 'pending' ) {
			return new WP_Error( 'event_in_review', 'Retire la demande en cours avant de modifier cet événement.', array( 'status' => 409 ) );
		}
		$input = $request['tccm_event_schedule'];
		$status = $post->post_status ?? get_post_status( $id );
		$public = in_array( $status, array( 'publish', 'future' ), true );
		$requested = is_array( $input ) && ! empty( $input['enabled'] );
		$dates = null;
		if ( $requested ) {
			$dates = self::validate_schedule( $input['start'] ?? '', $input['end'] ?? '', $public );
			if ( is_wp_error( $dates ) ) return $dates;
		}
		if ( $public && ( $requested || $this->event_intended( $id ) ) ) {
			$issue = $this->publishing_issue( $id, $dates );
			if ( $issue ) return $issue;
		}
		$this->rest_schedule = $dates;
		$this->rest_post_id = $id;
		return $post;
	}

	public function guard_event_publication( array $data, array $input ): array {
		if ( ( $data['post_type'] ?? '' ) !== 'post' || ! in_array( $data['post_status'] ?? '', array( 'publish', 'future' ), true )
			|| ! get_current_user_id() ) return $data;
		$id = absint( $input['ID'] ?? 0 );
		$nonce = $_POST[ self::NONCE_NAME ] ?? '';
		$from_box = isset( $_POST['bellevue_event_enabled'] ) && is_string( $nonce ) && wp_verify_nonce( wp_unslash( $nonce ), self::NONCE_ACTION );
		$dates = $this->rest_post_id === $id ? $this->rest_schedule : null;
		if ( $from_box ) {
			$dates = self::validate_schedule( wp_unslash( $_POST['bellevue_event_start'] ?? '' ), wp_unslash( $_POST['bellevue_event_end'] ?? '' ), true );
		}
		if ( ! $from_box && ! $dates && ! $this->event_intended( $id ) ) return $data;
		$issue = is_wp_error( $dates ) ? $dates : $this->publishing_issue( $id, $dates );
		if ( $issue ) {
			$this->save_schedule_notice( $issue->get_error_message() );
			$previous = $id ? get_post( $id ) : null;
			if ( $previous && $previous->post_status === 'publish' ) {
				foreach ( array( 'post_title', 'post_content', 'post_excerpt', 'post_name', 'post_status' ) as $field ) {
					$data[ $field ] = wp_slash( $previous->$field );
				}
			} else {
				$data['post_status'] = $previous && $previous->post_status === 'pending' ? 'pending' : 'draft';
			}
		}
		return $data;
	}

	private function save_schedule_notice( string $message ): void {
		set_transient( 'tccm_agenda_error_' . get_current_user_id(), $message, 120 );
	}

	public function schedule_notice(): void {
		$key = 'tccm_agenda_error_' . get_current_user_id();
		$message = get_transient( $key );
		if ( ! $message ) return;
		delete_transient( $key );
		echo '<div class="notice notice-error"><p>' . esc_html( $message ) . '</p></div>';
	}

	public function schedule_editor_assets(): void {
		$screen = get_current_screen();
		if ( ! $screen || $screen->post_type !== 'post' ) return;
		wp_enqueue_script( 'tccm-event-schedule', THECORE_COLLECTIVITY_MANAGEMENT_URL . 'includes/features/event-agenda/assets/schedule-editor.js',
			array( 'wp-api-fetch' ), THECORE_COLLECTIVITY_MANAGEMENT_VERSION, true );
	}

	/**
	 * Build query args to list upcoming agenda posts.
	 *
	 * @param array $overrides Optional query overrides.
	 * @return array
	 */
	public static function get_upcoming_events_query_args( $overrides = array() ) {
		// Stored event timestamps are Unix time, without the site's timezone offset.
		$now = time();

		$defaults = array(
			'post_type'           => 'post',
			'post_status'         => 'publish',
			'posts_per_page'      => 10,
			'ignore_sticky_posts' => true,
			'meta_key'            => self::META_START_TS,
			'orderby'             => 'meta_value_num',
			'order'               => 'ASC',
			self::QUERY_VAR_DIARY => 1,
			'meta_query'          => self::build_upcoming_meta_query( $now ),
		);

		return wp_parse_args( $overrides, $defaults );
	}

	/**
	 * Get a WP_Query object for upcoming agenda posts.
	 *
	 * @param array $overrides Optional query overrides.
	 * @return WP_Query
	 */
	public static function get_upcoming_events_query( $overrides = array() ) {
		return new WP_Query( self::get_upcoming_events_query_args( $overrides ) );
	}

	/**
	 * Apply query args to Elementor loop widgets using query id "diary_posts".
	 *
	 * @param WP_Query $query Query instance provided by Elementor.
	 */
	public function apply_elementor_diary_posts_query( $query ) {
		if ( ! $query instanceof WP_Query ) {
			return;
		}

		$now = time();

		$query->set( 'post_type', 'post' );
		$query->set( 'post_status', 'publish' );
		$query->set( 'ignore_sticky_posts', true );
		$query->set( 'meta_key', self::META_START_TS );
		$query->set( 'orderby', 'meta_value_num' );
		$query->set( 'order', 'ASC' );
		$query->set( self::QUERY_VAR_DIARY, 1 );
		$query->set( 'meta_query', self::build_upcoming_meta_query( $now ) );

		if ( ! $query->get( 'posts_per_page' ) ) {
			$query->set( 'posts_per_page', 10 );
		}
	}

	/**
	 * Apply custom ordering for diary queries.
	 *
	 * Ongoing events are listed first (ordered by end date ASC), then upcoming
	 * events (ordered by start date ASC).
	 *
	 * @param array    $clauses SQL clauses.
	 * @param WP_Query $query   Query object.
	 * @return array
	 */
	public function filter_diary_query_clauses( $clauses, $query ) {
		if ( ! $query instanceof WP_Query ) {
			return $clauses;
		}

		if ( ! (int) $query->get( self::QUERY_VAR_DIARY ) ) {
			return $clauses;
		}

		global $wpdb;

		$now = time();

		$start_subquery = sprintf(
			"(SELECT CAST(pm_start.meta_value AS UNSIGNED) FROM %s pm_start WHERE pm_start.post_id = %s.ID AND pm_start.meta_key = '%s' LIMIT 1)",
			$wpdb->postmeta,
			$wpdb->posts,
			esc_sql( self::META_START_TS )
		);

		$end_subquery = sprintf(
			"(SELECT CAST(pm_end.meta_value AS UNSIGNED) FROM %s pm_end WHERE pm_end.post_id = %s.ID AND pm_end.meta_key = '%s' LIMIT 1)",
			$wpdb->postmeta,
			$wpdb->posts,
			esc_sql( self::META_END_TS )
		);

		$is_ongoing_sql = sprintf(
			"(%1\$s IS NOT NULL AND %2\$s <= %3\$d AND %1\$s >= %3\$d)",
			$end_subquery,
			$start_subquery,
			$now
		);

		$group_order_sql = "CASE WHEN {$is_ongoing_sql} THEN 0 ELSE 1 END";
		$date_order_sql  = "CASE WHEN {$is_ongoing_sql} THEN {$end_subquery} ELSE {$start_subquery} END";

		$clauses['orderby'] = "{$group_order_sql} ASC, {$date_order_sql} ASC";

		return $clauses;
	}

	/**
	 * Render event date as shortcode output.
	 *
	 * Usage:
	 * - [bellevue_event_date]
	 * - [bellevue_event_date post_id="123"]
	 * - [bellevue_event_date format="parts"]
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function shortcode_event_date( $atts ) {
		$atts = shortcode_atts(
			array(
				'post_id' => 0,
				'format'  => 'text',
			),
			$atts,
			self::SHORTCODE_EVENT_DATE
		);

		$post_id = absint( $atts['post_id'] );
		if ( $post_id <= 0 ) {
			$post_id = get_the_ID();
		}

		if ( $post_id <= 0 ) {
			return '';
		}

		$format = sanitize_key( $atts['format'] );
		if ( in_array( $format, array( 'parts', 'blocks' ), true ) ) {
			return self::get_display_date_parts_markup( $post_id );
		}

		return esc_html( self::get_display_date( $post_id ) );
	}

	/**
	 * Render event time as shortcode output.
	 *
	 * Usage:
	 * - [bellevue_event_time]
	 * - [bellevue_event_time post_id="123"]
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function shortcode_event_time( $atts ) {
		$atts = shortcode_atts(
			array(
				'post_id' => 0,
			),
			$atts,
			self::SHORTCODE_EVENT_TIME
		);

		$post_id = absint( $atts['post_id'] );
		if ( $post_id <= 0 ) {
			$post_id = get_the_ID();
		}

		if ( $post_id <= 0 ) {
			return '';
		}

		$time_label = self::get_display_time( $post_id );
		if ( '' === $time_label ) {
			return '';
		}

		$clock_icon = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-clock h-4 w-4"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>';

		return $clock_icon . ' ' . esc_html( $time_label );
	}

	/**
	 * Render event places as shortcode output.
	 *
	 * Usage:
	 * - [bellevue_event_places]
	 * - [bellevue_event_places post_id="123"]
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function shortcode_event_places( $atts ) {
		$atts = shortcode_atts(
			array(
				'post_id' => 0,
			),
			$atts,
			self::SHORTCODE_EVENT_PLACES
		);

		$post_id = absint( $atts['post_id'] );
		if ( $post_id <= 0 ) {
			$post_id = get_the_ID();
		}

		if ( $post_id <= 0 ) {
			return '';
		}

		$places_label = self::get_display_places( $post_id );
		if ( '' === $places_label ) {
			return '';
		}

		$map_pin_icon = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="lucide lucide-map-pin h-4 w-4"><path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0"></path><circle cx="12" cy="10" r="3"></circle></svg>';

		return $map_pin_icon . ' ' . esc_html( $places_label );
	}

	/**
	 * Render event types as shortcode output.
	 *
	 * Usage:
	 * - [bellevue_event_types]
	 * - [bellevue_event_types post_id="123"]
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function shortcode_event_types( $atts ) {
		$atts = shortcode_atts(
			array(
				'post_id' => 0,
			),
			$atts,
			self::SHORTCODE_EVENT_TYPES
		);

		$post_id = absint( $atts['post_id'] );
		if ( $post_id <= 0 ) {
			$post_id = get_the_ID();
		}

		if ( $post_id <= 0 ) {
			return '';
		}

		return esc_html( self::get_display_types( $post_id ) );
	}

	/**
	 * Get display label for event date.
	 *
	 * Returns a fixed date if no end date exists, otherwise a date range.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function get_display_date( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id <= 0 ) {
			return '';
		}

		$start_ts = (int) get_post_meta( $post_id, self::META_START_TS, true );
		$end_ts   = (int) get_post_meta( $post_id, self::META_END_TS, true );

		if ( $start_ts <= 0 ) {
			return '';
		}

		if ( $end_ts > 0 ) {
			return sprintf(
				/* translators: 1: start date, 2: end date */
				esc_html__( 'Du %1$s au %2$s', 'bellevue' ),
				self::format_datetime_label( $start_ts ),
				self::format_datetime_label( $end_ts )
			);
		}

		return self::format_datetime_label( $start_ts );
	}

	/**
	 * Get display label for event time.
	 *
	 * Rules:
	 * - Start only enabled: "HH:mm"
	 * - Start + End enabled: "HH:mm - HH:mm"
	 * - End only enabled (with end date): "Jusqu'a HH:mm"
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function get_display_time( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id <= 0 ) {
			return '';
		}

		$start_ts = (int) get_post_meta( $post_id, self::META_START_TS, true );
		$end_ts   = (int) get_post_meta( $post_id, self::META_END_TS, true );

		if ( $start_ts <= 0 ) {
			return '';
		}

		$show_start_time = self::is_time_visibility_enabled( $post_id, self::META_SHOW_START_TIME );
		$show_end_time   = self::is_time_visibility_enabled( $post_id, self::META_SHOW_END_TIME );

		$start_time = self::format_time_label( $start_ts );
		$end_time   = ( $end_ts > 0 ) ? self::format_time_label( $end_ts ) : '';

		if ( $end_ts > 0 ) {
			if ( $show_start_time && $show_end_time ) {
				return $start_time . ' - ' . $end_time;
			}

			if ( $show_start_time ) {
				return $start_time;
			}

			if ( $show_end_time ) {
				return sprintf(
					/* translators: %s is end time (e.g. 18:30). */
					esc_html__( "Jusqu'a %s", 'bellevue' ),
					$end_time
				);
			}

			return '';
		}

		if ( $show_start_time ) {
			return $start_time;
		}

		return '';
	}

	/**
	 * Get display label for event places.
	 *
	 * Multiple places are separated by " / ".
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function get_display_places( $post_id ) {
		return self::get_joined_term_names( $post_id, self::TAXONOMY_EVENT_PLACE );
	}

	/**
	 * Get display label for event types.
	 *
	 * Multiple types are separated by " / ".
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function get_display_types( $post_id ) {
		return self::get_joined_term_names( $post_id, self::TAXONOMY_EVENT_TYPE );
	}

	/**
	 * Get joined term names for a taxonomy.
	 *
	 * @param int    $post_id  Post id.
	 * @param string $taxonomy Taxonomy slug.
	 * @return string
	 */
	private static function get_joined_term_names( $post_id, $taxonomy ) {
		$post_id = absint( $post_id );
		if ( $post_id <= 0 ) {
			return '';
		}

		if ( ! taxonomy_exists( $taxonomy ) ) {
			return '';
		}

		$terms = get_the_terms( $post_id, $taxonomy );
		if ( empty( $terms ) || is_wp_error( $terms ) ) {
			return '';
		}

		$labels = array();
		foreach ( $terms as $term ) {
			if ( ! $term instanceof WP_Term ) {
				continue;
			}

			$name = trim( (string) $term->name );
			if ( '' === $name ) {
				continue;
			}

			$labels[] = $name;
		}

		if ( empty( $labels ) ) {
			return '';
		}

		$labels = array_values( array_unique( $labels ) );

		return implode( ' / ', $labels );
	}

	/**
	 * Get event date HTML as structured parts (day/month blocks).
	 *
	 * No time is displayed in this format.
	 *
	 * @param int $post_id Post id.
	 * @return string
	 */
	public static function get_display_date_parts_markup( $post_id ) {
		$post_id = absint( $post_id );
		if ( $post_id <= 0 ) {
			return '';
		}

		$start_ts = (int) get_post_meta( $post_id, self::META_START_TS, true );
		$end_ts   = (int) get_post_meta( $post_id, self::META_END_TS, true );

		if ( $start_ts <= 0 ) {
			return '';
		}

		$start_day   = wp_date( 'j', $start_ts );
		$start_month = self::get_short_month_label( $start_ts );

		if ( self::has_range_display( $start_ts, $end_ts ) ) {
			$end_day   = wp_date( 'j', $end_ts );
			$end_month = self::get_short_month_label( $end_ts );

			return sprintf(
				'<div class="bellevue-event-date bellevue-event-date--parts bellevue-event-date--range">' .
				'<div class="bellevue-event-date__block bellevue-event-date__block--start">' .
				'<div class="bellevue-event-date__day">%1$s</div>' .
				'<div class="bellevue-event-date__month">%2$s</div>' .
				'</div>' .
				'<div class="bellevue-event-date__separator" aria-hidden="true">-</div>' .
				'<div class="bellevue-event-date__block bellevue-event-date__block--end">' .
				'<div class="bellevue-event-date__day">%3$s</div>' .
				'<div class="bellevue-event-date__month">%4$s</div>' .
				'</div>' .
				'</div>',
				esc_html( $start_day ),
				esc_html( $start_month ),
				esc_html( $end_day ),
				esc_html( $end_month )
			);
		}

		return sprintf(
			'<div class="bellevue-event-date bellevue-event-date--parts bellevue-event-date--single">' .
			'<div class="bellevue-event-date__block bellevue-event-date__block--start">' .
			'<div class="bellevue-event-date__day">%1$s</div>' .
			'<div class="bellevue-event-date__month">%2$s</div>' .
			'</div>' .
			'</div>',
			esc_html( $start_day ),
			esc_html( $start_month )
		);
	}

	/**
	 * Clear all agenda metas from a post.
	 *
	 * @param int $post_id Post id.
	 */
	private function clear_event_metas( $post_id ) {
		delete_post_meta( $post_id, self::META_ENABLED );
		delete_post_meta( $post_id, self::META_START );
		delete_post_meta( $post_id, self::META_START_TS );
		delete_post_meta( $post_id, self::META_END );
		delete_post_meta( $post_id, self::META_END_TS );
		delete_post_meta( $post_id, self::META_SHOW_START_TIME );
		delete_post_meta( $post_id, self::META_SHOW_END_TIME );
	}

	/**
	 * Build meta_query for upcoming events.
	 *
	 * @param int $now Current Unix timestamp.
	 * @return array
	 */
	private static function build_upcoming_meta_query( $now ) {
		return array(
			'relation' => 'OR',
			array(
				'relation' => 'AND',
				array(
					'key'     => self::META_ENABLED,
					'value'   => '1',
					'compare' => '=',
				),
				array(
					'key'     => self::META_END_TS,
					'value'   => $now,
					'type'    => 'NUMERIC',
					'compare' => '>=',
				),
			),
			array(
				'relation' => 'AND',
				array(
					'key'     => self::META_ENABLED,
					'value'   => '1',
					'compare' => '=',
				),
				array(
					'key'     => self::META_END_TS,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'     => self::META_START_TS,
					'value'   => $now,
					'type'    => 'NUMERIC',
					'compare' => '>=',
				),
			),
		);
	}

	/**
	 * Convert stored datetime format to datetime-local input value.
	 *
	 * @param string $value Datetime in "Y-m-d H:i" format.
	 * @return string
	 */
	private static function datetime_local_input_value( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}

		return str_replace( ' ', 'T', $value );
	}

	/**
	 * Normalize datetime-local input to "Y-m-d H:i" in site timezone.
	 *
	 * @param string $value Raw datetime input.
	 * @return string
	 */
	private static function normalize_local_datetime( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}

		$value = str_replace( 'T', ' ', $value );
		$dt    = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $value, wp_timezone() );

		if ( ! $dt || $dt->format( 'Y-m-d H:i' ) !== $value ) {
			return '';
		}

		return $dt->format( 'Y-m-d H:i' );
	}

	/**
	 * Convert local datetime string to unix timestamp.
	 *
	 * @param string $value Datetime in "Y-m-d H:i" format.
	 * @return int
	 */
	private static function local_datetime_to_timestamp( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return 0;
		}

		$dt = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i', $value, wp_timezone() );
		if ( ! $dt || $dt->format( 'Y-m-d H:i' ) !== $value ) {
			return 0;
		}

		return (int) $dt->getTimestamp();
	}

	/**
	 * Determine whether a time display switch is enabled for a post.
	 *
	 * If not set yet, defaults to enabled for backward compatibility.
	 *
	 * @param int    $post_id  Post id.
	 * @param string $meta_key Time visibility meta key.
	 * @return bool
	 */
	private static function is_time_visibility_enabled( $post_id, $meta_key ) {
		$value = (string) get_post_meta( (int) $post_id, $meta_key, true );
		if ( '' === $value ) {
			return true;
		}

		return '1' === $value;
	}

	/**
	 * Format timestamp for agenda display.
	 *
	 * @param int $timestamp Unix timestamp.
	 * @return string
	 */
	private static function format_datetime_label( $timestamp ) {
		$timestamp = (int) $timestamp;
		if ( $timestamp <= 0 ) {
			return '';
		}

		$has_time = '00:00' !== wp_date( 'H:i', $timestamp );
		$format   = $has_time ? 'j F Y \\à\\ H:i' : 'j F Y';

		return wp_date( $format, $timestamp );
	}

	/**
	 * Format timestamp as time label.
	 *
	 * @param int $timestamp Unix timestamp.
	 * @return string
	 */
	private static function format_time_label( $timestamp ) {
		$timestamp = (int) $timestamp;
		if ( $timestamp <= 0 ) {
			return '';
		}

		return wp_date( 'H:i', $timestamp );
	}

	/**
	 * Whether start/end should be displayed as a range in parts mode.
	 *
	 * @param int $start_ts Start timestamp.
	 * @param int $end_ts   End timestamp.
	 * @return bool
	 */
	private static function has_range_display( $start_ts, $end_ts ) {
		$start_ts = (int) $start_ts;
		$end_ts   = (int) $end_ts;

		if ( $start_ts <= 0 || $end_ts <= 0 ) {
			return false;
		}

		return wp_date( 'Ymd', $start_ts ) !== wp_date( 'Ymd', $end_ts );
	}

	/**
	 * Get month label on 3 letters (ASCII-friendly French style).
	 *
	 * @param int $timestamp Unix timestamp.
	 * @return string
	 */
	private static function get_short_month_label( $timestamp ) {
		$month_index = (int) wp_date( 'n', (int) $timestamp );

		$months = array(
			1  => 'Jan',
			2  => 'Fev',
			3  => 'Mar',
			4  => 'Avr',
			5  => 'Mai',
			6  => 'Jui',
			7  => 'Jul',
			8  => 'Aou',
			9  => 'Sep',
			10 => 'Oct',
			11 => 'Nov',
			12 => 'Dec',
		);

		return isset( $months[ $month_index ] ) ? $months[ $month_index ] : '';
	}

	/**
	 * Allow a minimal SVG subset in wp_kses post context.
	 *
	 * This is required for the event time shortcode icon when rendered through
	 * Elementor Pro dynamic tag "Shortcode", which uses wp_kses_post().
	 *
	 * @param array|string $allowed_html Allowed HTML tags/attributes.
	 * @param string       $context      KSES context.
	 * @return array|string
	 */
	public function filter_wp_kses_allowed_html( $allowed_html, $context ) {
		if ( 'post' !== $context || ! is_array( $allowed_html ) ) {
			return $allowed_html;
		}

		$svg_attrs = array(
			'xmlns'            => true,
			'width'            => true,
			'height'           => true,
			'viewbox'          => true,
			'fill'             => true,
			'stroke'           => true,
			'stroke-width'     => true,
			'stroke-linecap'   => true,
			'stroke-linejoin'  => true,
			'class'            => true,
			'aria-hidden'      => true,
			'focusable'        => true,
			'role'             => true,
		);

		$circle_attrs = array(
			'cx'           => true,
			'cy'           => true,
			'r'            => true,
			'fill'         => true,
			'stroke'       => true,
			'stroke-width' => true,
			'class'        => true,
		);

		$polyline_attrs = array(
			'points'          => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'class'           => true,
		);

		$path_attrs = array(
			'd'               => true,
			'fill'            => true,
			'stroke'          => true,
			'stroke-width'    => true,
			'stroke-linecap'  => true,
			'stroke-linejoin' => true,
			'class'           => true,
		);

		$allowed_html['svg']      = isset( $allowed_html['svg'] ) ? array_merge( $allowed_html['svg'], $svg_attrs ) : $svg_attrs;
		$allowed_html['circle']   = isset( $allowed_html['circle'] ) ? array_merge( $allowed_html['circle'], $circle_attrs ) : $circle_attrs;
		$allowed_html['polyline'] = isset( $allowed_html['polyline'] ) ? array_merge( $allowed_html['polyline'], $polyline_attrs ) : $polyline_attrs;
		$allowed_html['path']     = isset( $allowed_html['path'] ) ? array_merge( $allowed_html['path'], $path_attrs ) : $path_attrs;

		return $allowed_html;
	}
}
