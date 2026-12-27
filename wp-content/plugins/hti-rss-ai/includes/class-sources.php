<?php
/**
 * The list of sources under an article: real pages only.
 *
 * The model's own list is unreliable in three ways seen in production (27 Dec
 * 2026): a publisher's home page instead of the article, Google's temporary
 * grounding redirects (which expire), and links to images. A reader cannot
 * check a claim against any of them.
 *
 * @package HTI_RSS_AI
 */

namespace HTI\RssAI;

defined( 'ABSPATH' ) || exit;

final class Sources {

	/** Host of the temporary links Gemini's grounding returns. */
	private const REDIRECT_HOST = 'vertexaisearch.cloud.google.com';

	/** Redirects resolved per article, so a slow host cannot stall the job. */
	private const MAX_RESOLVE = 6;

	/**
	 * Keep what a reader can open and check; drop the rest. Pure, given the
	 * resolver.
	 *
	 * @param array<int,mixed> $sources  Sources as {title,url}.
	 * @param callable|null    $resolver Turns a temporary redirect into its real
	 *                                   address, or '' — null drops them.
	 * @return array<int,array{title:string,url:string}>
	 */
	public static function clean( array $sources, ?callable $resolver = null ): array {
		$out      = array();
		$seen     = array();
		$resolved = 0;
		foreach ( $sources as $source ) {
			if ( ! is_array( $source ) || empty( $source['url'] ) || ! is_string( $source['url'] ) ) {
				continue;
			}
			$url = trim( html_entity_decode( $source['url'], ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ); // Feeds store `&amp;`.
			if ( self::is_redirect( $url ) ) {
				if ( null === $resolver || $resolved >= self::MAX_RESOLVE ) {
					continue;
				}
				++$resolved;
				$url = trim( (string) $resolver( $url ) );
			}
			$url = self::strip_tracking( $url );
			if ( ! self::is_page( $url ) ) {
				continue;
			}
			$key = strtolower( rtrim( $url, '/' ) );
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$out[]        = array(
				'title' => trim( (string) ( $source['title'] ?? '' ) ),
				'url'   => $url,
			);
		}
		return $out;
	}

	/**
	 * Feed items as sources. Pure.
	 *
	 * @param array<int,object> $items Items of the group.
	 * @param int               $max   At most this many.
	 * @return array<int,array{title:string,url:string}>
	 */
	public static function from_items( array $items, int $max = 5 ): array {
		$out = array();
		foreach ( $items as $item ) {
			$url = trim( (string) ( $item->link ?? '' ) );
			if ( '' === $url || count( $out ) >= $max ) {
				continue;
			}
			$out[] = array(
				'title' => trim( trim( (string) ( $item->source ?? '' ) ) . ' — ' . trim( (string) ( $item->title ?? '' ) ), " \u{2014}" ),
				'url'   => $url,
			);
		}
		return $out;
	}

	/**
	 * Follow one temporary redirect, without downloading the page behind it.
	 *
	 * @param string $url Redirect address.
	 * @return string The real address, or ''.
	 */
	public static function resolve( string $url ): string {
		$response = wp_safe_remote_head(
			$url,
			array(
				'timeout'     => 5,
				'redirection' => 0,
			)
		);
		if ( is_wp_error( $response ) ) {
			return '';
		}
		$target = wp_remote_retrieve_header( $response, 'location' );
		$target = is_array( $target ) ? (string) reset( $target ) : (string) $target;
		return self::is_redirect( $target ) ? '' : $target;
	}

	/**
	 * Whether a URL is one of Google's temporary grounding links.
	 *
	 * @param string $url Address.
	 */
	private static function is_redirect( string $url ): bool {
		return self::REDIRECT_HOST === strtolower( (string) parse_url( $url, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- pure, tested without WordPress.
	}

	/**
	 * Whether a URL is a specific page: http(s), not a home page, not a file
	 * nobody can read a claim in.
	 *
	 * @param string $url Address.
	 */
	private static function is_page( string $url ): bool {
		$parts = parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- as above.
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || ! in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) ) {
			return false;
		}
		$path = trim( (string) ( $parts['path'] ?? '' ), '/' );
		if ( '' === $path && empty( $parts['query'] ) ) {
			return false;
		}
		return 1 !== preg_match( '/\.(?:jpe?g|png|gif|webp|svg|mp4)$/i', $path );
	}

	/**
	 * Remove campaign parameters, so the same page is not listed twice.
	 *
	 * @param string $url Address.
	 */
	private static function strip_tracking( string $url ): string {
		$at = strpos( $url, '?' );
		if ( false === $at ) {
			return $url;
		}
		$query = explode( '#', substr( $url, $at + 1 ), 2 )[0];
		$keep  = array_filter(
			explode( '&', $query ),
			static fn( string $pair ): bool => '' !== $pair && 1 !== preg_match( '/^(?:utm_|at_|syn-|fbclid|gclid)/i', $pair )
		);
		return substr( $url, 0, $at ) . ( $keep ? '?' . implode( '&', $keep ) : '' );
	}
}
