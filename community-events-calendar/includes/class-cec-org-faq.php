<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "Questions about <group>" on each organization's and titleholder's page,
 * /partner/<slug>/ (1.60.0).
 *
 * Owner, 2026-12-23, after Search Console showed the event-page FAQs and
 * "bdsm groups near me" climbing: "let's add a FAQ to the Org's pages to
 * increase traffic ... it seems like the dates and specifics are what's
 * drawing people in".
 *
 * So the answers are built from what the site already knows about the
 * group, and change by themselves as events are added:
 * - who/what it is and where it's based (profile, title for titleholders);
 * - its next event: name, date, time and place;
 * - what's coming up (up to 5, a repeating series once);
 * - its regular weekly or monthly nights, in plain words;
 * - where its events are held;
 * - how to join or contact it (its public links only, never the private
 *   contact).
 * A question is left out when there's nothing true to say.
 *
 * Extra questions can be added per group (term meta cec_faq: a list of
 * array( 'q' => …, 'a' => … ), plain text), from wp-admin (Events →
 * Organizations & Titleholders → Edit) or the intake route
 * (POST cec/v1/intake/orgs/<id> with "faq"). Use only facts from the
 * group's own official pages.
 *
 * The same questions go into schema.org FAQPage JSON-LD in the page head.
 */
class CEC_Org_Faq {

	const META      = 'cec_faq';
	const MAX_ITEMS = 10;
	const MAX_Q     = 200;
	const MAX_A     = 1500;

	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'output_schema' ) );
		add_action( 'cec_partner_org_edit_form_fields', array( __CLASS__, 'edit_field' ), 25 );
		add_action( 'edited_cec_partner_org', array( __CLASS__, 'save_field' ), 25 );
	}

	/* ------------------------------------------------------------------
	 * The questions
	 * ---------------------------------------------------------------- */

	/**
	 * @return array[] Each: 'q' (plain text), 'html' (the answer, safe HTML),
	 *                 'text' (the answer as plain text, for JSON-LD).
	 */
	public static function items( $term ) {
		$p = CEC_Orgs::profile( $term );
		if ( ! $p || CEC_Org_Visibility::is_hidden( $p['id'] ) ) {
			return array();
		}
		$name   = html_entity_decode( $p['name'], ENT_QUOTES, 'UTF-8' );
		$person = 'titleholder' === $p['kind'];
		$rows   = CEC_Org_Events::upcoming( $p['id'], 5 );
		$items  = array();

		$about = self::about( $p, $name );
		if ( $about ) {
			$items[] = $about;
		}
		$items[] = self::next_event( $p, $name, $rows, $person );
		if ( count( $rows ) > 1 ) {
			$items[] = self::coming_up( $name, $rows, $person );
		}
		$regular = self::regular( $name, $rows );
		if ( $regular ) {
			$items[] = $regular;
		}
		$where = self::where( $name, $rows, $person );
		if ( $where ) {
			$items[] = $where;
		}
		$contact = self::contact( $p, $name, $person );
		if ( $contact ) {
			$items[] = $contact;
		}
		foreach ( self::custom( $p['id'] ) as $c ) {
			$items[] = self::item( $c['q'], wpautop( make_clickable( esc_html( $c['a'] ) ) ) );
		}
		/**
		 * The questions on a group's page.
		 *
		 * @param array[] $items
		 * @param array   $profile CEC_Orgs::profile()
		 */
		return apply_filters( 'cec_org_faq_items', $items, $p );
	}

	/** One question, from its answer HTML. */
	public static function item( $q, $html ) {
		$html = wp_kses( $html, self::allowed_html() );
		return array(
			'q'    => $q,
			'html' => $html,
			'text' => self::plain( $html ),
		);
	}

	private static function about( $p, $name ) {
		$where = $p['city'] && $p['state'] ? CEC_Orgs::format_location( $p['city'], $p['state'] ) : $p['region'];
		$desc  = trim( wp_strip_all_tags( (string) $p['description'] ) );
		if ( 'titleholder' === $p['kind'] ) {
			$lines = CEC_Orgs::title_lines( $p );
			if ( ! $lines && '' === $desc ) {
				return null;
			}
			$html = '';
			if ( $lines ) {
				/* translators: 1: name, 2: title(s), e.g. "Great Lakes Handler 2026 · Produced by …" */
				$html .= '<p>' . esc_html( sprintf( __( '%1$s holds the title %2$s.', 'cec' ), $name, implode( '; ', $lines ) ) );
				/* translators: %s: city, state */
				$html .= $where ? ' ' . esc_html( sprintf( __( 'Based in %s.', 'cec' ), $where ) ) : '';
				$html .= '</p>';
			}
			$html .= $desc ? wpautop( esc_html( $desc ) ) : '';
			/* translators: %s: titleholder name */
			return self::item( sprintf( __( 'Who is %s?', 'cec' ), $name ), $html );
		}
		if ( ! $where && '' === $desc ) {
			return null;
		}
		$html = '';
		if ( $where ) {
			/* translators: 1: group name, 2: city, state */
			$html .= '<p>' . esc_html( sprintf( __( '%1$s is a community group based in %2$s.', 'cec' ), $name, $where ) ) . '</p>';
		}
		$html .= $desc ? wpautop( esc_html( $desc ) ) : '';
		if ( $p['highlights'] ) {
			/* translators: %s: list, e.g. "Safety Education, Consent Exercises and Live Demos" */
			$html .= '<p>' . esc_html( sprintf( __( 'Focus: %s.', 'cec' ), CEC_Org_Events::join( $p['highlights'] ) ) ) . '</p>';
		}
		/* translators: %s: group name */
		return self::item( sprintf( __( 'What is %s?', 'cec' ), $name ), $html );
	}

	private static function next_event( $p, $name, $rows, $person ) {
		$q = $person
			/* translators: %s: titleholder name */
			? sprintf( __( 'Where can I see %s next?', 'cec' ), $name )
			/* translators: %s: group name */
			: sprintf( __( 'When is the next %s event?', 'cec' ), $name );
		if ( ! $rows ) {
			$html = '<p>' . esc_html(
				$person
					/* translators: %s: titleholder name */
					? sprintf( __( 'Nothing with %s is on the COL&B community calendar right now.', 'cec' ), $name )
					/* translators: %s: group name */
					: sprintf( __( 'No %s events are on the COL&B community calendar right now.', 'cec' ), $name )
			);
			if ( $p['socials'] ) {
				$html .= ' ' . esc_html__( 'Check their own links on this page for the latest.', 'cec' );
			}
			$html .= ' <a href="' . esc_url( home_url( '/community-events/' ) ) . '">' . esc_html__( 'See everything on the community calendar.', 'cec' ) . '</a></p>';
			return self::item( $q, $html );
		}
		$e     = $rows[0];
		$place = CEC_Org_Events::place( $e );
		$when  = CEC_Event_Helper::when_text( $e );
		$html  = '<p><a href="' . esc_url( $e['permalink'] ) . '"><strong>' . esc_html( $e['title_plain'] ) . '</strong></a>, ' . esc_html( $when );
		/* translators: %s: venue and city, or "online" */
		$html .= $place ? ', ' . esc_html( 'online' === $e['location_mode'] ? $place : sprintf( __( 'at %s', 'cec' ), $place ) ) : '';
		$html .= '.';
		if ( $e['schedule'] ) {
			/* translators: %s: schedule, e.g. "every Wednesday" */
			$html .= ' ' . esc_html( sprintf( __( 'It repeats %s.', 'cec' ), $e['schedule'] ) );
		}
		if ( 'scheduled' === $e['event_status'] && in_array( $e['admission_status'], array( 'free_confirmed', 'paid', 'price_varies' ), true ) ) {
			$price = CEC_Event_Helper::admission_badge( $e );
			/* translators: %s: price, e.g. "Free" or "$20" */
			$html .= ' ' . esc_html( sprintf( __( 'Admission: %s.', 'cec' ), $price['label'] ) );
		} elseif ( 'postponed' === $e['event_status'] ) {
			$html .= ' ' . esc_html__( 'Postponed: check the event page for the new date.', 'cec' );
		}
		$html .= '</p>';
		return self::item( $q, $html );
	}

	private static function coming_up( $name, $rows, $person ) {
		$html = '<ul>';
		foreach ( $rows as $e ) {
			$place = CEC_Org_Events::place( $e );
			$html .= '<li>' . esc_html( CEC_Org_Events::short_date( $e ) ) . ': <a href="' . esc_url( $e['permalink'] ) . '">' . esc_html( $e['title_plain'] ) . '</a>';
			$html .= $place ? ' (' . esc_html( $place ) . ')' : '';
			/* translators: %s: schedule, e.g. "every Wednesday" */
			$html .= $e['schedule'] ? ', ' . esc_html( sprintf( __( 'repeats %s', 'cec' ), $e['schedule'] ) ) : '';
			$html .= '</li>';
		}
		$html .= '</ul>';
		$q = $person
			/* translators: %s: titleholder name */
			? sprintf( __( 'What events is %s part of?', 'cec' ), $name )
			/* translators: %s: group name */
			: sprintf( __( 'What events does %s have coming up?', 'cec' ), $name );
		return self::item( $q, $html );
	}

	private static function regular( $name, $rows ) {
		$series = array_values( array_filter( $rows, function ( $e ) { return $e['repeats']; } ) );
		if ( ! $series ) {
			return null;
		}
		$parts = array();
		foreach ( $series as $e ) {
			$place   = CEC_Org_Events::place( $e );
			$parts[] = '<a href="' . esc_url( $e['permalink'] ) . '">' . esc_html( $e['title_plain'] ) . '</a> ' . esc_html( $e['schedule'] )
				/* translators: %s: venue and city */
				. ( $place && 'online' !== $e['location_mode'] ? ' ' . esc_html( sprintf( __( 'at %s', 'cec' ), $place ) ) : ( $place ? ' ' . esc_html( $place ) : '' ) );
		}
		$html = '<p>' . esc_html__( 'Yes:', 'cec' ) . ' ' . CEC_Org_Events::join( $parts ) . '.</p>';
		/* translators: %s: group or titleholder name */
		return self::item( sprintf( __( 'Does %s have a regular weekly or monthly event?', 'cec' ), $name ), $html );
	}

	private static function where( $name, $rows, $person ) {
		$places = array();
		foreach ( $rows as $e ) {
			if ( 'online' === $e['location_mode'] ) {
				continue;
			}
			$place = CEC_Org_Events::place( $e );
			if ( '' === $place ) {
				continue;
			}
			$line = esc_html( $place );
			if ( '' !== (string) $e['address'] && false === stripos( $place, (string) $e['address'] ) ) {
				$line .= ' (' . esc_html( $e['address'] ) . ')';
			}
			$places[ strtolower( $place ) ] = $line;
		}
		if ( ! $places ) {
			return null;
		}
		$html = '<p>' . esc_html(
			$person
				/* translators: %s: titleholder name */
				? sprintf( __( 'Coming events with %s are at:', 'cec' ), $name )
				/* translators: %s: group name */
				: sprintf( __( 'Coming %s events are at:', 'cec' ), $name )
		) . '</p><ul><li>' . implode( '</li><li>', $places ) . '</li></ul>';
		$q = $person
			/* translators: %s: titleholder name */
			? sprintf( __( 'Where will %s be?', 'cec' ), $name )
			/* translators: %s: group name */
			: sprintf( __( 'Where does %s meet?', 'cec' ), $name );
		return self::item( $q, $html );
	}

	private static function contact( $p, $name, $person ) {
		if ( ! $p['socials'] && ! $p['ask'] ) {
			return null;
		}
		$labels = CEC_Orgs::socials();
		$links  = array();
		foreach ( $p['socials'] as $k => $url ) {
			$links[] = '<a href="' . esc_url( $url ) . '" rel="noopener noreferrer" target="_blank">' . esc_html( $labels[ $k ] ) . '</a>';
		}
		$html = '';
		if ( $links ) {
			$html .= '<p>' . esc_html(
				$person
					? __( 'Reach out through these links:', 'cec' )
					/* translators: %s: group name */
					: sprintf( __( 'Start with %s\'s own links:', 'cec' ), $name )
			) . ' ' . CEC_Org_Events::join( $links ) . '.</p>';
		}
		if ( $p['ask'] ) {
			$asks = array();
			foreach ( $p['ask'] as $k ) {
				$asks[] = $labels[ $k ];
			}
			/* translators: %s: networks, e.g. FetLife */
			$html .= '<p>' . esc_html( sprintf( __( 'Their %s is shared on request: ask them at an event or through the links above.', 'cec' ), CEC_Org_Events::join( $asks ) ) ) . '</p>';
		}
		if ( ! $person ) {
			$html .= '<p>' . esc_html__( 'Going to one of their events is the easiest way to meet them.', 'cec' ) . '</p>';
		}
		$q = $person
			/* translators: %s: titleholder name */
			? sprintf( __( 'How do I contact %s?', 'cec' ), $name )
			/* translators: %s: group name */
			: sprintf( __( 'How do I join or contact %s?', 'cec' ), $name );
		return self::item( $q, $html );
	}

	/* ------------------------------------------------------------------
	 * Extra questions (term meta)
	 * ---------------------------------------------------------------- */

	/** @return array[] Saved extra questions: array( 'q' => …, 'a' => … ). */
	public static function custom( $term_id ) {
		$raw = get_term_meta( (int) $term_id, self::META, true );
		$out = array();
		foreach ( is_array( $raw ) ? $raw : array() as $row ) {
			if ( is_array( $row ) && ! empty( $row['q'] ) && ! empty( $row['a'] ) ) {
				$out[] = array( 'q' => (string) $row['q'], 'a' => (string) $row['a'] );
			}
		}
		return $out;
	}

	/**
	 * Checks and saves extra questions (replacing the old ones).
	 *
	 * @param array[] $rows Each array( 'q' => …, 'a' => … ).
	 * @return array[]|WP_Error What was saved.
	 */
	public static function save_custom( $term_id, $rows ) {
		if ( ! is_array( $rows ) ) {
			return new WP_Error( 'cec_org_faq', __( 'faq must be a list of {"q": …, "a": …}.', 'cec' ) );
		}
		$clean = array();
		foreach ( array_values( $rows ) as $i => $row ) {
			$q = is_array( $row ) && isset( $row['q'] ) ? trim( sanitize_text_field( (string) $row['q'] ) ) : '';
			$a = is_array( $row ) && isset( $row['a'] ) ? trim( sanitize_textarea_field( (string) $row['a'] ) ) : '';
			if ( '' === $q || '' === $a ) {
				/* translators: %d: position in the list, from 1 */
				return new WP_Error( 'cec_org_faq', sprintf( __( 'FAQ entry %d needs both a question and an answer.', 'cec' ), $i + 1 ) );
			}
			if ( mb_strlen( $q ) > self::MAX_Q || mb_strlen( $a ) > self::MAX_A ) {
				/* translators: 1: position in the list, 2: max question length, 3: max answer length */
				return new WP_Error( 'cec_org_faq', sprintf( __( 'FAQ entry %1$d is too long (questions up to %2$d characters, answers up to %3$d).', 'cec' ), $i + 1, self::MAX_Q, self::MAX_A ) );
			}
			$clean[] = array( 'q' => $q, 'a' => $a );
		}
		if ( count( $clean ) > self::MAX_ITEMS ) {
			/* translators: %d: the most allowed */
			return new WP_Error( 'cec_org_faq', sprintf( __( 'At most %d extra questions.', 'cec' ), self::MAX_ITEMS ) );
		}
		if ( $clean ) {
			update_term_meta( (int) $term_id, self::META, $clean );
		} else {
			delete_term_meta( (int) $term_id, self::META );
		}
		return $clean;
	}

	/**
	 * The wp-admin box's text ("Q: …" then "A: …", a blank line between)
	 * read into rows. Lines that don't start with Q: or A: continue the
	 * answer above them.
	 *
	 * @return array array( rows, problems[] )
	 */
	public static function parse_text( $text ) {
		$rows     = array();
		$problems = array();
		$cur      = null;
		foreach ( preg_split( '/\r\n|\r|\n/', (string) $text ) as $line ) {
			if ( preg_match( '/^\s*Q\s*[:.]\s*(.*)$/i', $line, $m ) ) {
				if ( $cur ) {
					$rows[] = $cur;
				}
				$cur = array( 'q' => trim( $m[1] ), 'a' => '' );
			} elseif ( preg_match( '/^\s*A\s*[:.]\s*(.*)$/i', $line, $m ) && $cur ) {
				$cur['a'] = trim( $cur['a'] . "\n" . $m[1] );
			} elseif ( $cur && '' !== $cur['a'] ) {
				$cur['a'] .= "\n" . $line;
			} elseif ( '' !== trim( $line ) ) {
				/* translators: %s: the line */
				$problems[] = sprintf( __( 'Left out (not after a "Q:" and "A:"): %s', 'cec' ), mb_substr( trim( $line ), 0, 80 ) );
			}
		}
		if ( $cur ) {
			$rows[] = $cur;
		}
		$keep = array();
		foreach ( $rows as $r ) {
			$r['a'] = trim( $r['a'] );
			if ( '' === $r['q'] || '' === $r['a'] ) {
				/* translators: %s: the question */
				$problems[] = sprintf( __( 'Left out (needs both a question and an answer): %s', 'cec' ), mb_substr( '' !== $r['q'] ? $r['q'] : $r['a'], 0, 80 ) );
				continue;
			}
			$keep[] = array( 'q' => mb_substr( $r['q'], 0, self::MAX_Q ), 'a' => mb_substr( $r['a'], 0, self::MAX_A ) );
		}
		if ( count( $keep ) > self::MAX_ITEMS ) {
			/* translators: %d: the most allowed */
			$problems[] = sprintf( __( 'Only the first %d questions were kept.', 'cec' ), self::MAX_ITEMS );
			$keep       = array_slice( $keep, 0, self::MAX_ITEMS );
		}
		return array( $keep, $problems );
	}

	public static function edit_field( $term ) {
		$text = array();
		foreach ( self::custom( $term->term_id ) as $c ) {
			$text[] = 'Q: ' . $c['q'] . "\nA: " . $c['a'];
		}
		$problems = get_transient( 'cec_org_faq_problems_' . $term->term_id );
		delete_transient( 'cec_org_faq_problems_' . $term->term_id );
		?>
		<tr class="form-field">
			<th scope="row"><label for="cec_org_faq"><?php esc_html_e( 'Extra FAQ questions', 'cec' ); ?></label></th>
			<td>
				<?php if ( $problems ) : ?>
					<div class="notice notice-warning inline"><p><strong><?php esc_html_e( 'Some FAQ lines were not saved:', 'cec' ); ?></strong></p><ul><?php foreach ( (array) $problems as $pr ) : ?><li><?php echo esc_html( $pr ); ?></li><?php endforeach; ?></ul></div>
				<?php endif; ?>
				<textarea name="cec_org_faq" id="cec_org_faq" rows="8" placeholder="<?php echo esc_attr( "Q: Do I need to be a member to come?\nA: No. Everyone 21+ is welcome at the monthly social." ); ?>"><?php echo esc_textarea( implode( "\n\n", $text ) ); ?></textarea>
				<p class="description"><?php esc_html_e( 'The page already answers: what the group is, its next event, what\'s coming up, its regular nights, where it meets and how to join, from its profile and events. Add other questions here, only with facts from the group\'s own pages. "Q:" starts a question, "A:" its answer; leave a blank line between them. Links in answers become clickable.', 'cec' ); ?></p>
			</td>
		</tr>
		<?php
	}

	public static function save_field( $term_id ) {
		if ( ! isset( $_POST['cec_org_profile_nonce'], $_POST['cec_org_faq'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['cec_org_profile_nonce'] ) ), 'cec_org_profile_' . $term_id ) || ! current_user_can( 'manage_categories' ) ) {
			return;
		}
		list( $rows, $problems ) = self::parse_text( sanitize_textarea_field( wp_unslash( $_POST['cec_org_faq'] ) ) );
		$saved = self::save_custom( $term_id, $rows );
		if ( is_wp_error( $saved ) ) {
			$problems[] = $saved->get_error_message();
		}
		if ( $problems ) {
			set_transient( 'cec_org_faq_problems_' . $term_id, $problems, 10 * MINUTE_IN_SECONDS );
		}
	}

	/* ------------------------------------------------------------------
	 * Output
	 * ---------------------------------------------------------------- */

	/** The FAQ section for a group's page (below its events). */
	public static function section_html( $term ) {
		$items = self::items( $term );
		if ( ! $items ) {
			return '';
		}
		$p = CEC_Orgs::profile( $term );
		wp_enqueue_style( 'cec-orgs' );
		CEC_Faq_Accordion::enqueue();
		/* translators: %s: group or titleholder name */
		$html = '<section class="cec-org-card cec-org-faq" id="cec-org-faq"><h2>' . esc_html( sprintf( __( 'Questions about %s', 'cec' ), html_entity_decode( $p['name'], ENT_QUOTES, 'UTF-8' ) ) ) . '</h2>';
		foreach ( $items as $it ) {
			// 1.65.0: tap-to-open rows, like the bar guide's questions.
			$html .= CEC_Faq_Accordion::item( $it['q'], $it['html'] );
		}
		return $html . '</section>';
	}

	/** schema.org FAQPage for a list of items. */
	public static function schema( $items ) {
		$main = array();
		foreach ( $items as $it ) {
			$main[] = array(
				'@type'          => 'Question',
				'name'           => $it['q'],
				'acceptedAnswer' => array(
					'@type' => 'Answer',
					'text'  => $it['text'],
				),
			);
		}
		return array(
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'mainEntity' => $main,
		);
	}

	public static function output_schema() {
		if ( ! is_tax( 'cec_partner_org' ) ) {
			return;
		}
		$term = get_queried_object();
		if ( ! $term instanceof WP_Term || ( class_exists( 'CEC_Org_Editor' ) && CEC_Org_Editor::is_editing( $term ) ) ) {
			return;
		}
		$items = self::items( $term );
		if ( $items ) {
			echo '<script type="application/ld+json">' . wp_json_encode( self::schema( $items ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
	}

	/** Tags allowed in answers. */
	public static function allowed_html() {
		return array(
			'p'      => array(),
			'ul'     => array(),
			'li'     => array(),
			'strong' => array(),
			'br'     => array(),
			'a'      => array(
				'href'   => true,
				'rel'    => true,
				'target' => true,
			),
		);
	}

	/** An answer's HTML as one line of plain text. */
	public static function plain( $html ) {
		$text = preg_replace( '#</(p|li)>#i', '$0 ', (string) $html );
		$text = html_entity_decode( wp_strip_all_tags( $text ), ENT_QUOTES, 'UTF-8' );
		return trim( preg_replace( '/\s+/u', ' ', $text ) );
	}
}
