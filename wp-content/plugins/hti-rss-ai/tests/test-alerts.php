<?php
/**
 * Tests for the alerts' pure parts: the throttle, the "pipeline stopped"
 * test, and the scrubbing that keeps the bot token out of logs and messages.
 *
 * @package HTI_RSS_AI
 */

require __DIR__ . '/bootstrap.php';

if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

require dirname( __DIR__ ) . '/includes/class-alerts.php';

use HTI\RssAI\Alerts;

$now = 1_800_000_000;

/* ------------------------------------------------------------- should_send */

rssai_ok( Alerts::should_send( 0, $now, 3600 ), 'never sent before: send' );
rssai_ok( ! Alerts::should_send( $now - 3599, $now, 3600 ), 'inside the throttle: hold' );
rssai_ok( Alerts::should_send( $now - 3600, $now, 3600 ), 'exactly at the throttle: send' );
rssai_ok( Alerts::should_send( $now - 10, $now, 0 ), 'no throttle: send' );

/* ------------------------------------------------------------------- stale */

rssai_ok( ! Alerts::stale( null, $now, Alerts::STALE_AFTER ), 'never fetched is not "stopped"' );
rssai_ok( ! Alerts::stale( 0, $now, Alerts::STALE_AFTER ), 'a zero timestamp is not "stopped"' );
rssai_ok( ! Alerts::stale( $now - Alerts::STALE_AFTER, $now, Alerts::STALE_AFTER ), 'exactly at the limit is still alive' );
rssai_ok( Alerts::stale( $now - Alerts::STALE_AFTER - 1, $now, Alerts::STALE_AFTER ), 'past the limit: stopped' );
rssai_ok( Alerts::stale( $now - 60 * 86400, $now, Alerts::STALE_AFTER ), 'two months without a fetch: stopped' );

/* ------------------------------------------------------------------- scrub */

$token = '123456789:' . str_repeat( 'x', 35 );
$dirty = 'cURL error 28 for https://api.telegram.org/bot' . $token . '/sendMessage';
rssai_ok( false === strpos( Alerts::scrub( $dirty ), $token ), 'the bot token is scrubbed from an error' );
rssai_ok( false !== strpos( Alerts::scrub( $dirty ), 'bot***' ), 'the scrub leaves a visible marker' );
rssai_ok( 'key=***&x=1' === Alerts::scrub( 'key=AIzaSyAbc-123_def&x=1' ), 'an API key is scrubbed too' );
rssai_ok( 'robot 12 said hello' === Alerts::scrub( 'robot 12 said hello' ), 'ordinary text is left alone' );

/* ------------------------------------------------------------------ format */

rssai_ok( "Title\n\nBody" === Alerts::format( ' Title ', ' Body ' ), 'title and body, trimmed' );
rssai_ok( 'Title' === Alerts::format( 'Title', '' ), 'no body: just the title' );
rssai_ok( false === strpos( Alerts::format( 'Failed', $dirty ), $token ), 'a formatted message never carries the token' );
rssai_ok( strlen( Alerts::format( 'T', str_repeat( 'a', 10000 ) ) ) <= 3900, 'a message fits in one Telegram message' );

/* ------------------------------------------------------------------- prune */

$kept = Alerts::prune( array( 'health' => $now - 3600, 'pending_20261201' => $now - 20 * 86400 ), $now );
rssai_ok( array( 'health' => $now - 3600 ) === $kept, 'old per-day throttle keys are dropped' );

/* ------------------------------------------------------- grouping_stalled() */

rssai_ok( Alerts::grouping_stalled( 120, 0 ), 'plenty of news and not one story: say so' );
rssai_ok( ! Alerts::grouping_stalled( 120, 2 ), 'some stories: fine' );
rssai_ok( ! Alerts::grouping_stalled( 8, 0 ), 'a quiet day is not an alarm' );

rssai_done( 'alerts' );
