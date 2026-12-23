<?php
/**
 * Repeating calendar entries (1.61.0): turns one .ics VEVENT with an RRULE
 * into its dates inside a window, so the calendar feed reader can bring in
 * a group's weekly or monthly nights (QUICK's Thursdays, for example).
 *
 * Covers what public calendars actually use: FREQ DAILY / WEEKLY / MONTHLY
 * / YEARLY, INTERVAL, COUNT, UNTIL, BYDAY (with ordinals like 2SU or -1FR
 * for monthly and yearly rules), BYMONTHDAY and BYMONTH, plus EXDATE
 * (dates the host cancelled). Dates are stepped in the event's own time
 * zone, so a 7 pm night stays 7 pm across daylight-saving changes. Rules
 * it can't read (BYSETPOS, BYWEEKNO, HOURLY…) return nothing and say why.
 *
 * @package CommunityEventsCalendar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CEC_Ics_Rrule {

	/** Never more than this many dates from one entry in one window. */
	const MAX_DATES = 60;

	/** Guard against endless loops on odd rules. */
	const MAX_STEPS = 3000;

	const DAYS = array( 'SU' => 0, 'MO' => 1, 'TU' => 2, 'WE' => 3, 'TH' => 4, 'FR' => 5, 'SA' => 6 );

	/**
	 * @param array    $ev   One event from CEC_Ics_Import::parse_events() with a non-empty 'rrule'.
	 * @param DateTime $from Window start (site time).
	 * @param DateTime $to   Window end (site time).
	 * @return array|WP_Error Copies of $ev, one per date in the window, start/end moved.
	 */
	public static function occurrences( array $ev, DateTime $from, DateTime $to ) {
		$rule = self::parse_rule( isset( $ev['rrule'] ) ? $ev['rrule'] : '' );
		if ( is_wp_error( $rule ) ) {
			return $rule;
		}

		$site_tz = wp_timezone();
		$tz      = $site_tz;
		if ( ! empty( $ev['timezone'] ) ) {
			try {
				$tz = new DateTimeZone( $ev['timezone'] );
			} catch ( Exception $e ) {
				$tz = $site_tz;
			}
		}
		$base = clone $ev['start'];
		$base->setTimezone( $tz );
		$length = $ev['end'] ? $ev['end']->getTimestamp() - $ev['start']->getTimestamp() : 0;
		$time   = array( (int) $base->format( 'G' ), (int) $base->format( 'i' ) );

		$skip = array();
		foreach ( isset( $ev['exdates'] ) ? (array) $ev['exdates'] : array() as $x ) {
			$skip[ $ev['all_day'] ? substr( $x, 0, 10 ) : $x ] = true;
		}

		$out   = array();
		$count = 0;
		for ( $step = 0; $step < self::MAX_STEPS; $step++ ) {
			$dates = self::period_dates( $rule, $base, $step );
			if ( null === $dates ) {
				break;
			}
			foreach ( $dates as $d ) {
				$d->setTime( $time[0], $time[1] );
				if ( $d < $base ) {
					continue;
				}
				if ( $rule['until'] && $d->getTimestamp() > $rule['until'] ) {
					return $out;
				}
				$count++;
				if ( $rule['count'] && $count > $rule['count'] ) {
					return $out;
				}
				$start = clone $d;
				$start->setTimezone( $site_tz );
				if ( $start > $to ) {
					return $out;
				}
				$key = $start->format( $ev['all_day'] ? 'Y-m-d' : 'Y-m-d\TH:i' );
				if ( $start < $from || isset( $skip[ $key ] ) ) {
					continue;
				}
				$one          = $ev;
				$one['start'] = $start;
				$one['end']   = ( clone $start )->modify( '+' . $length . ' seconds' );
				$one['repeats'] = true;
				$out[]        = $one;
				if ( count( $out ) >= self::MAX_DATES ) {
					return $out;
				}
			}
		}
		return $out;
	}

	/** @return array|WP_Error */
	public static function parse_rule( $raw ) {
		$parts = array();
		foreach ( explode( ';', strtoupper( trim( (string) $raw ) ) ) as $p ) {
			$eq = strpos( $p, '=' );
			if ( false !== $eq ) {
				$parts[ substr( $p, 0, $eq ) ] = substr( $p, $eq + 1 );
			}
		}
		$freq = isset( $parts['FREQ'] ) ? $parts['FREQ'] : '';
		if ( ! in_array( $freq, array( 'DAILY', 'WEEKLY', 'MONTHLY', 'YEARLY' ), true ) ) {
			/* translators: %s: the repeat rule */
			return new WP_Error( 'cec_rrule', sprintf( __( 'Repeat rule "%s" is not one this calendar can read.', 'cec' ), $raw ) );
		}
		foreach ( array( 'BYSETPOS', 'BYWEEKNO', 'BYYEARDAY', 'BYHOUR', 'BYMINUTE', 'BYSECOND' ) as $hard ) {
			if ( isset( $parts[ $hard ] ) ) {
				/* translators: %s: the repeat rule */
				return new WP_Error( 'cec_rrule', sprintf( __( 'Repeat rule "%s" is not one this calendar can read.', 'cec' ), $raw ) );
			}
		}
		$rule = array(
			'freq'     => $freq,
			'interval' => max( 1, isset( $parts['INTERVAL'] ) ? (int) $parts['INTERVAL'] : 1 ),
			'count'    => isset( $parts['COUNT'] ) ? max( 0, (int) $parts['COUNT'] ) : 0,
			'until'    => 0,
			'byday'    => array(),
			'bymonthday' => array(),
			'bymonth'  => array(),
		);
		if ( ! empty( $parts['UNTIL'] ) && preg_match( '/^(\d{4})(\d{2})(\d{2})(?:T(\d{2})(\d{2})(\d{2})(Z)?)?$/', $parts['UNTIL'], $m ) ) {
			$has_time = isset( $m[4] ) && '' !== $m[4];
			$zone     = ( $has_time && ! empty( $m[7] ) ) ? new DateTimeZone( 'UTC' ) : wp_timezone();
			$u        = new DateTime( $m[1] . '-' . $m[2] . '-' . $m[3] . ( $has_time ? " $m[4]:$m[5]:$m[6]" : ' 23:59:59' ), $zone );
			$rule['until'] = $u->getTimestamp();
		}
		if ( ! empty( $parts['BYDAY'] ) ) {
			foreach ( explode( ',', $parts['BYDAY'] ) as $b ) {
				if ( preg_match( '/^([+-]?\d{1,2})?(SU|MO|TU|WE|TH|FR|SA)$/', trim( $b ), $m ) ) {
					$rule['byday'][] = array( 'n' => '' !== $m[1] ? (int) $m[1] : 0, 'day' => self::DAYS[ $m[2] ] );
				}
			}
		}
		if ( ! empty( $parts['BYMONTHDAY'] ) ) {
			$rule['bymonthday'] = array_filter( array_map( 'intval', explode( ',', $parts['BYMONTHDAY'] ) ) );
		}
		if ( ! empty( $parts['BYMONTH'] ) ) {
			$rule['bymonth'] = array_filter( array_map( 'intval', explode( ',', $parts['BYMONTH'] ) ) );
		}
		return $rule;
	}

	/**
	 * The candidate dates of the n-th period (day, week, month or year)
	 * from the first one, sorted. null = past any sensible range.
	 *
	 * @return DateTime[]|null
	 */
	private static function period_dates( $rule, DateTime $base, $n ) {
		$k  = $n * $rule['interval'];
		$tz = $base->getTimezone();
		switch ( $rule['freq'] ) {
			case 'DAILY':
				$d = ( clone $base )->modify( "+$k days" );
				if ( $rule['bymonth'] && ! in_array( (int) $d->format( 'n' ), $rule['bymonth'], true ) ) {
					return array();
				}
				return array( $d );

			case 'WEEKLY':
				// Weeks start on Monday (RFC 5545 default WKST).
				$monday = ( clone $base )->modify( '-' . ( ( (int) $base->format( 'w' ) + 6 ) % 7 ) . ' days' )->modify( "+$k weeks" );
				$days   = $rule['byday'] ? wp_list_pluck( $rule['byday'], 'day' ) : array( (int) $base->format( 'w' ) );
				$out    = array();
				foreach ( array_unique( $days ) as $wd ) {
					$out[] = ( clone $monday )->modify( '+' . ( ( $wd + 6 ) % 7 ) . ' days' );
				}
				usort( $out, array( __CLASS__, 'cmp' ) );
				return $out;

			case 'MONTHLY':
				$first = new DateTime( $base->format( 'Y-m-01' ), $tz );
				$first->modify( "+$k months" );
				if ( $rule['bymonth'] && ! in_array( (int) $first->format( 'n' ), $rule['bymonth'], true ) ) {
					return array();
				}
				return self::month_dates( $rule, $first, (int) $base->format( 'j' ) );

			case 'YEARLY':
				$year   = (int) $base->format( 'Y' ) + $k;
				if ( $year > 2200 ) {
					return null;
				}
				$months = $rule['bymonth'] ? $rule['bymonth'] : array( (int) $base->format( 'n' ) );
				sort( $months );
				$out = array();
				foreach ( $months as $mo ) {
					$first = new DateTime( sprintf( '%04d-%02d-01', $year, $mo ), $tz );
					$out   = array_merge( $out, self::month_dates( $rule, $first, (int) $base->format( 'j' ) ) );
				}
				return $out;
		}
		return null;
	}

	/** Dates in the month starting at $first that the rule picks. */
	private static function month_dates( $rule, DateTime $first, $base_day ) {
		$last_day = (int) $first->format( 't' );
		$days     = array();
		if ( $rule['byday'] ) {
			foreach ( $rule['byday'] as $b ) {
				$matches = array();
				for ( $d = 1; $d <= $last_day; $d++ ) {
					$c = ( clone $first )->modify( '+' . ( $d - 1 ) . ' days' );
					if ( (int) $c->format( 'w' ) === $b['day'] ) {
						$matches[] = $d;
					}
				}
				if ( 0 === $b['n'] ) {
					$days = array_merge( $days, $matches );
				} elseif ( $b['n'] > 0 && isset( $matches[ $b['n'] - 1 ] ) ) {
					$days[] = $matches[ $b['n'] - 1 ];
				} elseif ( $b['n'] < 0 && isset( $matches[ count( $matches ) + $b['n'] ] ) ) {
					$days[] = $matches[ count( $matches ) + $b['n'] ];
				}
			}
			if ( $rule['bymonthday'] ) {
				$keep = array();
				foreach ( $rule['bymonthday'] as $md ) {
					$keep[] = $md > 0 ? $md : $last_day + $md + 1;
				}
				$days = array_intersect( $days, $keep );
			}
		} elseif ( $rule['bymonthday'] ) {
			foreach ( $rule['bymonthday'] as $md ) {
				$days[] = $md > 0 ? $md : $last_day + $md + 1;
			}
		} else {
			$days[] = $base_day;
		}
		$out = array();
		foreach ( array_unique( $days ) as $d ) {
			if ( $d >= 1 && $d <= $last_day ) {
				$out[] = ( clone $first )->modify( '+' . ( $d - 1 ) . ' days' );
			}
		}
		usort( $out, array( __CLASS__, 'cmp' ) );
		return $out;
	}

	public static function cmp( $a, $b ) {
		return $a <=> $b;
	}
}
