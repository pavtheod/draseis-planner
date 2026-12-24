<?php
/**
 * Draseis Planner: ρυθμίσεις, Google Calendar και επεξεργασία δράσεων.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* -------------------------------------------------------------------------
 * Ρυθμίσεις
 * ---------------------------------------------------------------------- */

function g5d_defaults() {
	return array(
		'notify_email'  => '',
		'classes'       => '',
		'delete_data'   => 0,
		'calendar_id'   => '',
		'cache_minutes' => 15,
		'form_url'      => '',
		'service_account' => '',
		'code'          => '',
		'code_ver'      => 0,
		'access'        => 'code',
		'lead_days'     => 0,
		'holidays'      => '',
		'holidays_local' => '',
		'holidays_auto' => 1,
		'holidays_year' => 0,
		'sso_server'    => 'prod',
		'sso_service'   => '',
		'sso_units'     => '',
		'sso_roles'     => 'teacher, ateacher, pteacher',
	);
}

function g5d_settings() {
	$raw   = get_option( G5D_OPT, null );
	$fresh = ! is_array( $raw ); // καμία αποθηκευμένη ρύθμιση σε αυτό το site
	$saved = $fresh ? array() : $raw;
	$s     = wp_parse_args( $saved, g5d_defaults() );
	// Αργίες: μετάβαση από το παλιό πεδίο (μία φορά) και αυτόματη ενημέρωση με τη νέα σχολική χρονιά.
	$ch = g5d_holidays_maintain( $saved, $s );
	if ( $fresh ) {
		// Πρώτη χρήση σε αυτό το site (1.5.3): ισχυρός κωδικός εκπαιδευτικών, που αποθηκεύεται αμέσως και μένει σταθερός.
		// Καλύπτει και το multisite με «Ενεργοποίηση στο δίκτυο», όπου η ενεργοποίηση τρέχει μόνο στο κεντρικό site.
		$ch['code']     = g5d_generate_code();
		$ch['code_ver'] = 1;
	}
	if ( ! isset( $saved['classes'] ) ) {
		// Υπάρχουσα εγκατάσταση πριν το πεδίο «Τμήματα»: κρατάμε τα τμήματα που ήταν γραμμένα στον κώδικα.
		// Νέα εγκατάσταση (καμία αποθηκευμένη ρύθμιση): κενό, το συμπληρώνει ο διαχειριστής.
		$ch['classes'] = $saved ? "Α1\nΑ2\nΑ3\nΑ4\nΑ5\nΒ1\nΒ2\nΒ3\nΒ4\nΓ1\nΓ2\nΓ3\nΓ4\nΓ5" : '';
	}
	if ( $ch ) {
		g5d_save_settings_raw( array_merge( $saved, $ch ) );
		$s = array_merge( $s, $ch );
	}
	return $s;
}

/* -------------------------------------------------------------------------
 * Ανάλυση δεδομένων (καθαρές συναρτήσεις, χωρίς πρόσβαση στο WordPress)
 * ---------------------------------------------------------------------- */

/**
 * Το σχολικό έτος που περιέχει την ημερομηνία: 1 Σεπτεμβρίου – 31 Αυγούστου.
 * Από 1 Αυγούστου δείχνει ήδη το επόμενο έτος, για να φαίνονται οι νέες δράσεις.
 */
function g5d_school_year_range( DateTimeImmutable $now ) {
	$y     = (int) $now->format( 'Y' );
	$start = ( (int) $now->format( 'n' ) >= 8 ) ? $y : $y - 1;
	$tz    = $now->getTimezone();
	return array(
		new DateTimeImmutable( $start . '-09-01 00:00:00', $tz ),
		new DateTimeImmutable( ( $start + 1 ) . '-08-31 23:59:59', $tz ),
	);
}

/** Οι εγκεκριμένες δράσεις της σχολικής χρονιάς, από τη βάση: ['events' => ..., 'fetched' => timestamp]. */
function g5d_get_events() {
	$tz              = wp_timezone();
	$now             = new DateTimeImmutable( 'now', $tz );
	list( $from, $to ) = g5d_school_year_range( $now );
	return array(
		'events'  => g5d_approved_events( $tz, $from, $to ),
		'fetched' => time(),
	);
}

/** Οι μη κενές τιμές των πρόσθετων πεδίων, για εμφάνιση αν επιλεγούν. */
function g5d_extra_values( array $d ) {
	$out = array();
	foreach ( array_keys( g5d_extra_fields() ) as $k ) {
		$v = g5d_display_value( $k, isset( $d[ $k ] ) ? $d[ $k ] : '' );
		if ( '' !== $v ) {
			$out[ $k ] = $v;
		}
	}
	return $out;
}

/**
 * Οι εγκεκριμένες δράσεις της βάσης, σε πίνακες της ίδιας μορφής με τα events της Google,
 * ώστε η εμφάνιση να μη χρειάζεται αλλαγή. Όσες τέμνουν το εύρος [από, έως] του σχολικού έτους.
 */
function g5d_approved_events( DateTimeZone $tz, DateTimeImmutable $from, DateTimeImmutable $to ) {
	$ids = get_posts(
		array(
			'post_type'   => G5D_CPT,
			'post_status' => 'private',
			'numberposts' => -1,
			'fields'      => 'ids',
			'meta_key'    => 'g5d_status', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'  => 'approved', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
		)
	);
	$events = array();
	foreach ( $ids as $id ) {
		$d = g5d_request_data( $id );
		if ( empty( $d['date_from'] ) || ! g5d_clean_date( $d['date_from'] ) ) {
			continue;
		}
		$date_to = ( ! empty( $d['date_to'] ) && g5d_clean_date( $d['date_to'] ) ) ? $d['date_to'] : $d['date_from'];
		// Πολυήμερες δράσεις εμφανίζονται χωρίς ώρες, όπως και οι παλιότερες με ώρα.
		$all_day = '' === $d['time_from'] || $date_to !== $d['date_from'];
		try {
			if ( $all_day ) {
				$start = new DateTimeImmutable( $d['date_from'] . ' 00:00:00', $tz );
				$end   = ( new DateTimeImmutable( $date_to . ' 00:00:00', $tz ) )->modify( '+1 day' ); // στα ολοήμερα η λήξη είναι η επόμενη μέρα
			} else {
				$start = new DateTimeImmutable( $d['date_from'] . ' ' . $d['time_from'] . ':00', $tz );
				$end_t = '' !== $d['time_to'] ? $d['time_to'] : $d['time_from'];
				$end   = new DateTimeImmutable( $date_to . ' ' . $end_t . ':00', $tz );
			}
		} catch ( Exception $e ) {
			continue;
		}
		if ( $end < $from || $start > $to ) {
			continue;
		}
		$grades = is_array( $d['grades'] ) ? $d['grades'] : array();
		// Το «Όλο το σχολείο» εμφανίζεται όπως πριν: χωρίς τμήματα στη λίστα.
		if ( in_array( 'all', $grades, true ) ) {
			$grades = array();
		}
		$events[] = array(
			'id'       => (int) $id,
			'start'    => $start->getTimestamp(),
			'end'      => $end->getTimestamp(),
			'all_day'  => $all_day,
			'title'    => '' !== $d['title'] ? $d['title'] : '(χωρίς τίτλο)',
			'grades'   => array_values( $grades ),
			'group'    => (string) $d['group_name'],
			'location' => (string) $d['place'],
			'extra'    => g5d_extra_values( $d ),
		);
	}
	usort(
		$events,
		function ( $a, $b ) {
			return $a['start'] <=> $b['start'];
		}
	);
	return $events;
}

/** Πεδία της φόρμας που μπορεί να εμφανίζονται στη σελίδα του προγράμματος (καρτέλα «Εμφάνιση»). */
function g5d_extra_fields() {
	return array(
		'action_type' => 'Τύπος δράσης',
		'subject'     => 'Μάθημα / άξονας',
		'transport'   => 'Μέσα μεταφοράς',
		'students'    => 'Αριθμός μαθητών',
		'teachers'    => 'Υπεύθυνοι εκπαιδευτικοί',
		'companions'  => 'Συνοδοί εκπαιδευτικοί',
		'companions_alt' => 'Αναπληρωτές συνοδοί εκπαιδευτικοί',
		'description' => 'Περιγραφή',
		'materials'   => 'Υλικά',
	);
}

/**
 * Τα πεδία που έχουν επιλεγεί για εμφάνιση, με τη σειρά της φόρμας.
 * Αν η καρτέλα «Εμφάνιση» δεν έχει αποθηκευτεί ποτέ, φαίνονται όλα (1.5.2).
 * Αποθήκευση με όλα ξετσεκαρισμένα = κενός πίνακας = κανένα.
 */
function g5d_show_keys() {
	$opt = get_option( 'g5d_show', null );
	if ( null === $opt ) {
		return array_keys( g5d_extra_fields() );
	}
	$opt = is_array( $opt ) ? $opt : array();
	return array_values( array_intersect( array_keys( g5d_extra_fields() ), $opt ) );
}

/**
 * Τα στοιχεία κάθε δράσης στη σελίδα του προγράμματος, με τη σειρά που εμφανίζονται (ημερομηνία, ώρα και τίτλος φαίνονται πάντα).
 * Το «location» είναι ο χώρος και το «grades» η ομάδα / τα τμήματα.
 */
function g5d_layout_fields() {
	$out = array(
		'action_type' => 'Τύπος δράσης',
		'location'    => 'Χώρος',
		'grades'      => 'Ομάδα / Τμήματα',
	);
	foreach ( g5d_extra_fields() as $k => $label ) {
		if ( 'action_type' !== $k ) {
			$out[ $k ] = $label;
		}
	}
	return $out;
}

/**
 * Πού φαίνεται κάθε στοιχείο: «show» (ορατό), «more» (στο «Περισσότερα»), «hide» (δεν εμφανίζεται).
 * Αν δεν έχει αποθηκευτεί ποτέ, ισχύει ό,τι πριν: τύπος, χώρος και ομάδα ορατά, τα επιπλέον στοιχεία της παλιάς
 * επιλογής (g5d_show) στο «Περισσότερα», τα υπόλοιπα κρυφά. Έτσι η αναβάθμιση δεν αλλάζει την εμφάνιση.
 */
function g5d_layout() {
	$shown = g5d_show_keys();
	$def   = array();
	foreach ( array_keys( g5d_layout_fields() ) as $k ) {
		$def[ $k ] = in_array( $k, array( 'action_type', 'location', 'grades' ), true ) ? 'show' : ( in_array( $k, $shown, true ) ? 'more' : 'hide' );
	}
	$opt = get_option( 'g5d_layout', null );
	if ( ! is_array( $opt ) ) {
		return $def;
	}
	foreach ( $def as $k => $v ) {
		if ( isset( $opt[ $k ] ) && in_array( $opt[ $k ], array( 'show', 'more', 'hide' ), true ) ) {
			$def[ $k ] = $opt[ $k ];
		}
	}
	return $def;
}

function g5d_sanitize_layout( $input ) {
	$input = is_array( $input ) ? $input : array();
	$out   = array();
	foreach ( array_keys( g5d_layout_fields() ) as $k ) {
		$v         = isset( $input[ $k ] ) ? sanitize_key( $input[ $k ] ) : '';
		$out[ $k ] = in_array( $v, array( 'show', 'more', 'hide' ), true ) ? $v : 'hide';
	}
	return $out;
}

/** Αν φαίνονται από την αρχή οι παλαιότερες δράσεις. Προεπιλογή (καμία αποθήκευση): ναι (1.5.2). */
function g5d_show_past_default() {
	return (bool) get_option( 'g5d_show_past', 1 );
}

/**
 * Κανόνες του κοινού κωδικού εκπαιδευτικών (ίδιοι με το dgn_code_problems() του Exams Planner):
 * τουλάχιστον 8 λατινικοί χαρακτήρες (χωρίς κενά), με κεφαλαίο, μικρό, αριθμό και ένα σύμβολο από τα # $ ! %.
 * Επιστρέφει τι λείπει (κενός πίνακας = ισχυρός κωδικός). Ίδιοι κανόνες και στο JS των Ρυθμίσεων.
 */
function g5d_code_problems( $code ) {
	$code = (string) $code;
	$p    = array();
	if ( '' !== $code && ! preg_match( '/^[\x21-\x7E]+$/', $code ) ) {
		$p[] = 'μόνο λατινικοί χαρακτήρες, αριθμοί και σύμβολα, χωρίς κενά';
	}
	if ( strlen( $code ) < 8 ) {
		$p[] = 'τουλάχιστον 8 χαρακτήρες';
	}
	if ( ! preg_match( '/[A-Z]/', $code ) ) {
		$p[] = 'ένα κεφαλαίο γράμμα';
	}
	if ( ! preg_match( '/[a-z]/', $code ) ) {
		$p[] = 'ένα μικρό γράμμα';
	}
	if ( ! preg_match( '/[0-9]/', $code ) ) {
		$p[] = 'έναν αριθμό';
	}
	if ( ! preg_match( '/[#$!%]/', $code ) ) {
		$p[] = 'ένα σύμβολο (# $ ! %)';
	}
	return $p;
}

/** Τυχαίος ισχυρός κωδικός 8 χαρακτήρων (χωρίς χαρακτήρες που μπερδεύονται: 0/O, 1/l/I). Όπως στο Exams Planner. */
function g5d_generate_code() {
	$sets = array( 'ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnpqrstuvwxyz', '23456789', '#$!%' );
	$all  = implode( '', $sets );
	$c    = array();
	foreach ( $sets as $set ) {
		$c[] = $set[ random_int( 0, strlen( $set ) - 1 ) ];
	}
	while ( count( $c ) < 8 ) {
		$c[] = $all[ random_int( 0, strlen( $all ) - 1 ) ];
	}
	for ( $i = count( $c ) - 1; $i > 0; $i-- ) { // ανακάτεμα
		$j       = random_int( 0, $i );
		$t       = $c[ $i ];
		$c[ $i ] = $c[ $j ];
		$c[ $j ] = $t;
	}
	return implode( '', $c );
}

function g5d_sanitize_show( $input ) {
	$input = is_array( $input ) ? $input : array();
	$input = array_map( 'sanitize_key', $input );
	return array_values( array_intersect( array_keys( g5d_extra_fields() ), $input ) );
}

/* -------------------------------------------------------------------------
 * Εμφάνιση
 * ---------------------------------------------------------------------- */

function g5d_month_name( $n ) {
	$names = array( 1 => 'Ιανουάριος', 'Φεβρουάριος', 'Μάρτιος', 'Απρίλιος', 'Μάιος', 'Ιούνιος', 'Ιούλιος', 'Αύγουστος', 'Σεπτέμβριος', 'Οκτώβριος', 'Νοέμβριος', 'Δεκέμβριος' );
	return $names[ (int) $n ];
}

function g5d_month_short( $n ) {
	$names = array( 1 => 'Ιαν', 'Φεβ', 'Μαρ', 'Απρ', 'Μαΐ', 'Ιουν', 'Ιουλ', 'Αυγ', 'Σεπ', 'Οκτ', 'Νοε', 'Δεκ' );
	return $names[ (int) $n ];
}

function g5d_weekday( $n ) {
	$names = array( 'Κυρ', 'Δευ', 'Τρι', 'Τετ', 'Πεμ', 'Παρ', 'Σαβ' );
	return $names[ (int) $n ];
}

function g5d_count_label( $n ) {
	return 1 === $n ? '1 δράση' : $n . ' δράσεις';
}

/** Το κείμενο της στήλης «Ώρα». */
function g5d_time_label( array $e, DateTimeZone $tz ) {
	$start = ( new DateTimeImmutable( '@' . $e['start'] ) )->setTimezone( $tz );
	$end   = ( new DateTimeImmutable( '@' . $e['end'] ) )->setTimezone( $tz );
	if ( $e['all_day'] ) {
		$last = $end->modify( '-1 day' ); // στα ολοήμερα η λήξη της Google είναι η επόμενη μέρα
		if ( $last->format( 'Y-m-d' ) === $start->format( 'Y-m-d' ) ) {
			return 'Ολοήμερη';
		}
		return 'Έως ' . $last->format( 'j/n' );
	}
	if ( $end <= $start ) {
		return $start->format( 'H:i' );
	}
	if ( $end->format( 'Y-m-d' ) === $start->format( 'Y-m-d' ) ) {
		return $start->format( 'H:i' ) . ' – ' . $end->format( 'H:i' );
	}
	return $start->format( 'H:i' ) . ' – ' . $end->format( 'j/n H:i' );
}

function g5d_chip_label( $grade ) {
	// "Β" (όλη η τάξη) → "Β΄ τάξη", "Β2" → "Β2"
	return 1 === mb_strlen( $grade, 'UTF-8' ) ? $grade . '΄ τάξη' : $grade;
}
