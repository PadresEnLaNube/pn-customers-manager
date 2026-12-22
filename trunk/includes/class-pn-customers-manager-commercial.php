<?php
/**
 * Commercial agents management system.
 *
 * Handles commercial agent applications, approval workflow, dashboard rendering,
 * and admin management page.
 *
 * @link       padresenlanube.com/
 * @since      1.0.9
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/includes
 * @author     Padres en la Nube
 */
class PN_CUSTOMERS_MANAGER_Commercial {

	/**
	 * Render the commercial panel shortcode.
	 *
	 * Shows different content based on user state:
	 * - Not logged in: CTA to login via userspn popup
	 * - Logged in, no application: Application form
	 * - Pending: Status message
	 * - Rejected: Rejection message
	 * - Approved: Commercial dashboard
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string HTML output.
	 */
	public static function render_commercial_panel($atts = []) {
		ob_start();

		if (!is_user_logged_in()) {
			ob_end_clean();
			return '';
		}

		$user_id = get_current_user_id();
		$status = get_user_meta($user_id, 'pn_cm_commercial_status', true);
		$user = wp_get_current_user();

		if (empty($status)) {
			// Show application form
			?>
			<div class="pn-cm-commercial-panel pn-cm-commercial-apply">
				<h2><?php esc_html_e('Commercial Agent Application', 'pn-customers-manager'); ?></h2>
				<p class="pn-cm-commercial-apply-description"><?php esc_html_e('Complete the following form to request access as a commercial agent. We will review your application and notify you.', 'pn-customers-manager'); ?></p>

				<form class="pn-cm-commercial-apply-form" id="pn-cm-commercial-apply-form">
					<div class="pn-cm-commercial-form-row">
						<div class="pn-cm-commercial-form-field">
							<label for="pn_cm_commercial_first_name"><?php esc_html_e('Name', 'pn-customers-manager'); ?> <span class="pn-cm-commercial-required">*</span></label>
							<input type="text" id="pn_cm_commercial_first_name" name="pn_cm_commercial_first_name" value="<?php echo esc_attr($user->first_name); ?>" required />
						</div>
						<div class="pn-cm-commercial-form-field">
							<label for="pn_cm_commercial_last_name"><?php esc_html_e('Last name', 'pn-customers-manager'); ?> <span class="pn-cm-commercial-required">*</span></label>
							<input type="text" id="pn_cm_commercial_last_name" name="pn_cm_commercial_last_name" value="<?php echo esc_attr($user->last_name); ?>" required />
						</div>
					</div>

					<div class="pn-cm-commercial-form-row">
						<div class="pn-cm-commercial-form-field">
							<label for="pn_cm_commercial_email"><?php esc_html_e('Email', 'pn-customers-manager'); ?> <span class="pn-cm-commercial-required">*</span></label>
							<input type="email" id="pn_cm_commercial_email" name="pn_cm_commercial_email" value="<?php echo esc_attr($user->user_email); ?>" required />
						</div>
						<div class="pn-cm-commercial-form-field">
							<label for="pn_cm_commercial_phone"><?php esc_html_e('Phone', 'pn-customers-manager'); ?> <span class="pn-cm-commercial-required">*</span></label>
							<input type="tel" id="pn_cm_commercial_phone" name="pn_cm_commercial_phone" required />
						</div>
					</div>

					<div class="pn-cm-commercial-form-row">
						<div class="pn-cm-commercial-form-field pn-cm-commercial-form-field-full">
							<label for="pn_cm_commercial_company"><?php esc_html_e('Company', 'pn-customers-manager'); ?></label>
							<input type="text" id="pn_cm_commercial_company" name="pn_cm_commercial_company" />
						</div>
					</div>

					<div class="pn-cm-commercial-form-row">
						<div class="pn-cm-commercial-form-field pn-cm-commercial-form-field-full">
							<label for="pn_cm_commercial_message"><?php esc_html_e('Message / Motivation', 'pn-customers-manager'); ?></label>
							<textarea id="pn_cm_commercial_message" name="pn_cm_commercial_message" rows="4"></textarea>
						</div>
					</div>

					<div class="pn-cm-commercial-form-actions">
						<button type="submit" class="pn-cm-commercial-btn pn-cm-commercial-btn-primary">
							<?php esc_html_e('Send application', 'pn-customers-manager'); ?>
						</button>
					</div>

					<div class="pn-cm-commercial-message" style="display:none;"></div>
				</form>
			</div>
			<?php
		} elseif ($status === 'pending') {
			?>
			<div class="pn-cm-commercial-panel pn-cm-commercial-status">
				<div class="pn-cm-commercial-status-box pn-cm-commercial-status-pending">
					<span class="material-icons-outlined pn-cm-commercial-status-icon">hourglass_top</span>
					<h2><?php esc_html_e('Application under review', 'pn-customers-manager'); ?></h2>
					<p><?php esc_html_e('Your application as a commercial agent is being reviewed. We will notify you when there is an update.', 'pn-customers-manager'); ?></p>
				</div>
			</div>
			<?php
		} elseif ($status === 'rejected') {
			?>
			<div class="pn-cm-commercial-panel pn-cm-commercial-status">
				<div class="pn-cm-commercial-status-box pn-cm-commercial-status-rejected">
					<span class="material-icons-outlined pn-cm-commercial-status-icon">cancel</span>
					<h2><?php esc_html_e('Application rejected', 'pn-customers-manager'); ?></h2>
					<p><?php esc_html_e('Your application as a commercial agent has been rejected. If you believe this is an error, contact support.', 'pn-customers-manager'); ?></p>
				</div>
			</div>
			<?php
		} elseif ($status === 'approved') {
			echo wp_kses_post(self::render_commercial_dashboard());
		}

		return ob_get_clean();
	}

	/**
	 * Render the approved commercial agent dashboard.
	 *
	 * Shows stats cards, CRM link, and embedded referrals panel.
	 *
	 * @return string HTML output.
	 */
	public static function render_commercial_dashboard() {
		$user_id = get_current_user_id();
		$referrals = PN_CUSTOMERS_MANAGER_Referral::get_user_referrals($user_id);
		$completed_count = PN_CUSTOMERS_MANAGER_Referral::get_completed_count($user_id);
		$total_count = count($referrals);
		$pending_count = $total_count - $completed_count;
		$conversion_rate = $total_count > 0 ? round(($completed_count / $total_count) * 100, 1) : 0;

		$crm_page_id = get_option('pn_customers_manager_commercial_crm_page', '');
		$crm_url = !empty($crm_page_id) ? get_permalink($crm_page_id) : '';

		ob_start();
		?>
		<div class="pn-cm-commercial-panel pn-cm-commercial-dashboard">
			<h2><?php esc_html_e('Commercial Panel', 'pn-customers-manager'); ?></h2>

			<div class="pn-cm-commercial-stats">
				<div class="pn-cm-commercial-stat-card">
					<span class="pn-cm-commercial-stat-number"><?php echo esc_html($total_count); ?></span>
					<span class="pn-cm-commercial-stat-label"><?php esc_html_e('Referred sent', 'pn-customers-manager'); ?></span>
				</div>
				<div class="pn-cm-commercial-stat-card">
					<span class="pn-cm-commercial-stat-number"><?php echo esc_html($completed_count); ?></span>
					<span class="pn-cm-commercial-stat-label"><?php esc_html_e('Completed', 'pn-customers-manager'); ?></span>
				</div>
				<div class="pn-cm-commercial-stat-card">
					<span class="pn-cm-commercial-stat-number"><?php echo esc_html($pending_count); ?></span>
					<span class="pn-cm-commercial-stat-label"><?php esc_html_e('Pending', 'pn-customers-manager'); ?></span>
				</div>
				<div class="pn-cm-commercial-stat-card">
					<span class="pn-cm-commercial-stat-number"><?php echo esc_html($conversion_rate); ?>%</span>
					<span class="pn-cm-commercial-stat-label"><?php esc_html_e('Conversion rate', 'pn-customers-manager'); ?></span>
				</div>
			</div>

			<?php if (!empty($crm_url)) : ?>
			<div class="pn-cm-commercial-crm-link">
				<a href="<?php echo esc_url($crm_url); ?>" class="pn-cm-commercial-btn pn-cm-commercial-btn-primary">
					
					<?php esc_html_e('Access the CRM', 'pn-customers-manager'); ?>
				</a>
			</div>
			<?php endif; ?>

			<div class="pn-cm-commercial-referrals-section">
				<h3><?php esc_html_e('My Referrals', 'pn-customers-manager'); ?></h3>
				<?php echo wp_kses_post(PN_CUSTOMERS_MANAGER_Referral::render_referrals_shortcode()); ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Handle commercial application via AJAX.
	 *
	 * Validates required fields and stores user meta.
	 *
	 * @return array Response with error_key.
	 */
	public static function handle_commercial_application() {
		if (!is_user_logged_in()) {
			return [
				'error_key' => 'not_logged_in',
				'error_content' => esc_html__('You must be logged in to send your application.', 'pn-customers-manager')
			];
		}

		$user_id = get_current_user_id();

		// Check if already applied
		$existing_status = get_user_meta($user_id, 'pn_cm_commercial_status', true);
		if (!empty($existing_status)) {
			return [
				'error_key' => 'already_applied',
				'error_content' => esc_html__('You have already sent an application previously.', 'pn-customers-manager')
			];
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Nonce verified in the centralized AJAX handler.
		$first_name = !empty($_POST['pn_cm_commercial_first_name']) ? sanitize_text_field(wp_unslash($_POST['pn_cm_commercial_first_name'])) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$last_name = !empty($_POST['pn_cm_commercial_last_name']) ? sanitize_text_field(wp_unslash($_POST['pn_cm_commercial_last_name'])) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$email = !empty($_POST['pn_cm_commercial_email']) ? sanitize_email(wp_unslash($_POST['pn_cm_commercial_email'])) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$phone = !empty($_POST['pn_cm_commercial_phone']) ? sanitize_text_field(wp_unslash($_POST['pn_cm_commercial_phone'])) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$company = !empty($_POST['pn_cm_commercial_company']) ? sanitize_text_field(wp_unslash($_POST['pn_cm_commercial_company'])) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing
		$message = !empty($_POST['pn_cm_commercial_message']) ? sanitize_textarea_field(wp_unslash($_POST['pn_cm_commercial_message'])) : '';

		// Validate required fields
		if (empty($first_name) || empty($last_name) || empty($email) || empty($phone)) {
			return [
				'error_key' => 'missing_fields',
				'error_content' => esc_html__('Please fill in all required fields.', 'pn-customers-manager')
			];
		}

		if (!is_email($email)) {
			return [
				'error_key' => 'invalid_email',
				'error_content' => esc_html__('Please enter a valid email.', 'pn-customers-manager'),
			];
		}

		// Update WP profile
		wp_update_user([
			'ID' => $user_id,
			'first_name' => $first_name,
			'last_name' => $last_name,
			'user_email' => $email,
		]);

		// Store commercial-specific meta
		update_user_meta($user_id, 'pn_cm_commercial_status', 'pending');
		update_user_meta($user_id, 'pn_cm_commercial_applied_at', current_time('mysql'));
		update_user_meta($user_id, 'pn_cm_commercial_phone', $phone);
		update_user_meta($user_id, 'pn_cm_commercial_company', $company);
		update_user_meta($user_id, 'pn_cm_commercial_message', $message);

		return [
			'error_key' => '',
		];
	}

	/**
	 * Approve a commercial agent.
	 *
	 * Sets status to approved, assigns commercial role, records timestamp.
	 *
	 * @param int $user_id The user ID to approve.
	 * @return array Response with error_key.
	 */
	public static function approve_commercial($user_id) {
		$user_id = absint($user_id);

		if (empty($user_id)) {
			return [
				'error_key' => 'invalid_user',
				'error_content' => esc_html__('Invalid user.', 'pn-customers-manager'),
			];
		}

		$status = get_user_meta($user_id, 'pn_cm_commercial_status', true);
		if ($status !== 'pending') {
			return [
				'error_key' => 'invalid_status',
				'error_content' => esc_html__('This application is not pending.', 'pn-customers-manager'),
			];
		}

		update_user_meta($user_id, 'pn_cm_commercial_status', 'approved');
		update_user_meta($user_id, 'pn_cm_commercial_approved_at', current_time('mysql'));

		$user = new WP_User($user_id);
		$user->add_role('pn_customers_manager_role_commercial');

		return ['error_key' => ''];
	}

	/**
	 * Reject a commercial agent.
	 *
	 * Sets status to rejected.
	 *
	 * @param int $user_id The user ID to reject.
	 * @return array Response with error_key.
	 */
	public static function reject_commercial($user_id) {
		$user_id = absint($user_id);

		if (empty($user_id)) {
			return [
				'error_key' => 'invalid_user',
				'error_content' => esc_html__('Invalid user.', 'pn-customers-manager'),
			];
		}

		$status = get_user_meta($user_id, 'pn_cm_commercial_status', true);
		if ($status !== 'pending') {
			return [
				'error_key' => 'invalid_status',
				'error_content' => esc_html__('This application is not pending.', 'pn-customers-manager'),
			];
		}

		update_user_meta($user_id, 'pn_cm_commercial_status', 'rejected');

		return ['error_key' => ''];
	}

	/**
	 * Get the count of pending commercial applications.
	 *
	 * @return int Pending count.
	 */
	public static function get_pending_count() {
		$users = get_users([
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_key'   => 'pn_cm_commercial_status',
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'meta_value' => 'pending',
			'fields'     => 'ID',
		]);

		return count($users);
	}

	/**
	 * Render the admin page for managing commercial agents.
	 */
	public static function render_admin_commercial_agents() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Admin page load, filtering only.
		$filter = !empty($_GET['status']) ? sanitize_key(wp_unslash($_GET['status'])) : 'all';

		$meta_query = [];
		if ($filter !== 'all') {
			$meta_query[] = [
				'key'   => 'pn_cm_commercial_status',
				'value' => $filter,
			];
		} else {
			$meta_query[] = [
				'key'     => 'pn_cm_commercial_status',
				'compare' => 'EXISTS',
			];
		}

		$agents = get_users([
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query' => $meta_query,
			'orderby'    => 'meta_value',
			'order'      => 'DESC',
			// Only the columns the table prints; the default 'all' fields
			// prime the full user meta cache for every matched user. The
			// per-agent meta below is read with get_user_meta() as before.
			'fields'     => ['ID', 'display_name', 'user_email'],
		]);

		// Count by status
		$count_all = count(get_users([
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query' => [['key' => 'pn_cm_commercial_status', 'compare' => 'EXISTS']],
			'fields'     => 'ID',
		]));
		$count_pending = count(get_users([
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query' => [['key' => 'pn_cm_commercial_status', 'value' => 'pending']],
			'fields'     => 'ID',
		]));
		$count_approved = count(get_users([
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query' => [['key' => 'pn_cm_commercial_status', 'value' => 'approved']],
			'fields'     => 'ID',
		]));
		$count_rejected = count(get_users([
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
			'meta_query' => [['key' => 'pn_cm_commercial_status', 'value' => 'rejected']],
			'fields'     => 'ID',
		]));

		$base_url = admin_url('admin.php?page=pn_customers_manager_commercial_agents');
		?>
		<div class="wrap pn-cm-commercial-admin">
			<h1><?php esc_html_e('Commercial Agents', 'pn-customers-manager'); ?></h1>

			<ul class="subsubsub">
				<li><a href="<?php echo esc_url($base_url); ?>" class="<?php echo $filter === 'all' ? 'current' : ''; ?>"><?php esc_html_e('All', 'pn-customers-manager'); ?> <span class="count">(<?php echo esc_html($count_all); ?>)</span></a> |</li>
				<li><a href="<?php echo esc_url(add_query_arg('status', 'pending', $base_url)); ?>" class="<?php echo $filter === 'pending' ? 'current' : ''; ?>"><?php esc_html_e('Pending', 'pn-customers-manager'); ?> <span class="count">(<?php echo esc_html($count_pending); ?>)</span></a> |</li>
				<li><a href="<?php echo esc_url(add_query_arg('status', 'approved', $base_url)); ?>" class="<?php echo $filter === 'approved' ? 'current' : ''; ?>"><?php esc_html_e('Approved', 'pn-customers-manager'); ?> <span class="count">(<?php echo esc_html($count_approved); ?>)</span></a> |</li>
				<li><a href="<?php echo esc_url(add_query_arg('status', 'rejected', $base_url)); ?>" class="<?php echo $filter === 'rejected' ? 'current' : ''; ?>"><?php esc_html_e('Rejected', 'pn-customers-manager'); ?> <span class="count">(<?php echo esc_html($count_rejected); ?>)</span></a></li>
			</ul>

			<table class="wp-list-table widefat fixed striped pn-cm-commercial-table">
				<thead>
					<tr>
						<th><?php esc_html_e('Name', 'pn-customers-manager'); ?></th>
						<th><?php esc_html_e('Email', 'pn-customers-manager'); ?></th>
						<th><?php esc_html_e('Phone', 'pn-customers-manager'); ?></th>
						<th><?php esc_html_e('Company', 'pn-customers-manager'); ?></th>
						<th><?php esc_html_e('Application date', 'pn-customers-manager'); ?></th>
						<th><?php esc_html_e('Status', 'pn-customers-manager'); ?></th>
						<th><?php esc_html_e('Actions', 'pn-customers-manager'); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if (empty($agents)) : ?>
						<tr>
							<td colspan="7"><?php esc_html_e('No commercial agents found.', 'pn-customers-manager'); ?></td>
						</tr>
					<?php else : ?>
						<?php foreach ($agents as $agent) :
							$agent_status = get_user_meta($agent->ID, 'pn_cm_commercial_status', true);
							$applied_at = get_user_meta($agent->ID, 'pn_cm_commercial_applied_at', true);
							$phone = get_user_meta($agent->ID, 'pn_cm_commercial_phone', true);
							$company = get_user_meta($agent->ID, 'pn_cm_commercial_company', true);
							$agent_name = get_user_meta($agent->ID, 'first_name', true) . ' ' . get_user_meta($agent->ID, 'last_name', true);
						?>
						<tr data-user-id="<?php echo esc_attr($agent->ID); ?>">
							<td>
								<strong><?php echo esc_html($agent_name); ?></strong>
							</td>
							<td><?php echo esc_html($agent->user_email); ?></td>
							<td><?php echo esc_html($phone); ?></td>
							<td><?php echo esc_html($company); ?></td>
							<td><?php echo $applied_at ? esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), strtotime($applied_at))) : '-'; ?></td>
							<td>
								<span class="pn-cm-commercial-admin-badge pn-cm-commercial-admin-badge-<?php echo esc_attr($agent_status); ?>">
									<?php
									$status_labels = [
										'pending'  => __('Pending', 'pn-customers-manager'),
										'approved' => __('Approved', 'pn-customers-manager'),
										'rejected' => __('Rejected', 'pn-customers-manager'),
									];
									echo esc_html($status_labels[$agent_status] ?? $agent_status);
									?>
								</span>
							</td>
							<td>
								<?php if ($agent_status === 'pending') : ?>
									<button type="button" class="button button-primary pn-cm-commercial-approve-btn" data-user-id="<?php echo esc_attr($agent->ID); ?>">
										<?php esc_html_e('Approve', 'pn-customers-manager'); ?>
									</button>
									<button type="button" class="button pn-cm-commercial-reject-btn" data-user-id="<?php echo esc_attr($agent->ID); ?>">
										<?php esc_html_e('Reject', 'pn-customers-manager'); ?>
									</button>
								<?php else : ?>
									-
								<?php endif; ?>
							</td>
						</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
		<?php
	}

	/**
	 * Register the Gutenberg block.
	 */
	public static function register_block() {
		if (!function_exists('register_block_type')) {
			return;
		}

		wp_register_script(
			'pn-customers-manager-commercial-panel-block',
			PN_CUSTOMERS_MANAGER_URL . 'assets/js/blocks/pn-customers-manager-commercial-panel.js',
			['wp-blocks', 'wp-element', 'wp-i18n', 'pn-customers-manager-block-preview'],
			defined('PN_CUSTOMERS_MANAGER_VERSION') ? PN_CUSTOMERS_MANAGER_VERSION : '1.0.9',
			true
		);

		register_block_type('pn-customers-manager/commercial-panel', [
			'editor_script'   => 'pn-customers-manager-commercial-panel-block',
			'render_callback' => [__CLASS__, 'render_commercial_panel'],
			'attributes'      => [],
		]);
	}
}
