<?php
/**
 * Tests for Grouping::tokenize / Grouping::jaccard.
 *
 * @package HTI_RSS_AI
 */

require __DIR__ . '/bootstrap.php';
require dirname( __DIR__ ) . '/includes/class-grouping.php';

use HTI\RssAI\Grouping;

$tokens = Grouping::tokenize( 'Ações globais sobem após dados de inflação' );
rssai_ok( isset( $tokens['acoes'] ), 'accents folded (ações → acoes)' );
rssai_ok( isset( $tokens['inflacao'] ), 'token inflacao present' );
rssai_ok( ! isset( $tokens['de'] ), 'short word "de" dropped' );

$en = Grouping::tokenize( 'The market and the latest news report' );
rssai_ok( ! isset( $en['the'] ) && ! isset( $en['and'] ), 'EN stopwords dropped' );
rssai_ok( isset( $en['market'] ) && isset( $en['report'] ), 'content words kept' );

$nums = Grouping::tokenize( 'Q3 2024 earnings 1234 report' );
rssai_ok( isset( $nums['2024'] ), 'four-digit year 2024 kept (story signal)' );
rssai_ok( ! isset( $nums['1234'] ), 'non-year number 1234 dropped' );

$a = array( 'a' => true, 'b' => true, 'c' => true );
$b = array( 'b' => true, 'c' => true, 'd' => true );
rssai_ok( abs( Grouping::jaccard( $a, $a ) - 1.0 ) < 1e-9, 'jaccard identical = 1' );
rssai_ok( abs( Grouping::jaccard( $a, $b ) - 0.5 ) < 1e-9, 'jaccard 2/4 = 0.5' );
rssai_ok( 0.0 === Grouping::jaccard( $a, array( 'x' => true ) ), 'jaccard disjoint = 0' );
rssai_ok( 0.0 === Grouping::jaccard( $a, array() ), 'jaccard empty = 0' );

// IDF weighting + weighted similarity.
$docs = array(
	1 => array( 'fed' => true, 'rates' => true ),
	2 => array( 'fed' => true, 'inflation' => true ),
	3 => array( 'weather' => true ),
);
$idf = Grouping::idf( $docs );
rssai_ok( $idf['weather'] > $idf['fed'], 'rarer token gets higher idf' );
$x = array( 'fed' => true, 'rates' => true );
$y = array( 'fed' => true, 'inflation' => true );
rssai_ok( abs( Grouping::weighted_sim( $x, $x, $idf ) - 1.0 ) < 1e-9, 'weighted sim identical = 1' );
$s = Grouping::weighted_sim( $x, $y, $idf );
rssai_ok( $s > 0.0 && $s < 1.0, 'weighted sim partial overlap in (0,1)' );
rssai_ok( 0.0 === Grouping::weighted_sim( $x, array( 'zzz' => true ), $idf ), 'weighted sim disjoint = 0' );

// best_group: a new item joins the existing open group its closest member matches.
$idf2   = Grouping::idf(
	array(
		1 => array( 'barings' => true, 'leeson' => true, 'bank' => true ),
		2 => array( 'barings' => true, 'trader' => true ),
		3 => array( 'weather' => true, 'storm' => true ),
	)
);
$groups = array(
	// index 0: the Barings story.
	array(
		'gid'     => 10,
		'members' => array(
			array( 'barings' => true, 'leeson' => true, 'bank' => true ),
			array( 'barings' => true, 'trader' => true ),
		),
	),
	// index 1: an unrelated weather story.
	array(
		'gid'     => 20,
		'members' => array( array( 'weather' => true, 'storm' => true ) ),
	),
);

$new   = array( 'barings' => true, 'leeson' => true );
$match = Grouping::best_group( $new, $groups, $idf2 );
rssai_ok( 0 === $match['index'], 'best_group picks the matching existing group (index 0 → gid 10)' );
rssai_ok( $match['sim'] > 0.0, 'best_group reports a positive similarity for a real match' );

$off      = array( 'unrelated' => true, 'token' => true );
$no_match = Grouping::best_group( $off, $groups, $idf2 );
rssai_ok( -1 === $no_match['index'] && 0.0 === $no_match['sim'], 'best_group returns no match (index -1, sim 0) for a disjoint item' );

rssai_ok( array( 'index' => -1, 'sim' => 0.0 ) === Grouping::best_group( $new, array(), $idf2 ), 'best_group with no existing groups returns no match' );

// cosine (P1.2).
$vec = array( 1.0, 0.0, 0.0 );
rssai_ok( abs( Grouping::cosine( $vec, $vec ) - 1.0 ) < 1e-9, 'cosine identical = 1' );
rssai_ok( 0.0 === Grouping::cosine( array( 1.0, 0.0 ), array( 0.0, 1.0 ) ), 'cosine orthogonal = 0' );
$partial = Grouping::cosine( array( 1.0, 1.0 ), array( 1.0, 0.0 ) );
rssai_ok( $partial > 0.0 && $partial < 1.0, 'cosine partial overlap in (0,1)' );
rssai_ok( 0.0 === Grouping::cosine( array(), array( 1.0 ) ), 'cosine empty = 0' );

// fingerprint (P1.3): case/order/punctuation-invariant title signature.
$fp_a = Grouping::fingerprint( 'Fed raises interest rates in 2024' );
$fp_b = Grouping::fingerprint( 'RATES interest, raises fed — 2024!' );
rssai_ok( '' !== $fp_a && $fp_a === $fp_b, 'fingerprint ignores case/order/punctuation' );
rssai_ok( $fp_a !== Grouping::fingerprint( 'Oil prices tumble on demand fears' ), 'different stories → different fingerprint' );
rssai_ok( '' === Grouping::fingerprint( 'the and for' ), 'stopwords-only title → empty fingerprint' );

// best_group_hybrid (P1.2): lexical OR semantic join.
$idf3    = Grouping::idf(
	array(
		1 => array( 'fed' => true, 'rates' => true ),
		2 => array( 'oil' => true, 'prices' => true ),
	)
);
$g_lex   = array(
	array(
		'members' => array( array( 'fed' => true, 'rates' => true ) ),
		'vecs'    => array( null ),
	),
	array(
		'members' => array( array( 'oil' => true, 'prices' => true ) ),
		'vecs'    => array( null ),
	),
);
$hl = Grouping::best_group_hybrid( array( 'fed' => true, 'rates' => true ), null, $g_lex, $idf3, 0.4, 0.82 );
rssai_ok( $hl['qualifies'] && 0 === $hl['index'], 'hybrid: lexical match joins the right group (no vectors)' );

$g_sem = array(
	array(
		'members' => array( array( 'completely' => true, 'different' => true ) ),
		'vecs'    => array( array( 1.0, 0.0, 0.0 ) ),
	),
);
$idf_empty = Grouping::idf( array( 1 => array( 'x' => true ) ) );
$hs        = Grouping::best_group_hybrid( array( 'unrelated' => true, 'words' => true ), array( 1.0, 0.0, 0.0 ), $g_sem, $idf_empty, 0.4, 0.82 );
rssai_ok( $hs['qualifies'] && 0 === $hs['index'], 'hybrid: semantic (cosine) match joins despite no shared words' );

$hn = Grouping::best_group_hybrid( array( 'unrelated' => true ), array( 0.0, 1.0, 0.0 ), $g_sem, $idf_empty, 0.4, 0.82 );
rssai_ok( ! $hn['qualifies'], 'hybrid: no lexical overlap and low cosine → no join' );

// ts() (P4): parse datetimes, reject empty/zero.
rssai_ok( is_int( Grouping::ts( '2024-01-02 03:04:05' ) ), 'ts parses a datetime to an int' );
rssai_ok( null === Grouping::ts( '' ), 'ts empty → null' );
rssai_ok( null === Grouping::ts( '0000-00-00 00:00:00' ), 'ts zero date → null' );

// Recency gate (P4): same topic, but the date decides which group an item joins.
$idf_d = Grouping::idf( array( 1 => array( 'merger' => true, 'deal' => true ) ) );
$day   = 86400;
$now   = 1000000000; // fixed epoch literal (no clock calls in tests).
$dated = array(
	// index 0: OLD coverage of the topic.
	array( 'members' => array( array( 'merger' => true, 'deal' => true ) ), 'vecs' => array( null ), 'newest_ts' => $now - 30 * $day ),
	// index 1: RECENT coverage of the topic.
	array( 'members' => array( array( 'merger' => true, 'deal' => true ) ), 'vecs' => array( null ), 'newest_ts' => $now ),
);
$cand = array( 'merger' => true, 'deal' => true );

$r1 = Grouping::best_group_hybrid( $cand, null, $dated, $idf_d, 0.4, 0.82, $now, 3 * $day );
rssai_ok( $r1['qualifies'] && 1 === $r1['index'], 'recency gate: a recent item joins the recent group, not the old one' );

$r2 = Grouping::best_group_hybrid( $cand, null, $dated, $idf_d, 0.4, 0.82, $now - 30 * $day, 3 * $day );
rssai_ok( $r2['qualifies'] && 0 === $r2['index'], 'recency gate: an old item joins the old group, not the recent one' );

$r3 = Grouping::best_group_hybrid( $cand, null, $dated, $idf_d, 0.4, 0.82, $now - 15 * $day, 3 * $day );
rssai_ok( ! $r3['qualifies'], 'recency gate: an item far in time from every group joins none' );

$r4 = Grouping::best_group_hybrid( $cand, null, $dated, $idf_d, 0.4, 0.82, null, 0 );
rssai_ok( $r4['qualifies'], 'gate disabled (span 0 / no timestamp) → dates ignored, still matches' );

// --- The wall-clock budget --------------------------------------------------
//
// "Group now" used to run the whole clustering — embeddings backfill and its
// blocking HTTP calls included — inside one admin request with no time limit.
// On shared hosting a big backlog blew max_execution_time and the click ended
// on WordPress's anonymous "critical error" page. The budget makes every run
// stop cleanly before the host kills it; a partial run is safe because grouped
// items keep their groups and the rest stay "new" for the next run.

rssai_ok( false === Grouping::out_of_time( null, 100.0 ), 'no deadline → never out of time' );
rssai_ok( false === Grouping::out_of_time( 101.0, 100.0 ), 'before the deadline → still in time' );
rssai_ok( true === Grouping::out_of_time( 100.0, 100.0 ), 'at the deadline → out of time' );
rssai_ok( true === Grouping::out_of_time( 99.0, 100.0 ), 'past the deadline → out of time' );

rssai_ok( 20 === Grouping::interactive_budget( 0 ), 'unlimited execution time → default 20s click budget' );
rssai_ok( 20 === Grouping::interactive_budget( 30 ), 'typical 30s limit → 20s budget, under it' );
rssai_ok( 20 === Grouping::interactive_budget( 300 ), 'generous limit → still 20s (a click stays a click)' );
rssai_ok( 17 === Grouping::interactive_budget( 25 ), 'tight limit → the budget shrinks with it' );
foreach ( array( 10, 15, 20, 30, 60, 120 ) as $limit ) {
	rssai_ok( Grouping::interactive_budget( $limit ) < $limit, "budget stays under a {$limit}s execution limit" );
}

// Asserted on the source, since exercising a full run needs a database: the
// deadline must be threaded through run() and checked inside the loops (a
// single check at the top would not stop a long batch).
$gsrc = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-grouping.php' );
rssai_ok( str_contains( $gsrc, 'function run( ?float $deadline' ), 'run() accepts a wall-clock deadline' );
rssai_ok( str_contains( $gsrc, 'self::out_of_time( $run_deadline )' ) && str_contains( $gsrc, 'self::out_of_time( $join_by )' ) && str_contains( $gsrc, 'self::out_of_time( $deadline )' ), 'the deadline is checked per language and inside both item loops' );
rssai_ok( str_contains( $gsrc, 'Embeddings::backfill( $lang, (int) Settings::get( \'embed_max_per_run\', 200 ), $deadline )' ), 'the embeddings backfill shares the run\'s deadline' );

// The admin click and the cron tick must both run under a budget, and a
// failure inside the click must surface as a notice, never as the fatal page.
$psrc = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-groups-page.php' );
rssai_ok( str_contains( $psrc, 'Grouping::interactive_budget(' ), '"Group now" computes a budget from the host limit' );
rssai_ok( str_contains( $psrc, 'catch ( \Throwable' ), 'a grouping failure becomes an admin notice, not a critical-error page' );

$fsrc = (string) file_get_contents( dirname( __DIR__ ) . '/includes/class-fetcher.php' );
rssai_ok( str_contains( $fsrc, 'Grouping::run( microtime( true ) + self::BUDGET_SECONDS )' ), 'the cron grouping tick runs under the fetch budget' );

// --- The memory ceiling ------------------------------------------------------
//
// Time was only half the killer: admin-post.php never raises the memory limit
// the way admin screens do, and a SELECT * over 500 items hauled transcripts
// and raw 3072-float embedding JSON into one request — an out-of-memory death
// is uncatchable and leaves an empty plugin log. So the run reads lean rows,
// frees the raw JSON once decoded, both entry points raise the limit, and a
// fatal watch records any uncatchable death where the admin can see it.

rssai_ok( str_contains( $gsrc, "'fields'" ), 'the new-items batch requests lean columns' );
rssai_ok( str_contains( $gsrc, 'Groups::items( (int) $group->id, $fields )' ), 'group members are read with lean columns too' );
rssai_ok( str_contains( $gsrc, "array( 'id', 'title', 'description', 'published_at', 'embedding' )" ), 'the lean read is exactly the columns the clustering uses' );
rssai_ok( str_contains( $gsrc, 'unset( $member->embedding )' ), 'a member\'s raw embedding JSON is freed once decoded' );
rssai_ok( str_contains( $gsrc, 'Items::embeddings( $ids )' ) && str_contains( $gsrc, 'self::VECTOR_CHUNK' ), 'the batch\'s vectors are read a few at a time, never in one result set' );

// 27 Dec 2026: 500 JSON vectors in one result set still exhausted 256 MB.
$unit = (array) Grouping::unit_vector( '[3,0,-4]' );
rssai_ok( abs( $unit['v'][0] - 0.6 ) < 1e-9 && abs( $unit['v'][2] + 0.8 ) < 1e-9 && abs( $unit['p'] - 1.0 ) < 1e-9, 'a stored vector keeps its direction, at unit length' );
rssai_ok( null === Grouping::unit_vector( '' ) && null === Grouping::unit_vector( 'junk' ) && null === Grouping::unit_vector( '[0,0]' ), 'a missing or broken vector is null, not an error' );
mt_srand( 7 );
$rnd   = static fn() => array_map( static fn() => mt_rand( -1000, 1000 ) / 1000, range( 1, 3072 ) );
$va    = $rnd();
$vb    = array_map( static fn( $x ) => $x + mt_rand( -300, 300 ) / 1000, $va );
$ua    = Grouping::unit_vector( (string) json_encode( $va ) );
$ub    = Grouping::unit_vector( (string) json_encode( $vb ) );
$uc    = Grouping::unit_vector( (string) json_encode( $rnd() ) );
$exact = Grouping::cosine( $va, $vb );
rssai_ok( $exact > 0.82 && abs( Grouping::screened_cosine( $ua, $ub, 0.82 ) - $exact ) < 1e-9, 'a close pair gets the full, exact cosine' );
rssai_ok( 0.0 === Grouping::screened_cosine( $ua, $uc, 0.82 ), 'an unrelated pair is dropped after the quick look' );
$g_unit                 = $g_sem;
$g_unit[0]['vecs'][0]   = Grouping::unit_vector( '[1,0,0]' );
$hp                     = Grouping::best_group_hybrid( array( 'unrelated' => true ), Grouping::unit_vector( '[1,0,0]' ), $g_unit, $idf_empty, 0.4, 0.82, null, 0, true );
rssai_ok( $hp['qualifies'] && 0 === $hp['index'], 'unit vectors match by dot product' );
$near = Grouping::best_group_hybrid( array( 'unrelated' => true ), Grouping::unit_vector( '[3,4,0]' ), $g_unit, $idf_empty, 0.4, 0.82, null, 0, true );
rssai_ok( ! $near['qualifies'], 'a cosine of 0.6 stays below the threshold whatever the lengths' );

// 2 Jan 2027: English spent every run and Portuguese never had a turn.
rssai_ok( null === Grouping::share( null, 100.0, 2 ), 'no deadline, no share' );
rssai_ok( 112.5 === Grouping::share( 125.0, 100.0, 2 ), 'the first of two languages gets half' );
rssai_ok( 125.0 === Grouping::share( 125.0, 103.0, 1 ), 'the last one gets everything left' );
rssai_ok( 130.0 === Grouping::share( 125.0, 130.0, 2 ), 'a run already out of time has nothing to share' );

rssai_ok( str_contains( $psrc, 'wp_raise_memory_limit' ), '"Group now" raises the memory limit like an admin screen' );
rssai_ok( str_contains( $psrc, "Logger::watch_fatals( 'Group now' )" ), '"Group now" arms the fatal watch' );
rssai_ok( str_contains( $psrc, 'Logger::last_fatal()' ), 'the Groups screen surfaces a recorded death' );

rssai_ok( str_contains( $fsrc, 'wp_raise_memory_limit' ), 'the cron tick raises the memory limit too' );
rssai_ok( str_contains( $fsrc, "Logger::watch_fatals( 'group cron' )" ), 'the cron tick arms the fatal watch too' );

rssai_done( 'grouping' );
