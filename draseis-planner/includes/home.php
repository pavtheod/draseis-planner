<?php
/**
 * Λωρίδα «ΔΡΑΣΕΙΣ» στην αρχική σελίδα: οι επόμενες εγκεκριμένες δράσεις, σαν μικρές αναρτήσεις.
 * Αν δεν υπάρχει καμία επόμενη, οι πιο πρόσφατες που έγιναν.
 *
 * Οι δράσεις γράφονται μέσα στη σελίδα, ώστε να φαίνονται αμέσως. Μετά ο browser ρωτά το REST
 * και αλλάζει τη λωρίδα μόνο αν διαφέρει (π.χ. η αρχική σερβιρίστηκε παλιά από plugin cache), όπως το Imerisio.
 * Μπαίνει στις ίδιες θέσεις με τη λωρίδα του Imerisio, αμέσως μετά από αυτήν, αν υπάρχει.
 */

defined( 'ABSPATH' ) || exit;

define( 'G5D_HOME_DAYS', 7 ); // πόσες ημέρες μπροστά
define( 'G5D_HOME_MAX', 3 );  // πόσες δράσεις το πολύ

/** Πόσες πρόσφατες δράσεις, όταν δεν υπάρχει καμία επόμενη (1 έως 10). */
function g5d_home_past_max() {
	return max( 1, min( 10, (int) get_option( 'g5d_home_past_max', 3 ) ) );
}

/** Πόσες ημέρες πίσω μετρούν οι πρόσφατες δράσεις (1 έως 3650). */
function g5d_home_past_days() {
	return max( 1, min( 3650, (int) get_option( 'g5d_home_past_days', 30 ) ) );
}

/** Είναι ενεργή η λωρίδα στην αρχική; (καρτέλα «Εμφάνιση», κλειστή από προεπιλογή) */
function g5d_home_enabled() {
	return 1 === (int) get_option( 'g5d_home', 0 );
}

/** Η διεύθυνση της σελίδας του προγράμματος (η πρώτη δημοσιευμένη σελίδα με το shortcode). */
function g5d_program_url() {
	$pages = g5d_pages_with_shortcode( array( 'draseis_planner' ) );
	return $pages ? $pages[0] : '';
}

/** Πλήρες όνομα ημέρας. */
function g5d_weekday_full( $n ) {
	$names = array( 'Κυριακή', 'Δευτέρα', 'Τρίτη', 'Τετάρτη', 'Πέμπτη', 'Παρασκευή', 'Σάββατο' );
	return $names[ (int) $n ];
}

/** Σύντομο απόσπασμα κειμένου, κομμένο σε λέξη. */
function g5d_excerpt( $text, $max = 220 ) {
	$text = trim( preg_replace( '/\s+/u', ' ', (string) $text ) );
	if ( mb_strlen( $text, 'UTF-8' ) <= $max ) {
		return $text;
	}
	$cut = mb_substr( $text, 0, $max, 'UTF-8' );
	$sp  = mb_strrpos( $cut, ' ', 0, 'UTF-8' );
	if ( false !== $sp && $sp > $max * 0.6 ) {
		$cut = mb_substr( $cut, 0, $sp, 'UTF-8' );
	}
	return rtrim( $cut, " ,.;:–-" ) . '…';
}

/**
 * Οι δράσεις της λωρίδας, με τη σειρά:
 * 1. όσες δεν έχουν τελειώσει και ξεκινούν μέσα στις επόμενες ημέρες, έως G5D_HOME_MAX ('mode' => 'upcoming'),
 * 2. αλλιώς η πρώτη επόμενη δράση της σχολικής χρονιάς, όσο μακριά κι αν είναι ('next'),
 * 3. αλλιώς οι πιο πρόσφατες που τελείωσαν μέσα στις ημέρες της ρύθμισης, η νεότερη πρώτη, ακόμη και προηγούμενης χρονιάς ('past'),
 * 4. αλλιώς καμία.
 */
function g5d_home_events( $now_ts, DateTimeZone $tz ) {
	$now          = ( new DateTimeImmutable( '@' . (int) $now_ts ) )->setTimezone( $tz );
	$limit        = $now->setTime( 0, 0 )->modify( '+' . ( G5D_HOME_DAYS + 1 ) . ' days' );
	$back         = $now->setTime( 0, 0 )->modify( '-' . g5d_home_past_days() . ' days' );
	list( , $end ) = g5d_school_year_range( $now );
	$out          = array();
	$past         = array();
	$first        = null;
	foreach ( g5d_approved_events( $tz, $back, $end > $limit ? $end : $limit ) as $e ) {
		if ( $e['end'] <= $now_ts ) {
			if ( $e['end'] > $back->getTimestamp() ) {
				$past[] = $e;
			}
			continue;
		}
		if ( null === $first ) {
			$first = $e;
		}
		if ( $e['start'] >= $limit->getTimestamp() || count( $out ) >= G5D_HOME_MAX ) {
			continue;
		}
		$out[] = $e;
	}
	if ( $out ) {
		return array( 'events' => $out, 'mode' => 'upcoming', 'next' => false );
	}
	if ( null !== $first ) {
		return array( 'events' => array( $first ), 'mode' => 'next', 'next' => true );
	}
	usort(
		$past,
		function ( $a, $b ) {
			return $b['end'] <=> $a['end'];
		}
	);
	return array( 'events' => array_slice( $past, 0, g5d_home_past_max() ), 'mode' => $past ? 'past' : 'upcoming', 'next' => false );
}

/** Το περιεχόμενο της λωρίδας. Κενό αν δεν υπάρχει καμία δράση. */
function g5d_home_html( array $events, DateTimeZone $tz, $url, $mode = 'upcoming' ) {
	if ( ! $events ) {
		return '';
	}
	if ( true === $mode ) {
		$mode = 'next';
	}
	$tags   = array(
		'upcoming' => 'επόμενες ' . (int) G5D_HOME_DAYS . ' ημέρες',
		'next'     => 'επόμενη δράση',
		'past'     => 'πρόσφατες δράσεις',
	);
	$tag    = isset( $tags[ $mode ] ) ? $tags[ $mode ] : $tags['upcoming'];
	$layout = g5d_layout();
	// Η σελίδα του προγράμματος δείχνει μόνο την τρέχουσα σχολική χρονιά: για παλαιότερες δράσεις σύνδεσμος χωρίς στόχο και με έτος.
	list( $year_from ) = g5d_school_year_range( new DateTimeImmutable( 'now', $tz ) );
	$year_from         = $year_from->getTimestamp();
	ob_start();
	?>
	<div class="g5d-home-box">
		<div class="g5d-home-head"><span class="g5d-home-title">ΔΡΑΣΕΙΣ</span><span class="g5d-home-tag"><?php echo esc_html( $tag ); ?></span></div>
		<?php
		foreach ( $events as $e ) :
			$start = ( new DateTimeImmutable( '@' . $e['start'] ) )->setTimezone( $tz );
			$w     = (int) $start->format( 'w' );
			$old   = $e['end'] <= $year_from;
			$dfmt  = $old ? 'j/n/Y' : 'j/n';
			$time  = '';
			if ( ! $e['all_day'] ) {
				$time = ', ' . $start->format( 'H:i' );
			} else {
				$last = ( new DateTimeImmutable( '@' . $e['end'] ) )->setTimezone( $tz )->modify( '-1 day' );
				if ( $last->format( 'Y-m-d' ) !== $start->format( 'Y-m-d' ) ) {
					$time = ' έως ' . $last->format( $dfmt );
				}
			}
			$who = '';
			if ( 'hide' !== $layout['grades'] ) {
				$parts = array();
				if ( ! empty( $e['group'] ) ) {
					$parts[] = $e['group'];
				}
				foreach ( $e['grades'] as $g ) {
					$parts[] = g5d_chip_label( $g );
				}
				$who = $parts ? implode( ', ', $parts ) : 'Όλο το σχολείο';
			}
			$desc = ( 'hide' !== $layout['description'] && ! empty( $e['extra']['description'] ) ) ? g5d_excerpt( $e['extra']['description'] ) : '';
			$href = '' === $url ? '' : ( $old ? $url : $url . '#g5d-drasi-' . (int) $e['id'] );
			?>
			<div class="g5d-home-item">
				<div class="g5d-home-meta"><span class="g5d-home-wd-full"><?php echo esc_html( g5d_weekday_full( $w ) ); ?></span><span class="g5d-home-wd-short"><?php echo esc_html( g5d_weekday( $w ) ); ?></span> <?php echo esc_html( $start->format( $dfmt ) . $time ); ?><?php if ( '' !== $who ) : ?> <span class="g5d-home-who">– <?php echo esc_html( $who ); ?></span><?php endif; ?></div>
				<?php if ( '' !== $href ) : ?>
					<a class="g5d-home-name" href="<?php echo esc_url( $href ); ?>"><?php echo esc_html( $e['title'] ); ?></a>
				<?php else : ?>
					<span class="g5d-home-name"><?php echo esc_html( $e['title'] ); ?></span>
				<?php endif; ?>
				<?php if ( '' !== $desc ) : ?>
					<div class="g5d-home-desc"><?php echo esc_html( $desc ); ?></div>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
		<?php if ( '' !== $url ) : ?>
			<div class="g5d-home-foot"><a class="g5d-home-all" href="<?php echo esc_url( $url ); ?>">Πρόγραμμα δράσεων →</a></div>
		<?php endif; ?>
	</div>
	<?php
	return trim( ob_get_clean() );
}

/* ---------------- REST: το περιεχόμενο της λωρίδας ---------------- */

function g5d_home_rest() {
	register_rest_route(
		'draseis-planner/v1',
		'/home',
		array(
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'callback'            => function () {
				$html = g5d_home_enabled() ? g5d_home_current() : '';
				$r    = new WP_REST_Response( array( 'html' => $html, 'hash' => md5( $html ) ) );
				$r->header( 'Cache-Control', 'no-cache, no-store, must-revalidate, max-age=0' );
				return $r;
			},
		)
	);
}
add_action( 'rest_api_init', 'g5d_home_rest' );

/** Η λωρίδα όπως είναι αυτή τη στιγμή. */
function g5d_home_current() {
	$tz   = wp_timezone();
	$list = g5d_home_events( time(), $tz );
	return g5d_home_html( $list['events'], $tz, g5d_program_url(), $list['mode'] );
}

/* ---------------- Η λωρίδα στη σελίδα ---------------- */

/** Η λωρίδα με το περιεχόμενό της. Το script την ελέγχει μετά και την αλλάζει μόνο αν διαφέρει. */
function g5d_home_placeholder() {
	wp_enqueue_style( 'g5d-home' );
	wp_enqueue_script( 'g5d-home' );
	$html = g5d_home_current();
	return '<div class="g5d-home" data-src="' . esc_url( rest_url( 'draseis-planner/v1/home' ) ) . '" data-hash="' . esc_attr( md5( $html ) ) . '"' . ( '' === $html ? ' hidden' : '' ) . '>' . $html . '</div>';
}

$GLOBALS['g5d_home_done'] = false;

/** Ισχύει η αυτόματη λωρίδα σε αυτό το αίτημα; Μπαίνει μία φορά. */
function g5d_home_wanted() {
	if ( $GLOBALS['g5d_home_done'] || is_admin() || is_feed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
		return false;
	}
	return g5d_home_enabled();
}

/** Αρχική = λίστα αναρτήσεων, κλασικά θέματα (π.χ. Astra): πριν από την πρώτη ανάρτηση, μετά το Imerisio. */
function g5d_home_on_blog( $query ) {
	// Στα θέματα μπλοκ η σελίδα συντίθεται πριν από το <html>, οπότε ένα echo εδώ θα έβγαινε έξω από τη σελίδα. Εκεί τη βάζει το μπλοκ «Query».
	if ( wp_is_block_theme() || ! ( $query instanceof WP_Query ) || ! $query->is_main_query() || ! g5d_home_wanted() ) {
		return;
	}
	if ( is_front_page() && is_home() && ! is_paged() ) {
		$GLOBALS['g5d_home_done'] = true;
		echo g5d_home_placeholder(); // phpcs:ignore WordPress.Security.EscapeOutput
	}
}
add_action( 'loop_start', 'g5d_home_on_blog', 20 ); // το Imerisio είναι στο 10, άρα η λωρίδα του βγαίνει πρώτη

/** Αρχική = λίστα αναρτήσεων, θέματα μπλοκ: πριν από το μπλοκ «Query» της κύριας λίστας. */
function g5d_home_on_block_blog( $content, $block ) {
	if ( empty( $block['attrs']['query']['inherit'] ) || ! g5d_home_wanted() ) {
		return $content;
	}
	if ( is_front_page() && is_home() && ! is_paged() ) {
		$GLOBALS['g5d_home_done'] = true;
		return g5d_home_placeholder() . $content;
	}
	return $content;
}
add_filter( 'render_block_core/query', 'g5d_home_on_block_blog', 5, 2 ); // πριν το Imerisio (10), που μπαίνει από πάνω

/**
 * Στατική αρχική, κλασικά θέματα: στην αρχή του περιεχομένου.
 * Μόνο στην πραγματική εμφάνιση της σελίδας, και όχι όταν άλλα plugin (π.χ. SEO) διαβάζουν το περιεχόμενο μέσα στο <head>.
 */
function g5d_home_on_static( $content ) {
	if ( wp_is_block_theme() || ! g5d_home_wanted() || ! is_front_page() || is_home() || ! is_main_query() ) {
		return $content;
	}
	if ( ! did_action( 'wp_head' ) || doing_action( 'wp_head' ) || (int) get_the_ID() !== (int) get_option( 'page_on_front' ) ) {
		return $content;
	}
	$GLOBALS['g5d_home_done'] = true;
	return g5d_home_placeholder() . $content;
}
add_filter( 'the_content', 'g5d_home_on_static', 19 ); // πριν το Imerisio (20), που μπαίνει από πάνω

/** Στατική αρχική, θέματα μπλοκ: πριν από το μπλοκ «Περιεχόμενο» της σελίδας. */
function g5d_home_on_block_static( $content ) {
	if ( ! g5d_home_wanted() || ! is_front_page() || is_home() ) {
		return $content;
	}
	$GLOBALS['g5d_home_done'] = true;
	return g5d_home_placeholder() . $content;
}
add_filter( 'render_block_core/post-content', 'g5d_home_on_block_static', 5 );

/** Shortcode για άλλη θέση. Λειτουργεί μόνο όταν η λωρίδα είναι ενεργή. */
function g5d_home_shortcode() {
	if ( ! g5d_home_enabled() ) {
		return '';
	}
	$GLOBALS['g5d_home_done'] = true;
	return g5d_home_placeholder();
}
add_shortcode( 'draseis_lorida', 'g5d_home_shortcode' );

function g5d_home_assets() {
	wp_register_style( 'g5d-home', plugins_url( 'assets/draseis-home.css', G5D_FILE ), array(), G5D_VERSION );
	wp_register_script( 'g5d-home', plugins_url( 'assets/draseis-home.js', G5D_FILE ), array(), G5D_VERSION, true );
	if ( g5d_home_enabled() && is_front_page() ) {
		wp_enqueue_style( 'g5d-home' );
	}
}
add_action( 'wp_enqueue_scripts', 'g5d_home_assets' );
