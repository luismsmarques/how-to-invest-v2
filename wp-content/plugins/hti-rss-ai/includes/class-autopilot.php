<?php
/**
 * Autopilot: the daily quota of drafts, written without a click.
 *
 * Fetching and grouping were already automatic. Generation was not: an
 * article existed only after someone opened a group and pressed the button,
 * so the site published in bursts on the days its owner had time and went
 * quiet for weeks in between. The autopilot presses the button — and stops
 * there. Everything it writes lands in the review status exactly as a manual
 * generation does; **it never publishes**. It fills the approval queue, it
 * does not bypass it.
 *
 * Per language and per day it writes one daily summary and a small number of
 * articles (two by default). Small on purpose: the aim is a site that is
 * updated every day, not one that floods a queue no human will read.
 *
 * One job per process. A generation is a grounded Gemini call plus an image,
 * which can hold a PHP process for a minute; on a shared host with a handful
 * of entry processes, doing the day's quota in one request is how a cron job
 * takes the site down. So each run does a single job and, when more remain,
 * books the next one a few minutes later.
 *
 * Off by default. Deploying this writes nothing until the switch is on.
 *
 * @package HTI_RSS_AI
 */

namespace HTI\RssAI;

defined( 'ABSPATH' ) || exit;

/**
 * Scheduled, quota-bound generation into the review queue.
 */
class Autopilot {

	public const OPTION       = 'rssai_autopilot';
	public const OPTION_STATE = 'rssai_autopilot_state';

	/**
	 * Hourly heartbeat: alerts watchdog + the first job of the day.
	 */
	public const HOOK = 'rssai_autopilot_cron';

	/**
	 * One-off follow-up carrying on with the day's remaining jobs.
	 */
	public const STEP_HOOK = 'rssai_autopilot_step';

	/**
	 * Gap between two jobs of the same day.
	 */
	public const STEP_DELAY = 10 * 60;

	/**
	 * After this many failed generations for a language in a day, stop
	 * trying for that language until tomorrow.
	 */
	public const MAX_FAILS = 3;

	/**
	 * Hook the schedule.
	 */
	public static function init(): void {
		add_action( self::HOOK, array( __CLASS__, 'tick' ) );
		add_action( self::STEP_HOOK, array( __CLASS__, 'tick' ) );
		add_action( 'init', array( __CLASS__, 'ensure_schedule' ) );
	}

	/**
	 * Defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function defaults(): array {
		return array(
			'enabled'  => 0,
			'per_lang' => 2,
			'summary'  => 1,
			'hour'     => 6,
			'angle'    => 1,
			'alerts'   => 1,
			'tg_token' => '',
			'tg_chat'  => '',
		);
	}

	/**
	 * One setting.
	 *
	 * @param string $key     Key.
	 * @param mixed  $default Fallback when the key is unknown.
	 * @return mixed
	 */
	public static function setting( string $key, $default = null ) {
		$all = array_merge( self::defaults(), (array) get_option( self::OPTION, array() ) );
		return $all[ $key ] ?? $default;
	}

	/**
	 * All settings, merged with defaults.
	 *
	 * @return array<string,mixed>
	 */
	public static function settings(): array {
		return array_merge( self::defaults(), (array) get_option( self::OPTION, array() ) );
	}

	/**
	 * Whether the beginner angle applies to a generation that does not say.
	 */
	public static function angle_default(): bool {
		return (bool) (int) self::setting( 'angle', 1 );
	}

	/**
	 * Clean settings coming from the form. Pure.
	 *
	 * An empty token keeps the stored one: the field is never echoed back, so
	 * saving the form without retyping it must not wipe it.
	 *
	 * @param array<string,mixed> $raw    Submitted values.
	 * @param array<string,mixed> $stored Current values.
	 * @return array<string,mixed>
	 */
	public static function sanitize( array $raw, array $stored ): array {
		$stored = array_merge( self::defaults(), $stored );
		$token  = isset( $raw['tg_token'] ) ? trim( (string) $raw['tg_token'] ) : '';
		if ( '' === $token ) {
			$token = (string) $stored['tg_token'];
		} elseif ( ! preg_match( '/^\d{5,}:[A-Za-z0-9_\-]{20,}$/', $token ) ) {
			// Not shaped like a bot token — keep what was there.
			$token = (string) $stored['tg_token'];
		}
		if ( ! empty( $raw['tg_clear'] ) ) {
			$token = '';
		}

		$chat = isset( $raw['tg_chat'] ) ? trim( (string) $raw['tg_chat'] ) : (string) $stored['tg_chat'];
		if ( ! preg_match( '/^(-?\d{3,20}|@[A-Za-z0-9_]{4,64})$/', $chat ) ) {
			$chat = '';
		}

		return array(
			'enabled'  => empty( $raw['enabled'] ) ? 0 : 1,
			'per_lang' => max( 0, min( 5, (int) ( $raw['per_lang'] ?? $stored['per_lang'] ) ) ),
			'summary'  => empty( $raw['summary'] ) ? 0 : 1,
			'hour'     => max( 0, min( 23, (int) ( $raw['hour'] ?? $stored['hour'] ) ) ),
			'angle'    => empty( $raw['angle'] ) ? 0 : 1,
			'alerts'   => empty( $raw['alerts'] ) ? 0 : 1,
			'tg_token' => $token,
			'tg_chat'  => $chat,
		);
	}

	/**
	 * Keep the hourly heartbeat scheduled.
	 */
	public static function ensure_schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 600, 'hourly', self::HOOK );
		}
	}

	/**
	 * Remove the schedule (deactivation).
	 */
	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
		wp_clear_scheduled_hook( self::STEP_HOOK );
	}

	/**
	 * Today's state, reset when the site's date changes.
	 *
	 * @return array{date:string,langs:array<string,array<string,mixed>>}
	 */
	public static function state(): array {
		$today = (string) current_time( 'Y-m-d' );
		return self::roll( (array) get_option( self::OPTION_STATE, array() ), $today );
	}

	/**
	 * Start a fresh day when the stored one is over. Pure.
	 *
	 * @param array<string,mixed> $state Stored state.
	 * @param string              $today Site date, Y-m-d.
	 * @return array{date:string,langs:array<string,array<string,mixed>>}
	 */
	public static function roll( array $state, string $today ): array {
		if ( ( $state['date'] ?? '' ) !== $today || ! isset( $state['langs'] ) || ! is_array( $state['langs'] ) ) {
			return array(
				'date'  => $today,
				'langs' => array(),
			);
		}
		return array(
			'date'  => $today,
			'langs' => $state['langs'],
		);
	}

	/**
	 * One language's counters, with every field present. Pure.
	 *
	 * @param array<string,mixed> $state State.
	 * @param string              $lang  Language.
	 * @return array{summary:int,articles:int,skips:int,fails:int,tried:array<int,int>}
	 */
	public static function lang_state( array $state, string $lang ): array {
		$row = isset( $state['langs'][ $lang ] ) && is_array( $state['langs'][ $lang ] ) ? $state['langs'][ $lang ] : array();
		return array(
			'summary'  => (int) ( $row['summary'] ?? 0 ),
			'articles' => (int) ( $row['articles'] ?? 0 ),
			'skips'    => (int) ( $row['skips'] ?? 0 ),
			'fails'    => (int) ( $row['fails'] ?? 0 ),
			'tried'    => array_values( array_map( 'intval', (array) ( $row['tried'] ?? array() ) ) ),
		);
	}

	/**
	 * The next job to do today, or null when the day is done. Pure.
	 *
	 * Summaries go first, in every language, then articles one language at a
	 * time in turn — so a day cut short by the generation limit has something
	 * in each language rather than everything in the first.
	 *
	 * @param array<string,mixed> $state Today's state (already rolled).
	 * @param array<string,mixed> $cfg   Settings.
	 * @param int                 $hour  Current hour on the site clock, 0–23.
	 * @param array<int,string>   $langs Configured languages.
	 * @return array{kind:string,lang:string}|null
	 */
	public static function next_job( array $state, array $cfg, int $hour, array $langs ): ?array {
		if ( empty( $cfg['enabled'] ) || $hour < (int) ( $cfg['hour'] ?? 0 ) ) {
			return null;
		}

		if ( ! empty( $cfg['summary'] ) ) {
			foreach ( $langs as $lang ) {
				$row = self::lang_state( $state, $lang );
				if ( $row['fails'] < self::MAX_FAILS && 0 === $row['summary'] ) {
					return array(
						'kind' => 'summary',
						'lang' => $lang,
					);
				}
			}
		}

		$quota = (int) ( $cfg['per_lang'] ?? 0 );
		for ( $round = 0; $round < $quota; $round++ ) {
			foreach ( $langs as $lang ) {
				$row = self::lang_state( $state, $lang );
				if ( $row['fails'] >= self::MAX_FAILS ) {
					continue;
				}
				if ( ( $row['articles'] + $row['skips'] ) <= $round ) {
					return array(
						'kind' => 'article',
						'lang' => $lang,
					);
				}
			}
		}

		return null;
	}

	/**
	 * Choose the group to write about. Pure.
	 *
	 * A story several feeds are running is worth more than one a single feed
	 * ran, and a fresh story more than a two-day-old one. A group of one is
	 * taken only as a last resort and only while it is still today's news.
	 *
	 * @param array<int,object> $groups Open groups of one language (id, size, updated_at on the site clock).
	 * @param int               $now    Now on the same clock: strtotime( current_time( 'mysql' ) ).
	 * @param array<int,int>    $skip   Group ids already tried today.
	 * @return int Group id, or 0 when nothing is worth writing.
	 */
	public static function pick_group( array $groups, int $now, array $skip = array() ): int {
		$best       = 0;
		$best_score = -1.0;
		foreach ( $groups as $group ) {
			$id = (int) ( $group->id ?? 0 );
			if ( $id <= 0 || in_array( $id, $skip, true ) ) {
				continue;
			}
			$size    = (int) ( $group->size ?? 0 );
			$updated = strtotime( (string) ( $group->updated_at ?? '' ) );
			$age     = false === $updated ? PHP_INT_MAX : max( 0, $now - (int) $updated );

			if ( $size < 1 || $age > 3 * 86400 ) {
				continue;
			}
			if ( $size < 2 && $age > 86400 ) {
				continue;
			}

			// Noise groups well — it repeats — so size alone would pick it.
			$interest = Newsworthy::interest( (string) ( $group->label ?? '' ) );
			if ( 0 === $interest ) {
				continue;
			}

			$score = (float) min( $size, 8 ) + 1.5 * $interest;
			if ( $age <= 86400 ) {
				$score += 3.0;
			} elseif ( $age <= 2 * 86400 ) {
				$score += 1.0;
			}
			if ( $size < 2 ) {
				$score -= 2.0;
			}

			if ( $score > $best_score || ( $score === $best_score && $id > $best ) ) {
				$best_score = $score;
				$best       = $id;
			}
		}
		return $best;
	}

	/**
	 * One heartbeat: watch for trouble, do at most one job, book the next.
	 *
	 * @return array{job:?array,result:string} What happened, for the admin page.
	 */
	public static function tick(): array {
		Alerts::watch();

		$cfg   = self::settings();
		$state = self::state();
		$langs = Settings::languages();
		$job   = self::next_job( $state, $cfg, (int) current_time( 'G' ), $langs );

		if ( null === $job ) {
			return array(
				'job'    => null,
				'result' => 'idle',
			);
		}
		if ( Generator::over_daily_limit() ) {
			return array(
				'job'    => $job,
				'result' => 'daily-limit',
			);
		}

		$lang   = $job['lang'];
		$row    = self::lang_state( $state, $lang );
		$result = 'ok';

		if ( 'summary' === $job['kind'] ) {
			$out = Daily_Summary::generate( $lang );
			if ( is_wp_error( $out ) && 'rssai_summary_thin' === $out->get_error_code() ) {
				// Not enough news to summarise is a quiet day, not a failure.
				$row['summary'] = 1;
				$result         = 'skipped';
				Logger::log( 'autopilot', sprintf( 'summary lang=%s skipped: %s', $lang, $out->get_error_message() ) );
			} elseif ( is_wp_error( $out ) ) {
				++$row['fails'];
				$result = 'error';
				Logger::log( 'generate-error', sprintf( 'autopilot summary lang=%s: %s', $lang, $out->get_error_message() ) );
			} else {
				$row['summary'] = 1;
				Logger::log( 'autopilot', sprintf( 'summary lang=%s → post #%d (%s)', $lang, (int) $out, Settings::post_status() ) );
			}
		} else {
			$groups = array_values(
				array_filter(
					Groups::all( 'open' ),
					static fn( $group ) => (string) $group->lang === $lang
				)
			);
			$group_id = self::pick_group( $groups, (int) strtotime( current_time( 'mysql' ) ), $row['tried'] );
			if ( 0 === $group_id ) {
				++$row['skips'];
				$result = 'skipped';
				Logger::log( 'autopilot', sprintf( 'article lang=%s skipped: no group worth writing', $lang ) );
			} else {
				$row['tried'][] = $group_id;
				$out            = Generator::generate( $group_id );
				if ( is_wp_error( $out ) ) {
					++$row['fails'];
					$result = 'error';
					Logger::log( 'generate-error', sprintf( 'autopilot group=%d lang=%s: %s', $group_id, $lang, $out->get_error_message() ) );
				} else {
					++$row['articles'];
					Logger::log( 'autopilot', sprintf( 'group=%d lang=%s → post #%d (%s)', $group_id, $lang, (int) $out, Settings::post_status() ) );
				}
			}
		}

		$state['langs'][ $lang ] = $row;
		update_option( self::OPTION_STATE, $state, false );

		if ( $row['fails'] >= self::MAX_FAILS ) {
			Alerts::notify(
				'autopilot_gave_up_' . $lang,
				'News: autopilot stopped for ' . strtoupper( $lang ) . ' today',
				self::MAX_FAILS . " generations failed in a row. See the log for the reasons.\n" . admin_url( 'admin.php?page=' . Logs_Page::PAGE ),
				DAY_IN_SECONDS
			);
		}

		// More to do today? Carry on in a few minutes, in another process.
		if ( null !== self::next_job( $state, $cfg, (int) current_time( 'G' ), $langs ) && ! wp_next_scheduled( self::STEP_HOOK ) ) {
			wp_schedule_single_event( time() + self::STEP_DELAY, self::STEP_HOOK );
		}

		return array(
			'job'    => $job,
			'result' => $result,
		);
	}
}
