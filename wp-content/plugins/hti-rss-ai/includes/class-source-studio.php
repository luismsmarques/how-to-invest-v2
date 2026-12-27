<?php
/**
 * Source Studio: write an article from one source the editor chooses.
 *
 * The feeds decide what the pipeline sees. Often the thing worth writing
 * about is not in them: a video someone sent, a regulator's announcement, a
 * page from a statistics office, a paragraph of notes. The Studio takes one
 * of those — a YouTube link, a web page, or pasted text — turns it into a
 * draft item and runs the ordinary single-item generator on it, with a
 * format, a tone and optional instructions.
 *
 * It deliberately adds no second generator. The source becomes a row in the
 * items table and from there everything is the path that already exists and
 * is already guarded: grounded research, attribution of the source, the
 * Validator, the review status, the featured image.
 *
 * Fetching a page the editor typed is still fetching an arbitrary URL from
 * the server, so it goes through the SSRF guard, a size cap and a timeout.
 *
 * @package HTI_RSS_AI
 */

namespace HTI\RssAI;

defined( 'ABSPATH' ) || exit;

/**
 * Admin page + handler for one-off sources.
 */
class Source_Studio {

	public const PAGE = 'rssai-studio';

	/**
	 * Status of a Studio item that has not been written up yet. Not "new", so
	 * the grouper leaves it alone: it is a source someone picked by hand, not
	 * a headline looking for a story to join.
	 */
	public const STATUS = 'studio';

	/**
	 * Most text kept from a page or a paste.
	 */
	public const MAX_TEXT = 6000;

	/**
	 * Hook the menu and the form handler.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 12 );
		add_action( 'admin_post_rssai_studio', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Submenu.
	 */
	public static function menu(): void {
		add_submenu_page(
			Settings::MENU_SLUG,
			__( 'Source Studio', 'hti-rss-ai' ),
			__( 'Source Studio', 'hti-rss-ai' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * What kind of source a piece of input is. Pure.
	 *
	 * A single line that is a URL is a link; anything else is text, even when
	 * it contains links.
	 *
	 * @param string $input Raw input.
	 * @return array{kind:string,url:string,video_id:string}
	 */
	public static function classify( string $input ): array {
		$input = trim( $input );
		$out   = array(
			'kind'     => 'text',
			'url'      => '',
			'video_id' => '',
		);
		if ( '' === $input || preg_match( '/\s/', $input ) || ! preg_match( '#^https?://#i', $input ) ) {
			return $out;
		}

		$video = self::youtube_id( $input );
		if ( '' !== $video ) {
			return array(
				'kind'     => 'youtube',
				'url'      => 'https://www.youtube.com/watch?v=' . $video,
				'video_id' => $video,
			);
		}

		$out['kind'] = self::is_social( $input ) ? 'social' : 'url';
		$out['url']  = $input;
		return $out;
	}

	/**
	 * The video id in a YouTube URL, or ''. Pure.
	 *
	 * @param string $url URL.
	 */
	public static function youtube_id( string $url ): string {
		$parts = parse_url( trim( $url ) );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return '';
		}
		$host = strtolower( (string) preg_replace( '/^(www\.|m\.|music\.)/i', '', (string) $parts['host'] ) );
		$path = (string) ( $parts['path'] ?? '' );
		$id   = '';

		if ( 'youtu.be' === $host ) {
			$id = trim( $path, '/' );
		} elseif ( 'youtube.com' === $host || 'youtube-nocookie.com' === $host ) {
			if ( preg_match( '#^/(?:shorts|live|embed|v)/([^/?]+)#', $path, $m ) ) {
				$id = $m[1];
			} elseif ( '/watch' === rtrim( $path, '/' ) && ! empty( $parts['query'] ) ) {
				parse_str( (string) $parts['query'], $query );
				$id = isset( $query['v'] ) && is_string( $query['v'] ) ? $query['v'] : '';
			}
		}

		return preg_match( '/^[A-Za-z0-9_\-]{11}$/', $id ) ? $id : '';
	}

	/**
	 * Whether a URL is a social post that cannot be read without logging in.
	 * Pure.
	 *
	 * @param string $url URL.
	 */
	public static function is_social( string $url ): bool {
		$host = strtolower( (string) preg_replace( '/^(www\.|m\.|mobile\.)/i', '', (string) parse_url( $url, PHP_URL_HOST ) ) );
		return in_array( $host, array( 'x.com', 'twitter.com', 'facebook.com', 'instagram.com', 'threads.net', 'linkedin.com', 'tiktok.com' ), true );
	}

	/**
	 * Title and readable text of an HTML page. Pure.
	 *
	 * Not a readability engine: it prefers the article or main element when
	 * there is one, drops the parts that are never content, and flattens the
	 * rest. The model is given the result as a seed to research, not as the
	 * article.
	 *
	 * @param string $html Page source.
	 * @return array{title:string,text:string}
	 */
	public static function html_to_text( string $html ): array {
		$title = '';
		if ( preg_match( '#<meta[^>]+property=["\']og:title["\'][^>]*content=["\']([^"\']+)["\']#i', $html, $m )
			|| preg_match( '#<meta[^>]+content=["\']([^"\']+)["\'][^>]*property=["\']og:title["\']#i', $html, $m )
			|| preg_match( '#<title[^>]*>(.*?)</title>#is', $html, $m ) ) {
			$title = trim( html_entity_decode( strip_tags( $m[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		}

		$body = $html;
		if ( preg_match( '#<article\b[^>]*>(.*)</article>#is', $html, $m ) && strlen( strip_tags( $m[1] ) ) > 400 ) {
			$body = $m[1];
		} elseif ( preg_match( '#<main\b[^>]*>(.*)</main>#is', $html, $m ) && strlen( strip_tags( $m[1] ) ) > 400 ) {
			$body = $m[1];
		} elseif ( preg_match( '#<body\b[^>]*>(.*)</body>#is', $html, $m ) ) {
			$body = $m[1];
		}

		$body = (string) preg_replace( '#<(script|style|noscript|template|svg|nav|header|footer|aside|form|iframe)\b[^>]*>.*?</\1>#is', ' ', $body );
		$body = (string) preg_replace( '#<!--.*?-->#s', ' ', $body );
		$body = (string) preg_replace( '#</(p|div|h[1-6]|li|br|tr|section|blockquote)>|<br\s*/?>#i', "\n", $body );
		$text = html_entity_decode( strip_tags( $body ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = (string) preg_replace( '/[ \t\x{00A0}]+/u', ' ', $text );
		$text = (string) preg_replace( '/\s*\n\s*/', "\n", $text );
		$text = trim( $text );

		return array(
			'title' => self::clip( (string) preg_replace( '/\s+/u', ' ', $title ), 200 ),
			'text'  => self::clip( $text, self::MAX_TEXT ),
		);
	}

	/**
	 * The title of a pasted text when none was given: its first line. Pure.
	 *
	 * @param string $text Pasted text.
	 */
	public static function title_from_text( string $text ): string {
		$text = trim( $text );
		$line = (string) strtok( $text, "\n" );
		$line = trim( (string) preg_replace( '/\s+/u', ' ', $line ) );
		if ( function_exists( 'mb_strlen' ) ? mb_strlen( $line ) > 110 : strlen( $line ) > 110 ) {
			$line = rtrim( self::clip( $line, 107 ) ) . '…';
		}
		return $line;
	}

	/**
	 * Multibyte-safe truncate. Pure.
	 *
	 * @param string $text Text.
	 * @param int    $max  Characters.
	 */
	public static function clip( string $text, int $max ): string {
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $text, 0, $max );
		}
		return substr( $text, 0, $max );
	}

	/**
	 * Fetch a page the editor asked for.
	 *
	 * @param string $url URL.
	 * @return array{title:string,text:string}|\WP_Error
	 */
	public static function fetch_page( string $url ) {
		if ( ! wp_http_validate_url( $url ) ) {
			return new \WP_Error( 'rssai_studio_url', __( 'That address cannot be fetched.', 'hti-rss-ai' ) );
		}
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 15,
				'redirection'         => 3,
				'limit_response_size' => 1024 * 1024,
				'reject_unsafe_urls'  => true,
				'user-agent'          => 'Mozilla/5.0 (compatible; HTI-RSS-AI/' . VERSION . '; +' . home_url( '/' ) . ')',
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( $code < 200 || $code >= 300 ) {
			/* translators: %d: HTTP status code. */
			return new \WP_Error( 'rssai_studio_http', sprintf( __( 'The page answered with HTTP %d. Paste its text instead.', 'hti-rss-ai' ), $code ) );
		}
		$type = strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
		if ( '' !== $type && false === strpos( $type, 'html' ) && false === strpos( $type, 'text/plain' ) ) {
			return new \WP_Error( 'rssai_studio_type', __( 'That address is not a web page. Paste the text instead.', 'hti-rss-ai' ) );
		}

		$page = self::html_to_text( (string) wp_remote_retrieve_body( $response ) );
		if ( strlen( $page['text'] ) < 200 ) {
			return new \WP_Error( 'rssai_studio_empty', __( 'Could not read enough text from that page (it may need JavaScript or a login). Paste the text instead.', 'hti-rss-ai' ) );
		}
		return $page;
	}

	/**
	 * Title and channel of a video, from YouTube's public oEmbed endpoint (no
	 * key needed). Best-effort: both come back empty on any failure, and the
	 * article is still written from the transcript.
	 *
	 * @param string $url Canonical watch URL.
	 * @return array{title:string,channel:string}
	 */
	private static function youtube_meta( string $url ): array {
		$out      = array(
			'title'   => '',
			'channel' => '',
		);
		$response = wp_safe_remote_get(
			'https://www.youtube.com/oembed?format=json&url=' . rawurlencode( $url ),
			array( 'timeout' => 8 )
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return $out;
		}
		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		if ( is_array( $data ) ) {
			$out['title']   = self::clip( sanitize_text_field( (string) ( $data['title'] ?? '' ) ), 200 );
			$out['channel'] = self::clip( sanitize_text_field( (string) ( $data['author_name'] ?? '' ) ), 120 );
		}
		return $out;
	}

	/**
	 * Handle the form: build the item, generate, report.
	 */
	public static function handle(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'hti-rss-ai' ) );
		}
		check_admin_referer( 'rssai_studio' );

		// phpcs:disable WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitized just below, per field.
		$source = isset( $_POST['source'] ) ? trim( (string) wp_unslash( $_POST['source'] ) ) : '';
		$title  = isset( $_POST['title'] ) ? sanitize_text_field( wp_unslash( $_POST['title'] ) ) : '';
		$lang   = Settings::valid_lang( isset( $_POST['lang'] ) ? sanitize_key( wp_unslash( $_POST['lang'] ) ) : '' );
		$type   = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'news';
		$brief  = Brief::sanitize(
			array(
				'tone'         => isset( $_POST['tone'] ) ? sanitize_key( wp_unslash( $_POST['tone'] ) ) : 'neutral',
				'instructions' => isset( $_POST['instructions'] ) ? (string) wp_unslash( $_POST['instructions'] ) : '',
			)
		);
		// phpcs:enable

		$result = self::run( $source, $title, $lang, $type, $brief );

		$key = 'rssai_studio_msg_' . get_current_user_id();
		if ( is_wp_error( $result ) ) {
			Logger::log( 'generate-error', 'studio: ' . $result->get_error_message() );
			set_transient(
				$key,
				array(
					'type' => 'error',
					'msg'  => $result->get_error_message(),
				),
				60
			);
		} else {
			Logger::log( 'generate', sprintf( 'studio → post #%d (%s)', (int) $result, Settings::post_status() ) );
			set_transient(
				$key,
				array(
					'type' => 'success',
					'msg'  => __( 'Article generated and saved for review.', 'hti-rss-ai' ),
					'edit' => (string) get_edit_post_link( (int) $result, 'raw' ),
				),
				60
			);
		}

		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * Turn one source into an item and generate from it.
	 *
	 * @param string              $source Link or pasted text.
	 * @param string              $title  Optional title (pasted text).
	 * @param string              $lang   Language.
	 * @param string              $type   news|quote|tutorial|summary.
	 * @param array<string,mixed> $brief  Editorial brief.
	 * @return int|\WP_Error Post id or error.
	 */
	public static function run( string $source, string $title, string $lang, string $type, array $brief ) {
		$kind = self::classify( $source );
		$row  = array(
			'feed_id' => 0,
			'lang'    => $lang,
			'status'  => self::STATUS,
			'source'  => __( 'Source Studio', 'hti-rss-ai' ),
		);

		if ( 'social' === $kind['kind'] ) {
			return new \WP_Error( 'rssai_studio_social', __( 'Social posts cannot be read without logging in. Paste the text of the post instead.', 'hti-rss-ai' ) );
		}

		if ( 'youtube' === $kind['kind'] ) {
			if ( ! Supadata::is_configured() ) {
				return new \WP_Error( 'rssai_studio_supadata', __( 'A YouTube link needs the Supadata key (Settings) to read the transcript.', 'hti-rss-ai' ) );
			}
			$meta            = self::youtube_meta( $kind['url'] );
			$row['video_id'] = $kind['video_id'];
			$row['link']     = $kind['url'];
			$row['title']    = '' !== $title ? $title : ( '' !== $meta['title'] ? $meta['title'] : __( 'YouTube video', 'hti-rss-ai' ) );
			$row['source']   = '' !== $meta['channel'] ? $meta['channel'] : 'YouTube';
		} elseif ( 'url' === $kind['kind'] ) {
			$page = self::fetch_page( $kind['url'] );
			if ( is_wp_error( $page ) ) {
				return $page;
			}
			$host               = (string) preg_replace( '/^www\./i', '', (string) wp_parse_url( $kind['url'], PHP_URL_HOST ) );
			$row['link']        = esc_url_raw( $kind['url'] );
			$row['title']       = '' !== $title ? $title : ( '' !== $page['title'] ? $page['title'] : $host );
			$row['description'] = $page['text'];
			$row['source']      = $host;
		} else {
			$text = self::clip( trim( wp_strip_all_tags( $source ) ), self::MAX_TEXT );
			if ( strlen( $text ) < 80 ) {
				return new \WP_Error( 'rssai_studio_short', __( 'Paste a link, or at least a few sentences of text.', 'hti-rss-ai' ) );
			}
			$row['title']       = '' !== $title ? $title : self::title_from_text( $text );
			$row['description'] = $text;
		}

		// Unique per attempt: the same source may be written up twice on
		// purpose (another format, another tone), and guid_hash is UNIQUE.
		$row['guid_hash']   = sha1( 'studio|' . $source . '|' . microtime( true ) . '|' . wp_rand() );
		$row['fingerprint'] = Grouping::fingerprint( (string) $row['title'] );

		$item_id = Items::insert( $row );
		if ( $item_id <= 0 ) {
			return new \WP_Error( 'rssai_studio_db', __( 'Could not store the source.', 'hti-rss-ai' ) );
		}

		return Generator::generate_from_item( $item_id, $type, $brief );
	}

	/**
	 * The page.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$key = 'rssai_studio_msg_' . get_current_user_id();
		$msg = get_transient( $key );
		if ( is_array( $msg ) ) {
			delete_transient( $key );
		}
		$langs = Settings::languages();
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Source Studio', 'hti-rss-ai' ); ?></h1>
			<p class="description" style="max-width:760px"><?php echo esc_html__( 'Write one article from a source you choose: a YouTube link, a web page, or pasted text. It is researched, validated and saved for review like every other article — nothing is published from here.', 'hti-rss-ai' ); ?></p>

			<?php if ( is_array( $msg ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( 'error' === ( $msg['type'] ?? '' ) ? 'error' : 'success' ); ?> inline"><p>
					<?php echo esc_html( (string) ( $msg['msg'] ?? '' ) ); ?>
					<?php if ( ! empty( $msg['edit'] ) ) : ?>
						<a class="button button-primary" style="margin-left:8px" href="<?php echo esc_url( (string) $msg['edit'] ); ?>"><?php echo esc_html__( 'Open the article', 'hti-rss-ai' ); ?></a>
					<?php endif; ?>
				</p></div>
			<?php endif; ?>

			<?php if ( ! Gemini_Client::available() ) : ?>
				<div class="notice notice-warning inline"><p><?php echo esc_html__( 'Set the Gemini API key to enable generation.', 'hti-rss-ai' ); ?></p></div>
			<?php else : ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="max-width:760px">
				<input type="hidden" name="action" value="rssai_studio" />
				<?php wp_nonce_field( 'rssai_studio' ); ?>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><label for="rssai-studio-source"><?php echo esc_html__( 'Source', 'hti-rss-ai' ); ?></label></th>
						<td>
							<textarea id="rssai-studio-source" name="source" rows="8" class="large-text" required></textarea>
							<p class="description"><?php echo esc_html__( 'One link (YouTube or a web page) on a single line, or the text itself. Posts from X, Facebook, Instagram or LinkedIn have to be pasted as text.', 'hti-rss-ai' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="rssai-studio-title"><?php echo esc_html__( 'Working title', 'hti-rss-ai' ); ?></label></th>
						<td>
							<input type="text" id="rssai-studio-title" name="title" class="regular-text" />
							<p class="description"><?php echo esc_html__( 'Optional. Names the source; the article gets its own headline.', 'hti-rss-ai' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="rssai-studio-lang"><?php echo esc_html__( 'Language', 'hti-rss-ai' ); ?></label></th>
						<td>
							<select id="rssai-studio-lang" name="lang">
								<?php foreach ( $langs as $lang ) : ?>
									<option value="<?php echo esc_attr( $lang ); ?>"><?php echo esc_html( strtoupper( $lang ) ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="rssai-studio-type"><?php echo esc_html__( 'Format', 'hti-rss-ai' ); ?></label></th>
						<td>
							<select id="rssai-studio-type" name="type">
								<?php foreach ( Prompt::content_types() as $slug => $label ) : ?>
									<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></option>
								<?php endforeach; ?>
							</select>
						</td>
					</tr>
					<?php self::brief_rows( 'rssai-studio' ); ?>
				</table>
				<?php submit_button( __( 'Generate article', 'hti-rss-ai' ) ); ?>
			</form>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * The tone + instructions rows, shared with the Groups page.
	 *
	 * @param string $prefix Id prefix, so two forms on one screen do not collide.
	 */
	public static function brief_rows( string $prefix ): void {
		?>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $prefix ); ?>-tone"><?php echo esc_html__( 'Tone', 'hti-rss-ai' ); ?></label></th>
			<td>
				<select id="<?php echo esc_attr( $prefix ); ?>-tone" name="tone">
					<?php foreach ( Brief::tones() as $slug => $label ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $label ); ?></option>
					<?php endforeach; ?>
				</select>
			</td>
		</tr>
		<tr>
			<th scope="row"><label for="<?php echo esc_attr( $prefix ); ?>-instructions"><?php echo esc_html__( 'Instructions', 'hti-rss-ai' ); ?></label></th>
			<td>
				<textarea id="<?php echo esc_attr( $prefix ); ?>-instructions" name="instructions" rows="3" class="large-text" maxlength="<?php echo (int) Brief::MAX_INSTRUCTIONS; ?>"></textarea>
				<p class="description"><?php echo esc_html__( 'Optional, for this article only — for example “focus on what changes for someone with a savings account”. It cannot override the safety rules.', 'hti-rss-ai' ); ?></p>
			</td>
		</tr>
		<?php
	}
}
