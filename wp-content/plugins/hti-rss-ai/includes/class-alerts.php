<?php
/**
 * Alerts: tell the operator when the pipeline needs them.
 *
 * This plugin stopped for almost four months without anyone noticing. Nothing was
 * broken in it: the server's cron line pointed at a folder that no longer
 * held the site, so the scheduled fetch simply never ran, and a pipeline that
 * does nothing produces no error to look at. The Health counters did not
 * help, because they count calls that fail and there were no calls.
 *
 * So the things worth a message are mostly absences:
 *
 *  - **no feed has been fetched for hours** — the cron is dead again;
 *  - a best-effort subsystem is failing (the Health counters, pushed instead
 *    of waiting to be looked at);
 *  - the autopilot gave up on a language for the day;
 *  - once a day, **how many articles are waiting for review** — the approval
 *    queue only works if the person approving knows it is not empty.
 *
 * Delivery is a Telegram bot message. Unconfigured, every call is a quiet
 * no-op, so the plugin can ship before the bot exists and be switched on by
 * filling in two fields.
 *
 * @package HTI_RSS_AI
 */

namespace HTI\RssAI;

defined( 'ABSPATH' ) || exit;

/**
 * Throttled operator notifications.
 */
class Alerts {

	private const OPTION_LAST = 'rssai_alert_last';

	/**
	 * A feed pipeline that has not fetched anything for this long is treated
	 * as stopped. The fetch runs at least hourly, so three hours is three
	 * missed runs rather than one slow one.
	 */
	public const STALE_AFTER = 3 * 3600;

	/**
	 * The same alert is not repeated more often than this.
	 */
	public const THROTTLE = 6 * 3600;

	/**
	 * Fewer new items than this in a day may honestly share no story.
	 */
	public const STALL_MIN_ITEMS = 30;

	/**
	 * Bot token: the HTI_RSSAI_TELEGRAM_TOKEN constant wins, so it can live in
	 * wp-config.php and stay out of the database.
	 */
	public static function token(): string {
		if ( defined( 'HTI_RSSAI_TELEGRAM_TOKEN' ) ) {
			return trim( (string) constant( 'HTI_RSSAI_TELEGRAM_TOKEN' ) );
		}
		return trim( (string) Autopilot::setting( 'tg_token', '' ) );
	}

	/**
	 * Chat the messages go to.
	 */
	public static function chat(): string {
		if ( defined( 'HTI_RSSAI_TELEGRAM_CHAT' ) ) {
			return trim( (string) constant( 'HTI_RSSAI_TELEGRAM_CHAT' ) );
		}
		return trim( (string) Autopilot::setting( 'tg_chat', '' ) );
	}

	/**
	 * Whether a bot and a chat are both set.
	 */
	public static function configured(): bool {
		return '' !== self::token() && '' !== self::chat();
	}

	/**
	 * Send one message now, ignoring the throttle.
	 *
	 * @param string $text Plain text.
	 * @return true|\WP_Error
	 */
	public static function send( string $text ) {
		if ( ! self::configured() ) {
			return new \WP_Error( 'rssai_alerts_off', __( 'Telegram alerts are not configured.', 'hti-rss-ai' ) );
		}
		$response = wp_remote_post(
			'https://api.telegram.org/bot' . self::token() . '/sendMessage',
			array(
				'timeout' => 10,
				'body'    => array(
					'chat_id'                  => self::chat(),
					'text'                     => $text,
					'disable_web_page_preview' => 'true',
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return new \WP_Error( 'rssai_alerts_http', self::scrub( $response->get_error_message() ) );
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			$body = json_decode( (string) wp_remote_retrieve_body( $response ), true );
			$why  = is_array( $body ) && ! empty( $body['description'] ) ? (string) $body['description'] : 'HTTP ' . $code;
			return new \WP_Error( 'rssai_alerts_refused', self::scrub( $why ) );
		}
		return true;
	}

	/**
	 * Send an alert unless the same one went out recently.
	 *
	 * @param string $key      Stable identifier of the condition (not of the message).
	 * @param string $title    Short title.
	 * @param string $text     Body.
	 * @param int    $throttle Minimum seconds between two alerts with this key.
	 * @return bool Whether a message was sent.
	 */
	public static function notify( string $key, string $title, string $text, int $throttle = self::THROTTLE ): bool {
		if ( ! self::configured() || ! (int) Autopilot::setting( 'alerts', 1 ) ) {
			return false;
		}
		$key  = sanitize_key( $key );
		$last = (array) get_option( self::OPTION_LAST, array() );
		$now  = time();
		if ( ! self::should_send( (int) ( $last[ $key ] ?? 0 ), $now, $throttle ) ) {
			return false;
		}

		// Claim before sending: a crash then costs one alert instead of
		// sending the same one on every tick until it stops crashing.
		$last[ $key ] = $now;
		update_option( self::OPTION_LAST, self::prune( $last, $now ), false );

		$sent = self::send( self::format( $title, $text ) );
		if ( is_wp_error( $sent ) ) {
			Logger::log( 'alert-error', $sent->get_error_message() );
			return false;
		}
		Logger::log( 'alert', $title );
		return true;
	}

	/**
	 * Look for the conditions worth a message. Called from the hourly tick.
	 */
	public static function watch(): void {
		if ( ! self::configured() || ! (int) Autopilot::setting( 'alerts', 1 ) ) {
			return;
		}

		$now = (int) strtotime( current_time( 'mysql' ) );

		if ( self::stale( self::last_fetch(), $now, self::STALE_AFTER ) ) {
			self::notify(
				'fetch_stale',
				'News: feeds are not being fetched',
				'No feed has been fetched for more than ' . (int) ( self::STALE_AFTER / 3600 ) . " hours. The server cron job is probably not running.\n" . admin_url( 'admin.php?page=' . Logs_Page::PAGE )
			);
		}

		foreach ( Items::grouped_last_day() as $lang => $row ) {
			if ( self::grouping_stalled( $row['items'], $row['grouped'] ) ) {
				self::notify(
					'grouping_' . $lang,
					'News: no stories are being formed in ' . strtoupper( $lang ),
					$row['items'] . " items arrived in the last 24 hours and none was grouped, so there is nothing to write from.\n" . admin_url( 'admin.php?page=' . Logs_Page::PAGE ),
					DAY_IN_SECONDS
				);
			}
		}

		if ( Health::has_failures() ) {
			$parts = array();
			foreach ( Health::all() as $subsystem => $entry ) {
				if ( (int) $entry['fail_24h'] > 0 ) {
					$parts[] = Health::label( $subsystem ) . ': ' . (int) $entry['fail_24h'] . ' failed, ' . (int) $entry['ok_24h'] . ' ok — ' . (string) $entry['last_error'];
				}
			}
			self::notify( 'health', 'News: part of the pipeline is failing', implode( "\n", $parts ), DAY_IN_SECONDS );
		}

		$hour = (int) current_time( 'G' );
		if ( $hour >= (int) Autopilot::setting( 'hour', 6 ) + 2 ) {
			$pending = self::pending_count();
			if ( $pending > 0 ) {
				self::notify(
					'pending_' . current_time( 'Ymd' ),
					'News: ' . $pending . ' waiting for your review',
					admin_url( 'edit.php?post_status=' . Settings::post_status() . '&post_type=' . Settings::post_type() ),
					DAY_IN_SECONDS
				);
			}
		}
	}

	/**
	 * Whether enough time has passed since the last alert of a kind. Pure.
	 *
	 * @param int $last     Unix time of the previous one (0 = never).
	 * @param int $now      Current unix time.
	 * @param int $throttle Minimum gap in seconds.
	 */
	public static function should_send( int $last, int $now, int $throttle ): bool {
		if ( $last <= 0 ) {
			return true;
		}
		return ( $now - $last ) >= max( 0, $throttle );
	}

	/**
	 * Whether the pipeline looks stopped. Pure.
	 *
	 * Never having fetched is not "stale": a fresh install with no feeds yet
	 * must not open with an alarm.
	 *
	 * @param int|null $last_fetch Unix time of the newest successful fetch.
	 * @param int      $now        Current unix time, same clock.
	 * @param int      $max_age    Seconds.
	 */
	public static function stale( ?int $last_fetch, int $now, int $max_age ): bool {
		if ( null === $last_fetch || $last_fetch <= 0 ) {
			return false;
		}
		return ( $now - $last_fetch ) > $max_age;
	}

	/**
	 * Whether a language is collecting news that never becomes a story. Pure.
	 *
	 * Silent otherwise: the autopilot finds no group, calls it a quiet day and
	 * moves on, and the only symptom is a site that stops publishing.
	 *
	 * @param int $items   Items that arrived in the last day.
	 * @param int $grouped How many of them belong to a group.
	 */
	public static function grouping_stalled( int $items, int $grouped ): bool {
		return $items >= self::STALL_MIN_ITEMS && 0 === $grouped;
	}

	/**
	 * Message text. Pure.
	 *
	 * @param string $title Title.
	 * @param string $text  Body.
	 */
	public static function format( string $title, string $text ): string {
		$title = trim( self::scrub( $title ) );
		$text  = trim( self::scrub( $text ) );
		$out   = '' !== $text ? $title . "\n\n" . $text : $title;
		// Telegram refuses a message over 4096 characters.
		if ( function_exists( 'mb_substr' ) ) {
			return mb_substr( $out, 0, 3900 );
		}
		return substr( $out, 0, 3900 );
	}

	/**
	 * Keep secrets out of anything that is logged or sent. Pure.
	 *
	 * The bot token travels in the URL path, so an HTTP error message can
	 * carry it; API keys travel as key=….
	 *
	 * @param string $message Raw text.
	 */
	public static function scrub( string $message ): string {
		$message = (string) preg_replace( '/bot\d{5,}:[A-Za-z0-9_\-]{20,}/', 'bot***', $message );
		$message = (string) preg_replace( '/key=[A-Za-z0-9_\-]+/', 'key=***', $message );
		return $message;
	}

	/**
	 * Drop throttle entries nobody will ask about again (the per-day keys).
	 *
	 * @param array<string,mixed> $last Stored map.
	 * @param int                 $now  Current unix time.
	 * @return array<string,int>
	 */
	public static function prune( array $last, int $now ): array {
		$out = array();
		foreach ( $last as $key => $ts ) {
			if ( ( $now - (int) $ts ) < 7 * 86400 ) {
				$out[ (string) $key ] = (int) $ts;
			}
		}
		return $out;
	}

	/**
	 * Unix time (site clock) of the newest successful fetch of an active feed.
	 */
	private static function last_fetch(): ?int {
		$newest = null;
		foreach ( Feeds::all() as $feed ) {
			if ( empty( $feed->status ) || empty( $feed->last_fetched ) ) {
				continue;
			}
			$ts = strtotime( (string) $feed->last_fetched );
			if ( false !== $ts && ( null === $newest || $ts > $newest ) ) {
				$newest = (int) $ts;
			}
		}
		return $newest;
	}

	/**
	 * How many generated articles are waiting in the review status.
	 */
	public static function pending_count(): int {
		$query = new \WP_Query(
			array(
				'post_type'        => Settings::post_type(),
				'post_status'      => Settings::post_status(),
				'meta_key'         => 'rssai_generated_at', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'fields'           => 'ids',
				'posts_per_page'   => 1,
				'lang'             => '',
				'suppress_filters' => false,
				'no_found_rows'    => false,
			)
		);
		return (int) $query->found_posts;
	}
}
