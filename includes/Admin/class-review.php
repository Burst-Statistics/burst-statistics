<?php
namespace Burst\Admin;

use Burst\Admin\DomainTypes\Admin_Option_Category;
use Burst\Traits\Admin_Helper;
use Burst\Traits\Helper;

defined( 'ABSPATH' ) || die( 'you do not have access to this page!' );

class Review {
	use Admin_Helper;
	use Helper;

	private int $visitors     = 0;
	private int $min_visitors = 20;
	/**
	 * Register the review notice, its script and its dismiss handlers.
	 *
	 * The notice and its dismissal apply to the whole site, so only users who
	 * manage Burst see it and can dismiss or snooze it. Runs on init, so the
	 * current user is known.
	 */
	public function init(): void {
		if ( ! $this->user_can_manage() || ! $this->show_review_notice() ) {
			return;
		}

		add_action( 'admin_notices', [ $this, 'review_notice_html' ] );
		add_action( 'admin_print_footer_scripts', [ $this, 'insert_dismiss_review' ] );
		add_action( 'wp_ajax_dismiss_review_notice', [ $this, 'dismiss_review_notice_callback' ] );
		add_action( 'admin_init', [ $this, 'process_get_review_dismiss' ] );
	}

	/**
	 * Check if the conditions apply, and show the review notice
	 */
	public function show_review_notice(): bool {
		if ( $this->is_pro() && ! self::is_test() ) {
			return false;
		}

		// show review notice, but only on single site installs.
		if ( is_multisite() ) {
			return false;
		}

		// set a time for users who didn't have it set yet.
		if ( ! get_option( 'burst_activation_time' ) ) {
			update_option( 'burst_activation_time', time(), false );
			return false;
		}

		if ( Admin_Options::get( Admin_Option_Category::CORE, 'review_notice_shown', false ) ) {
			return false;
		}

		// "Maybe later" restarts the waiting period from the moment it was clicked.
		$activation_time = max(
			(int) get_option( 'burst_activation_time' ),
			(int) Admin_Options::get( Admin_Option_Category::CORE, 'review_notice_snoozed_at', 0 )
		);
		$four_weeks_ago  = strtotime( '-4 weeks' );
		$five_weeks_ago  = strtotime( '-5 weeks' );
		// between 4 and 6 weeks ago, check if we reached 200 visitors. If so show the notice. If longer than 6 weeks, always show the notice.
		if ( $activation_time < $four_weeks_ago ) {
			$this->visitors = (int) get_transient( 'burst_review_visitors' );

			if ( $this->visitors === 0 ) {
				$data           = \Burst\burst_loader()->admin->statistics->get_data( [ 'visitors' ], 0, time(), [] );
				$this->visitors = $data['visitors'];
				set_transient( 'burst_review_visitors', $this->visitors, DAY_IN_SECONDS );
			}
			if ( $this->visitors > $this->min_visitors ) {
				return true;
			}
			// always show the notice after 6 weeks have gone by.
			if ( $activation_time < $five_weeks_ago ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Show the review notice HTML
	 */
	public function review_notice_html(): void {
		// not using the form data.
        //phpcs:ignore
		if ( isset( $_GET['burst_dismiss_review'] ) ) {
			return;
		}
		?>
		<style>
			.burst.wrap .notice.burst-review {
				margin: var(--rsp-spacing-l, 30px);
			}

			.burst-container {
				display: flex;
				padding: 12px;
			}

			.burst-container .dashicons {
				margin-left: 10px;
				margin-right: 5px;
			}

			.burst-review-image img {
				margin-top: 0.5em;
			}

			.burst-buttons-row {
				margin-top: 10px;
				display: flex;
				align-items: center;
			}
		</style>
		<div id="message"
			class="updated fade notice is-dismissible burst-review really-simple-plugins"
			style="border-left:4px solid var(--rsp-green, #2e8a37)">
			<div class="burst-container">
				<div class="burst-review-image"><img width="80px"
													src="<?php echo esc_url_raw( BURST_URL ); ?>/assets/img/burst-logo.svg"
													alt="review-logo">
				</div>
				<div style="margin-left:30px">
					<p>
						<b>
							<?php
							if ( $this->visitors > $this->min_visitors ) {
								// translators: %s is the number of visitors tracked by Burst Statistics.
								echo wp_kses_post( $this->sprintf( esc_html__( 'Hi there! Your site is doing awesome! Burst Statistics has tracked %s visitors for you!', 'burst-statistics' ), $this->visitors ) );
							} else {
								esc_html_e( 'Hi, you have been using Burst for more than a month now, awesome!', 'burst-statistics' );
							}
							?>
						</b>
						<?php
						echo wp_kses(
							$this->sprintf(
							// translators: 1: opening anchor tag to the support message form, 2: closing anchor tag.
								__( 'If you have any questions or feedback, leave us a %1$smessage%2$s.', 'burst-statistics' ),
								'<a href="' . esc_url(
									$this->get_website_url(
										'support',
										[
											'utm_source' => 'review_notice',
										]
									)
								) . '" target="_blank">',
								'</a>'
							),
							[
								'a' => [
									'href'   => [],
									'target' => [],
								],
							]
						);
						?>
					</p>
					<p>
						<?php esc_html_e( 'If you have a moment, please consider leaving a review on WordPress.org to spread the word. We greatly appreciate it!', 'burst-statistics' ); ?>
					</p>
					<i>- Hessel</i>
					<div class="burst-buttons-row">
						<a class="button button-primary" target="_blank"
							href="https://wordpress.org/support/plugin/burst-statistics/reviews/#new-post">
							<?php
							esc_html_e(
								'Leave a review',
								'burst-statistics'
							);
							?>
								</a>

						<div class="dashicons dashicons-calendar"></div>
						<a href="#"
							id="burst-maybe-later">
							<?php
							esc_html_e(
								'Maybe later',
								'burst-statistics'
							);
							?>
								</a>

						<div class="dashicons dashicons-no-alt"></div>
						<a id="burst-dismiss-review" href="
						<?php
						echo esc_url(
							wp_nonce_url(
								add_query_arg(
									[
										'page' => 'burst',
										'burst_dismiss_review' => 1,
									],
									admin_url( 'admin.php' )
								),
								'burst_dismiss_review'
							)
						)
						?>
						">
						<?php
						esc_html_e(
							'Don\'t show again',
							'burst-statistics'
						);
						?>
							</a>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Insert some ajax script to dismiss the review notice, and stop nagging about it
	 *
	 * @since  2.0
	 * @access public
	 *
	 * type: dismiss, later
	 */
	public function insert_dismiss_review(): void {
		$ajax_nonce = wp_create_nonce( 'burst_dismiss_review' );
		?>
		<script type='text/javascript'>
			jQuery(document).ready(function($) {
			$('.burst-review.notice.is-dismissible').on('click', '.notice-dismiss', function(event) {
				burst_dismiss_review('dismiss');
			});
			$('.burst-review.notice.is-dismissible').on('click', '#burst-maybe-later', function(event) {
				burst_dismiss_review('later');
				$(this).closest('.burst-review').remove();
			});

			function burst_dismiss_review(type) {
				var data = {
				'action': 'dismiss_review_notice',
				'type': type,
				'token': '<?php echo esc_attr( $ajax_nonce ); ?>',
				};
				$.post(ajaxurl, data, function(response) {});
			}
			});
		</script>
		<?php
	}

	/**
	 * Process the ajax dismissal of the review message.
	 *
	 * "dismiss" hides the notice for good, "later" snoozes it. The snooze has
	 * its own key: burst_activation_time is read as the install date elsewhere
	 * (the "All time" pageviews, milestones, data sharing, imports), so it must
	 * not move. Both change the notice for every user, so they need the manage
	 * capability as well as the nonce.
	 *
	 * @since  2.1
	 * @access public
	 */
	public function dismiss_review_notice_callback(): void {
		$type  = isset( $_POST['type'] ) ? sanitize_title( wp_unslash( $_POST['type'] ) ) : false;
		$token = isset( $_POST['token'] ) ? sanitize_title( wp_unslash( $_POST['token'] ) ) : false;
		if ( ! $this->user_can_manage() || ! wp_verify_nonce( $token, 'burst_dismiss_review' ) ) {
			wp_die();
		}
		if ( $type === 'dismiss' ) {
			Admin_Options::update( Admin_Option_Category::CORE, 'review_notice_shown', true );
		}
		if ( $type === 'later' ) {
			Admin_Options::update( Admin_Option_Category::CORE, 'review_notice_snoozed_at', time() );
		}

		// this is required to terminate immediately and return a proper response.
		wp_die();
	}

	/**
	 * Dismiss review notice with get, which is more stable
	 */
	public function process_get_review_dismiss(): void {
		if ( ! isset( $_GET['burst_dismiss_review'] ) || ! $this->user_can_manage() ) {
			return;
		}
		$nonce = isset( $_GET['_wpnonce'] ) ? sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, 'burst_dismiss_review' ) ) {
			return;
		}
		Admin_Options::update( Admin_Option_Category::CORE, 'review_notice_shown', true );
	}
}
