<?php
/**
 * Tests for the source list, with the bad links seen in production.
 *
 * @package HTI_RSS_AI
 */

require __DIR__ . '/bootstrap.php';

require dirname( __DIR__ ) . '/includes/class-sources.php';

use HTI\RssAI\Sources;

$s = static fn( string $url, string $title = 'T' ) => array( 'title' => $title, 'url' => $url );
$u = static fn( array $list ) => array_column( $list, 'url' );

rssai_ok( array() === Sources::clean( array( $s( 'https://www.reuters.com' ), $s( 'https://apnews.com/' ) ) ), 'a home page is not a source' );
rssai_ok( array() === Sources::clean( array( $s( 'https://live.euronext.com/a/12917105_1.jpg' ), $s( 'javascript:alert(1)' ), 'junk', array( 'title' => 'no url' ) ) ), 'images, other schemes and junk are dropped' );
rssai_ok( array( 'https://www.youtube.com/watch?v=abc' ) === $u( Sources::clean( array( $s( 'https://www.youtube.com/watch?v=abc&utm_source=x' ) ) ) ), 'the query that names the page stays, the campaign goes' );
rssai_ok( array( 'https://www.bbc.co.uk/news/articles/c1' ) === $u( Sources::clean( array( $s( 'https://www.bbc.co.uk/news/articles/c1' ), $s( 'https://www.bbc.co.uk/news/articles/c1?at_medium=RSS&at_campaign=rss' ), $s( 'https://www.bbc.co.uk/news/articles/c1?at_medium=RSS&amp;at_campaign=rss' ) ) ) ), 'the same page is listed once' );

$redirect = 'https://vertexaisearch.cloud.google.com/grounding-api-redirect/AUZ';
rssai_ok( array() === Sources::clean( array( $s( $redirect ) ) ), 'a temporary redirect is dropped when it cannot be resolved' );
rssai_ok( array( 'https://example.org/story' ) === $u( Sources::clean( array( $s( $redirect ) ), static fn( $url ) => 'https://example.org/story' ) ), 'a temporary redirect becomes the page behind it' );
rssai_ok( array() === Sources::clean( array( $s( $redirect ) ), static fn( $url ) => '' ), 'a dead redirect is dropped' );
$calls = 0;
Sources::clean( array_fill( 0, 20, $s( $redirect ) ), static function () use ( &$calls ) { ++$calls; return ''; } );
rssai_ok( 6 === $calls, 'at most six redirects are followed per article' );

$items = Sources::from_items( array( (object) array( 'title' => 'Story', 'source' => 'ECO', 'link' => 'https://eco.pt/a' ), (object) array( 'title' => 'No link', 'source' => 'X', 'link' => '' ) ) );
rssai_ok( 1 === count( $items ) && 'ECO — Story' === $items[0]['title'], 'the feed items are attributed by publisher and headline' );

rssai_done( 'sources' );
