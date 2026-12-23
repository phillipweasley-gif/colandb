<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Phone week view (1.57.0).
 *
 * Owner, 2026-12-22: "is there a way to show a weekly view on mobile by
 * default then the option to switch to monthly? This could be hard to
 * engage with on a mobile device for accessibility." The phone month grid
 * is dots and thin bars; this view lists one week day by day, with every
 * event as a readable card, and it is what phones see first.
 *
 * Shown below 700px only (frontend.css). Desktop never shows it. The
 * Week / Month switch above it is CEC_Phone_Week::switch_html(); the
 * choice is kept in the visitor's own browser (phone-week.js).
 *
 * Each event is listed once in a week: on the day it starts, or on the
 * week's first day ("day 2 of 3") if it started earlier, so a long
 * weekend doesn't repeat on every row.
 */
class CEC_Phone_Week {

	/**
	 * The first day (Y-m-d) of the week holding $date, by the Events →
	 * Settings "First Day of Week" choice, as the month grid uses.
	 */
	public static function week_start( $date ) {
		$ts    = strtotime( $date . ' 12:00:00' );
		$first = (int) CEC_Admin_Settings::get( 'first_weekday' );
		$back  = ( (int) date( 'w', $ts ) - $first + 7 ) % 7; // phpcs:ignore WordPress.DateTime.RestrictedFunctions
		return date( 'Y-m-d', strtotime( '-' . $back . ' days', $ts ) ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions
	}

	/**
	 * A Y-m-d from a request, or '' when it isn't a real date.
	 */
	public static function clean_date( $raw ) {
		$raw = is_string( $raw ) ? trim( $raw ) : '';
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $raw, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return '';
		}
		return $raw;
	}

	/**
	 * The Week / Month buttons. Week is pressed on first load; the
	 * calendar wrapper's data-phone-view says which view shows.
	 */
	public static function switch_html() {
		$out  = '<div class="cec-cal-viewswitch" role="group" aria-label="' . esc_attr__( 'Calendar view', 'cec' ) . '">';
		$out .= '<button type="button" class="cec-cal-viewbtn" data-view="week" aria-pressed="true">' . esc_html__( 'Week', 'cec' ) . '</button>';
		$out .= '<button type="button" class="cec-cal-viewbtn" data-view="month" aria-pressed="false">' . esc_html__( 'Month', 'cec' ) . '</button>';
		$out .= '</div>';
		return $out;
	}

	/**
	 * The whole week view for the week starting $start (Y-m-d).
	 */
	public static function render( $start, $location = array() ) {
		$start_ts = strtotime( $start . ' 12:00:00' );
		$dates    = array();
		for ( $i = 0; $i < 7; $i++ ) {
			$dates[] = date( 'Y-m-d', strtotime( '+' . $i . ' days', $start_ts ) ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions
		}
		$last  = $dates[6];
		$today = date_i18n( 'Y-m-d' );
		$this_week = self::week_start( $today );
		$prev  = date( 'Y-m-d', strtotime( '-7 days', $start_ts ) ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions
		$next  = date( 'Y-m-d', strtotime( '+7 days', $start_ts ) ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions

		$items = CEC_Shortcodes::calendar_items( $start, $last, 0, $location );
		usort(
			$items,
			static function ( $a, $b ) {
				return $a['start_ts'] <=> $b['start_ts'];
			}
		);

		// Day => entries. An event goes on the day it starts, or on the
		// week's first day if it started before the week.
		$by_day = array_fill_keys( $dates, array() );
		$total  = 0;
		foreach ( $items as $item ) {
			if ( ! $item['start_ts'] ) {
				continue;
			}
			$own_start = date_i18n( 'Y-m-d', $item['start_ts'] );
			$show_on   = $own_start < $start ? $start : $own_start;
			if ( ! isset( $by_day[ $show_on ] ) ) {
				continue;
			}
			$by_day[ $show_on ][] = CEC_Month_Grid::day_entry( $item, $own_start );
			$total++;
		}

		ob_start();
		?>
		<div class="cec-cal-wheader">
			<button type="button" class="cec-cal-wnav" data-week="<?php echo esc_attr( $prev ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: a week, e.g. "Dec 13 – 19" */ __( 'Previous week, %s', 'cec' ), self::range_label( $prev ) ) ); ?>"><?php echo self::arrow_svg( 'left' ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup. ?></button>
			<h3 class="cec-cal-wtitle"><?php echo esc_html( self::range_label( $start ) ); ?></h3>
			<button type="button" class="cec-cal-wnav" data-week="<?php echo esc_attr( $next ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: a week, e.g. "Dec 27 – Jan 2" */ __( 'Next week, %s', 'cec' ), self::range_label( $next ) ) ); ?>"><?php echo self::arrow_svg( 'right' ); // phpcs:ignore WordPress.Security.EscapeOutput -- fixed markup. ?></button>
			<button type="button" class="cec-cal-wtoday" data-week="<?php echo esc_attr( $this_week ); ?>"<?php echo $this_week === $start ? ' hidden' : ''; ?>><?php esc_html_e( 'This week', 'cec' ); ?></button>
		</div>
		<p class="cec-cal-wcount">
			<?php
			echo esc_html(
				$total
					? sprintf( /* translators: %d: number of events */ _n( '%d event this week', '%d events this week', $total, 'cec' ), $total )
					: __( 'No events this week. Use the arrows for other weeks, or switch to Month.', 'cec' )
			);
			?>
		</p>
		<ol class="cec-cal-wdays">
			<?php
			foreach ( $dates as $date ) :
				$entries = $by_day[ $date ];
				$class   = 'cec-cal-wday';
				$class  .= $entries ? '' : ' cec-cal-wday-empty';
				$class  .= $date === $today ? ' cec-cal-wday-today' : '';
				$class  .= $date < $today ? ' cec-cal-wday-past' : '';
				?>
				<li class="<?php echo esc_attr( $class ); ?>" data-date="<?php echo esc_attr( $date ); ?>">
					<h4 class="cec-cal-wday-heading">
						<span class="cec-cal-wday-name"><?php echo esc_html( date_i18n( 'l', strtotime( $date ) ) ); ?></span>
						<span class="cec-cal-wday-date"><?php echo esc_html( date_i18n( 'M j', strtotime( $date ) ) ); ?></span>
						<?php if ( $date === $today ) : ?>
							<span class="cec-cal-wday-tag"><?php esc_html_e( 'Today', 'cec' ); ?></span>
						<?php endif; ?>
					</h4>
					<?php if ( ! $entries ) : ?>
						<p class="cec-cal-wday-none"><?php esc_html_e( 'No events', 'cec' ); ?></p>
					<?php else : ?>
						<?php
						foreach ( $entries as $entry ) {
							echo CEC_Month_Grid::render_phone_card( $entry, $date ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
						}
						?>
					<?php endif; ?>
				</li>
			<?php endforeach; ?>
		</ol>
		<?php
		return ob_get_clean();
	}

	/**
	 * "Dec 20 – 26", "Dec 27 – Jan 2", or with years when the week
	 * isn't in the current year ("Dec 27, 2026 – Jan 2, 2027").
	 */
	public static function range_label( $start ) {
		$a  = strtotime( $start . ' 12:00:00' );
		$b  = strtotime( '+6 days', $a );
		$yr = (int) date_i18n( 'Y' );
		if ( (int) date( 'Y', $a ) !== $yr || (int) date( 'Y', $b ) !== $yr ) { // phpcs:ignore WordPress.DateTime.RestrictedFunctions
			return date_i18n( 'M j, Y', $a ) . ' – ' . date_i18n( 'M j, Y', $b );
		}
		if ( date( 'n', $a ) === date( 'n', $b ) ) { // phpcs:ignore WordPress.DateTime.RestrictedFunctions
			return date_i18n( 'M j', $a ) . ' – ' . date_i18n( 'j', $b );
		}
		return date_i18n( 'M j', $a ) . ' – ' . date_i18n( 'M j', $b );
	}

	/**
	 * A drawn arrow, so it sits in the middle of its round button
	 * whatever font the theme uses (a text arrow sat off-center).
	 */
	public static function arrow_svg( $dir ) {
		$path = 'left' === $dir ? 'M19 12H5M11 6l-6 6 6 6' : 'M5 12h14M13 6l6 6-6 6';
		return '<svg class="cec-cal-arrow" viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path d="' . $path . '" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	}
}
