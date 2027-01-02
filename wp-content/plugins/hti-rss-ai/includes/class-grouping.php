<?php
/**
 * Clustering of similar draft items into groups.
 *
 * Single-pass single-link clustering per language over the ungrouped ("new")
 * items. Similarity is an IDF-weighted Jaccard on normalized title+description
 * tokens (rare tokens — names, years — count more), and an item joins the
 * cluster it is most similar to by its best member (not a drifting token
 * union). Four-digit years are kept; the threshold comes from Settings. Only
 * clusters of 2+ items become groups. Cheap, deterministic, no external calls.
 *
 * @package HTI_RSS_AI
 */

namespace HTI\RssAI;

defined( 'ABSPATH' ) || exit;

/**
 * Builds groups from ungrouped items.
 */
class Grouping {

	/**
	 * Max items considered per run/language (caps the O(n²) comparison).
	 */
	private const MAX_ITEMS = 500;

	/**
	 * Embeddings read from the database at a time.
	 */
	private const VECTOR_CHUNK = 25;

	/**
	 * Leading dimensions looked at first. Gemini's vectors are trained so that a
	 * prefix is a smaller embedding of the same text, so it tells clearly
	 * different stories apart at a quarter of the work. Comparing all 3072 for
	 * every pair, unpacked each time, cost 0.43 ms on the live host: one language
	 * alone spent the whole run and the other never got a turn.
	 */
	private const SCREEN_DIMS = 768;

	/**
	 * How far below the threshold the prefix must fall before a pair is dropped
	 * without the full comparison. On 33,670 live pairs the two never differed
	 * by more than 0.064, so this margin loses nothing; deciding on the prefix
	 * alone missed three of fifteen.
	 */
	private const SCREEN_MARGIN = 0.12;

	/**
	 * Wall-clock budget (seconds) for one interactive "Group now" click.
	 * A run over a big backlog — embeddings backfill included — can outlive a
	 * shared host's execution limit, and PHP then dies with the generic
	 * "critical error" page. The budget makes the click stop cleanly instead.
	 */
	private const CLICK_BUDGET = 20;

	/**
	 * Headroom (seconds) kept between our budget and the host's own execution
	 * limit, so we always stop before PHP is killed.
	 */
	private const CLICK_MARGIN = 8;

	/**
	 * Whether a wall-clock deadline has passed. Null means no deadline.
	 * Pure; testable.
	 *
	 * @param float|null $deadline microtime(true) to stop at, or null.
	 * @param float|null $now      Clock override for tests.
	 */
	public static function out_of_time( ?float $deadline, ?float $now = null ): bool {
		if ( null === $deadline ) {
			return false;
		}
		return ( $now ?? microtime( true ) ) >= $deadline;
	}

	/**
	 * Seconds one interactive "Group now" click may spend, kept under the
	 * host's max_execution_time so the click can never end on the fatal-error
	 * page. Pure; testable.
	 *
	 * @param int $max_execution The host's max_execution_time (0 = unlimited).
	 */
	public static function interactive_budget( int $max_execution ): int {
		if ( $max_execution <= 0 ) {
			return self::CLICK_BUDGET;
		}
		return (int) min( self::CLICK_BUDGET, max( 5, $max_execution - self::CLICK_MARGIN ) );
	}

	/**
	 * Cluster ungrouped items.
	 *
	 * Two-stage, per language: (1) each "new" item first tries to join a
	 * recently-active *existing* open group (so a story that keeps getting
	 * coverage across fetch cycles grows one group instead of spawning
	 * duplicates); (2) items that match no existing group are single-link
	 * clustered among themselves, and clusters of 2+ become new groups.
	 *
	 * A run may be given a wall-clock deadline. When it hits it, it stops
	 * cleanly and reports partial=true: work persisted so far stays persisted,
	 * unprocessed items remain "new", and the next run (a click or the cron
	 * tick) simply carries on where this one stopped.
	 *
	 * @param float|null $deadline microtime(true) to stop at, or null for no limit.
	 * @return array{groups:int,items:int,joined:int,partial:bool}
	 */
	public static function run( ?float $deadline = null ): array {
		$started   = microtime( true );
		$threshold = (float) Settings::get( 'similarity_threshold', 0.4 );
		$open_days = max( 1, (int) Settings::get( 'open_max_days', 14 ) );
		$use_emb   = ! empty( Settings::get( 'enable_embeddings', 0 ) );
		$emb_thr   = (float) Settings::get( 'embedding_threshold', 0.82 );
		$span_secs = (float) ( max( 1, (int) Settings::get( 'group_max_span_days', 3 ) ) * DAY_IN_SECONDS );
		$report    = array(
			'groups'  => 0,
			'items'   => 0,
			'joined'  => 0,
			'partial' => false,
		);

		$run_deadline = $deadline;
		$langs        = array_values( Settings::languages() );
		foreach ( $langs as $position => $lang ) {
			if ( self::out_of_time( $run_deadline ) ) {
				$report['partial'] = true;
				break;
			}

			// Each language gets its share of what is left, so a backlog in the
			// first can never again starve the ones after it. Time a language
			// does not use passes on to the next.
			$deadline = self::share( $run_deadline, microtime( true ), count( $langs ) - $position );
			$stopped  = false;

			// Make sure new items in this language have embeddings before we
			// group. The backfill shares this run's deadline: each batch is a
			// blocking HTTP call, and one started with no budget left would
			// blow through the limit however fast everything else is.
			if ( $use_emb && class_exists( __NAMESPACE__ . '\\Embeddings' ) ) {
				Embeddings::backfill( $lang, (int) Settings::get( 'embed_max_per_run', 200 ), $deadline );
			}

			$items = Items::query(
				array(
					'status'   => 'new',
					'lang'     => $lang,
					'per_page' => self::MAX_ITEMS,
					'offset'   => 0,
					// Only what the clustering reads: a SELECT * here hauled
					// transcripts and other unused columns for 500 items into
					// one request, which is how a big batch runs out of memory.
					// The vectors come separately, a few at a time: 500 of them as
					// JSON in one result set is what exhausted 256 MB.
					'fields'   => array( 'id', 'title', 'description', 'published_at' ),
				)
			);
			if ( count( $items ) < 1 ) {
				continue;
			}

			$tokens = array();
			$vecs   = array();
			$times  = array();
			foreach ( $items as $item ) {
				$id            = (int) $item->id;
				$tokens[ $id ] = self::tokenize( $item->title . ' ' . $item->description );
				$vecs[ $id ]   = null;
				$times[ $id ]  = self::ts( (string) ( $item->published_at ?? '' ) );
			}
			if ( $use_emb ) {
				foreach ( array_chunk( array_keys( $vecs ), self::VECTOR_CHUNK ) as $ids ) {
					foreach ( Items::embeddings( $ids ) as $id => $json ) {
						$vecs[ $id ] = self::unit_vector( $json );
					}
				}
			}

			// Existing recent open groups for this language and their member token
			// sets (and vectors), so new items can attach to an in-progress story.
			$existing = self::load_open_groups( $lang, $open_days, $use_emb );

			// IDF weighting over BOTH existing members and the new batch, so token
			// weights are stable whether an item matches an old group or a new one.
			$docs = $tokens;
			foreach ( $existing as $group ) {
				foreach ( $group['members'] as $member ) {
					$docs[] = $member;
				}
			}
			$idf = self::idf( $docs );

			// Stage 1 — attach new items to an existing open group when close enough
			// (lexically OR semantically).
			$joins     = array();
			$unmatched = array();
			$join_by   = self::share( $deadline, microtime( true ), 2 );
			foreach ( $items as $item ) {
				if ( self::out_of_time( $join_by ) ) {
					// Stop cleanly at half time: joins made so far are persisted
					// below, and the items already compared still go on to stage
					// 2. Ending the run here instead meant that a batch too big
					// for stage 1 never formed a single new group.
					$stopped = true;
					break;
				}
				$id  = (int) $item->id;
				$set = $tokens[ $id ];
				if ( ! $set ) {
					continue;
				}
				$match = $existing
					? self::best_group_hybrid( $set, $vecs[ $id ], $existing, $idf, $threshold, $emb_thr, $times[ $id ], $span_secs, true )
					: array(
						'index'     => -1,
						'sim'       => 0.0,
						'qualifies' => false,
					);
				if ( $match['qualifies'] && $match['index'] >= 0 ) {
					$idx             = $match['index'];
					$gid             = (int) $existing[ $idx ]['gid'];
					$joins[ $gid ][] = $id;
					// Let later items in this batch also match on this item, and
					// slide the group's newest date forward as it grows.
					$existing[ $idx ]['members'][] = $set;
					$existing[ $idx ]['vecs'][]    = $vecs[ $id ];
					if ( null !== $times[ $id ] && ( null === $existing[ $idx ]['newest_ts'] || $times[ $id ] > $existing[ $idx ]['newest_ts'] ) ) {
						$existing[ $idx ]['newest_ts'] = $times[ $id ];
					}
				} else {
					$unmatched[] = $item;
				}
			}

			foreach ( $joins as $gid => $ids ) {
				Items::set_group( $ids, (int) $gid );
				Groups::recount( (int) $gid, true );
				$report['joined'] += count( $ids );
				$report['items']  += count( $ids );
			}

			// Stage 2 — single-link clustering over the still-unmatched items.
			if ( $stopped ) {
				$report['partial'] = true;
			}
			if ( count( $unmatched ) < 2 ) {
				continue;
			}
			$clusters = array();
			foreach ( $unmatched as $item ) {
				if ( self::out_of_time( $deadline ) ) {
					// Clusters built so far still become groups below; items
					// not yet clustered stay "new" and the next run picks them
					// up (joining these very groups via stage 1 if they match).
					$report['partial'] = true;
					break;
				}
				$id  = (int) $item->id;
				$set = $tokens[ $id ];
				if ( ! $set ) {
					continue;
				}
				$vec   = $vecs[ $id ];
				$cts   = $times[ $id ];
				$match = $clusters
					? self::best_group_hybrid( $set, $vec, $clusters, $idf, $threshold, $emb_thr, $cts, $span_secs, true )
					: array(
						'index'     => -1,
						'sim'       => 0.0,
						'qualifies' => false,
					);
				if ( $match['qualifies'] && $match['index'] >= 0 ) {
					$idx = $match['index'];
					$clusters[ $idx ]['ids'][]     = $id;
					$clusters[ $idx ]['members'][] = $set;
					$clusters[ $idx ]['vecs'][]    = $vec;
					$clusters[ $idx ]['sims'][]    = $match['sim'];
					if ( null !== $cts && ( null === $clusters[ $idx ]['newest_ts'] || $cts > $clusters[ $idx ]['newest_ts'] ) ) {
						$clusters[ $idx ]['newest_ts'] = $cts;
					}
				} else {
					$clusters[] = array(
						'ids'       => array( $id ),
						'members'   => array( $set ),
						'vecs'      => array( $vec ),
						'sims'      => array(),
						'newest_ts' => $cts,
					);
				}
			}

			foreach ( $clusters as $cluster ) {
				if ( count( $cluster['ids'] ) < 2 ) {
					continue;
				}
				$score = $cluster['sims'] ? array_sum( $cluster['sims'] ) / count( $cluster['sims'] ) : 0.0;
				$gid   = Groups::insert(
					array(
						'label'  => self::label( $cluster['ids'], $items ),
						'lang'   => $lang,
						'status' => 'open',
						'score'  => $score,
						'size'   => count( $cluster['ids'] ),
					)
				);
				if ( $gid ) {
					Items::set_group( $cluster['ids'], $gid );
					++$report['groups'];
					$report['items'] += count( $cluster['ids'] );
				}
			}
		}

		Logger::log(
			'group',
			sprintf(
				'groups=%d joined=%d items=%d%s took=%.1fs mem_peak=%.0fMB',
				$report['groups'],
				$report['joined'],
				$report['items'],
				$report['partial'] ? ' partial=1 (out of time, next run continues)' : '',
				microtime( true ) - $started,
				memory_get_peak_usage( true ) / 1048576
			)
		);
		return $report;
	}

	/**
	 * One equal share of the time left, as a deadline. Null stays null (no
	 * limit). Pure; testable.
	 *
	 * @param float|null $deadline microtime(true) the whole run stops at.
	 * @param float      $now      Current microtime(true).
	 * @param int        $parts    Parts still to run, this one included.
	 */
	public static function share( ?float $deadline, float $now, int $parts ): ?float {
		if ( null === $deadline ) {
			return null;
		}
		return $now + max( 0.0, $deadline - $now ) / max( 1, $parts );
	}

	/**
	 * A stored embedding (JSON array of floats) ready to compare: the vector at
	 * unit length, so that comparing two is a plain dot product, plus the length
	 * of its leading part for the quick look. Null when absent/invalid. Pure;
	 * testable.
	 *
	 * @param string $json Stored embedding.
	 * @return array{v:array<int,float>,p:float}|null
	 */
	public static function unit_vector( string $json ): ?array {
		if ( '' === $json ) {
			return null;
		}
		$vec = json_decode( $json, true );
		if ( ! is_array( $vec ) || ! $vec ) {
			return null;
		}
		$vec  = array_map( 'floatval', array_values( $vec ) );
		$sum  = 0.0;
		$lead = 0.0;
		foreach ( $vec as $i => $x ) {
			$sum += $x * $x;
			if ( $i < self::SCREEN_DIMS ) {
				$lead = $sum;
			}
		}
		if ( $sum <= 0.0 ) {
			return null;
		}
		$norm = sqrt( $sum );
		foreach ( $vec as $i => $x ) {
			$vec[ $i ] = $x / $norm;
		}
		return array(
			'v' => $vec,
			'p' => sqrt( $lead ) / $norm,
		);
	}

	/**
	 * Cosine of two prepared vectors, or 0 for a pair whose leading part already
	 * shows it is nowhere near the threshold. Pure; testable.
	 *
	 * @param array{v:array<int,float>,p:float} $a         First (see unit_vector()).
	 * @param array{v:array<int,float>,p:float} $b         Second.
	 * @param float                             $threshold Cosine that would join them.
	 */
	public static function screened_cosine( array $a, array $b, float $threshold ): float {
		$va = $a['v'];
		$vb = $b['v'];
		$n  = count( $va );
		if ( count( $vb ) !== $n ) {
			return self::cosine( $va, $vb );
		}
		$dot = 0.0;
		$i   = 0;
		if ( $n > self::SCREEN_DIMS ) {
			for ( ; $i < self::SCREEN_DIMS; $i++ ) {
				$dot += $va[ $i ] * $vb[ $i ];
			}
			if ( $dot < ( $threshold - self::SCREEN_MARGIN ) * $a['p'] * $b['p'] ) {
				return 0.0;
			}
		}
		for ( ; $i < $n; $i++ ) {
			$dot += $va[ $i ] * $vb[ $i ];
		}
		return $dot;
	}

	/**
	 * Parse a datetime string to a Unix timestamp, or null when unparseable.
	 * Pure; testable.
	 *
	 * @param string $datetime MySQL datetime.
	 * @return int|null
	 */
	public static function ts( string $datetime ): ?int {
		$datetime = trim( $datetime );
		if ( '' === $datetime || str_starts_with( $datetime, '0000' ) ) {
			return null;
		}
		$t = strtotime( $datetime );
		return false === $t ? null : $t;
	}

	/**
	 * Load recent open groups for a language with their member token sets, so
	 * the grouper can compare a new item against in-progress stories.
	 *
	 * @param string $lang      Language code.
	 * @param int    $open_days Recency window in days.
	 * @param bool   $with_vecs Also load member embedding vectors.
	 * @return array<int,array{gid:int,members:array<int,array<string,bool>>,vecs:array<int,array<int,float>|null>}>
	 */
	private static function load_open_groups( string $lang, int $open_days, bool $with_vecs = false ): array {
		$groups = Groups::open_recent( $lang, $open_days );
		$fields = $with_vecs
			? array( 'id', 'title', 'description', 'published_at', 'embedding' )
			: array( 'id', 'title', 'description', 'published_at' );
		$out    = array();
		foreach ( $groups as $group ) {
			$members  = array();
			$vecs     = array();
			$newest   = null;
			foreach ( Groups::items( (int) $group->id, $fields ) as $member ) {
				$set = self::tokenize( $member->title . ' ' . $member->description );
				if ( $set ) {
					$members[] = $set;
					$vecs[]    = $with_vecs ? self::unit_vector( (string) ( $member->embedding ?? '' ) ) : null;
					unset( $member->embedding );
					$mts       = self::ts( (string) ( $member->published_at ?? '' ) );
					if ( null !== $mts && ( null === $newest || $mts > $newest ) ) {
						$newest = $mts;
					}
				}
			}
			if ( $members ) {
				$out[] = array(
					'gid'       => (int) $group->id,
					'members'   => $members,
					'vecs'      => $vecs,
					'newest_ts' => $newest,
				);
			}
		}
		return $out;
	}

	/**
	 * Best-matching group for a token set: the group whose closest member has
	 * the highest weighted similarity. Pure; testable.
	 *
	 * @param array<string,bool>                                                  $set    Candidate token set.
	 * @param array<int,array{gid:int,members:array<int,array<string,bool>>}>      $groups Groups with member token sets.
	 * @param array<string,float>                                                  $idf    Token weights.
	 * @return array{index:int,sim:float} Index into $groups (-1 if none) and its similarity.
	 */
	public static function best_group( array $set, array $groups, array $idf ): array {
		$best     = -1;
		$best_sim = 0.0;
		foreach ( $groups as $index => $group ) {
			$sim = 0.0;
			foreach ( $group['members'] as $member ) {
				$s = self::weighted_sim( $set, $member, $idf );
				if ( $s > $sim ) {
					$sim = $s;
				}
			}
			if ( $sim > $best_sim ) {
				$best_sim = $sim;
				$best     = (int) $index;
			}
		}
		return array(
			'index' => $best,
			'sim'   => $best_sim,
		);
	}

	/**
	 * Best-matching group using both signals: a group qualifies when any member
	 * is close enough lexically (weighted Jaccard ≥ $threshold) OR semantically
	 * (cosine of embeddings ≥ $emb_threshold). Among qualifying groups the one
	 * with the highest combined rank wins. Reduces to the lexical matcher when
	 * no vectors are supplied. Pure; testable.
	 *
	 * @param array<string,bool>                                                                     $set          Candidate token set.
	 * @param array<int,float>|null                                                                  $vec          Candidate embedding, or null.
	 * @param array<int,array{gid?:int,members:array<int,array<string,bool>>,vecs?:array<int,mixed>}> $groups       Groups with member tokens/vecs.
	 * @param array<string,float>                                                                     $idf          Token weights.
	 * @param float                                                                                   $threshold    Lexical join threshold.
	 * @param float                                                                                   $emb_threshold Cosine join threshold.
	 * @param int|null                                                                                $cand_ts      Candidate publish timestamp (for the recency gate), or null to disable it.
	 * @param float                                                                                   $span_secs    Max allowed distance in seconds between the candidate and a group's newest item (0 = no gate).
	 * @param bool                                                                                    $unit         Every vector comes from unit_vector().
	 * @return array{index:int,sim:float,qualifies:bool}
	 */
	public static function best_group_hybrid( array $set, ?array $vec, array $groups, array $idf, float $threshold, float $emb_threshold, ?int $cand_ts = null, float $span_secs = 0, bool $unit = false ): array {
		$best      = -1;
		$best_rank = -1.0;
		$qualifies = false;
		foreach ( $groups as $index => $group ) {
			// Recency gate: never join a group whose newest item is more than the
			// allowed span away in time — keeps old news out of a recent story.
			if ( $span_secs > 0 && null !== $cand_ts && isset( $group['newest_ts'] ) && null !== $group['newest_ts']
				&& abs( $cand_ts - (int) $group['newest_ts'] ) > $span_secs ) {
				continue;
			}
			$group_rank = -1.0;
			$group_qual = false;
			$mvecs      = $group['vecs'] ?? array();
			foreach ( $group['members'] as $mi => $member ) {
				$lex     = self::weighted_sim( $set, $member, $idf );
				$other   = null === $vec ? null : ( $mvecs[ $mi ] ?? null );
				$has_cos = null !== $other;
				$cos     = $has_cos ? ( $unit ? self::screened_cosine( $vec, $other, $emb_threshold ) : self::cosine( $vec, $other ) ) : 0.0;
				$rank    = max( $lex, $has_cos ? $cos : 0.0 );
				if ( $rank > $group_rank ) {
					$group_rank = $rank;
				}
				if ( $lex >= $threshold || ( $has_cos && $cos >= $emb_threshold ) ) {
					$group_qual = true;
				}
			}
			if ( $group_qual && $group_rank > $best_rank ) {
				$best_rank = $group_rank;
				$best      = (int) $index;
				$qualifies = true;
			}
		}
		return array(
			'index'     => $best,
			'sim'       => $best_rank < 0 ? 0.0 : $best_rank,
			'qualifies' => $qualifies,
		);
	}

	/**
	 * Cosine similarity of two equal-length numeric vectors. Pure; testable.
	 *
	 * @param array<int,float> $a First vector.
	 * @param array<int,float> $b Second vector.
	 */
	public static function cosine( array $a, array $b ): float {
		$a = array_values( $a );
		$b = array_values( $b );
		$n = min( count( $a ), count( $b ) );
		if ( 0 === $n ) {
			return 0.0;
		}
		$dot = 0.0;
		$na  = 0.0;
		$nb  = 0.0;
		for ( $i = 0; $i < $n; $i++ ) {
			$x    = (float) $a[ $i ];
			$y    = (float) $b[ $i ];
			$dot += $x * $y;
			$na  += $x * $x;
			$nb  += $y * $y;
		}
		if ( $na <= 0.0 || $nb <= 0.0 ) {
			return 0.0;
		}
		return $dot / ( sqrt( $na ) * sqrt( $nb ) );
	}

	/**
	 * Normalized-title signature: significant tokens, sorted, hashed. Two
	 * headlines that differ only in case, order or punctuation share a
	 * fingerprint; genuinely different stories do not. Pure; testable.
	 *
	 * @param string $title Item title.
	 */
	public static function fingerprint( string $title ): string {
		$set = array_keys( self::tokenize( $title ) );
		if ( ! $set ) {
			return '';
		}
		sort( $set );
		return sha1( implode( ' ', $set ) );
	}

	/**
	 * Normalize text into a set of significant tokens. Public for testing.
	 *
	 * @param string $text Title + description.
	 * @return array<string,bool>
	 */
	public static function tokenize( string $text ): array {
		$text  = strtolower( remove_accents( $text ) );
		$text  = preg_replace( '/[^a-z0-9 ]+/', ' ', $text );
		$words = preg_split( '/\s+/', trim( (string) $text ) );
		$stop  = self::stopwords();
		$set   = array();
		foreach ( (array) $words as $word ) {
			if ( isset( $stop[ $word ] ) ) {
				continue;
			}
			if ( ctype_digit( $word ) ) {
				// Keep 4-digit years (a strong story signal); drop other bare numbers.
				if ( ! preg_match( '/^(19|20)\d\d$/', $word ) ) {
					continue;
				}
			} elseif ( strlen( $word ) < 3 ) {
				continue;
			}
			$set[ $word ] = true;
		}
		return $set;
	}

	/**
	 * Inverse document frequency per token across the batch. Public for testing.
	 *
	 * @param array<int,array<string,bool>> $docs Token sets keyed by item id.
	 * @return array<string,float>
	 */
	public static function idf( array $docs ): array {
		$n  = max( 1, count( $docs ) );
		$df = array();
		foreach ( $docs as $set ) {
			foreach ( $set as $token => $_ ) {
				$df[ $token ] = ( $df[ $token ] ?? 0 ) + 1;
			}
		}
		$idf = array();
		foreach ( $df as $token => $count ) {
			$idf[ $token ] = log( 1 + ( $n / $count ) );
		}
		return $idf;
	}

	/**
	 * IDF-weighted Jaccard similarity of two token sets. Public for testing.
	 *
	 * @param array<string,bool>  $a   First set.
	 * @param array<string,bool>  $b   Second set.
	 * @param array<string,float> $idf Token weights.
	 */
	public static function weighted_sim( array $a, array $b, array $idf ): float {
		if ( ! $a || ! $b ) {
			return 0.0;
		}
		$inter = 0.0;
		$union = 0.0;
		foreach ( $a as $token => $_ ) {
			$w      = $idf[ $token ] ?? 0.0;
			$union += $w;
			if ( isset( $b[ $token ] ) ) {
				$inter += $w;
			}
		}
		foreach ( $b as $token => $_ ) {
			if ( ! isset( $a[ $token ] ) ) {
				$union += $idf[ $token ] ?? 0.0;
			}
		}
		return $union > 0 ? $inter / $union : 0.0;
	}

	/**
	 * Jaccard similarity of two token sets. Public for testing.
	 *
	 * @param array<string,bool> $a First set.
	 * @param array<string,bool> $b Second set.
	 */
	public static function jaccard( array $a, array $b ): float {
		if ( ! $a || ! $b ) {
			return 0.0;
		}
		$intersection = count( array_intersect_key( $a, $b ) );
		if ( 0 === $intersection ) {
			return 0.0;
		}
		$union = count( $a + $b );
		return $union ? $intersection / $union : 0.0;
	}

	/**
	 * Pick the most descriptive (longest) title as the group label.
	 *
	 * @param array<int,int>    $ids   Item ids in the cluster.
	 * @param array<int,object> $items All items.
	 */
	private static function label( array $ids, array $items ): string {
		$by_id = array();
		foreach ( $items as $item ) {
			$by_id[ (int) $item->id ] = $item;
		}
		$label = '';
		foreach ( $ids as $id ) {
			$title = (string) ( $by_id[ $id ]->title ?? '' );
			if ( mb_strlen( $title ) > mb_strlen( $label ) ) {
				$label = $title;
			}
		}
		return $label;
	}

	/**
	 * Small EN + PT stopword set.
	 *
	 * @return array<string,bool>
	 */
	private static function stopwords(): array {
		static $stop = null;
		if ( null !== $stop ) {
			return $stop;
		}
		$words = array(
			// EN.
			'the', 'and', 'for', 'are', 'with', 'that', 'this', 'from', 'have', 'has', 'was', 'will',
			'its', 'their', 'about', 'into', 'than', 'then', 'they', 'them', 'were', 'over', 'after',
			'what', 'when', 'which', 'while', 'your', 'you', 'our', 'not', 'but', 'can', 'could', 'would',
			'should', 'how', 'why', 'who', 'all', 'any', 'more', 'most', 'new', 'now', 'one', 'two',
			// PT.
			'que', 'com', 'para', 'uma', 'dos', 'das', 'por', 'mais', 'como', 'mas', 'foi', 'são', 'sao',
			'pelo', 'pela', 'isso', 'este', 'esta', 'esse', 'essa', 'seu', 'sua', 'nos', 'nas', 'aos',
			'sobre', 'entre', 'ser', 'ter', 'até', 'ate', 'também', 'tambem', 'sem', 'já',
		);
		$stop = array_fill_keys( $words, true );
		return $stop;
	}
}
