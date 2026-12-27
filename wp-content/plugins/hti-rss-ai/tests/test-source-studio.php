<?php
/**
 * Tests for Source Studio's pure parts: telling a link from a text, reading a
 * YouTube id out of the shapes people paste, and reducing a page to text.
 *
 * @package HTI_RSS_AI
 */

require __DIR__ . '/bootstrap.php';

require dirname( __DIR__ ) . '/includes/class-source-studio.php';

use HTI\RssAI\Source_Studio;

/* -------------------------------------------------------------- youtube_id */

$id = 'dQw4w9WgXcQ';
foreach (
	array(
		"https://www.youtube.com/watch?v=$id",
		"https://youtube.com/watch?v=$id&t=42s",
		"https://m.youtube.com/watch?feature=share&v=$id",
		"https://youtu.be/$id",
		"https://youtu.be/$id?si=abc",
		"https://www.youtube.com/shorts/$id",
		"https://www.youtube.com/live/$id?feature=share",
		"https://www.youtube.com/embed/$id",
		"https://www.youtube-nocookie.com/embed/$id",
	) as $url
) {
	rssai_ok( $id === Source_Studio::youtube_id( $url ), "video id read from $url" );
}
foreach (
	array(
		'https://www.youtube.com/@channel',
		'https://www.youtube.com/watch?v=short',
		'https://www.youtube.com/playlist?list=PL123',
		"https://notyoutube.com/watch?v=$id",
		"https://youtube.com.evil.example/watch?v=$id",
		'not a url',
		'',
	) as $url
) {
	rssai_ok( '' === Source_Studio::youtube_id( $url ), "no video id in: $url" );
}

/* ---------------------------------------------------------------- classify */

$kind = Source_Studio::classify( "  https://youtu.be/$id  " );
rssai_ok( 'youtube' === $kind['kind'] && $id === $kind['video_id'], 'a YouTube link is a video' );
rssai_ok( "https://www.youtube.com/watch?v=$id" === $kind['url'], 'a video link is normalised to the watch URL' );

$kind = Source_Studio::classify( 'https://www.bportugal.pt/comunicado/abc' );
rssai_ok( 'url' === $kind['kind'] && 'https://www.bportugal.pt/comunicado/abc' === $kind['url'], 'a single web address is a page' );

rssai_ok( 'social' === Source_Studio::classify( 'https://x.com/user/status/1' )['kind'], 'a post on X is recognised as unreadable' );
rssai_ok( 'social' === Source_Studio::classify( 'https://www.linkedin.com/posts/abc' )['kind'], 'so is a LinkedIn post' );
rssai_ok( 'url' === Source_Studio::classify( 'https://example.org/x.com/article' )['kind'], 'a social name in the path does not make a page social' );

rssai_ok( 'text' === Source_Studio::classify( "Read this: https://example.org/a\nand more" )['kind'], 'text that contains a link is text' );
rssai_ok( 'text' === Source_Studio::classify( 'ftp://example.org/file' )['kind'], 'only http(s) is a link' );
rssai_ok( 'text' === Source_Studio::classify( '' )['kind'], 'nothing is text (and is refused later for being short)' );

/* ------------------------------------------------------------ html_to_text */

$html = '<html><head><title>Fallback &amp; title</title><meta property="og:title" content="Rates held at 2%"><style>p{color:red}</style></head>'
	. '<body><nav><a href="/">Home</a> Menu item</nav>'
	. '<article><h1>Rates held</h1><p>' . str_repeat( 'The bank kept its key rate unchanged. ', 20 ) . '</p>'
	. '<script>alert("tracking")</script><p>Second&nbsp;paragraph &euro;100.</p></article>'
	. '<footer>Copyright footer</footer></body></html>';
$page = Source_Studio::html_to_text( $html );
rssai_ok( 'Rates held at 2%' === $page['title'], 'og:title wins over <title>' );
rssai_ok( false !== strpos( $page['text'], 'The bank kept its key rate unchanged.' ), 'article text is kept' );
rssai_ok( false === strpos( $page['text'], 'tracking' ), 'script content is dropped' );
rssai_ok( false === strpos( $page['text'], 'Menu item' ) && false === strpos( $page['text'], 'Copyright footer' ), 'navigation and footer are dropped' );
rssai_ok( false !== strpos( $page['text'], 'Second paragraph €100.' ), 'entities are decoded and non-breaking spaces flattened' );
rssai_ok( false !== strpos( $page['text'], "\n" ), 'paragraphs stay on separate lines' );

$plain = Source_Studio::html_to_text( '<html><head><title>Only &lt;title&gt;</title></head><body><p>Short body.</p></body></html>' );
rssai_ok( 'Only <title>' === $plain['title'], 'without og:title the <title> is used, decoded' );
rssai_ok( 'Short body.' === $plain['text'], 'with no article element the body is used' );

$huge = Source_Studio::html_to_text( '<body><p>' . str_repeat( 'word ', 5000 ) . '</p></body>' );
rssai_ok( strlen( $huge['text'] ) <= Source_Studio::MAX_TEXT, 'the text is capped' );
rssai_ok( '' === Source_Studio::html_to_text( '' )['text'], 'an empty page is empty text, not an error' );

/* -------------------------------------------------------- title_from_text */

rssai_ok( 'First line here' === Source_Studio::title_from_text( "  First   line here \nsecond line" ), 'the first line names a pasted text' );
$long = Source_Studio::title_from_text( str_repeat( 'palavra ', 40 ) );
rssai_ok( mb_strlen( $long ) <= 108 && '…' === mb_substr( $long, -1 ), 'a long first line is shortened with an ellipsis' );
rssai_ok( 'ação' === Source_Studio::clip( 'ação e reação', 4 ), 'clipping does not cut a multibyte character in half' );

rssai_done( 'source-studio' );
