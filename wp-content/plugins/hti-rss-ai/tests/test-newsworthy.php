<?php
/**
 * Tests for the headline filter, with real headlines from the live feeds
 * (27 Dec 2026): the noise that reached the first autopilot drafts, and the
 * stories that should have been picked instead.
 *
 * @package HTI_RSS_AI
 */

require __DIR__ . '/bootstrap.php';

require dirname( __DIR__ ) . '/includes/class-newsworthy.php';
require dirname( __DIR__ ) . '/includes/class-daily-summary.php';
require dirname( __DIR__ ) . '/includes/class-autopilot.php';

use HTI\RssAI\Autopilot;
use HTI\RssAI\Daily_Summary;
use HTI\RssAI\Newsworthy;

foreach ( array(
	'Columbia Small Cap Growth Fund Q3 2026 Commentary',
	'Futuros do ouro em baixa durante a sessão dos Estados Unidos',
	'Futuros do petróleo bruto em alta durante a sessão Europeia',
	'LIVE - Quem Vai Ganhar com a Próxima Fase da IA?',
	'Live Mercados - 23 Novembro 2026',
	'ESPECIAL: Reunião FOMC - 9/12/2026 | XTB',
	'Abertura do Mercado Europeu - 24/12/2026 | XTB',
	'“Ao comprar S&P 500 não estás diversificado” | XTB Talks João Martins (BlackRock) Trailer',
	'This Stock is at an “Unthinkable” Price Right Now! (Buy Every Share?)',
	'Unibol Pernambuco Futebol Clube (PE)',
	'Marítimos São Mateus SC Youth',
	'FC Les Ardoisiers Perlé',
) as $title ) {
	rssai_ok( Newsworthy::is_noise( $title ) && 0 === Newsworthy::interest( $title ), 'noise: ' . $title );
}

foreach ( array(
	'U.S., China extend trade truce by six months as Trump weighs AI chip export bill',
	'The stock market winners and losers of 2026',
	'The Nasdaq Just Dumped 2%. Is the AI Crash Finally Here?',
	'Anthropic estreia-se hoje em bolsa após o maior IPO de sempre',
	'Quando Deves Vender um ETF? (A Maioria Erra Aqui)',
	'BCE mantém taxas de juro',
	'Futuros aumentos de salários dependem da inflação',
	'S&amp;P 500 closes at a record',
) as $title ) {
	rssai_ok( ! Newsworthy::is_noise( $title ) && Newsworthy::interest( $title ) > 0, 'news: ' . $title );
}

foreach ( array(
	'22h. IPMA prevê descida das temperaturas na passagem de ano',
	'Falha no motor de arranque põe dois milhões de BMW em risco',
	'&#39;Dunesday&#39; lifts Hollywood box office past $10bn for first time since pandemic',
	'00h. Drone &quot;provavelmente russo&quot; viola espaço aéreo polaco',
	'ADCE Diogo Cão',
) as $title ) {
	rssai_ok( 0 === Newsworthy::interest( $title ), 'off topic: ' . $title );
}

rssai_ok( Newsworthy::interest( 'ECB rate cut lifts stocks' ) > Newsworthy::interest( 'Wall Street stocks slip' ), 'what touches a beginner\'s money outranks general market news' );
rssai_ok( 1 === Newsworthy::interest( '' ), 'an unlabelled group is not thrown away' );

$now = strtotime( '2026-12-27 12:00:00' );
$g   = static fn( int $id, int $size, string $label ) => (object) array(
	'id'         => $id,
	'lang'       => 'en',
	'status'     => 'open',
	'size'       => $size,
	'updated_at' => '2026-12-27 11:00:00',
	'label'      => $label,
);
$groups = array( $g( 1, 4, 'Columbia Small Cap Growth Fund Q3 2026 Commentary' ), $g( 2, 3, 'Guanabara Esporte Clube (RJ)' ), $g( 3, 2, 'The stock market winners and losers of 2026' ), $g( 4, 2, 'ECB rate cut: what happens to deposits' ) );
rssai_ok( 4 === Autopilot::pick_group( $groups, $now ), 'the autopilot picks the useful story, not the biggest pile of noise' );
rssai_ok( 3 === Autopilot::pick_group( $groups, $now, array( 4 ) ), 'then the next useful one' );
rssai_ok( 0 === Autopilot::pick_group( $groups, $now, array( 3, 4 ) ), 'and nothing at all rather than noise' );

$ids = array_map( static fn( $group ) => (int) $group->id, Daily_Summary::recent_groups( $groups, 'en', $now ) );
rssai_ok( array( 4, 3 ) === $ids, 'the daily summary drops noise and leads with the useful story' );

$topic = Daily_Summary::topic( $g( 3, 2, 'The stock market winners and losers of 2026' ), array( (object) array( 'title' => 'FC Les Ardoisiers Perlé', 'source' => 'Market analysis', 'link' => 'https://example.org/fc' ), (object) array( 'title' => 'The stock market winners and losers of 2026', 'source' => 'BBC', 'link' => 'https://example.org/bbc' ) ) );
rssai_ok( 1 === count( $topic['items'] ) && 'BBC' === $topic['items'][0]['source'], 'a stray noisy item never becomes a cited source' );

rssai_done( 'newsworthy' );
