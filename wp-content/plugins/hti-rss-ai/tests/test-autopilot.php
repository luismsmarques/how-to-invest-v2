<?php
/**
 * Tests for the autopilot's pure parts: which job comes next, which group is
 * worth writing about, when a day's state is over, and what the settings form
 * may store.
 *
 * @package HTI_RSS_AI
 */

require __DIR__ . '/bootstrap.php';

require dirname( __DIR__ ) . '/includes/class-newsworthy.php';

if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

require dirname( __DIR__ ) . '/includes/class-autopilot.php';

use HTI\RssAI\Autopilot;

$cfg   = array( 'enabled' => 1, 'per_lang' => 2, 'summary' => 1, 'hour' => 6 );
$langs = array( 'en', 'pt' );
$empty = array( 'date' => '2026-12-27', 'langs' => array() );

/* ---------------------------------------------------------------- next_job */

rssai_ok( null === Autopilot::next_job( $empty, array( 'enabled' => 0 ) + $cfg, 12, $langs ), 'switched off: no job' );
rssai_ok( null === Autopilot::next_job( $empty, $cfg, 5, $langs ), 'before the starting hour: no job' );

$job = Autopilot::next_job( $empty, $cfg, 6, $langs );
rssai_ok( array( 'kind' => 'summary', 'lang' => 'en' ) === $job, 'the day opens with the first language\'s summary' );

$state = $empty;
$state['langs']['en'] = array( 'summary' => 1 );
$job = Autopilot::next_job( $state, $cfg, 6, $langs );
rssai_ok( array( 'kind' => 'summary', 'lang' => 'pt' ) === $job, 'then the other language\'s summary' );

$state['langs']['pt'] = array( 'summary' => 1 );
$job = Autopilot::next_job( $state, $cfg, 6, $langs );
rssai_ok( array( 'kind' => 'article', 'lang' => 'en' ) === $job, 'then the first article' );

$state['langs']['en']['articles'] = 1;
$job = Autopilot::next_job( $state, $cfg, 6, $langs );
rssai_ok( array( 'kind' => 'article', 'lang' => 'pt' ) === $job, 'articles alternate between languages' );

$state['langs']['pt']['articles'] = 1;
$job = Autopilot::next_job( $state, $cfg, 6, $langs );
rssai_ok( array( 'kind' => 'article', 'lang' => 'en' ) === $job, 'second round starts with the first language again' );

$state['langs']['en']['articles'] = 2;
$state['langs']['pt']['articles'] = 2;
rssai_ok( null === Autopilot::next_job( $state, $cfg, 23, $langs ), 'quota met in every language: the day is done' );

// A skip (no group worth writing) counts against the quota, or the job would be retried forever.
$state = $empty;
$state['langs']['en'] = array( 'summary' => 1, 'articles' => 1, 'skips' => 1 );
$state['langs']['pt'] = array( 'summary' => 1, 'articles' => 2 );
rssai_ok( null === Autopilot::next_job( $state, $cfg, 12, $langs ), 'a skipped slot is not retried' );

// A language that keeps failing is left alone; the other carries on.
$state = $empty;
$state['langs']['en'] = array( 'fails' => Autopilot::MAX_FAILS );
$job = Autopilot::next_job( $state, $cfg, 12, $langs );
rssai_ok( array( 'kind' => 'summary', 'lang' => 'pt' ) === $job, 'a failing language does not block the other' );
$state['langs']['pt'] = array( 'summary' => 1, 'articles' => 2 );
rssai_ok( null === Autopilot::next_job( $state, $cfg, 12, $langs ), 'a failing language gets no more jobs today' );

// Summary off, zero articles.
$job = Autopilot::next_job( $empty, array( 'summary' => 0 ) + $cfg, 12, $langs );
rssai_ok( 'article' === $job['kind'], 'without the summary the day opens with an article' );
rssai_ok( null === Autopilot::next_job( $empty, array( 'summary' => 0, 'per_lang' => 0 ) + $cfg, 12, $langs ), 'nothing asked for, nothing to do' );

// The job list always ends: simulate a whole day and count.
$state = $empty;
$done  = 0;
while ( null !== ( $job = Autopilot::next_job( $state, $cfg, 12, $langs ) ) && $done < 50 ) {
	$row = Autopilot::lang_state( $state, $job['lang'] );
	if ( 'summary' === $job['kind'] ) {
		$row['summary'] = 1;
	} else {
		++$row['articles'];
	}
	$state['langs'][ $job['lang'] ] = $row;
	++$done;
}
rssai_ok( 6 === $done, 'a full day is two summaries and four articles, then it stops' );

/* -------------------------------------------------------------------- roll */

$kept = Autopilot::roll( array( 'date' => '2026-12-27', 'langs' => array( 'en' => array( 'articles' => 2 ) ) ), '2026-12-27' );
rssai_ok( 2 === $kept['langs']['en']['articles'], 'the same day keeps its counters' );
$fresh = Autopilot::roll( array( 'date' => '2026-12-26', 'langs' => array( 'en' => array( 'articles' => 2 ) ) ), '2026-12-27' );
rssai_ok( array() === $fresh['langs'] && '2026-12-27' === $fresh['date'], 'a new day starts from zero' );
rssai_ok( array() === Autopilot::roll( array(), '2026-12-27' )['langs'], 'no stored state is an empty day' );

$row = Autopilot::lang_state( array( 'langs' => array( 'en' => array( 'tried' => array( '7', 9 ) ) ) ), 'en' );
rssai_ok( array( 7, 9 ) === $row['tried'] && 0 === $row['fails'], 'lang_state fills every field and casts ids' );

/* -------------------------------------------------------------- pick_group */

$now = strtotime( '2026-12-27 12:00:00' );
$g   = static fn( int $id, int $size, string $updated ) => (object) array( 'id' => $id, 'size' => $size, 'updated_at' => $updated );

rssai_ok( 0 === Autopilot::pick_group( array(), $now ), 'no groups, no pick' );

$groups = array(
	$g( 1, 2, '2026-12-27 09:00:00' ),
	$g( 2, 6, '2026-12-27 10:00:00' ),
	$g( 3, 9, '2026-12-23 10:00:00' ), // Big but four days old.
);
rssai_ok( 2 === Autopilot::pick_group( $groups, $now ), 'the most covered fresh story wins; an old one is ignored' );
rssai_ok( 1 === Autopilot::pick_group( $groups, $now, array( 2 ) ), 'a group already tried today is skipped' );
rssai_ok( 0 === Autopilot::pick_group( $groups, $now, array( 1, 2 ) ), 'nothing left once the fresh ones were tried' );

// Fresh beats bigger-but-older.
$groups = array( $g( 1, 3, '2026-12-27 08:00:00' ), $g( 2, 4, '2026-12-25 20:00:00' ) );
rssai_ok( 1 === Autopilot::pick_group( $groups, $now ), 'today\'s story beats a slightly bigger one from two days ago' );

// A group of one: only as a last resort, and only while it is today's news.
$groups = array( $g( 1, 1, '2026-12-27 11:00:00' ), $g( 2, 2, '2026-12-26 20:00:00' ) );
rssai_ok( 2 === Autopilot::pick_group( $groups, $now ), 'a story two feeds ran beats a lone headline' );
rssai_ok( 1 === Autopilot::pick_group( array( $g( 1, 1, '2026-12-27 11:00:00' ) ), $now ), 'a lone fresh headline is a last resort' );
rssai_ok( 0 === Autopilot::pick_group( array( $g( 1, 1, '2026-12-25 11:00:00' ) ), $now ), 'a lone old headline is not worth an article' );
rssai_ok( 0 === Autopilot::pick_group( array( $g( 1, 3, 'not a date' ) ), $now ), 'a group with no usable date is ignored' );

/* ---------------------------------------------------------------- sanitize */

$token = '123456789:' . str_repeat( 'A', 35 );
$clean = Autopilot::sanitize( array( 'enabled' => 1, 'per_lang' => 99, 'hour' => 40, 'tg_token' => $token, 'tg_chat' => '-1001234567890' ), array() );
rssai_ok( 1 === $clean['enabled'] && 5 === $clean['per_lang'] && 23 === $clean['hour'], 'numbers are clamped' );
rssai_ok( $token === $clean['tg_token'] && '-1001234567890' === $clean['tg_chat'], 'a well-formed token and chat id are kept' );
rssai_ok( 0 === $clean['summary'] && 0 === $clean['alerts'], 'an unchecked box is off' );

$kept = Autopilot::sanitize( array( 'tg_token' => '', 'tg_chat' => '42424242' ), array( 'tg_token' => $token ) );
rssai_ok( $token === $kept['tg_token'], 'an empty token field keeps the stored token' );
$kept = Autopilot::sanitize( array( 'tg_token' => 'not-a-token' ), array( 'tg_token' => $token ) );
rssai_ok( $token === $kept['tg_token'], 'a malformed token does not replace a good one' );
$gone = Autopilot::sanitize( array( 'tg_clear' => 1 ), array( 'tg_token' => $token ) );
rssai_ok( '' === $gone['tg_token'], 'the token can be removed on purpose' );
$bad = Autopilot::sanitize( array( 'tg_chat' => 'https://evil.example/?x=1' ), array() );
rssai_ok( '' === $bad['tg_chat'], 'a chat id that is not an id is dropped' );
rssai_ok( '@howtoinvest_alerts' === Autopilot::sanitize( array( 'tg_chat' => '@howtoinvest_alerts' ), array() )['tg_chat'], 'a channel name is a valid chat' );

rssai_ok( 0 === Autopilot::defaults()['enabled'], 'the autopilot ships switched off' );

rssai_done( 'autopilot' );
