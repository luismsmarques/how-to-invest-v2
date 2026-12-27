<?php
/**
 * Plugin Name: HTI SEO Fixes
 * Description: Correcoes tecnicas de SEO (26 dez 2026): repoe as regras de sitemap do Rank Math e corrige titulo, descricao e canonical da homepage PT e dos arquivos (EN e PT).
 * Version: 1.0.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * 1) Sitemap: se as regras de reescrita do Rank Math desaparecerem (sitemap_index.xml a dar 404),
 *    volta a gera-las. No maximo uma tentativa por hora.
 * 2) Limpa uma vez a cache do WP Fastest Cache para as paginas passarem a mostrar os novos metadados.
 */
add_action( 'init', function () {
	$rules = get_option( 'rewrite_rules' );
	$has   = false;
	if ( is_array( $rules ) ) {
		foreach ( $rules as $regex => $query ) {
			if ( false !== strpos( (string) $regex, 'sitemap_index' ) ) {
				$has = true;
				break;
			}
		}
	}
	if ( ! $has && ! get_transient( 'hti_seo_fixes_flush_lock' ) ) {
		set_transient( 'hti_seo_fixes_flush_lock', 1, HOUR_IN_SECONDS );
		flush_rewrite_rules( false );
	}

	if ( get_option( 'hti_seo_fixes_cache_purge' ) !== '1.0.0' ) {
		update_option( 'hti_seo_fixes_cache_purge', '1.0.0', false );
		if ( isset( $GLOBALS['wp_fastest_cache'] ) && is_object( $GLOBALS['wp_fastest_cache'] ) && method_exists( $GLOBALS['wp_fastest_cache'], 'deleteCache' ) ) {
			$GLOBALS['wp_fastest_cache']->deleteCache( true );
		}
	}
}, 9999 );

/**
 * Metadados por caminho exato. Cada entrada: titulo, descricao.
 * O canonical passa a ser sempre o proprio URL da pagina.
 */
function hti_seo_fixes_map() {
	return array(
		'/pt/' => array(
			'Educação financeira gratuita e simulação de carteira - How To Invest',
			'Descobre o teu perfil de investidor e percebe como funcionam as classes de ativos, com educação financeira clara e sem jargão. Conteúdo educativo, não é aconselhamento de investimento.',
		),
		'/pt/learn/' => array(
			'Aprender a investir do zero: curso gratuito em 35 capítulos - How To Invest',
			'Um percurso gratuito e guiado, do zero à primeira carteira: 7 módulos e 35 capítulos curtos sobre poupança, risco, classes de ativos e construção de carteira.',
		),
		'/pt/investing-glossary/' => array(
			'Glossário de investimento: termos explicados de forma simples - How To Invest',
			'Termos de investimento explicados em português claro, de ETF e dividendo a volatilidade e alocação de ativos. Glossário gratuito para quem está a começar.',
		),
		'/pt/financial-news/' => array(
			'Notícias financeiras explicadas para quem está a começar - How To Invest',
			'Notícias de mercados, economia e empresas resumidas em linguagem simples para investidores principiantes. Conteúdo educativo, não é aconselhamento de investimento.',
		),
		'/learn/' => array(
			'Learn to invest from zero: free 35-chapter course - How To Invest',
			'A free, guided path from zero to your first portfolio: 7 modules and 35 short chapters on saving, risk, asset classes and building a portfolio. Educational only.',
		),
		'/investing-glossary/' => array(
			'Investing glossary: plain-English definitions - How To Invest',
			'Investing terms explained in plain English, from ETF and dividend to volatility and asset allocation. A free glossary for beginner investors.',
		),
		'/financial-news/' => array(
			'Financial news explained for beginner investors - How To Invest',
			'Market, economy and company news summarised in plain language for beginner investors. Educational only, not investment advice.',
		),
	);
}

function hti_seo_fixes_path() {
	static $path = null;
	if ( null === $path ) {
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? (string) $_SERVER['REQUEST_URI'] : '/';
		$raw  = (string) parse_url( $uri, PHP_URL_PATH );
		$trim = trim( $raw, '/' );
		$path = ( '' === $trim ) ? '/' : '/' . $trim . '/';
	}
	return $path;
}

function hti_seo_fixes_current() {
	if ( is_admin() ) {
		return false;
	}
	$map  = hti_seo_fixes_map();
	$path = hti_seo_fixes_path();
	return isset( $map[ $path ] ) ? $map[ $path ] : false;
}

function hti_seo_fixes_title( $value ) {
	$cur = hti_seo_fixes_current();
	return $cur ? $cur[0] : $value;
}

function hti_seo_fixes_description( $value ) {
	$cur = hti_seo_fixes_current();
	return $cur ? $cur[1] : $value;
}

function hti_seo_fixes_canonical( $value ) {
	$cur = hti_seo_fixes_current();
	if ( ! $cur ) {
		return $value;
	}
	return untrailingslashit( (string) get_option( 'home' ) ) . hti_seo_fixes_path();
}

add_filter( 'rank_math/frontend/title', 'hti_seo_fixes_title', 9999 );
add_filter( 'pre_get_document_title', 'hti_seo_fixes_title', 9999 );
add_filter( 'rank_math/opengraph/facebook/og_title', 'hti_seo_fixes_title', 9999 );
add_filter( 'rank_math/opengraph/twitter/twitter_title', 'hti_seo_fixes_title', 9999 );

add_filter( 'rank_math/frontend/description', 'hti_seo_fixes_description', 9999 );
add_filter( 'rank_math/opengraph/facebook/og_description', 'hti_seo_fixes_description', 9999 );
add_filter( 'rank_math/opengraph/twitter/twitter_description', 'hti_seo_fixes_description', 9999 );

add_filter( 'rank_math/frontend/canonical', 'hti_seo_fixes_canonical', 9999 );
add_filter( 'rank_math/opengraph/facebook/og_url', 'hti_seo_fixes_canonical', 9999 );
