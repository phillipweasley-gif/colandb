<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tap-to-open questions on event pages (1.65.0).
 *
 * The national and international event pages (CLAW, IML, Folsom and the
 * rest) carry a "Frequently asked questions" section in the event's own
 * text: an <h2>, then an <h3> question and its answer, again and again.
 * On an event's page this turns that section into the shared accordion
 * rows (CEC_Faq_Accordion), so the long list folds up like the bar guide's.
 *
 * Only the page's display changes: the saved text is untouched, so editing
 * an event in wp-admin or through the intake route works as before, and the
 * answers are still in the page for search engines. The section is the one
 * under a heading that says "Frequently asked questions", "FAQ(s)" or
 * "Common questions", up to the next <h2>. Each question is an <h3>;
 * everything after it until the next <h3> is its answer. Text between the
 * section heading and the first question stays above the rows. A section
 * that already has <details> is left alone.
 *
 * 1.67.0: the same questions also go into schema.org FAQPage JSON-LD in the
 * page head (output_schema), so search and answer engines read them as
 * questions, as they already do on the city, bar guide and group pages.
 * Built from the saved text with the same section rules, so the markup always
 * matches what the page shows.
 */
class CEC_Event_Faq {

	const HEADING = '#<h2\b[^>]*>\s*(?:<[^>]+>\s*)*(?:frequently\s+asked\s+questions|faqs?|common\s+questions)\b.*?</h2>#is';

	public static function init() {
		add_filter( 'the_content', array( __CLASS__, 'filter' ), 20 );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wp_head', array( __CLASS__, 'output_schema' ), 31 );
	}

	/**
	 * The questions in an event's text, for FAQPage data.
	 *
	 * @param string $html Event text (saved or rendered).
	 * @return array[] Each: 'q' and 'text', both plain text. Empty when the
	 *                 text has no questions section.
	 */
	public static function items( $html ) {
		$html = (string) $html;
		if ( ! preg_match( self::HEADING, $html, $m, PREG_OFFSET_CAPTURE ) ) {
			return array();
		}
		$start = $m[0][1] + strlen( $m[0][0] );
		$next  = preg_match( '#<h2\b#i', $html, $n, PREG_OFFSET_CAPTURE, $start ) ? $n[0][1] : strlen( $html );
		$parts = preg_split( '#(?=<h3\b)#i', substr( $html, $start, $next - $start ) );
		array_shift( $parts );
		$items = array();
		foreach ( $parts as $part ) {
			if ( ! preg_match( '#^<h3\b[^>]*>(.*?)</h3>(.*)$#is', $part, $q ) ) {
				continue;
			}
			$question = self::plain( $q[1] );
			$answer   = self::plain( $q[2] );
			if ( '' === $question || '' === $answer ) {
				continue; // A heading with no answer isn't a question.
			}
			$items[] = array(
				'q'    => $question,
				'text' => $answer,
			);
		}
		return $items;
	}

	/** HTML as one line of plain text: tags and block comments gone, entities decoded. */
	private static function plain( $html ) {
		$html = preg_replace( '#<!--.*?-->#s', '', (string) $html );
		$html = preg_replace( '#</(p|li|div|ul|ol|h[1-6])>|<br\s*/?>#i', '$0 ', $html );
		$text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}

	/** FAQPage JSON-LD in the head of an event page that has questions. */
	public static function output_schema() {
		if ( ! is_singular( 'cec_event' ) ) {
			return;
		}
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || post_password_required( $post ) ) {
			return;
		}
		$items = self::items( $post->post_content );
		if ( ! $items ) {
			return;
		}
		echo '<script type="application/ld+json">' . wp_json_encode( CEC_Org_Faq::schema( $items ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	}

	/** Loads the accordion styles on an event page that has questions. */
	public static function enqueue() {
		if ( ! is_singular( 'cec_event' ) ) {
			return;
		}
		$post = get_queried_object();
		if ( $post instanceof WP_Post && preg_match( self::HEADING, (string) $post->post_content ) ) {
			CEC_Faq_Accordion::enqueue();
		}
	}

	public static function filter( $content ) {
		if ( ! is_singular( 'cec_event' ) || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || 'cec_event' !== get_post_type() ) {
			return $content;
		}
		return self::accordion( $content );
	}

	/**
	 * The HTML with its questions section as accordion rows.
	 *
	 * @param string $html Rendered event text.
	 * @return string
	 */
	public static function accordion( $html ) {
		$html = (string) $html;
		if ( ! preg_match( self::HEADING, $html, $m, PREG_OFFSET_CAPTURE ) ) {
			return $html;
		}
		$start = $m[0][1] + strlen( $m[0][0] );
		$next  = preg_match( '#<h2\b#i', $html, $n, PREG_OFFSET_CAPTURE, $start ) ? $n[0][1] : strlen( $html );
		$body  = substr( $html, $start, $next - $start );
		if ( false !== stripos( $body, '<details' ) ) {
			return $html;
		}
		$parts = preg_split( '#(?=<h3\b)#i', $body );
		$lead  = array_shift( $parts );
		$rows  = '';
		$tail  = '';
		foreach ( $parts as $part ) {
			if ( ! preg_match( '#^<h3\b([^>]*)>(.*?)</h3>(.*)$#is', $part, $q ) ) {
				$rows .= $part;
				continue;
			}
			$answer = $q[3];
			// Whitespace after the last answer belongs outside the rows.
			if ( preg_match( '#\s+$#', $answer, $ws ) ) {
				$answer = substr( $answer, 0, -strlen( $ws[0] ) );
				$tail   = $ws[0];
			}
			if ( '' === trim( wp_strip_all_tags( $answer ) ) && false === stripos( $answer, '<img' ) ) {
				$rows .= $part; // A heading with no answer isn't a question.
				$tail  = '';
				continue;
			}
			$rows .= CEC_Faq_Accordion::item_html( trim( $q[2] ), trim( $answer ), $q[1] ) . "\n";
		}
		if ( '' === $rows ) {
			return $html;
		}
		$section = $lead . '<div class="cec-faq-list cec-event-faq">' . "\n" . $rows . '</div>' . $tail;
		return substr( $html, 0, $start ) . $section . substr( $html, $next );
	}
}
