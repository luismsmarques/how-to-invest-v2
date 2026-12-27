<?php
/**
 * Is this headline worth an article on a site for beginners?
 *
 * The feeds carry a lot that is not news for this audience: quarterly fund
 * commentary, automatic "futures rose during the session" lines, livestream
 * and trailer uploads, stock-tip hype and even football clubs. Coverage alone
 * cannot tell them apart — such items repeat, so they group well. The autopilot
 * and the daily summary ask here first. Hand-made articles are not filtered:
 * an editor who picks a group has already decided.
 *
 * Pure: no WordPress calls.
 *
 * @package HTI_RSS_AI
 */

namespace HTI\RssAI;

defined( 'ABSPATH' ) || exit;

final class Newsworthy {

	/** Headlines that are never an article, whatever they mention. */
	private const NOISE = array(
		'/\bQ[1-4]\s*(?:FY)?\s*20\d\d\b.*\b(?:commentary|review|letter|update|transcript|presentation)\b/iu',
		'/\b(?:earnings call|call transcript|fund commentary)\b/iu',
		'/^futuros?\s+d\p{L}+\b.*\b(?:em alta|em baixa)\b/iu',
		'/^(?:especial:\s*)?live\b/iu',
		'/\btrailer\s*$/iu',
		'/^abertura do mercado\b/iu',
		'/\|\s*XTB\b/iu',
		'/\b(?:this stock|these stocks|buy every|buy now|stocks? to buy)\b/iu',
		'/\b(?:futebol|esporte|sporting|football|soccer)\s+clube?s?\b/iu',
		'/\b(?:FC|SC|AFC|CF)\b/u',
	);

	/** What a beginner's money touches directly. Counts double. */
	private const CORE = '/(?<!\p{L})(?:interest rates?|rate (?:cut|hike|decision)s?|inflation|savings?|pensions?|retire\p{L}*|mortgages?|index funds?|etfs?|tax(?:es)?|dividends?|deposits?|central bank|ecb|the fed|federal reserve|juros?|infla[cç][aã]o|poupan[cç]as?|aforro|dep[oó]sitos?|euribor|pens[oõ]es|reforma|cr[eé]dito|habita[cç][aã]o|impostos?|irs|ppr|dividendos?|bce|fed|banco central)(?!\p{L})/iu';

	/** Markets and the economy in general. */
	private const GENERAL = '/(?<!\p{L})(?:stock markets?|stocks?|shares|wall street|nasdaq|dow|s&p|bonds?|treasur(?:y|ies)|tariffs?|trade|gdp|recession|econom\p{L}*|jobs|unemployment|wages|oil|gold|ipo|crypto\p{L}*|bitcoin|earnings|dollar|euro|markets?|invest\p{L}*|bolsas?|mercados?|a[cç][oõ]es|obriga[cç][oõ]es|tarifas?|pib|recess[aã]o|desemprego|sal[aá]rios?|petr[oó]leo|ouro|criptomoedas?|d[oó]lar|or[cç]amento)(?!\p{L})/iu';

	/**
	 * Whether a headline is noise for this site.
	 *
	 * @param string $title Headline.
	 */
	public static function is_noise( string $title ): bool {
		$title = self::clean( $title );
		foreach ( self::NOISE as $pattern ) {
			if ( 1 === preg_match( $pattern, $title ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * How close a headline is to what this site is about: 0 (not at all) to 3.
	 *
	 * An empty headline scores 1: there is nothing to judge it by, and a group
	 * with no label must not vanish because of it.
	 *
	 * @param string $title Headline.
	 */
	public static function interest( string $title ): int {
		$title = self::clean( $title );
		if ( '' === $title ) {
			return 1;
		}
		if ( self::is_noise( $title ) ) {
			return 0;
		}
		return ( 1 === preg_match( self::CORE, $title ) ? 2 : 0 ) + ( 1 === preg_match( self::GENERAL, $title ) ? 1 : 0 );
	}

	/**
	 * Decode entities and collapse whitespace, so `S&amp;P` reads as `S&P`.
	 *
	 * @param string $title Headline.
	 */
	private static function clean( string $title ): string {
		$title = html_entity_decode( $title, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $title ) );
	}
}
