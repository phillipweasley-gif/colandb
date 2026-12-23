<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEC_Shortcodes {

	// How many multi-day bars can stack in one calendar week before the
	// rest collapse into a "+N more" note — a real community calendar
	// can have far more simultaneous multi-day events than this view has
	// vertical room for (confirmed directly: a site with 9+ overlapping
	// multi-day events pushed every day cell below the fold, making the
	// calendar unusable).
	const MAX_BAR_LANES = 3;

	public static function calendar( $atts ) {
		$atts = shortcode_atts( array( 'month' => '', 'year' => '' ), $atts );
		$month = $atts['month'] ? absint( $atts['month'] ) : (int) date_i18n( 'n' );
		$year  = $atts['year'] ? absint( $atts['year'] ) : (int) date_i18n( 'Y' );

		// Country / state / city filter (1.49.0), read from the page URL
		// so a filtered calendar can be bookmarked or shared.
		$location = CEC_Locations::filter_from( $_GET ); // phpcs:ignore WordPress.Security.NonceVerification -- read-only view filter.

		ob_start();
		// data-phone-view (1.57.0): which view phones show, Week first.
		// Desktop ignores it and always shows the month.
		echo '<div class="cec-calendar-wrap" data-month="' . esc_attr( $month ) . '" data-year="' . esc_attr( $year ) . '" data-phone-view="week">';
		echo CEC_Feeds::subscribe_links_html(); // phpcs:ignore
		echo self::location_filter_html( $location ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
		echo CEC_Phone_Week::switch_html(); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
		echo '<div class="cec-cal-weekview" aria-live="polite" aria-atomic="true" data-week="' . esc_attr( CEC_Phone_Week::week_start( date_i18n( 'Y-m-d' ) ) ) . '">';
		echo CEC_Phone_Week::render( CEC_Phone_Week::week_start( date_i18n( 'Y-m-d' ) ), $location ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
		echo '</div>';
		// Month navigation replaces only this part, so the subscribe links
		// and the filter stay put (before 1.49.0 the arrows replaced the
		// whole wrapper and the subscribe links disappeared).
		echo '<div class="cec-cal-month" aria-live="polite" aria-atomic="true">';
		echo self::render_month_html( $month, $year, 0, $location ); // phpcs:ignore
		echo '</div></div>';
		return ob_get_clean();
	}

	/**
	 * The calendar's Country / State / City dropdowns. Choices are the
	 * places that have published events (CEC_Locations::options()); the
	 * full list rides along as JSON so frontend.js can narrow the State
	 * and City lists when a Country or State is picked.
	 */
	public static function location_filter_html( $location ) {
		$map = CEC_Locations::options();
		if ( ! $map ) {
			return '';
		}
		$regions = array();
		$cities  = array();
		foreach ( $map as $country => $by_region ) {
			if ( '' !== $location['country'] && $country !== $location['country'] ) {
				continue;
			}
			foreach ( $by_region as $region => $by_city ) {
				if ( '' !== $region ) {
					$regions[ $region ] = true;
				}
				if ( '' !== $location['region'] && $region !== $location['region'] ) {
					continue;
				}
				foreach ( $by_city as $city => $n ) {
					if ( '' !== $city ) {
						$cities[ $city ] = true;
					}
				}
			}
		}
		ksort( $regions );
		ksort( $cities );
		$select = static function ( $name, $label, $all, $choices, $current ) {
			$id   = 'cec-loc-' . $name . '-' . wp_unique_id();
			$html = '<label class="cec-loc-field" for="' . esc_attr( $id ) . '"><span class="cec-loc-label">' . esc_html( $label ) . '</span>';
			$html .= '<select id="' . esc_attr( $id ) . '" class="cec-loc-select" name="cec_' . esc_attr( $name ) . '" data-level="' . esc_attr( $name ) . '">';
			$html .= '<option value="">' . esc_html( $all ) . '</option>';
			$found = false;
			foreach ( $choices as $choice ) {
				$on     = 0 === strcasecmp( $choice, $current );
				$found  = $found || $on;
				$html  .= '<option value="' . esc_attr( $choice ) . '"' . selected( $on, true, false ) . '>' . esc_html( $choice ) . '</option>';
			}
			if ( '' !== $current && ! $found ) {
				// A place from a shared link that has no events now.
				$html .= '<option value="' . esc_attr( $current ) . '" selected>' . esc_html( $current ) . '</option>';
			}
			return $html . '</select></label>';
		};

		$out  = '<div class="cec-loc-filter" role="search" aria-label="' . esc_attr__( 'Filter the calendar by place', 'cec' ) . '">';
		$out .= $select( 'country', __( 'Country', 'cec' ), __( 'All countries', 'cec' ), array_keys( $map ), $location['country'] );
		$out .= $select( 'region', __( 'State / Province', 'cec' ), __( 'All states', 'cec' ), array_keys( $regions ), $location['region'] );
		$out .= $select( 'city', __( 'City', 'cec' ), __( 'All cities', 'cec' ), array_keys( $cities ), $location['city'] );
		$active = '' !== $location['country'] || '' !== $location['region'] || '' !== $location['city'];
		$out .= '<button type="button" class="cec-loc-clear"' . ( $active ? '' : ' hidden' ) . '>' . esc_html__( 'Show all places', 'cec' ) . '</button>';
		$out .= '<script type="application/json" class="cec-loc-data">' . wp_json_encode( $map ) . '</script>';
		$out .= '</div>';
		return $out;
	}

	/**
	 * The public month view: queries published events overlapping the
	 * month and hands them to CEC_Month_Grid, which owns all layout. Kept
	 * as the public entry point (shortcode, AJAX navigation, editor
	 * preview all call this) so nothing outside this class changed when
	 * the layout was split out in 1.26.0.
	 */
	public static function render_month_html( $month, $year, $preview_post_id = 0, $location = array() ) {
		$first_of_month = mktime( 0, 0, 0, $month, 1, $year );
		$items          = self::calendar_items(
			date( 'Y-m-01', $first_of_month ), // phpcs:ignore WordPress.DateTime.RestrictedFunctions
			date( 'Y-m-t', $first_of_month ), // phpcs:ignore WordPress.DateTime.RestrictedFunctions
			$preview_post_id,
			$location
		);
		return CEC_Month_Grid::render( $month, $year, $items );
	}

	/**
	 * Grid items (CEC_Month_Grid::item_from_event_data()) for every
	 * published event overlapping $first_date..$last_date (Y-m-d, whole
	 * days), filtered by place. Split out of render_month_html() in 1.57.0
	 * so the phone week view (CEC_Phone_Week) uses the exact same query.
	 */
	public static function calendar_items( $first_date, $last_date, $preview_post_id = 0, $location = array() ) {
		$location = wp_parse_args( $location, array( 'country' => '', 'region' => '', 'city' => '' ) );

		$range_start_val = $first_date . 'T00:00';
		$range_end_val   = $last_date . 'T23:59';

		// Catches events that overlap this month even when they don't start in it
		// (e.g. a multi-day event that started last month but runs into this one),
		// not just ones whose start falls inside the range.
		$query = new WP_Query(
			array(
				'post_type'      => 'cec_event',
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'meta_query'     => array(
					'relation' => 'AND',
					array(
						'key'     => '_cec_start',
						'value'   => $range_end_val,
						'compare' => '<=',
						'type'    => 'DATETIME',
					),
					array(
						'relation' => 'OR',
						array(
							'key'     => '_cec_end',
							'value'   => $range_start_val,
							'compare' => '>=',
							'type'    => 'DATETIME',
						),
						array(
							'relation' => 'AND',
							array(
								'key'     => '_cec_end',
								'compare' => 'NOT EXISTS',
							),
							array(
								'key'     => '_cec_start',
								'value'   => $range_start_val,
								'compare' => '>=',
								'type'    => 'DATETIME',
							),
						),
					),
				),
			)
		);

		// Editor preview support (Phase 1d: "a preview of ... the month
		// view" before publishing) — splices one specific not-yet-published
		// post into this month's real results, regardless of its own
		// status, so an editor reviewing a pending submission can see
		// exactly how it will sit alongside the real published events for
		// its month. Never exposed publicly: every caller of this method
		// that can pass $preview_post_id is itself already capability-gated
		// (see CEC_Meta_Boxes/CEC_Frontend_Dashboard), and the spliced-in
		// post's own data uses a WP preview link rather than its real
		// permalink, since the latter wouldn't resolve for anyone yet.
		$preview_posts = array();
		if ( $preview_post_id && ! wp_list_filter( $query->posts, array( 'ID' => $preview_post_id ) ) ) {
			$preview_post = get_post( $preview_post_id );
			if ( $preview_post && 'cec_event' === $preview_post->post_type ) {
				$preview_posts = array( $preview_post );
			}
		}
		$all_posts = array_merge( $query->posts, $preview_posts );

		$items = array();
		foreach ( $all_posts as $p ) {
			$data = CEC_Event_Helper::data( $p->ID );
			// The previewed post always shows, whatever the place filter.
			if ( $p->ID !== $preview_post_id && ! CEC_Locations::matches( $data, $location ) ) {
				continue;
			}
			if ( $p->ID === $preview_post_id ) {
				// A pending/draft post's real permalink wouldn't resolve
				// for anyone yet — WP's own preview link (capability- and
				// nonce-checked) is what actually works here.
				$data['permalink'] = get_preview_post_link( $preview_post_id );
			}
			$items[] = CEC_Month_Grid::item_from_event_data( $data, $preview_post_id && $data['id'] === $preview_post_id );
		}

		return $items;
	}

	public static function list_grid( $atts ) {
		$atts = shortcode_atts(
			array(
				'view'  => 'list',
				'count' => 12,
			),
			$atts
		);

		// Reading the filter/sort/view state from the URL's own query
		// params (when present) — not just the shortcode's own defaults —
		// is what makes a copied/bookmarked/shared link reproduce the same
		// result set, per the brief. Falls back to each control's existing
		// default the same way the AJAX handler already does, so a plain
		// URL with no params behaves exactly as before.
		$view         = isset( $_GET['cec_view'] ) && 'list' === $_GET['cec_view'] ? 'list' : ( isset( $_GET['cec_view'] ) ? 'grid' : $atts['view'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$event_type   = isset( $_GET['cec_event_type'] ) ? sanitize_title( wp_unslash( $_GET['cec_event_type'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$venue        = isset( $_GET['cec_venue'] ) ? sanitize_title( wp_unslash( $_GET['cec_venue'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$date_range   = isset( $_GET['cec_date_range'] ) ? sanitize_key( wp_unslash( $_GET['cec_date_range'] ) ) : 'all_upcoming'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		// 1.55.0: `week-YYYY-MM-DD` (see CEC_Week_Link) is a fixed seven days,
		// for links in weekly social posts.
		if ( ! in_array( $date_range, array( 'this_week', 'this_month', 'next_3_months', 'all_upcoming' ), true ) && ! CEC_Week_Link::is_week( $date_range ) ) {
			$date_range = 'all_upcoming';
		}
		$sort = isset( $_GET['cec_sort'] ) && 'date_desc' === $_GET['cec_sort'] ? 'date_desc' : 'date_asc'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$initial_filters = array(
			'cec_event_type' => $event_type,
			'cec_venue'      => $venue,
			'cec_date_range' => $date_range,
			'cec_sort'       => $sort,
		);

		$event_types  = get_terms( array( 'taxonomy' => 'cec_event_type', 'hide_empty' => true ) );
		$venues       = get_terms( array( 'taxonomy' => 'cec_venue', 'hide_empty' => true ) );

		ob_start();
		?>
		<div class="cec-events-wrap" data-view="<?php echo esc_attr( $view ); ?>" data-count="<?php echo esc_attr( $atts['count'] ); ?>" data-sort="<?php echo esc_attr( $sort ); ?>">
			<?php echo CEC_Feeds::subscribe_links_html(); // phpcs:ignore ?>
			<div class="cec-filters">
				<select class="cec-filter" data-filter="cec_event_type" aria-label="<?php esc_attr_e( 'Filter by event type', 'cec' ); ?>">
					<option value=""><?php esc_html_e( 'All Event Types', 'cec' ); ?></option>
					<?php foreach ( $event_types as $t ) : ?>
						<option value="<?php echo esc_attr( $t->slug ); ?>" <?php selected( $event_type, $t->slug ); ?>><?php echo esc_html( $t->name ); ?></option>
					<?php endforeach; ?>
				</select>
				<select class="cec-filter" data-filter="cec_venue" aria-label="<?php esc_attr_e( 'Filter by venue', 'cec' ); ?>">
					<option value=""><?php esc_html_e( 'All Venues', 'cec' ); ?></option>
					<?php foreach ( $venues as $t ) : ?>
						<option value="<?php echo esc_attr( $t->slug ); ?>" <?php selected( $venue, $t->slug ); ?>><?php echo esc_html( $t->name ); ?></option>
					<?php endforeach; ?>
				</select>
				<select class="cec-filter" data-filter="cec_date_range" aria-label="<?php esc_attr_e( 'Filter by date range', 'cec' ); ?>">
					<?php if ( CEC_Week_Link::is_week( $date_range ) ) : ?>
						<option value="<?php echo esc_attr( $date_range ); ?>" selected="selected"><?php echo esc_html( CEC_Week_Link::label( $date_range ) ); ?></option>
					<?php endif; ?>
					<option value="this_week" <?php selected( $date_range, 'this_week' ); ?>><?php esc_html_e( 'This Week', 'cec' ); ?></option>
					<option value="this_month" <?php selected( $date_range, 'this_month' ); ?>><?php esc_html_e( 'This Month', 'cec' ); ?></option>
					<option value="next_3_months" <?php selected( $date_range, 'next_3_months' ); ?>><?php esc_html_e( 'Next 3 Months', 'cec' ); ?></option>
					<option value="all_upcoming" <?php selected( $date_range, 'all_upcoming' ); ?>><?php esc_html_e( 'All Upcoming', 'cec' ); ?></option>
				</select>
				<button type="button" class="cec-filter-submit"><?php esc_html_e( 'Filter', 'cec' ); ?></button>
				<button type="button" class="cec-sort-toggle" data-sort="<?php echo esc_attr( $sort ); ?>" aria-label="<?php esc_attr_e( 'Toggle sort order', 'cec' ); ?>">
					<span class="cec-sort-toggle-icon"><?php echo 'date_desc' === $sort ? '&darr;' : '&uarr;'; ?></span> <span class="cec-sort-toggle-label"><?php echo 'date_desc' === $sort ? esc_html__( 'Latest First', 'cec' ) : esc_html__( 'Soonest First', 'cec' ); ?></span>
				</button>
				<div class="cec-view-toggle">
					<button type="button" class="cec-view-btn<?php echo 'grid' === $view ? ' active' : ''; ?>" data-view="grid" aria-pressed="<?php echo 'grid' === $view ? 'true' : 'false'; ?>"><?php esc_html_e( 'Grid', 'cec' ); ?></button>
					<button type="button" class="cec-view-btn<?php echo 'list' === $view ? ' active' : ''; ?>" data-view="list" aria-pressed="<?php echo 'list' === $view ? 'true' : 'false'; ?>"><?php esc_html_e( 'List', 'cec' ); ?></button>
				</div>
			</div>
			<div class="cec-events-results" aria-live="polite" aria-atomic="true">
				<?php echo self::render_events_html( $initial_filters, $view, (int) $atts['count'] ); // phpcs:ignore ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	public static function render_events_html( $filters, $view, $count = 12, $paged = 1 ) {
		$now_val = date( 'Y-m-d\TH:i', current_time( 'timestamp' ) ); // phpcs:ignore WordPress.DateTime.CurrentTimeTimestamp

		$args = array(
			'post_type'      => 'cec_event',
			'post_status'    => 'publish',
			'posts_per_page' => $count,
			'paged'          => $paged,
			'meta_key'       => '_cec_start',
			'orderby'        => 'meta_value',
			'order'          => 'ASC',
			'meta_query'     => array(
				// "Past" is end-date-aware (falls back to start when there's
				// no end), per the brief — not the cruder "started within the
				// last day" approximation this used before. An event with no
				// end is "not past" as long as it hasn't started yet.
				array(
					'relation' => 'OR',
					array(
						'key'     => '_cec_end',
						'value'   => $now_val,
						'compare' => '>=',
					),
					array(
						'relation' => 'AND',
						array(
							'key'     => '_cec_end',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => '_cec_start',
							'value'   => $now_val,
							'compare' => '>=',
						),
					),
				),
			),
			'tax_query'      => array( 'relation' => 'AND' ),
		);

		if ( ! empty( $filters['cec_sort'] ) && 'date_desc' === $filters['cec_sort'] ) {
			$args['order'] = 'DESC';
			unset( $args['meta_query'][0] );
		}

		// The quick-filter bar only ever offers a small set of date-range
		// presets (not an open picker) — "All Upcoming" is the one that
		// matches today's existing unbounded behavior, so it adds no
		// upper-bound clause at all.
		if ( ! empty( $filters['cec_date_range'] ) && CEC_Week_Link::is_week( $filters['cec_date_range'] ) ) {
			// 1.55.0: a fixed week from a shared link (the "not past" clause
			// above still applies, so ended events stay hidden).
			$args['meta_query'] = array_merge( $args['meta_query'], CEC_Week_Link::meta_clauses( $filters['cec_date_range'] ) );
		} elseif ( ! empty( $filters['cec_date_range'] ) ) {
			$range_end = CEC_Event_Helper::date_range_preset_end( $filters['cec_date_range'] );
			if ( $range_end ) {
				$args['meta_query'][] = array(
					'key'     => '_cec_start',
					'value'   => date( 'Y-m-d\TH:i', $range_end ),
					'compare' => '<=',
				);
			}
		}

		foreach ( array( 'cec_event_type', 'cec_partner_org', 'cec_venue' ) as $tax ) {
			if ( ! empty( $filters[ $tax ] ) ) {
				$args['tax_query'][] = array(
					'taxonomy' => $tax,
					'field'    => 'slug',
					'terms'    => sanitize_title( $filters[ $tax ] ),
				);
			}
		}

		// 1.39.0: a group's page also lists events passed in by ID (the ones
		// its titleholder is going to), merged with its own, still upcoming only.
		if ( ! empty( $filters['cec_or_ids'] ) ) {
			$own              = get_posts( array_merge( $args, array( 'fields' => 'ids', 'posts_per_page' => -1, 'paged' => 1 ) ) );
			$args['tax_query'] = array();
			$args['post__in']  = array_values( array_unique( array_merge( array_map( 'intval', $own ), array_map( 'intval', $filters['cec_or_ids'] ) ) ) );
		}

		$query = new WP_Query( $args );

		if ( ! $query->have_posts() ) {
			return '<p class="cec-no-events">' . esc_html__( 'No upcoming events found.', 'cec' ) . '</p>';
		}

		ob_start();
		echo '<div class="cec-events-list cec-view-' . esc_attr( $view ) . '">';
		if ( 'list' === $view ) {
			self::render_month_grouped_rows( $query->posts );
		} else {
			foreach ( $query->posts as $p ) {
				$data = CEC_Event_Helper::data( $p->ID );
				include CEC_DIR . 'templates/parts/event-card.php';
			}
		}
		echo '</div>';
		return ob_get_clean();
	}

	/**
	 * List view groups events under a "October 2026"-style heading per the
	 * Upcoming list's own default sort (start date) — grouping follows
	 * whatever order the query already returned rather than re-sorting, so
	 * it still makes sense with the sort toggle flipped to Latest First.
	 */
	private static function render_month_grouped_rows( $posts ) {
		$current_group = null;
		foreach ( $posts as $p ) {
			$data  = CEC_Event_Helper::data( $p->ID );
			$group = $data['start_ts'] ? date_i18n( 'F Y', $data['start_ts'] ) : '';
			if ( $group !== $current_group ) {
				echo '<h2 class="cec-month-heading">' . esc_html( $group ) . '</h2>';
				$current_group = $group;
			}
			include CEC_DIR . 'templates/parts/event-row.php';
		}
	}

	public static function upcoming( $atts ) {
		$atts = shortcode_atts(
			array(
				'count'  => CEC_Admin_Settings::get( 'upcoming_count' ),
				// 1.53.0: only events in this US state / province (blank = everywhere).
				'region' => CEC_Admin_Settings::get( 'upcoming_region' ),
			),
			$atts
		);
		$count  = max( 1, (int) $atts['count'] );
		$region = CEC_Locations::region( (string) $atts['region'] );
		if ( '' === $region && '' !== trim( (string) $atts['region'] ) ) {
			$region = trim( (string) $atts['region'] );
		}

		$query = new WP_Query(
			array(
				'post_type'      => 'cec_event',
				'post_status'    => 'publish',
				// With a place filter, look further ahead so the strip still
				// fills up with events from that place.
				'posts_per_page' => '' === $region ? $count : 200,
				'meta_key'       => '_cec_start',
				'orderby'        => 'meta_value',
				'order'          => 'ASC',
				'meta_query'     => array(
					array(
						'key'     => '_cec_start',
						'value'   => date( 'Y-m-d\TH:i', current_time( 'timestamp' ) ),
						'compare' => '>=',
					),
				),
			)
		);

		$cards = array();
		foreach ( $query->posts as $p ) {
			$data = CEC_Event_Helper::data( $p->ID );
			if ( '' !== $region ) {
				// Online events and events whose place can't be read are left out.
				$loc = CEC_Locations::for_event( $data );
				if ( 0 !== strcasecmp( $region, $loc['region'] ) ) {
					continue;
				}
			}
			$cards[] = $data;
			if ( count( $cards ) >= $count ) {
				break;
			}
		}

		if ( ! $cards ) {
			return '<p class="cec-no-events">' . esc_html__( 'No upcoming events.', 'cec' ) . '</p>';
		}

		ob_start();
		?>
		<div class="cec-upcoming-wrap">
			<button type="button" class="cec-scroll-btn cec-scroll-left" aria-label="<?php esc_attr_e( 'Scroll left', 'cec' ); ?>">&larr;</button>
			<div class="cec-upcoming-scroll">
				<?php foreach ( $cards as $data ) : ?>
					<a class="cec-upcoming-card" href="<?php echo esc_url( $data['permalink'] ); ?>">
						<?php if ( $data['thumb_card'] ) : ?>
							<img src="<?php echo esc_url( $data['thumb_card'] ); ?>" alt="<?php echo esc_attr( $data['photo_alt'] ? $data['photo_alt'] : $data['title'] ); ?>" />
						<?php endif; ?>
						<?php $badge = CEC_Event_Helper::admission_badge( $data ); ?>
						<div class="cec-upcoming-body">
							<span class="cec-upcoming-date"><?php echo esc_html( $data['date_range_display'] ); ?></span>
							<span class="cec-upcoming-title"><?php echo esc_html( $data['title'] ); ?></span>
							<span class="cec-badge <?php echo esc_attr( $badge['class'] ); ?>"><?php echo esc_html( $badge['label'] ); ?></span>
						</div>
					</a>
				<?php endforeach; ?>
			</div>
			<button type="button" class="cec-scroll-btn cec-scroll-right" aria-label="<?php esc_attr_e( 'Scroll right', 'cec' ); ?>">&rarr;</button>
		</div>
		<?php
		return ob_get_clean();
	}
}
