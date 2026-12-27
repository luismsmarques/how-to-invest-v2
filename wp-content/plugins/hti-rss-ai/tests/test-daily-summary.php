<?php
/**
 * Tests for the daily summary's pure parts: which stories count as "today",
 * how a topic is described to the model, and source attribution.
 *
 * @package HTI_RSS_AI
 */

require __DIR__ . '/bootstrap.php';

require dirname( __DIR__ ) . '/includes/class-newsworthy.php';

require dirname( __DIR__ ) . '/includes/class-daily-summary.php';

use HTI\RssAI\Daily_Summary;

$now = strtotime( '2026-12-27 07:00:00' );
$g   = static fn( int $id, string $lang, string $status, int $size, string $updated, string $label = '' ) => (object) array(
	'id'         => $id,
	'lang'       => $lang,
	'status'     => $status,
	'size'       => $size,
	'updated_at' => $updated,
	'label'      => $label,
);

/* ----------------------------------------------------------- recent_groups */

$groups = array(
	$g( 1, 'pt', 'open', 2, '2026-12-27 06:00:00' ),
	$g( 2, 'pt', 'generated', 5, '2026-12-26 20:00:00' ),
	$g( 3, 'pt', 'open', 9, '2026-12-25 20:00:00' ),      // Too old.
	$g( 4, 'en', 'open', 7, '2026-12-27 06:00:00' ),      // Other language.
	$g( 5, 'pt', 'dismissed', 8, '2026-12-27 06:00:00' ), // An editor said no.
	$g( 6, 'pt', 'open', 0, '2026-12-27 06:00:00' ),      // Empty.
	$g( 7, 'pt', 'open', 5, '2026-12-27 01:00:00' ),
);
$ids = array_map( static fn( $group ) => (int) $group->id, Daily_Summary::recent_groups( $groups, 'pt', $now ) );
rssai_ok( array( 7, 2, 1 ) === $ids, 'last 24h, this language, not dismissed, biggest first (newer id breaks ties)' );
rssai_ok( array() === Daily_Summary::recent_groups( $groups, 'es', $now ), 'a language with no groups has no stories' );

$edge = array( $g( 1, 'pt', 'open', 2, '2026-12-26 07:00:00' ), $g( 2, 'pt', 'open', 2, '2026-12-26 06:59:59' ) );
$ids  = array_map( static fn( $group ) => (int) $group->id, Daily_Summary::recent_groups( $edge, 'pt', $now ) );
rssai_ok( array( 1 ) === $ids, 'exactly 24 hours old is in; a second older is out' );

/* ------------------------------------------------------------------- topic */

$items = array(
	(object) array( 'title' => ' ECB keeps rates ', 'source' => 'ECO', 'link' => 'https://example.org/1' ),
	(object) array( 'title' => '', 'source' => 'X', 'link' => 'https://example.org/empty' ),
	(object) array( 'title' => 'Euribor falls', 'source' => '', 'link' => '' ),
	(object) array( 'title' => 'Third', 'source' => 'S', 'link' => 'https://example.org/3' ),
	(object) array( 'title' => 'Fourth', 'source' => 'S', 'link' => 'https://example.org/4' ),
);
$topic = Daily_Summary::topic( $g( 9, 'pt', 'open', 5, '2026-12-27 06:00:00', 'Juros do BCE' ), $items );
rssai_ok( 'Juros do BCE' === $topic['label'] && 5 === $topic['size'], 'a topic carries the group label and size' );
rssai_ok( array( 'ECB keeps rates', 'Euribor falls', 'Third' ) === array_column( $topic['items'], 'title' ), 'at most three items are listed, and an untitled one does not use up a place' );
rssai_ok( 'ECB keeps rates' === $topic['items'][0]['title'], 'titles are trimmed' );

$unlabelled = Daily_Summary::topic( $g( 9, 'pt', 'open', 1, '2026-12-27 06:00:00', '' ), array( $items[0] ) );
rssai_ok( 'ECB keeps rates' === $unlabelled['label'], 'a group with no label borrows its first headline' );
rssai_ok( array() === Daily_Summary::topic( $g( 9, 'pt', 'open', 1, '2026-12-27 06:00:00', 'L' ), array() )['items'], 'a group with no items yields no items' );

/* ----------------------------------------------------------- merge_sources */

$merged = Daily_Summary::merge_sources(
	array(
		array( 'title' => 'Model source', 'url' => 'https://example.org/1/' ),
		array( 'title' => 'No url' ),
		'garbage',
	),
	array( $topic )
);
$urls = array_map( static fn( $source ) => $source['url'], $merged );
rssai_ok( array( 'https://example.org/1/', 'https://example.org/3' ) === $urls, 'the model\'s source is kept; the same page from the feed is not repeated; entries without a URL are dropped' );

$merged = Daily_Summary::merge_sources( array(), array( $topic ) );
rssai_ok( 2 === count( $merged ) && 'ECO — ECB keeps rates' === $merged[0]['title'], 'with no model sources the feed items still attribute the summary' );

$only_title = Daily_Summary::merge_sources( array(), array( array( 'items' => array( array( 'title' => 'T', 'source' => '', 'link' => 'https://example.org/t' ) ) ) ) );
rssai_ok( 'T' === $only_title[0]['title'], 'an item with no publisher is titled by its headline alone' );

rssai_done( 'daily-summary' );
