<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Mental health support lines (1.66.0): the one list behind the mental
 * health page (`[cec_mental_health]`, CEC_Support_Page) and the "Need
 * support?" box on the six city pages (CEC_Support_Box), so a number is
 * changed in one place only (owner, 2026-12-23: "Should we have a mental
 * health resources page for each community?").
 *
 * Every number, hour and claim below was read on the organization's own
 * website on CHECKED (see the CHANGELOG entry for the page each came from).
 * A provider is called LGBTQ+-affirming or kink-aware only where its own
 * site or a recognized directory says so. Re-check before changing, and
 * change CHECKED with it: the page prints that date.
 *
 * Sites can override the list with the `cec_support_lines` filter.
 */
class CEC_Support_Lines {

	const CHECKED = '2026-12-23';

	/**
	 * Lines for anyone, anywhere: shown first on the page and in every box.
	 *
	 * Each: name, for (who it is for), call / text (display text), tel /
	 * sms (digits for the link), hours, url.
	 */
	public static function crisis() {
		$lines = array(
			array(
				'key'   => '988',
				'name'  => __( '988 Suicide & Crisis Lifeline', 'cec' ),
				'for'   => __( 'Anyone in a mental health, substance use or suicide crisis, or worried about someone.', 'cec' ),
				'call'  => '988',
				'tel'   => '988',
				'text'  => __( 'Text 988', 'cec' ),
				'sms'   => '988',
				'hours' => __( '24/7', 'cec' ),
				'url'   => 'https://988lifeline.org/',
			),
			array(
				'key'   => 'trevor',
				'name'  => __( 'The Trevor Project', 'cec' ),
				'for'   => __( 'LGBTQ+ young people.', 'cec' ),
				'call'  => '1-866-488-7386',
				'tel'   => '18664887386',
				'text'  => __( 'Text START to 678-678', 'cec' ),
				'sms'   => '678678',
				'hours' => __( '24/7', 'cec' ),
				'url'   => 'https://www.thetrevorproject.org/get-help/',
			),
			array(
				'key'   => 'translifeline',
				'name'  => __( 'Trans Lifeline', 'cec' ),
				'for'   => __( 'Trans and questioning people, answered by trans people.', 'cec' ),
				'call'  => '877-565-8860',
				'tel'   => '18775658860',
				'text'  => '',
				'sms'   => '',
				'hours' => __( 'Mon–Fri, 1–9 PM Eastern', 'cec' ),
				'url'   => 'https://translifeline.org/hotline/',
			),
			array(
				'key'   => 'crisistext',
				'name'  => __( 'Crisis Text Line', 'cec' ),
				'for'   => __( 'Anyone who would rather text than talk.', 'cec' ),
				'call'  => '',
				'tel'   => '',
				'text'  => __( 'Text HOME to 741741', 'cec' ),
				'sms'   => '741741',
				'hours' => __( '24/7', 'cec' ),
				'url'   => 'https://www.crisistextline.org/',
			),
		);
		return apply_filters( 'cec_support_lines', $lines, 'crisis' );
	}

	/**
	 * One section per city page, keyed by the city name used in
	 * `[cec_city_page city="..."]`.
	 *
	 * Each: county, crisis (local lines, same keys as crisis()), care
	 * (LGBTQ+-affirming counseling: name, note, url, phone, tel), find
	 * (directories: label, url), none (what we could not confirm).
	 */
	public static function cities() {
		$pt = 'https://www.psychologytoday.com/us/therapists/oh/';
		$cities = array(
			'Columbus'   => array(
				'county' => __( 'Franklin County', 'cec' ),
				'crisis' => array(
					array(
						'name'  => __( 'Netcare Crisis Line', 'cec' ),
						'for'   => __( 'Franklin County residents in a mental health crisis.', 'cec' ),
						'call'  => '614-276-2273 (CARE)',
						'tel'   => '6142762273',
						'hours' => __( '24/7', 'cec' ),
						'url'   => 'https://www.netcareaccess.org/',
					),
				),
				'care'   => array(
					array(
						'name'  => __( 'Equitas Health', 'cec' ),
						'note'  => __( 'Counseling, support groups and psychiatry from a health center built on 40 years of LGBTQ+ and HIV care. Short North (1033 N. High St.) and King-Lincoln (750 E. Long St.), or online. Medicaid, most insurance and a sliding fee.', 'cec' ),
						'phone' => '(833) 378-4827',
						'tel'   => '18333784827',
						'url'   => 'https://equitashealth.com/our-services/mental-health-counseling/',
					),
				),
				'find'   => array(),
			),
			'Cincinnati' => array(
				'county' => __( 'Hamilton County', 'cec' ),
				'crisis' => array(
					array(
						'name'  => __( 'Talbert House 281-CARE', 'cec' ),
						'for'   => __( 'Anyone in Hamilton County in a mental health crisis.', 'cec' ),
						'call'  => '513-281-2273 (CARE)',
						'tel'   => '5132812273',
						'text'  => __( 'Text TALBERT to 839863', 'cec' ),
						'sms'   => '839863',
						'hours' => __( '24/7', 'cec' ),
						'url'   => 'https://talberthouse.org/services/community-care',
					),
				),
				'care'   => array(
					array(
						'name'  => __( 'Equitas Health Cincinnati', 'cec' ),
						'note'  => __( 'Counseling at 2805 Gilbert Ave. (Walnut Hills), or online, from a health center built on 40 years of LGBTQ+ and HIV care. Medicaid, most insurance and a sliding fee.', 'cec' ),
						'phone' => '(833) 378-4827',
						'tel'   => '18333784827',
						'url'   => 'https://equitashealth.com/locations/cincinnati-health-center/',
					),
				),
				'find'   => array(),
			),
			'Cleveland'  => array(
				'county' => __( 'Cuyahoga County', 'cec' ),
				'crisis' => array(
					array(
						'name'  => __( 'FrontLine Service crisis hotline', 'cec' ),
						'for'   => __( 'Anyone in Cuyahoga County: suicide prevention, mental health and addiction crisis.', 'cec' ),
						'call'  => '216-623-6888',
						'tel'   => '2166236888',
						'hours' => __( '24/7', 'cec' ),
						'url'   => 'https://www.frontlineservice.org/',
					),
				),
				'care'   => array(
					array(
						'name'  => __( 'LGBT Community Center of Greater Cleveland', 'cec' ),
						'note'  => __( 'Health and wellness programs, LGBTQ+ recovery meetings and links to affirming health care in Cleveland. The Center does not list counseling of its own.', 'cec' ),
						'phone' => '',
						'tel'   => '',
						'url'   => 'https://lgbtcleveland.org/programs/health-and-wellness/',
					),
				),
				'find'   => array(),
			),
			'Dayton'     => array(
				'county' => __( 'Montgomery County', 'cec' ),
				'crisis' => array(
					array(
						'name'  => __( 'Call or text 988', 'cec' ),
						'for'   => __( 'Montgomery County ADAMHS sends crisis calls to 988.', 'cec' ),
						'call'  => '988',
						'tel'   => '988',
						'hours' => __( '24/7', 'cec' ),
						'url'   => 'https://www.mcadamhs.org/how_do_i/find/988_suicide___crisis_lifeline.php',
					),
					array(
						'name'  => __( 'Miami Valley Warmline', 'cec' ),
						'for'   => __( 'Someone to talk to, peer to peer. Not a crisis line.', 'cec' ),
						'call'  => '937-528-7777',
						'tel'   => '9375287777',
						'hours' => __( 'Mon–Fri, 11 AM–7 PM', 'cec' ),
						'url'   => 'https://www.mcadamhs.org/treatment___support/miami_valley_warmline.php',
					),
				),
				'care'   => array(
					array(
						'name'  => __( 'Equitas Health Dayton', 'cec' ),
						'note'  => __( 'Counseling at 1222 S. Patterson Blvd., Suite 230, or online, from a health center built on 40 years of LGBTQ+ and HIV care. Medicaid, most insurance and a sliding fee.', 'cec' ),
						'phone' => '(833) 378-4827',
						'tel'   => '18333784827',
						'url'   => 'https://equitashealth.com/locations/dayton-health-center/',
					),
				),
				'find'   => array(),
			),
			'Akron'      => array(
				'county' => __( 'Summit County', 'cec' ),
				'crisis' => array(
					array(
						'name'  => __( 'Call or text 988', 'cec' ),
						'for'   => __( 'In Summit County, 988 calls are answered locally (County of Summit ADM Board).', 'cec' ),
						'call'  => '988',
						'tel'   => '988',
						'hours' => __( '24/7', 'cec' ),
						'url'   => 'https://www.admboard.org/',
					),
					array(
						'name'  => __( 'Portage Path Psychiatric Emergency Services', 'cec' ),
						'for'   => __( 'Crisis evaluation and stabilization at 10 Penfield Ave., Akron.', 'cec' ),
						'call'  => '330-762-6110',
						'tel'   => '3307626110',
						'hours' => __( '24/7', 'cec' ),
						'url'   => 'https://www.portagepath.org/',
					),
				),
				'care'   => array(),
				'find'   => array(),
				'none'   => __( 'We have not yet found an Akron counseling service that its own site describes as LGBTQ+-affirming. Equitas Health offers counseling online, and the directories below list local therapists.', 'cec' ),
			),
			'Toledo'     => array(
				'county' => __( 'Lucas County', 'cec' ),
				'crisis' => array(
					array(
						'name'  => __( 'Zepf Center Crisis CARE Line', 'cec' ),
						'for'   => __( 'Mental health and substance use crises in Lucas County.', 'cec' ),
						'call'  => '419-904-2273 (CARE)',
						'tel'   => '4199042273',
						'hours' => __( '24/7', 'cec' ),
						'url'   => 'https://www.zepfcenter.org/',
					),
				),
				'care'   => array(
					array(
						'name'  => __( 'Equality Toledo resource guide', 'cec' ),
						'note'  => __( 'Affirming counselors, therapists and community mental health groups in Northwest Ohio, checked by Equality Toledo\'s staff.', 'cec' ),
						'phone' => '',
						'tel'   => '',
						'url'   => 'https://equalitytoledo.org/resource-guide/',
					),
				),
				'find'   => array(),
			),
		);
		foreach ( $cities as $name => $c ) {
			$slug                     = strtolower( $name );
			$cities[ $name ]['slug']  = $slug;
			$cities[ $name ]['find']  = array_merge(
				$c['find'],
				array(
					array(
						/* translators: %s: city name */
						'label' => sprintf( __( 'LGBTQ+-affirming therapists in %s', 'cec' ), $name ),
						'url'   => $pt . $slug . '?category=gay',
					),
					array(
						/* translators: %s: city name */
						'label' => sprintf( __( 'Sex-positive, kink-allied therapists in %s', 'cec' ), $name ),
						'url'   => $pt . $slug . '?category=sex-positive-kink-allied',
					),
				)
			);
			if ( ! isset( $cities[ $name ]['none'] ) ) {
				$cities[ $name ]['none'] = '';
			}
		}
		return apply_filters( 'cec_support_lines', $cities, 'cities' );
	}

	/** Kink-aware and specialist directories, for every city. */
	public static function kink_aware() {
		$list = array(
			array(
				'name' => __( 'Kink and Polyamory Aware Professionals (KAP)', 'cec' ),
				'note' => __( 'A free directory of therapists, doctors and lawyers who say they understand leather, BDSM, fetish and non-monogamy, one of the National Coalition for Sexual Freedom\'s programs. Search by state. KAP does not screen the people it lists, so ask about their experience on the first call.', 'cec' ),
				'url'  => 'https://www.kapprofessionals.org/',
			),
			array(
				'name' => __( 'Psychology Today: sex-positive, kink-allied therapists in Ohio', 'cec' ),
				'note' => __( 'Therapists choose this listing themselves. Filter by city, insurance and online sessions.', 'cec' ),
				'url'  => 'https://www.psychologytoday.com/us/therapists/ohio?category=sex-positive-kink-allied',
			),
			array(
				'name' => __( 'National Queer & Trans Therapists of Color Network', 'cec' ),
				'note' => __( 'A national directory of practitioners centered on queer and trans Black, Indigenous and people of color.', 'cec' ),
				'url'  => 'https://nqttcn.com/',
			),
		);
		return apply_filters( 'cec_support_lines', $list, 'kink' );
	}

	/** @return array|null One city's section, by name (any case). */
	public static function city( $name ) {
		foreach ( self::cities() as $city => $c ) {
			if ( 0 === strcasecmp( $city, trim( (string) $name ) ) ) {
				return $c + array( 'name' => $city );
			}
		}
		return null;
	}

	/** "December 23, 2026", in the site's date format. */
	public static function checked_label() {
		return date_i18n( get_option( 'date_format' ), strtotime( self::CHECKED . ' 12:00:00' ) );
	}
}
