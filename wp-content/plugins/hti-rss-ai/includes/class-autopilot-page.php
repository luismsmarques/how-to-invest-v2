<?php
/**
 * Admin page for the autopilot and the alerts.
 *
 * Its own option and its own form, not more fields on the Settings screen.
 * That screen writes every key it knows on any save, which is how a retired
 * model name survived for months; keeping this state apart means saving one
 * can never rewrite the other.
 *
 * @package HTI_RSS_AI
 */

namespace HTI\RssAI;

defined( 'ABSPATH' ) || exit;

/**
 * Autopilot settings, today's status and the manual controls.
 */
class Autopilot_Page {

	public const PAGE = 'rssai-autopilot';

	/**
	 * Hooks.
	 */
	public static function init(): void {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 12 );
		add_action( 'admin_post_rssai_autopilot_save', array( __CLASS__, 'handle_save' ) );
		add_action( 'admin_post_rssai_autopilot_step', array( __CLASS__, 'handle_step' ) );
		add_action( 'admin_post_rssai_alert_test', array( __CLASS__, 'handle_test' ) );
	}

	/**
	 * Submenu.
	 */
	public static function menu(): void {
		add_submenu_page(
			Settings::MENU_SLUG,
			__( 'Autopilot', 'hti-rss-ai' ),
			__( 'Autopilot', 'hti-rss-ai' ),
			'manage_options',
			self::PAGE,
			array( __CLASS__, 'render' )
		);
	}

	/**
	 * Store a one-shot notice for the current user and go back to the page.
	 *
	 * @param string $type success|error|info.
	 * @param string $text Message.
	 */
	private static function back( string $type, string $text ): void {
		set_transient(
			'rssai_autopilot_msg_' . get_current_user_id(),
			array(
				'type' => $type,
				'msg'  => $text,
			),
			60
		);
		wp_safe_redirect( admin_url( 'admin.php?page=' . self::PAGE ) );
		exit;
	}

	/**
	 * Save the settings.
	 */
	public static function handle_save(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'hti-rss-ai' ) );
		}
		check_admin_referer( 'rssai_autopilot_save' );

		$raw = array();
		foreach ( array( 'enabled', 'summary', 'angle', 'alerts', 'tg_clear' ) as $flag ) {
			$raw[ $flag ] = empty( $_POST[ $flag ] ) ? 0 : 1;
		}
		foreach ( array( 'per_lang', 'hour' ) as $number ) {
			if ( isset( $_POST[ $number ] ) ) {
				$raw[ $number ] = absint( wp_unslash( $_POST[ $number ] ) );
			}
		}
		// Not sanitize_text_field: the token is validated against its shape in
		// Autopilot::sanitize() and never printed.
		$raw['tg_token'] = isset( $_POST['tg_token'] ) ? trim( (string) wp_unslash( $_POST['tg_token'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$raw['tg_chat']  = isset( $_POST['tg_chat'] ) ? sanitize_text_field( wp_unslash( $_POST['tg_chat'] ) ) : '';

		$stored = (array) get_option( Autopilot::OPTION, array() );
		$clean  = Autopilot::sanitize( $raw, $stored );
		update_option( Autopilot::OPTION, $clean, false );

		Logger::log(
			'settings',
			sprintf(
				'autopilot %s — %d/lang, summary %s, from %02d:00, alerts %s',
				$clean['enabled'] ? 'ON' : 'off',
				(int) $clean['per_lang'],
				$clean['summary'] ? 'on' : 'off',
				(int) $clean['hour'],
				( $clean['alerts'] && '' !== $clean['tg_token'] && '' !== $clean['tg_chat'] ) ? 'on' : 'off'
			)
		);

		self::back( 'success', __( 'Saved.', 'hti-rss-ai' ) );
	}

	/**
	 * Run one autopilot job now.
	 */
	public static function handle_step(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'hti-rss-ai' ) );
		}
		check_admin_referer( 'rssai_autopilot_step' );

		if ( ! (int) Autopilot::setting( 'enabled', 0 ) ) {
			self::back( 'error', __( 'The autopilot is off. Switch it on and save first.', 'hti-rss-ai' ) );
		}

		$out = Autopilot::tick();
		if ( null === $out['job'] ) {
			self::back( 'info', __( 'Nothing to do right now: today’s quota is done, or it is before the starting hour.', 'hti-rss-ai' ) );
		}
		/* translators: 1: job kind, 2: language, 3: result. */
		self::back( 'error' === $out['result'] ? 'error' : 'success', sprintf( __( 'Ran one job: %1$s (%2$s) — %3$s. See the log for details.', 'hti-rss-ai' ), $out['job']['kind'], strtoupper( $out['job']['lang'] ), $out['result'] ) );
	}

	/**
	 * Send a test alert.
	 */
	public static function handle_test(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'hti-rss-ai' ) );
		}
		check_admin_referer( 'rssai_alert_test' );

		$sent = Alerts::send( Alerts::format( 'News: test message', 'Alerts from ' . wp_parse_url( home_url(), PHP_URL_HOST ) . ' are connected.' ) );
		if ( is_wp_error( $sent ) ) {
			self::back( 'error', $sent->get_error_message() );
		}
		self::back( 'success', __( 'Test message sent. Check Telegram.', 'hti-rss-ai' ) );
	}

	/**
	 * The page.
	 */
	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$key = 'rssai_autopilot_msg_' . get_current_user_id();
		$msg = get_transient( $key );
		if ( is_array( $msg ) ) {
			delete_transient( $key );
		}

		$cfg        = Autopilot::settings();
		$state      = Autopilot::state();
		$langs      = Settings::languages();
		$token_set  = '' !== Alerts::token();
		$from_const = defined( 'HTI_RSSAI_TELEGRAM_TOKEN' );
		$next       = wp_next_scheduled( Autopilot::HOOK );
		$step       = wp_next_scheduled( Autopilot::STEP_HOOK );
		$job        = Autopilot::next_job( $state, $cfg, (int) current_time( 'G' ), $langs );
		?>
		<div class="wrap">
			<h1><?php echo esc_html__( 'Autopilot', 'hti-rss-ai' ); ?></h1>
			<p class="description" style="max-width:760px"><?php echo esc_html__( 'Writes a small daily quota of drafts on its own and tells you when they are waiting. It never publishes: everything lands in the review queue, exactly like an article generated by hand.', 'hti-rss-ai' ); ?></p>

			<?php if ( is_array( $msg ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( in_array( (string) ( $msg['type'] ?? '' ), array( 'error', 'info' ), true ) ? (string) $msg['type'] : 'success' ); ?> inline"><p><?php echo esc_html( (string) ( $msg['msg'] ?? '' ) ); ?></p></div>
			<?php endif; ?>

			<?php if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) : ?>
				<div class="notice notice-info inline"><p><?php echo esc_html__( 'WP-Cron is disabled in wp-config.php, so all of this depends on the server cron job that runs wp-cron.php. If that job stops, nothing here runs — which is what the “feeds are not being fetched” alert is for.', 'hti-rss-ai' ); ?></p></div>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="max-width:760px">
				<input type="hidden" name="action" value="rssai_autopilot_save" />
				<?php wp_nonce_field( 'rssai_autopilot_save' ); ?>

				<h2><?php echo esc_html__( 'Daily drafts', 'hti-rss-ai' ); ?></h2>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'Autopilot', 'hti-rss-ai' ); ?></th>
						<td><label><input type="checkbox" name="enabled" value="1" <?php checked( (int) $cfg['enabled'], 1 ); ?> /> <?php echo esc_html__( 'Write the daily quota automatically (into the review queue)', 'hti-rss-ai' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="rssai-ap-per-lang"><?php echo esc_html__( 'Articles per language, per day', 'hti-rss-ai' ); ?></label></th>
						<td>
							<input type="number" id="rssai-ap-per-lang" name="per_lang" min="0" max="5" value="<?php echo (int) $cfg['per_lang']; ?>" class="small-text" />
							<p class="description"><?php echo esc_html__( 'Chosen from the open groups: stories several feeds are running, freshest first. Counts against the daily generation limit in Settings.', 'hti-rss-ai' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Daily summary', 'hti-rss-ai' ); ?></th>
						<td><label><input type="checkbox" name="summary" value="1" <?php checked( (int) $cfg['summary'], 1 ); ?> /> <?php echo esc_html__( 'One explained summary of the last 24 hours per language', 'hti-rss-ai' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="rssai-ap-hour"><?php echo esc_html__( 'Start at', 'hti-rss-ai' ); ?></label></th>
						<td>
							<input type="number" id="rssai-ap-hour" name="hour" min="0" max="23" value="<?php echo (int) $cfg['hour']; ?>" class="small-text" /> <?php echo esc_html__( 'h (site time)', 'hti-rss-ai' ); ?>
							<p class="description"><?php echo esc_html__( 'One job every ten minutes from this hour until the quota is done.', 'hti-rss-ai' ); ?></p>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php echo esc_html__( 'Beginner angle', 'hti-rss-ai' ); ?></th>
						<td>
							<label><input type="checkbox" name="angle" value="1" <?php checked( (int) $cfg['angle'], 1 ); ?> /> <?php echo esc_html__( 'Explain jargon and close every article with a short “what this means if you are starting out” section', 'hti-rss-ai' ); ?></label>
							<p class="description"><?php echo esc_html__( 'Applies to every generation, by hand or automatic. The section explains; it never tells the reader what to do.', 'hti-rss-ai' ); ?></p>
						</td>
					</tr>
				</table>

				<h2><?php echo esc_html__( 'Telegram alerts', 'hti-rss-ai' ); ?></h2>
				<p class="description" style="max-width:760px"><?php echo esc_html__( 'A message when feeds stop being fetched, when part of the pipeline is failing, when the autopilot gives up for the day, and once a day when articles are waiting for review. Create a bot with @BotFather, send it any message from the account or group that should receive the alerts, then fill in both fields.', 'hti-rss-ai' ); ?></p>
				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php echo esc_html__( 'Alerts', 'hti-rss-ai' ); ?></th>
						<td><label><input type="checkbox" name="alerts" value="1" <?php checked( (int) $cfg['alerts'], 1 ); ?> /> <?php echo esc_html__( 'Send alerts', 'hti-rss-ai' ); ?></label></td>
					</tr>
					<tr>
						<th scope="row"><label for="rssai-ap-token"><?php echo esc_html__( 'Bot token', 'hti-rss-ai' ); ?></label></th>
						<td>
							<?php if ( $from_const ) : ?>
								<code>HTI_RSSAI_TELEGRAM_TOKEN</code> <?php echo esc_html__( 'is set in wp-config.php.', 'hti-rss-ai' ); ?>
							<?php else : ?>
								<input type="password" id="rssai-ap-token" name="tg_token" value="" class="regular-text" autocomplete="new-password" placeholder="<?php echo esc_attr( $token_set ? __( 'saved — leave empty to keep it', 'hti-rss-ai' ) : '123456789:AA…' ); ?>" />
								<?php if ( $token_set ) : ?>
									<label style="margin-left:8px"><input type="checkbox" name="tg_clear" value="1" /> <?php echo esc_html__( 'Remove the saved token', 'hti-rss-ai' ); ?></label>
								<?php endif; ?>
								<p class="description"><?php echo esc_html__( 'Never shown again after saving. It can live in wp-config.php instead, as HTI_RSSAI_TELEGRAM_TOKEN.', 'hti-rss-ai' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><label for="rssai-ap-chat"><?php echo esc_html__( 'Chat id', 'hti-rss-ai' ); ?></label></th>
						<td>
							<?php if ( defined( 'HTI_RSSAI_TELEGRAM_CHAT' ) ) : ?>
								<code>HTI_RSSAI_TELEGRAM_CHAT</code> <?php echo esc_html__( 'is set in wp-config.php.', 'hti-rss-ai' ); ?>
							<?php else : ?>
								<input type="text" id="rssai-ap-chat" name="tg_chat" value="<?php echo esc_attr( (string) $cfg['tg_chat'] ); ?>" class="regular-text" placeholder="123456789" />
								<p class="description"><?php echo esc_html__( 'Your numeric id (ask @userinfobot), a group id (starts with -), or @channelname.', 'hti-rss-ai' ); ?></p>
							<?php endif; ?>
						</td>
					</tr>
				</table>
				<?php submit_button(); ?>
			</form>

			<h2><?php echo esc_html__( 'Today', 'hti-rss-ai' ); ?> <span style="font-weight:400;color:#646970">(<?php echo esc_html( (string) $state['date'] ); ?>)</span></h2>
			<table class="widefat striped" style="max-width:760px">
				<thead><tr>
					<th><?php echo esc_html__( 'Language', 'hti-rss-ai' ); ?></th>
					<th><?php echo esc_html__( 'Summary', 'hti-rss-ai' ); ?></th>
					<th><?php echo esc_html__( 'Articles', 'hti-rss-ai' ); ?></th>
					<th><?php echo esc_html__( 'Skipped', 'hti-rss-ai' ); ?></th>
					<th><?php echo esc_html__( 'Failed', 'hti-rss-ai' ); ?></th>
				</tr></thead>
				<tbody>
				<?php foreach ( $langs as $lang ) : ?>
					<?php $row = Autopilot::lang_state( $state, $lang ); ?>
					<tr>
						<td><strong><?php echo esc_html( strtoupper( $lang ) ); ?></strong></td>
						<td><?php echo $row['summary'] ? esc_html__( 'done', 'hti-rss-ai' ) : '—'; ?></td>
						<td><?php echo (int) $row['articles']; ?> / <?php echo (int) $cfg['per_lang']; ?></td>
						<td><?php echo (int) $row['skips']; ?></td>
						<td><?php echo (int) $row['fails']; ?></td>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description">
				<?php
				printf(
					/* translators: 1: next job description, 2: next heartbeat time, 3: waiting-for-review count. */
					esc_html__( 'Next job: %1$s. Next heartbeat: %2$s. Waiting for review: %3$d.', 'hti-rss-ai' ),
					esc_html( null === $job ? __( 'none', 'hti-rss-ai' ) : $job['kind'] . ' ' . strtoupper( $job['lang'] ) ),
					esc_html( $step ? wp_date( 'H:i', (int) $step ) : ( $next ? wp_date( 'H:i', (int) $next ) : __( 'not scheduled', 'hti-rss-ai' ) ) ),
					(int) Alerts::pending_count()
				);
				?>
			</p>
			<p>
				<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=rssai_autopilot_step' ), 'rssai_autopilot_step' ) ); ?>"><?php echo esc_html__( 'Run one job now', 'hti-rss-ai' ); ?></a>
				<?php if ( Alerts::configured() ) : ?>
					<a class="button" href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=rssai_alert_test' ), 'rssai_alert_test' ) ); ?>"><?php echo esc_html__( 'Send a test alert', 'hti-rss-ai' ); ?></a>
				<?php endif; ?>
				<a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_status=' . Settings::post_status() . '&post_type=' . Settings::post_type() ) ); ?>"><?php echo esc_html__( 'Open the review queue', 'hti-rss-ai' ); ?></a>
			</p>
		</div>
		<?php
	}
}
