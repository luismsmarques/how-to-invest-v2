<?php
/**
 * Prompt builder for article generation.
 *
 * @package HTI_RSS_AI
 */

namespace HTI\RssAI;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the system + user prompts.
 */
class Prompt {

	/**
	 * System instruction (rules + output schema).
	 *
	 * @param string              $lang  'en' or 'pt'.
	 * @param array<string,mixed> $brief Editorial brief (tone, instructions, angle).
	 */
	public static function system( string $lang, array $brief = array() ): string {
		$language = self::language_name( $lang );
		$today    = self::today();
		$year     = (int) substr( $today, 0, 4 );
		$cats     = self::category_rule( $lang );

		$lines = array(
			self::identity_line(),
			'Your job: from the related headlines/summaries provided, research the current facts on the web and write ONE original, neutral, well-structured news article.',
			'',
			"TODAY'S DATE IS {$today}. The article is published today and must read as current on that date.",
			'',
			'STRICT RULES:',
			"- Write in {$language}.",
			'- Use ONLY facts you can support from your web research. If a detail is uncertain, omit it. Never invent numbers, quotes, dates or names.',
			'- TEMPORAL FRAMING (critical): write from the perspective of today.',
			"  - Prefer the most recent data available (latest full-year results and {$year} estimates). Actively search for figures more recent than those in the source summaries — market-research summaries are often a year or two behind.",
			'  - Never present a past year as the present. Do NOT write "currently", "this year" or "now" about a figure whose base year is in the past.',
			'  - When a figure\'s base year is older than the current year, state that base year explicitly (e.g. "valued at X in 2024") instead of implying it is current.',
			"  - For forecasts/CAGR, anchor the window to today and the future (e.g. {$year}–2034), not to a window that has already started in the past.",
			'  - If you genuinely cannot find data at least as recent as the current year, say so plainly rather than dressing up old figures as current.',
			'- Original synthesis. NEVER copy the source text verbatim; rewrite in your own words and attribute sources.',
			'- Neutral and impartial.',
		);
		foreach ( self::guard_lines() as $g ) {
			$lines[] = $g;
		}
		foreach ( Brief::lines( $lang, $brief, self::angle_default() ) as $b ) {
			$lines[] = $b;
		}
		$lines = array_merge(
			$lines,
			array(
				'- SEO + Google News friendly: a clear, factual headline; a concise meta description (max 155 characters); a short lead (dek); a well-structured body with short paragraphs and the occasional subheading.',
				'- Include the sources you actually used.',
				$cats,
				'',
			)
		);

		return implode(
			"\n",
			array_merge(
				$lines,
				array(
				'OUTPUT: respond with ONLY a JSON object (no markdown, no commentary) of this exact shape:',
				'{',
				'  "headline": string,',
				'  "slug": string (kebab-case, no accents),',
				'  "meta_description": string (<=155 chars),',
				'  "dek": string (1-2 sentence lead),',
				'  "body_blocks": [ { "type": "paragraph" | "heading", "text": string } ],',
				'  "suggested_category": string,',
				'  "tags": [string],',
				'  "sources": [ { "title": string, "url": string } ],',
				'  "lang": "' . $lang . '"',
				'}',
				)
			)
		);
	}

	/**
	 * Neutral identity line, with the optional house style appended.
	 */
	private static function identity_line(): string {
		$house = trim( (string) Settings::get( 'house_style', '' ) );
		$base  = '' !== $house ? $house : 'You are a professional news editor for an educational publication.';
		return $base;
	}

	/**
	 * Optional finance safety instructions, gated by the same toggles as the
	 * Validator so a general-news site can drop them.
	 *
	 * @return array<int,string>
	 */
	private static function guard_lines(): array {
		$out = array();
		if ( (int) Settings::get( 'guard_advice', 1 ) ) {
			$out[] = '- Educational and impartial: NO advice, NO recommendations, NO "buy/sell/should", NO price targets.';
		}
		if ( (int) Settings::get( 'guard_tickers', 1 ) ) {
			$out[] = '- Do NOT name specific stock tickers or push specific products/funds.';
		}
		if ( (int) Settings::get( 'guard_brokers', 1 ) ) {
			$out[] = '- BROKERS: never name a broker or trading platform (' . implode( ', ', Validator::BROKERS ) . ' or any other) in the headline, meta description, dek or body, including as the owner of a channel, report or analyst you cite. Say what it is instead ("a broker\'s channel", "uma análise de uma corretora"), so the reader still knows the source sells trading services. Its name belongs only in "sources". The one exception: the broker itself is the news (an outage, a sanction, its own results).';
		}
		return $out;
	}

	/**
	 * Human language name for a code (best-effort; falls back to the code).
	 *
	 * @param string $lang Language code.
	 */
	public static function language_name( string $lang ): string {
		$map = array(
			'en' => 'English',
			'pt' => 'European Portuguese (pt-PT)',
			'es' => 'Spanish',
			'fr' => 'French',
			'de' => 'German',
			'it' => 'Italian',
			'nl' => 'Dutch',
			'pl' => 'Polish',
			'br' => 'Brazilian Portuguese',
		);
		return $map[ strtolower( $lang ) ] ?? strtoupper( $lang );
	}

	/**
	 * User prompt from the group's items.
	 *
	 * @param object            $group Group row.
	 * @param array<int,object> $items Group items.
	 */
	public static function user( object $group, array $items ): string {
		$lines = array();
		foreach ( $items as $item ) {
			$line = '- ' . $item->title;
			$summary = trim( (string) $item->description );
			if ( '' !== $summary ) {
				$line .= ' — ' . wp_trim_words( $summary, 45 );
			}
			if ( ! empty( $item->link ) ) {
				$line .= ' (' . $item->link . ')';
			}
			$lines[] = $line;
		}

		$today = self::today();

		return "Topic: {$group->label}\n\nRelated headlines and summaries:\n" . implode( "\n", $lines )
			. "\n\nNote: the summaries above may be a year or two old. Research the latest facts about this topic on the web as of {$today}, prefer the most recent figures you can verify, and write the article exactly as specified in the system instruction.";
	}

	/**
	 * Supported YouTube → article types.
	 *
	 * @return array<string,string>
	 */
	public static function youtube_types(): array {
		return self::content_types();
	}

	/**
	 * The article formats offered for single-item generation (any draft).
	 *
	 * @return array<string,string>
	 */
	public static function content_types(): array {
		return array(
			'news'     => 'News',
			'quote'    => 'Quote',
			'tutorial' => 'Tutorial',
			'summary'  => 'Summary',
		);
	}

	/**
	 * The per-type intent line, phrased around a generic "topic/source" so it
	 * works for both a video transcript and a text news item.
	 *
	 * @param string $type news|quote|tutorial|summary.
	 */
	private static function type_intent( string $type ): string {
		$intent = array(
			'news'     => 'Write ONE original, neutral news-style article about the topic. Synthesise the key facts; do not copy the source wording.',
			'quote'    => 'Highlight the single most important point. Include a short, faithful quote (a sentence or two) clearly attributed to its source, then 2-4 short paragraphs of neutral context in plain language.',
			'tutorial' => 'Write an explainer that teaches the CONCEPTS behind the story, structured with clear subheadings and short sections. Explain ideas; never give instructions to buy or sell anything.',
			'summary'  => 'Write a concise summary followed by the key takeaways as short, scannable points (use heading + paragraph blocks). Neutral and clear.',
		);
		return $intent[ $type ] ?? $intent['news'];
	}

	/**
	 * System prompt for generating an article from a YouTube transcript.
	 *
	 * @param string              $lang  Language slug.
	 * @param string              $type  news|quote|tutorial|summary.
	 * @param array<string,mixed> $brief Editorial brief (tone, instructions, angle).
	 */
	public static function youtube_system( string $lang, string $type, array $brief = array() ): string {
		$language = self::language_name( $lang );
		$today    = self::today();
		$cats     = self::category_rule( $lang );

		$intent = array(
			'news'     => 'Write ONE original, neutral news-style article about the topic discussed in the video. Synthesise the key points; do not transcribe.',
			'quote'    => 'Highlight the single most insightful idea from the speaker. Include a short faithful quote (a sentence or two) clearly attributed to the speaker/channel, then 2-4 short paragraphs of neutral context explaining the idea in plain language.',
			'tutorial' => 'Write an explainer that teaches the CONCEPTS covered in the video, structured with clear subheadings and short steps/sections. Explain ideas; never give instructions to buy or sell anything.',
			'summary'  => 'Write a concise summary followed by the key takeaways as short, scannable points (use heading + paragraph blocks). Neutral and clear.',
		);
		$kind_line = $intent[ $type ] ?? $intent['news'];

		$lines = array(
			self::identity_line() . ' You are given the transcript of a YouTube video.',
			$kind_line,
			'',
			"TODAY'S DATE IS {$today}.",
			'',
			'STRICT RULES:',
			"- Write in {$language}.",
			'- Base the content ONLY on the transcript provided. Do not invent facts, numbers, quotes, dates or names that are not supported by the transcript.',
			'- Original wording. Except for a clearly-marked short quote (quote type only), never copy the transcript verbatim — rewrite in your own words.',
			'- Always attribute the source: reference the video and list it in "sources". Name the channel in the text too, unless the BROKERS rule below applies to it.',
			'- Neutral and impartial.',
		);
		foreach ( self::guard_lines() as $g ) {
			$lines[] = $g;
		}
		foreach ( Brief::lines( $lang, $brief, self::angle_default() ) as $b ) {
			$lines[] = $b;
		}
		$lines = array_merge(
			$lines,
			array(
				'- SEO friendly: a clear factual headline; a concise meta description (max 155 characters); a short lead (dek); well-structured short paragraphs with the occasional subheading.',
				'- The provided video MUST appear in "sources".',
				$cats,
				'',
				'OUTPUT: respond with ONLY a JSON object (no markdown, no commentary) of this exact shape:',
				'{',
				'  "headline": string,',
				'  "slug": string (kebab-case, no accents),',
				'  "meta_description": string (<=155 chars),',
				'  "dek": string (1-2 sentence lead),',
				'  "body_blocks": [ { "type": "paragraph" | "heading", "text": string } ],',
				'  "suggested_category": string,',
				'  "tags": [string],',
				'  "sources": [ { "title": string, "url": string } ],',
				'  "lang": "' . $lang . '"',
				'}',
			)
		);

		return implode( "\n", $lines );
	}

	/**
	 * User prompt: the video metadata + transcript.
	 *
	 * @param object $item       Item row (title, source, link).
	 * @param string $transcript Transcript text.
	 * @param string $type       Content type.
	 */
	public static function youtube_user( object $item, string $transcript, string $type ): string {
		// Cap the transcript to keep the request within a sane size.
		$transcript = trim( $transcript );
		if ( strlen( $transcript ) > 24000 ) {
			$transcript = substr( $transcript, 0, 24000 ) . ' […]';
		}
		$channel = (string) ( $item->source ?? '' );
		$title   = (string) ( $item->title ?? '' );
		$link    = (string) ( $item->link ?? '' );

		return "Content type: {$type}\n"
			. "Video title: {$title}\n"
			. "Channel: {$channel}\n"
			. "Video URL: {$link}\n\n"
			. "Transcript:\n\"\"\"\n{$transcript}\n\"\"\"\n\n"
			. 'Write the article exactly as specified in the system instruction, and include this video in "sources".';
	}

	/**
	 * System prompt for generating an article from a SINGLE news item (any
	 * draft), grounded with web search. Transcript-agnostic.
	 *
	 * @param string              $lang  Language slug.
	 * @param string              $type  news|quote|tutorial|summary.
	 * @param array<string,mixed> $brief Editorial brief (tone, instructions, angle).
	 */
	public static function item_system( string $lang, string $type, array $brief = array() ): string {
		$language = self::language_name( $lang );
		$today    = self::today();
		$cats     = self::category_rule( $lang );

		$lines = array(
			self::identity_line() . ' You are given a single source news item (its headline and summary) and can use web search to research the topic.',
			self::type_intent( $type ),
			'',
			"TODAY'S DATE IS {$today}.",
			'',
			'STRICT RULES:',
			"- Write in {$language}.",
			'- Research the topic using reliable, recent sources; base every fact, number, quote, date and name ONLY on the provided source item and the search results. Do not invent anything.',
			'- Original wording. Except for a clearly-marked short quote (quote type only), never copy the source verbatim — rewrite in your own words.',
			'- Always attribute your sources: put the URLs you actually used in "sources", and ALWAYS include the original source item there too.',
			'- Neutral and impartial.',
		);
		foreach ( self::guard_lines() as $g ) {
			$lines[] = $g;
		}
		foreach ( Brief::lines( $lang, $brief, self::angle_default() ) as $b ) {
			$lines[] = $b;
		}
		$lines = array_merge(
			$lines,
			array(
				'- SEO friendly: a clear factual headline; a concise meta description (max 155 characters); a short lead (dek); well-structured short paragraphs with the occasional subheading.',
				'- The provided source item MUST appear in "sources".',
				$cats,
				'',
				'OUTPUT: respond with ONLY a JSON object (no markdown, no commentary) of this exact shape:',
				'{',
				'  "headline": string,',
				'  "slug": string (kebab-case, no accents),',
				'  "meta_description": string (<=155 chars),',
				'  "dek": string (1-2 sentence lead),',
				'  "body_blocks": [ { "type": "paragraph" | "heading", "text": string } ],',
				'  "suggested_category": string,',
				'  "tags": [string],',
				'  "sources": [ { "title": string, "url": string } ],',
				'  "lang": "' . $lang . '"',
				'}',
			)
		);

		return implode( "\n", $lines );
	}

	/**
	 * User prompt: the single item's metadata + summary as the seed to research.
	 *
	 * @param object $item Item row (title, source, link, description).
	 * @param string $type Content type.
	 */
	public static function item_user( object $item, string $type ): string {
		$title   = (string) ( $item->title ?? '' );
		$source  = (string) ( $item->source ?? '' );
		$link    = (string) ( $item->link ?? '' );
		$summary = trim( (string) ( $item->description ?? '' ) );
		if ( strlen( $summary ) > 4000 ) {
			$summary = substr( $summary, 0, 4000 ) . ' […]';
		}

		return "Content type: {$type}\n"
			. "Source headline: {$title}\n"
			. "Publisher: {$source}\n"
			. "Source URL: {$link}\n\n"
			. "Source summary:\n\"\"\"\n{$summary}\n\"\"\"\n\n"
			. 'Research this topic with web search and write the article exactly as specified in the system instruction. Include the source URL in "sources".';
	}

	/**
	 * Whether the beginner angle applies when a brief does not say.
	 *
	 * The switch lives with the autopilot settings because it is one editorial
	 * decision for the whole site, not a per-model knob.
	 */
	private static function angle_default(): bool {
		return class_exists( __NAMESPACE__ . '\\Autopilot' ) ? Autopilot::angle_default() : true;
	}

	/**
	 * The JSON shape every generator asks for.
	 *
	 * @param string $lang Language slug.
	 * @return array<int,string>
	 */
	private static function output_shape( string $lang ): array {
		return array(
			'OUTPUT: respond with ONLY a JSON object (no markdown, no commentary) of this exact shape:',
			'{',
			'  "headline": string,',
			'  "slug": string (kebab-case, no accents),',
			'  "meta_description": string (<=155 chars),',
			'  "dek": string (1-2 sentence lead),',
			'  "body_blocks": [ { "type": "paragraph" | "heading", "text": string } ],',
			'  "suggested_category": string,',
			'  "tags": [string],',
			'  "sources": [ { "title": string, "url": string } ],',
			'  "lang": "' . $lang . '"',
			'}',
		);
	}

	/**
	 * System prompt for the daily summary: one article that walks a beginner
	 * through the day's main stories.
	 *
	 * It is deliberately not a list of headlines. A list is what every feed
	 * reader already shows; the reason for the page to exist is that each
	 * theme is explained, in a few sentences, to someone who would not have
	 * understood the headline.
	 *
	 * @param string              $lang  Language slug.
	 * @param array<string,mixed> $brief Editorial brief.
	 */
	public static function summary_system( string $lang, array $brief = array() ): string {
		$language = self::language_name( $lang );
		$today    = self::today();

		$lines = array(
			self::identity_line() . ' You are given the main stories of the last 24 hours, each as a topic with a few source headlines, and can use web search to check the facts.',
			'Your job: write ONE original daily summary that explains what happened in the markets and the economy today to someone who is starting to learn about investing.',
			'',
			"TODAY'S DATE IS {$today}. The summary is published today.",
			'',
			'STRICT RULES:',
			"- Write in {$language}.",
			'- Cover the three to five most important topics provided, not all of them. One "heading" block per topic, followed by one or two short "paragraph" blocks: what happened, then why it matters in general terms.',
			'- Use ONLY facts you can support from the provided items and your web research. If a detail is uncertain, omit it. Never invent numbers, quotes, dates or names.',
			'- Original wording. NEVER copy the source text verbatim.',
			'- Neutral and impartial. No predictions of your own.',
			'- The headline names the two or three main themes of the day; it is not a generic "daily summary" title.',
		);
		foreach ( self::guard_lines() as $g ) {
			$lines[] = $g;
		}
		foreach ( Brief::lines( $lang, $brief, self::angle_default() ) as $b ) {
			$lines[] = $b;
		}
		$lines[] = '- SEO friendly: a concise meta description (max 155 characters) and a short lead (dek).';
		$lines[] = '- Include the sources you actually used.';
		$lines[] = self::category_rule( $lang );
		$lines[] = '';

		return implode( "\n", array_merge( $lines, self::output_shape( $lang ) ) );
	}

	/**
	 * User prompt for the daily summary.
	 *
	 * @param array<int,array{label:string,size:int,items:array<int,array{title:string,source:string,link:string}>}> $topics Topics, most covered first.
	 */
	public static function summary_user( array $topics ): string {
		$lines = array();
		$n     = 0;
		foreach ( $topics as $topic ) {
			++$n;
			$lines[] = $n . '. ' . $topic['label'] . ' (' . (int) $topic['size'] . ' source items)';
			foreach ( $topic['items'] as $item ) {
				$line = '   - ' . $item['title'];
				if ( '' !== $item['source'] ) {
					$line .= ' — ' . $item['source'];
				}
				if ( '' !== $item['link'] ) {
					$line .= ' (' . $item['link'] . ')';
				}
				$lines[] = $line;
			}
		}
		$today = self::today();

		return "Main topics of the last 24 hours, most covered first:\n" . implode( "\n", $lines )
			. "\n\nCheck the latest facts on the web as of {$today} and write the daily summary exactly as specified in the system instruction.";
	}

	/**
	 * The rules the generated illustration must obey, whatever route produced
	 * the brief.
	 *
	 * Worth stating plainly why this list is long: Imagen's :predict endpoint
	 * took a `personGeneration => dont_allow` parameter, and Gemini's
	 * :generateContent does not. Moving off the retired Imagen models means the
	 * only guard left against a recognisable face on a news article is the
	 * prompt, so the prompt has to carry it.
	 *
	 * @return array<int,string>
	 */
	private static function image_rules(): array {
		return array(
			'Absolutely NO text, NO words, NO letters, NO numbers, NO logos, NO watermarks, NO readable charts.',
			'NO real, recognizable or identifiable people of any kind — no public figures, no likenesses, no faces that could be matched to a person. If a human figure is needed, keep it anonymous: seen from behind, in silhouette, cropped, or far enough away that no face is legible.',
			'No brand marks, no company names, no ticker symbols, no flags identifying an institution.',
			'Wide 16:9 composition.',
		);
	}

	/**
	 * The house style every illustration shares.
	 */
	private static function image_style(): string {
		return 'Modern, clean, professional editorial illustration for a financial-news site. '
			. 'Cinematic soft lighting, subtle depth, generous negative space. '
			. 'Colour palette: deep navy blue (#1C2150) with warm coral (#FF6B5E) accents.';
	}

	/**
	 * Prompt for the featured-image illustration.
	 *
	 * Given a brief, the illustration is drawn from that description of a scene
	 * rather than from the article's headline — which is the whole point of the
	 * brief, since a described scene is not a derivative of the photograph it
	 * was described from. Without one it degrades to the headline, as before.
	 *
	 * @param array<string,mixed>      $data  Validated article (headline/tags/category).
	 * @param array<string,mixed>|null $brief Image brief, when one was obtained.
	 */
	public static function image_prompt( array $data, ?array $brief = null ): string {
		$scene = ( null !== $brief ) ? trim( Image_Brief::to_text( $brief ) ) : '';

		if ( '' === $scene ) {
			$headline = trim( (string) ( $data['headline'] ?? '' ) );
			$topic    = trim( (string) ( $data['suggested_category'] ?? '' ) );
			$subject  = '' !== $topic ? $topic . ' — ' . $headline : $headline;
			$scene    = 'Subject: ' . $subject . '.';
		}

		return 'Draw this scene as an original illustration: ' . $scene . ' '
			. self::image_style() . ' '
			. implode( ' ', self::image_rules() ) . ' '
			. 'Do not copy any existing photograph; interpret the description freely.';
	}

	/**
	 * Prompt for image-to-image: restyle the feed photo into the branded
	 * illustration. The rescue route, used only when drawing from the brief
	 * failed.
	 *
	 * @param array<string,mixed>      $data  Validated article (headline/category).
	 * @param array<string,mixed>|null $brief Image brief, when one was obtained.
	 */
	public static function image_edit_prompt( array $data, ?array $brief = null ): string {
		$headline = trim( (string) ( $data['headline'] ?? '' ) );
		$topic    = trim( (string) ( $data['suggested_category'] ?? '' ) );
		$subject  = '' !== $topic ? $topic . ' — ' . $headline : $headline;
		$scene    = ( null !== $brief ) ? trim( Image_Brief::to_text( $brief ) ) : '';

		return 'Using the attached photo only as a loose reference for the scene, create a new, clean editorial illustration '
			. 'for a financial-news article about: "' . $subject . '". '
			. ( '' !== $scene ? $scene . ' ' : '' )
			. 'Keep the general subject, but redraw it — do not reproduce the photograph. '
			. self::image_style() . ' '
			. implode( ' ', self::image_rules() );
	}

	/**
	 * Build the "choose a category" instruction from the news_category terms
	 * that exist in the article's language. Returns '' (no constraint) when the
	 * taxonomy or its terms aren't available, so generation never breaks.
	 *
	 * @param string $lang 'en' or 'pt'.
	 */
	private static function category_rule( string $lang ): string {
		$taxonomy = Settings::taxonomy();
		if ( ! function_exists( 'get_terms' ) || '' === $taxonomy ) {
			return '';
		}
		$terms = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $terms ) || empty( $terms ) ) {
			return '';
		}

		// Prefer terms in the article's language when Polylang exposes it;
		// otherwise list every term name (both languages co-exist in the list).
		$names = array();
		foreach ( $terms as $term ) {
			if ( function_exists( 'pll_get_term_language' ) ) {
				$tl = pll_get_term_language( (int) $term->term_id );
				if ( $tl && $tl !== $lang ) {
					continue;
				}
			}
			$names[] = $term->name;
		}
		if ( empty( $names ) ) {
			foreach ( $terms as $term ) {
				$names[] = $term->name;
			}
		}
		$names = array_values( array_unique( $names ) );

		return '- CATEGORY: set "suggested_category" to EXACTLY one of these existing category names, copied verbatim (do not invent new ones): '
			. implode( '; ', $names ) . '.';
	}

	/**
	 * Current date in the site's timezone, formatted for the prompt.
	 *
	 * @return string e.g. "2026-06-19 (19 June 2026)".
	 */
	private static function today(): string {
		if ( function_exists( 'wp_date' ) ) {
			$iso   = (string) wp_date( 'Y-m-d' );
			$human = (string) wp_date( 'j F Y' );
		} else {
			$iso   = gmdate( 'Y-m-d' );
			$human = gmdate( 'j F Y' );
		}
		return "{$iso} ({$human})";
	}
}
