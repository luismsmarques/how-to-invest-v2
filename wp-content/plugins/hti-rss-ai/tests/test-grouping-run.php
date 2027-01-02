<?php
/**
 * Grouping::run() end to end, over in-memory stand-ins: a backlog in the first
 * language must not keep the second from forming groups, nor itself.
 *
 * @package HTI_RSS_AI
 */

namespace HTI\RssAI;

require __DIR__ . '/bootstrap.php';

if ( ! defined( 'DAY_IN_SECONDS' ) ) {
	define( 'DAY_IN_SECONDS', 86400 );
}

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound
class Settings {
	public static function get( string $key, $default = null ) {
		return 'enable_embeddings' === $key ? 1 : $default;
	}
	public static function languages(): array {
		return array( 'en', 'pt' );
	}
}
class Logger {
	public static function log( string $type, string $message ): void {}
}
class Groups {
	public static array $made = array();
	public static function open_recent( string $lang, int $days ): array {
		return 'en' === $lang ? array_map( static fn( $i ) => (object) array( 'id' => $i ), range( 1, 40 ) ) : array();
	}
	public static function items( int $gid, array $fields = array() ): array {
		return array_map( static fn( $i ) => Items::row( 'old' . $gid . 'x' . $i ), range( 1, 3 ) );
	}
	public static function insert( array $row ): int {
		self::$made[] = $row['lang'];
		return 1000 + count( self::$made );
	}
	public static function recount( int $gid, bool $touch = false ): void {}
}
class Items {
	public static function row( string $word, int $id = 0 ): object {
		return (object) array(
			'id'           => $id,
			'title'        => $word . ' ' . $word . 'b ' . $word . 'c',
			'description'  => '',
			'published_at' => '2027-01-02 08:00:00',
			'embedding'    => self::vector( crc32( $word ) ),
		);
	}
	public static function vector( int $seed ): string {
		mt_srand( $seed );
		$v = array();
		for ( $i = 0; $i < 3072; $i++ ) {
			$v[] = mt_rand( -1000, 1000 ) / 1000;
		}
		return (string) json_encode( $v );
	}
	public static function query( array $args ): array {
		// Consecutive pairs tell the same story.
		$base = 'en' === $args['lang'] ? 0 : 5000;
		$n    = 'en' === $args['lang'] ? 700 : 20;
		return array_map( static fn( $i ) => self::row( $args['lang'] . 'story' . intdiv( $i, 2 ), $base + $i + 2 ), range( 0, $n - 1 ) );
	}
	public static function embeddings( array $ids ): array {
		$out = array();
		foreach ( $ids as $id ) {
			$out[ $id ] = self::vector( $id );
		}
		return $out;
	}
	public static function set_group( array $ids, int $gid ): void {}
}
// phpcs:enable

require dirname( __DIR__ ) . '/includes/class-grouping.php';

// Far too little time for the English backlog, whatever the machine.
$started = microtime( true );
$report  = Grouping::run( $started + 3.0 );
$made    = array_count_values( Groups::$made );
\rssai_ok( ( $made['pt'] ?? 0 ) > 0, 'the second language forms its groups although the first has a backlog' );
\rssai_ok( microtime( true ) - $started < 7, 'and the run still ends about on time' );

Groups::$made = array();
$report       = Grouping::run( null );
$made         = array_count_values( Groups::$made );
\rssai_ok( 350 === ( $made['en'] ?? 0 ) && 10 === ( $made['pt'] ?? 0 ) && ! $report['partial'], 'with no deadline every pair becomes a group' );

\rssai_done( 'grouping-run' );
