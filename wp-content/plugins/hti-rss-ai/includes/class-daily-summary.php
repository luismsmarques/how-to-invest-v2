<?php
/**
 * The daily summary: one article per language that explains the day.
 *
 * The groups already say what the day's stories were — each one is a set of
 * feeds running the same news. The summary takes the most covered of the last
 * 24 hours, hands them to the model with their headlines, and asks for a
 * short explained walk through the three to five that matter.
 *
 * It goes through the same gates as every other article: grounded research,
 * the Validator, and the review status. A summary is not a lighter kind of
 * article for the purposes of what it may claim.
 *
 * Groups are read, never consumed. A story can be in the summary and still be
 * written up on its own afterwards; marking it "generated" here would take it
 * away from the editor and from the autopilot's article quota.
 *
 * @package HTI_RSS_AI
 */

namespace HTI\RssAI;

defined( 'ABSPATH' ) || exit;

/**
 * Builds and stores the daily summary.
 */
class Daily_Summary {

	/**
	 * How far back "today" reaches. A day, not the calendar date: the summary
	 * is written in the morning, when the calendar day has barely started.
	 */
	public const WINDOW = 86400;

	/**
	 * Fewer distinct stories than this is not a day worth summarising.
	 */
	public const MIN_TOPICS = 3;

	/**
	 * Topics handed to the model (it is asked to choose three to five).
	 */
	public const MAX_TOPICS = 8;

	/**
	 * Headlines listed under each topic.
	 */
	public const ITEMS_PER_TOPIC = 3;

	/**
	 * Generate today's summary for a language.
	 *
	 * @param string              $lang  Language slug.
	 * @param array<string,mixed> $brief Editorial brief.
	 * @return int|\WP_Error New post id, or error. `rssai_summary_thin` means
	 *                       there was not enough news, which is not a failure.
	 */
	public static function generate( string $lang, array $brief = array() ) {
		$lang = Settings::valid_lang( $lang );

		if ( ! post_type_exists( Settings::post_type() ) ) {
			return new \WP_Error( 'rssai_no_type', __( 'The configured target post type does not exist — pick one in Settings.', 'hti-rss-ai' ) );
		}
		if ( ! Gemini_Client::available() ) {
			return new \WP_Error( 'rssai_no_key', __( 'No Gemini API key configured.', 'hti-rss-ai' ) );
		}
		if ( Generator::over_daily_limit() ) {
			return new \WP_Error( 'rssai_limit', __( 'Daily generation limit reached.', 'hti-rss-ai' ) );
		}

		$now    = (int) strtotime( current_time( 'mysql' ) );
		$groups = self::recent_groups( Groups::all( '' ), $lang, $now );
		$topics = array();
		foreach ( array_slice( $groups, 0, self::MAX_TOPICS ) as $group ) {
			$topics[] = self::topic( $group, Groups::items( (int) $group->id, array( 'id', 'title', 'source', 'link' ) ) );
		}
		$topics = array_values( array_filter( $topics, static fn( $topic ) => ! empty( $topic['items'] ) ) );

		if ( count( $topics ) < self::MIN_TOPICS ) {
			return new \WP_Error( 'rssai_summary_thin', __( 'Not enough stories in the last 24 hours for a daily summary.', 'hti-rss-ai' ) );
		}

		$result = Gemini_Client::generate_grounded( Prompt::summary_system( $lang, $brief ), Prompt::summary_user( $topics ) );
		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$data = Gemini_Client::extract_json( $result['text'] );
		if ( null === $data ) {
			return new \WP_Error( 'rssai_parse', __( 'Could not parse the model output as JSON.', 'hti-rss-ai' ) );
		}
		if ( empty( $data['sources'] ) && ! empty( $result['sources'] ) ) {
			$data['sources'] = $result['sources'];
		}
		// Guarantee attribution of what the summary was built from.
		$data['sources'] = Sources::clean( self::merge_sources( (array) ( $data['sources'] ?? array() ), $topics ), array( Sources::class, 'resolve' ) );

		$valid = Validator::validate( $data, $lang );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}

		$post_id = self::create_post( $data, $lang, $topics );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		// Best-effort illustration; there is no feed photo for a summary, so
		// the row carries none and the brief is drafted from the headline.
		Featured_Image::maybe_generate( $post_id, $data, (object) array( 'image_url' => '' ), $lang );

		Generator::bump_daily();
		return $post_id;
	}

	/**
	 * The stories of the window, most covered first. Pure.
	 *
	 * @param array<int,object> $groups All groups (any status).
	 * @param string            $lang   Language.
	 * @param int               $now    Now on the site clock.
	 * @return array<int,object>
	 */
	public static function recent_groups( array $groups, string $lang, int $now ): array {
		$out = array();
		foreach ( $groups as $group ) {
			if ( (string) ( $group->lang ?? '' ) !== $lang ) {
				continue;
			}
			if ( ! in_array( (string) ( $group->status ?? '' ), array( 'open', 'generated' ), true ) ) {
				continue; // Dismissed by an editor: not news.
			}
			$updated = strtotime( (string) ( $group->updated_at ?? '' ) );
			if ( false === $updated || ( $now - (int) $updated ) > self::WINDOW || (int) ( $group->size ?? 0 ) < 1 ) {
				continue;
			}
			if ( 0 === Newsworthy::interest( (string) ( $group->label ?? '' ) ) ) {
				continue; // Fund commentary, livestreams, football: not this site's news.
			}
			$out[] = $group;
		}
		usort(
			$out,
			static function ( $a, $b ) {
				$by_interest = Newsworthy::interest( (string) ( $b->label ?? '' ) ) <=> Newsworthy::interest( (string) ( $a->label ?? '' ) );
				if ( 0 !== $by_interest ) {
					return $by_interest;
				}
				$by_size = (int) $b->size <=> (int) $a->size;
				return 0 !== $by_size ? $by_size : ( (int) $b->id <=> (int) $a->id );
			}
		);
		return $out;
	}

	/**
	 * One topic for the prompt. Pure.
	 *
	 * @param object            $group Group row.
	 * @param array<int,object> $items Its items.
	 * @return array{label:string,size:int,items:array<int,array{title:string,source:string,link:string}>}
	 */
	public static function topic( object $group, array $items ): array {
		$list = array();
		foreach ( $items as $item ) {
			if ( count( $list ) >= self::ITEMS_PER_TOPIC ) {
				break;
			}
			$title = trim( (string) ( $item->title ?? '' ) );
			if ( '' === $title || Newsworthy::is_noise( $title ) ) {
				continue;
			}
			$list[] = array(
				'title'  => $title,
				'source' => trim( (string) ( $item->source ?? '' ) ),
				'link'   => trim( (string) ( $item->link ?? '' ) ),
			);
		}
		$label = trim( (string) ( $group->label ?? '' ) );
		if ( '' === $label && $list ) {
			$label = $list[0]['title'];
		}
		return array(
			'label' => $label,
			'size'  => (int) ( $group->size ?? count( $list ) ),
			'items' => $list,
		);
	}

	/**
	 * The model's sources, followed by the feed items the summary was built
	 * from, without duplicates. Pure.
	 *
	 * @param array<int,mixed>                      $sources Sources from the model.
	 * @param array<int,array<string,mixed>>        $topics  Topics given to it.
	 * @return array<int,array{title:string,url:string}>
	 */
	public static function merge_sources( array $sources, array $topics ): array {
		$out  = array();
		$seen = array();
		$add  = static function ( string $title, string $url ) use ( &$out, &$seen ): void {
			$url = trim( $url );
			$key = strtolower( rtrim( $url, '/' ) );
			if ( '' === $url || isset( $seen[ $key ] ) ) {
				return;
			}
			$seen[ $key ] = true;
			$out[]        = array(
				'title' => trim( $title ),
				'url'   => $url,
			);
		};

		foreach ( $sources as $source ) {
			if ( is_array( $source ) && ! empty( $source['url'] ) ) {
				$add( (string) ( $source['title'] ?? '' ), (string) $source['url'] );
			}
		}
		foreach ( $topics as $topic ) {
			foreach ( (array) ( $topic['items'] ?? array() ) as $item ) {
				$title = trim( ( (string) ( $item['source'] ?? '' ) ) . ' — ' . ( (string) ( $item['title'] ?? '' ) ), " \u{2014}" );
				$add( $title, (string) ( $item['link'] ?? '' ) );
			}
		}
		return $out;
	}

	/**
	 * Create the post in the review status.
	 *
	 * @param array<string,mixed>            $data   Validated article.
	 * @param string                         $lang   Language.
	 * @param array<int,array<string,mixed>> $topics Topics it was built from.
	 * @return int|\WP_Error
	 */
	private static function create_post( array $data, string $lang, array $topics ) {
		$content  = Generator::blocks_to_html( (array) $data['body_blocks'] );
		$content .= Generator::sources_html( (array) ( $data['sources'] ?? array() ), $lang );
		$content .= Generator::disclaimer_html( $lang );

		$post_id = wp_insert_post(
			wp_slash(
				array(
					'post_type'    => Settings::post_type(),
					'post_status'  => Settings::post_status(),
					'post_author'  => Settings::post_author(),
					'post_title'   => sanitize_text_field( (string) $data['headline'] ),
					'post_name'    => sanitize_title( (string) ( $data['slug'] ?? $data['headline'] ) ),
					'post_content' => $content,
					'post_excerpt' => sanitize_text_field( (string) ( $data['dek'] ?? $data['meta_description'] ?? '' ) ),
				)
			),
			true
		);
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}
		$post_id = (int) $post_id;

		update_post_meta( $post_id, 'rssai_source_kind', 'daily_summary' );
		update_post_meta( $post_id, 'rssai_content_type', 'summary' );
		update_post_meta( $post_id, 'rssai_summary_date', current_time( 'Y-m-d' ) );
		update_post_meta( $post_id, 'rssai_summary_topics', array_values( array_map( static fn( $topic ) => (string) $topic['label'], $topics ) ) );
		update_post_meta( $post_id, 'rssai_lang', $lang );
		update_post_meta( $post_id, 'rssai_sources', array_values( (array) ( $data['sources'] ?? array() ) ) );
		update_post_meta( $post_id, 'rssai_model', (string) Settings::get( 'gemini_model', '' ) );
		update_post_meta( $post_id, 'rssai_generated_at', current_time( 'mysql' ) );
		update_post_meta( $post_id, '_rssai_meta_description', sanitize_text_field( (string) ( $data['meta_description'] ?? '' ) ) );

		$taxonomy = Settings::taxonomy();
		if ( ! empty( $data['suggested_category'] ) && '' !== $taxonomy ) {
			$term = get_term_by( 'name', sanitize_text_field( (string) $data['suggested_category'] ), $taxonomy );
			if ( $term instanceof \WP_Term ) {
				wp_set_object_terms( $post_id, array( (int) $term->term_id ), $taxonomy );
			}
		}

		if ( function_exists( 'pll_set_post_language' ) ) {
			pll_set_post_language( $post_id, $lang );
		}

		return $post_id;
	}
}
