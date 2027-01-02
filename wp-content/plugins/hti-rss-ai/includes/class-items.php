<?php
/**
 * Data access for ingested feed items / drafts (the rssai_items table).
 *
 * @package HTI_RSS_AI
 */

namespace HTI\RssAI;

defined( 'ABSPATH' ) || exit;

/**
 * CRUD + queries for draft items.
 */
class Items {

	/**
	 * Columns of the items table selectable via query()'s 'fields' arg.
	 */
	private const COLUMNS = array( 'id', 'feed_id', 'guid_hash', 'title', 'description', 'transcript', 'video_id', 'image_url', 'source', 'link', 'published_at', 'lang', 'fingerprint', 'embedding', 'group_id', 'status', 'fetched_at' );

	/**
	 * Items table name.
	 */
	public static function table(): string {
		return Activator::items_table();
	}

	/**
	 * Build a SELECT column list from a requested set: unknown names are
	 * dropped, an empty request selects everything. Pure; testable.
	 *
	 * Exists so bulk readers (the grouper) can skip the heavy columns — a
	 * `SELECT *` over 500 items hauls transcripts and raw embedding JSON into
	 * one PHP request, which is how a batch runs out of memory.
	 *
	 * @param array<int,string> $fields Requested column names.
	 */
	public static function select_list( array $fields ): string {
		$cols = array_values( array_intersect( $fields, self::COLUMNS ) );
		if ( ! $cols ) {
			return '*';
		}
		return '`' . implode( '`, `', $cols ) . '`';
	}

	/**
	 * Whether an item with this guid hash already exists (dedupe).
	 *
	 * @param string $hash sha1 of the item guid/link.
	 */
	public static function exists( string $hash ): bool {
		global $wpdb;
		$table = self::table();
		$id    = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `$table` WHERE guid_hash = %s LIMIT 1", $hash ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (bool) $id;
	}

	/**
	 * Whether a near-identical item (same normalized-title fingerprint and
	 * language) was already ingested recently — catches the same story
	 * syndicated across feeds under a different guid.
	 *
	 * @param string $fingerprint Normalized-title signature (sha1).
	 * @param string $lang        Language code.
	 * @param string $since       MySQL datetime lower bound (fetched_at >= this).
	 */
	public static function fingerprint_exists( string $fingerprint, string $lang, string $since ): bool {
		global $wpdb;
		if ( '' === $fingerprint ) {
			return false;
		}
		$table = self::table();
		$id    = $wpdb->get_var( $wpdb->prepare( "SELECT id FROM `$table` WHERE fingerprint = %s AND lang = %s AND fetched_at >= %s LIMIT 1", $fingerprint, $lang, $since ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return (bool) $id;
	}

	/**
	 * Ungrouped items of a language that still lack an embedding.
	 *
	 * @param string $lang  Language code.
	 * @param int    $limit Max rows.
	 * @return array<int,object>
	 */
	public static function needing_embeddings( string $lang, int $limit ): array {
		global $wpdb;
		$table = self::table();
		$limit = max( 1, $limit );
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM `$table` WHERE status = 'new' AND lang = %s AND ( embedding IS NULL OR embedding = '' ) ORDER BY id ASC LIMIT %d", $lang, $limit ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Stored embeddings of a few items, by id. Ask for small batches: each one
	 * is tens of KB of JSON.
	 *
	 * @param array<int,int> $ids Item ids.
	 * @return array<int,string> JSON by item id; items without one are absent.
	 */
	public static function embeddings( array $ids ): array {
		global $wpdb;
		$ids = array_values( array_filter( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return array();
		}
		$table = self::table();
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows  = (array) $wpdb->get_results( $wpdb->prepare( "SELECT id, embedding FROM `$table` WHERE id IN ( $marks ) AND embedding IS NOT NULL AND embedding <> ''", $ids ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders
		$out   = array();
		foreach ( $rows as $row ) {
			$out[ (int) $row->id ] = (string) $row->embedding;
		}
		$wpdb->flush(); // It keeps the last result set, and this one is heavy.
		return $out;
	}

	/**
	 * Per language: items that arrived in the last day, and how many of them
	 * belong to a group. Uses the database clock, which is what stamped them.
	 *
	 * @return array<string,array{items:int,grouped:int}>
	 */
	public static function grouped_last_day(): array {
		global $wpdb;
		$table = self::table();
		$rows  = (array) $wpdb->get_results( "SELECT lang, COUNT(*) AS items, SUM( group_id > 0 ) AS grouped FROM `$table` WHERE created_at >= NOW() - INTERVAL 1 DAY GROUP BY lang" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$out   = array();
		foreach ( $rows as $row ) {
			$out[ (string) $row->lang ] = array(
				'items'   => (int) $row->items,
				'grouped' => (int) $row->grouped,
			);
		}
		return $out;
	}

	/**
	 * Store an item's embedding vector (JSON-encoded).
	 *
	 * @param int    $id   Item id.
	 * @param string $json JSON array of floats.
	 */
	public static function set_embedding( int $id, string $json ): void {
		self::update( $id, array( 'embedding' => $json ) );
	}

	/**
	 * Fetch a single item row by id.
	 *
	 * @param int $id Item id.
	 */
	public static function get( int $id ): ?object {
		global $wpdb;
		$table = self::table();
		$row   = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM `$table` WHERE id = %d", $id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $row ?: null;
	}

	/**
	 * Update writable fields on an item (transcript/status/group_id).
	 *
	 * @param int                  $id   Item id.
	 * @param array<string,mixed>  $data Column => value (whitelisted).
	 */
	public static function update( int $id, array $data ): void {
		global $wpdb;
		$allowed = array(
			'transcript'  => '%s',
			'status'      => '%s',
			'group_id'    => '%d',
			'fingerprint' => '%s',
			'embedding'   => '%s',
		);
		$set     = array();
		$formats = array();
		foreach ( $allowed as $col => $fmt ) {
			if ( array_key_exists( $col, $data ) ) {
				$set[ $col ]  = '%d' === $fmt ? (int) $data[ $col ] : (string) $data[ $col ];
				$formats[]    = $fmt;
			}
		}
		if ( $set ) {
			$wpdb->update( self::table(), $set, array( 'id' => $id ), $formats, array( '%d' ) );
		}
	}

	/**
	 * Insert a draft item.
	 *
	 * @param array<string,mixed> $data Already-sanitized values.
	 * @return int New id (0 on failure).
	 */
	public static function insert( array $data ): int {
		global $wpdb;
		$ok = $wpdb->insert(
			self::table(),
			array(
				'feed_id'      => (int) ( $data['feed_id'] ?? 0 ),
				'guid_hash'    => (string) ( $data['guid_hash'] ?? '' ),
				'title'        => (string) ( $data['title'] ?? '' ),
				'description'  => (string) ( $data['description'] ?? '' ),
				'transcript'   => (string) ( $data['transcript'] ?? '' ),
				'video_id'     => (string) ( $data['video_id'] ?? '' ),
				'image_url'    => (string) ( $data['image_url'] ?? '' ),
				'source'       => (string) ( $data['source'] ?? '' ),
				'link'         => (string) ( $data['link'] ?? '' ),
				'published_at' => (string) ( $data['published_at'] ?? current_time( 'mysql' ) ),
				'lang'         => (string) ( $data['lang'] ?? 'en' ),
				'fingerprint'  => (string) ( $data['fingerprint'] ?? '' ),
				'status'       => (string) ( $data['status'] ?? 'new' ),
			),
			array( '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s' )
		);
		return $ok ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Build the WHERE clause + params from filter args.
	 *
	 * @param array<string,mixed> $args Filters: feed_id, status, lang.
	 * @return array{0:string,1:array<int,mixed>}
	 */
	private static function where( array $args ): array {
		$where  = array( '1=1' );
		$params = array();
		if ( ! empty( $args['feed_id'] ) ) {
			$where[]  = 'feed_id = %d';
			$params[] = (int) $args['feed_id'];
		}
		if ( ! empty( $args['status'] ) ) {
			$where[]  = 'status = %s';
			$params[] = (string) $args['status'];
		}
		if ( ! empty( $args['lang'] ) ) {
			$where[]  = 'lang = %s';
			$params[] = (string) $args['lang'];
		}
		if ( ! empty( $args['group_id'] ) ) {
			$where[]  = 'group_id = %d';
			$params[] = (int) $args['group_id'];
		}
		return array( implode( ' AND ', $where ), $params );
	}

	/**
	 * Assign several items to a group and flag them grouped.
	 *
	 * @param array<int,int> $ids      Item ids.
	 * @param int            $group_id Group id.
	 * @return int Rows affected.
	 */
	public static function set_group( array $ids, int $group_id ): int {
		global $wpdb;
		$table = self::table();
		$ids   = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$place  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$params = array_merge( array( $group_id ), $ids );
		$sql    = "UPDATE `$table` SET group_id = %d, status = 'grouped' WHERE id IN ($place)";
		return (int) $wpdb->query( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Query items with filters + paging.
	 *
	 * @param array<string,mixed> $args feed_id, status, lang, per_page, offset,
	 *                                  fields (column whitelist; default all).
	 * @return array<int,object>
	 */
	public static function query( array $args ): array {
		global $wpdb;
		$table              = self::table();
		$select             = self::select_list( (array) ( $args['fields'] ?? array() ) );
		list( $w, $params ) = self::where( $args );
		$params[]           = (int) ( $args['per_page'] ?? 20 );
		$params[]           = (int) ( $args['offset'] ?? 0 );
		$sql                = "SELECT $select FROM `$table` WHERE $w ORDER BY published_at DESC, id DESC LIMIT %d OFFSET %d";
		return (array) $wpdb->get_results( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	/**
	 * Count items matching filters.
	 *
	 * @param array<string,mixed> $args feed_id, status, lang.
	 */
	public static function count( array $args ): int {
		global $wpdb;
		$table              = self::table();
		list( $w, $params ) = self::where( $args );
		$sql                = "SELECT COUNT(*) FROM `$table` WHERE $w";
		return (int) ( $params ? $wpdb->get_var( $wpdb->prepare( $sql, $params ) ) : $wpdb->get_var( $sql ) ); // phpcs:ignore WordPress.DB.PreparedSQL
	}

	/**
	 * Set the status of several items.
	 *
	 * @param array<int,int> $ids    Item ids.
	 * @param string         $status New status.
	 * @return int Rows affected.
	 */
	public static function update_status( array $ids, string $status ): int {
		global $wpdb;
		$table = self::table();
		$ids   = array_values( array_filter( array_map( 'absint', $ids ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$place  = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$params = array_merge( array( $status ), $ids );
		$sql    = "UPDATE `$table` SET status = %s WHERE id IN ($place)";
		return (int) $wpdb->query( $wpdb->prepare( $sql, $params ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}
}
