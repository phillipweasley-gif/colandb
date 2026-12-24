<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Search and answer-engine data for the bar guide (1.62.0). Owner,
 * 2026-12-23: "make sure this page and its listings are optimized for AEO
 * & SEO".
 *
 * schema.org JSON-LD built from the guide's own fields:
 * - business(): one place as BarOrPub / NightClub / Restaurant / Store /
 *   LocalBusiness with name, venue page URL, address, map, photos, the
 *   bar's own links (sameAs), its description and its next events.
 * - item_list(): the guide (or one city's list) as an ItemList of those.
 *
 * No ratings or reviews: Google's reviews may not be stored or re-published
 * as COL&B's data, and reviews about a business on a page it doesn't own
 * are only eligible as third-party reviews, so they are left out on purpose.
 */
class CEC_Guide_Schema {

	const TYPES = array(
		'bar'        => 'BarOrPub',
		'club'       => 'NightClub',
		'restaurant' => 'Restaurant',
		'store'      => 'Store',
		'community'  => 'LocalBusiness',
		'other'      => 'LocalBusiness',
	);

	/** Two-letter state code for "Ohio" / "OH", else the text as saved. */
	private static function region_code( $region ) {
		$region = trim( (string) $region );
		$name   = CEC_Locations::region( $region );
		$code   = '' !== $name ? array_search( $name, CEC_Locations::US_STATES, true ) : false;
		return false !== $code && is_string( $code ) ? $code : $region;
	}

	/**
	 * @param array $v      CEC_Venue_Guide::venue() row.
	 * @param array $events CEC_Venue_Guide::upcoming() rows (optional).
	 */
	public static function business( $v, $events = array() ) {
		$type = isset( self::TYPES[ $v['kind'] ] ) ? self::TYPES[ $v['kind'] ] : 'LocalBusiness';
		$url  = $v['link'] ? $v['link'] : '';
		$out  = array(
			'@type' => $type,
			'name'  => $v['name'],
		);
		if ( $url ) {
			$out['@id'] = $url . '#place';
			$out['url'] = $url;
		}
		if ( '' !== $v['summary'] ) {
			$out['description'] = $v['summary'];
		}
		$addr = array_filter(
			array(
				'@type'           => 'PostalAddress',
				'streetAddress'   => $v['address'],
				'addressLocality' => $v['city'],
				'addressRegion'   => self::region_code( $v['region'] ),
				'addressCountry'  => '' !== $v['country'] ? ( 'united states' === strtolower( $v['country'] ) ? 'US' : $v['country'] ) : 'US',
			)
		);
		if ( count( $addr ) > 2 ) {
			$out['address'] = $addr;
		}
		if ( '' !== $v['map_url'] ) {
			$out['hasMap'] = $v['map_url'];
		}
		$images = array();
		foreach ( CEC_Venue_Photos::WHICH as $w ) {
			$u = CEC_Venue_Photos::url( $v['id'], $w, 'large' );
			if ( $u ) {
				$images[] = $u;
			}
		}
		if ( $images ) {
			$out['image'] = $images;
		}
		$same = array_values( array_filter( $v['links'] ) );
		if ( $same ) {
			$out['sameAs'] = $same;
		}
		// Each upcoming event as full Event data (1.67.1). Google reads every
		// nested Event as its own rich-result item, and the old name/url/start
		// stubs were flagged as invalid ("Missing field location") on the city
		// pages and the bar guide. Same data as the event's own page.
		$ev = array();
		foreach ( $events as $e ) {
			if ( ! CEC_Event_Helper::local_datetime( $e['start_raw'], $e['timezone'] ) ) {
				continue;
			}
			$item = CEC_Event_Helper::event_schema( $e );
			unset( $item['@context'] );
			$ev[] = $item;
		}
		if ( $ev ) {
			$out['event'] = $ev;
		}
		return $out;
	}

	/**
	 * @param array[] $venues CEC_Venue_Guide::listed() rows, in page order.
	 * @param string  $name   List name.
	 * @param array   $events venue id => upcoming() rows.
	 */
	public static function item_list( $venues, $name, $events = array() ) {
		$items = array();
		$pos   = 0;
		foreach ( $venues as $v ) {
			$items[] = array(
				'@type'    => 'ListItem',
				'position' => ++$pos,
				'item'     => self::business( $v, $events[ $v['id'] ] ?? array() ),
			);
		}
		return array(
			'@context'        => 'https://schema.org',
			'@type'           => 'ItemList',
			'name'            => $name,
			'numberOfItems'   => count( $items ),
			'itemListElement' => $items,
		);
	}

	/** A <script type="application/ld+json"> tag, safe inside the page. */
	public static function tag( $data ) {
		return '<script type="application/ld+json">' . wp_json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>';
	}
}
