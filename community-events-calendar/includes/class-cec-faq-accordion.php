<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * One look for every list of questions on the site: tap-to-open rows
 * (1.65.0).
 *
 * Owner, 2026-12-23, about the Columbus page's questions: "This section
 * should be an accordion menu as well. Basically anywhere these long lists
 * of FAQs are should be that". The bar guide (1.63.2) and the city pages
 * (1.64.0) already used this markup; this class makes it shared:
 *
 *   <details class="cec-faq-item">
 *     <summary><h3 class="cec-faq-q">Question</h3></summary>
 *     <div class="cec-faq-a">answer HTML</div>
 *   </details>
 *
 * The question stays a heading and the answer stays in the page, so
 * FAQPage data and what search and answer engines read don't change.
 * Works without JavaScript. Styles: assets/css/faq.css (style handle
 * "cec-faq"), which the bar guide's guide.css now depends on.
 */
class CEC_Faq_Accordion {

	const STYLE = 'cec-faq';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	public static function register() {
		if ( wp_style_is( self::STYLE, 'registered' ) ) {
			return;
		}
		wp_register_style( self::STYLE, CEC_URL . 'assets/css/faq.css', array(), CEC_VERSION );
	}

	/** Loads the accordion styles (safe to call more than once). */
	public static function enqueue() {
		self::register();
		wp_enqueue_style( self::STYLE );
	}

	/**
	 * One tap-to-open question.
	 *
	 * @param string $question    Plain text (escaped here).
	 * @param string $answer_html The answer, already safe HTML.
	 * @return string
	 */
	public static function item( $question, $answer_html ) {
		return self::item_html( esc_html( $question ), $answer_html );
	}

	/**
	 * Same, for a question that is already HTML (e.g. read from a page,
	 * where it can hold entities or a link).
	 *
	 * @param string $question_html Safe HTML.
	 * @param string $answer_html   Safe HTML.
	 * @param string $heading_attrs Attributes from the original heading, kept (e.g. an id for a #link).
	 * @return string
	 */
	public static function item_html( $question_html, $answer_html, $heading_attrs = '' ) {
		$attrs = self::with_class( $heading_attrs, 'cec-faq-q' );
		return '<details class="cec-faq-item"><summary><h3' . $attrs . '>' . $question_html . '</h3></summary>'
			. '<div class="cec-faq-a">' . $answer_html . '</div></details>';
	}

	/** Adds a class to a heading's attribute string. */
	private static function with_class( $attrs, $class ) {
		$attrs = (string) $attrs;
		if ( preg_match( '/\sclass\s*=\s*(["\'])(.*?)\1/i', $attrs, $m ) ) {
			return str_replace( $m[0], ' class=' . $m[1] . trim( $m[2] . ' ' . $class ) . $m[1], $attrs );
		}
		return $attrs . ' class="' . esc_attr( $class ) . '"';
	}
}
