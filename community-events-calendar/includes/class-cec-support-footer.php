<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Need support?" box at the foot of the site's main pages (1.66.0; owner,
 * 2026-12-23, about the city pages' box: "can that CTA be added to the
 * bottom of the main pages as well?").
 *
 * Which pages: Events → Settings → "Need support? box on", one page
 * address per line (default: the homepage, calendar, bar guide,
 * Resources, Organizations and Titleholders). "/" is the homepage. The
 * box goes after the page's content, in the main page loop only, and is
 * left off a page that already shows it (city pages) or is the mental
 * health page itself. Blank setting = nowhere.
 */
class CEC_Support_Footer {

	const DEFAULT_PAGES = "/\n/community-events/\n/ohio-lgbtq-bars/\n/resources/\n/organizations/\n/titleholders/";

	public static function init() {
		// After Elementor (priority 9) has drawn its layout into the content.
		add_filter( 'the_content', array( __CLASS__, 'append' ), 20 );
	}

	/** @return string[] Normalised paths, "/" for the homepage. */
	public static function pages() {
		$raw   = (string) CEC_Admin_Settings::get( 'support_box_pages' );
		$paths = array();
		foreach ( preg_split( '/[\r\n,]+/', $raw ) as $line ) {
			$p = self::path( $line );
			if ( '' !== $p ) {
				$paths[] = $p;
			}
		}
		return array_values( array_unique( $paths ) );
	}

	/** "https://site/resources" or "resources/" → "/resources/". */
	public static function path( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return '';
		}
		$p = wp_parse_url( $value, PHP_URL_PATH );
		$p = '/' . trim( (string) $p, '/' ) . '/';
		return '//' === $p ? '/' : $p;
	}

	/** Is the page being shown one of the listed pages? */
	public static function wanted() {
		if ( ! is_singular( 'page' ) && ! is_front_page() ) {
			return false;
		}
		$pages = self::pages();
		if ( ! $pages ) {
			return false;
		}
		if ( is_front_page() ) {
			return in_array( '/', $pages, true );
		}
		// The page's own address (parent/child), whatever the permalink setting.
		$here = self::path( get_page_uri( get_queried_object_id() ) );
		if ( '/' === $here ) {
			return false;
		}
		return in_array( $here, $pages, true );
	}

	public static function append( $content ) {
		if ( is_admin() || is_feed() || ! in_the_loop() || ! is_main_query() ) {
			return $content;
		}
		if ( get_the_ID() !== get_queried_object_id() || ! self::wanted() ) {
			return $content;
		}
		$post = get_post();
		$raw  = $post ? (string) $post->post_content : '';
		if ( false !== strpos( $content, 'cec-support-box' ) || false !== strpos( $content, 'cec-support-page' ) || has_shortcode( $raw, 'cec_mental_health' ) ) {
			return $content;
		}
		return $content . CEC_Support_Box::render( '', home_url( CEC_Support_Box::DEFAULT_PATH ) );
	}
}
