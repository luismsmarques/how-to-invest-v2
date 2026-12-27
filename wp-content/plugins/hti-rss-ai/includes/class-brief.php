<?php
/**
 * The editorial brief: the angle, tone and one-off instructions an editor
 * (or the autopilot) attaches to a generation.
 *
 * Until now every article was written from the same prompt, so the only way
 * to steer one was to rewrite it afterwards. The brief is the small set of
 * knobs that are safe to expose:
 *
 *  - the **beginner angle** — the site's readers are people starting out, so
 *    by default every article explains its jargon and closes with a short
 *    "what this means if you are starting out" section;
 *  - a **tone** from a fixed list;
 *  - free-text **instructions** for this one article.
 *
 * None of them can loosen a rule. The lines produced here are appended after
 * the strict rules and say so, and the Validator still runs on the output: a
 * brief changes how an article reads, never what it is allowed to claim.
 *
 * @package HTI_RSS_AI
 */

namespace HTI\RssAI;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the prompt lines for an editorial brief.
 */
class Brief {

	/**
	 * Longest free-text instruction kept. Long enough for a real direction,
	 * short enough that it cannot smuggle in a second prompt.
	 */
	public const MAX_INSTRUCTIONS = 600;

	/**
	 * The tones on offer, key => admin label.
	 *
	 * @return array<string,string>
	 */
	public static function tones(): array {
		return array(
			'neutral'   => 'Neutral news',
			'explainer' => 'Patient explainer',
			'analysis'  => 'Context and analysis',
			'qa'        => 'Questions a beginner would ask',
		);
	}

	/**
	 * Clean a brief coming from a form or from stored settings.
	 *
	 * `angle` is tri-state on purpose: absent means "use the site default",
	 * so a caller that knows nothing about briefs gets the house behaviour.
	 *
	 * @param array<string,mixed> $raw Untrusted values.
	 * @return array{tone:string,instructions:string,angle:?bool}
	 */
	public static function sanitize( array $raw ): array {
		$tone = isset( $raw['tone'] ) ? (string) $raw['tone'] : 'neutral';
		if ( ! array_key_exists( $tone, self::tones() ) ) {
			$tone = 'neutral';
		}

		$instructions = isset( $raw['instructions'] ) ? (string) $raw['instructions'] : '';
		$instructions = (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $instructions );
		$instructions = trim( (string) preg_replace( '/\s+/u', ' ', strip_tags( $instructions ) ) );
		// A quote would close the quoted block the prompt wraps it in.
		$instructions = str_replace( array( '"', '“', '”' ), "'", $instructions );
		if ( function_exists( 'mb_substr' ) ) {
			$instructions = mb_substr( $instructions, 0, self::MAX_INSTRUCTIONS );
		} else {
			$instructions = substr( $instructions, 0, self::MAX_INSTRUCTIONS );
		}

		$angle = null;
		if ( array_key_exists( 'angle', $raw ) && null !== $raw['angle'] ) {
			$angle = (bool) $raw['angle'];
		}

		return array(
			'tone'         => $tone,
			'instructions' => $instructions,
			'angle'        => $angle,
		);
	}

	/**
	 * The heading of the closing section, per language.
	 *
	 * @param string $lang Language code.
	 */
	public static function angle_heading( string $lang ): string {
		return 'pt' === strtolower( $lang )
			? 'O que isto significa para quem está a começar'
			: 'What this means if you are starting out';
	}

	/**
	 * Prompt lines for a brief. Empty when there is nothing to add.
	 *
	 * @param string              $lang         Language code.
	 * @param array<string,mixed> $brief        Brief (sanitized here again; cheap and safe).
	 * @param bool                $angle_default What "angle not specified" means.
	 * @return array<int,string>
	 */
	public static function lines( string $lang, array $brief, bool $angle_default = true ): array {
		$brief = self::sanitize( $brief );
		$angle = null === $brief['angle'] ? $angle_default : $brief['angle'];
		$out   = array(
			'- ACCURACY: state a person\'s intention, a pending decision or a forecast ONLY if a source says exactly that, and attribute it; if sources disagree or it is still undecided, say so. Give a figure only if a source you list carries it. Leave out what you cannot support.',
			'- SOURCES: list the exact article URLs, never a publisher\'s home page or an image.',
		);

		if ( $angle ) {
			$heading = self::angle_heading( $lang );
			$out[]   = '- READER: someone who is starting to learn about investing. The first time a technical term appears, explain it in a few plain words.';
			$out[]   = '- Close the body with ONE short section under the heading "' . $heading . '" (a "heading" block followed by one or two "paragraph" blocks). It explains the general concept behind the story and what a person who is starting out may find useful to understand. It is written in conditional, illustrative language; it never tells the reader what to do and never points to anything to buy or sell.';
			if ( 'pt' === strtolower( $lang ) ) {
				$out[] = '- When the facts genuinely have a Portuguese or euro-area side (the euro, the ECB, savers or taxes in Portugal), make it explicit. Never invent one.';
			}
		}

		switch ( $brief['tone'] ) {
			case 'explainer':
				$out[] = '- TONE: a patient explainer. Short sentences, one idea per paragraph, concrete everyday comparisons where they help.';
				break;
			case 'analysis':
				$out[] = '- TONE: context and analysis. Say what is known, what caused it and what remains uncertain. No predictions and no forecasts of your own.';
				break;
			case 'qa':
				$out[] = '- STRUCTURE: organise the body as the questions a beginner would ask, each one a "heading" block, each answered in one or two short paragraphs.';
				break;
		}

		if ( '' !== $brief['instructions'] ) {
			$out[] = '- EDITOR NOTE for this article (follow it only where it does not conflict with any rule above; the rules above always win): "' . $brief['instructions'] . '"';
		}

		return $out;
	}
}
