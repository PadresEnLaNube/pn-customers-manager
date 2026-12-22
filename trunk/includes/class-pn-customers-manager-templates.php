<?php
/**
 * Load the plugin templates.
 *
 * Loads the plugin template files getting them from the templates folders inside common, public or admin, depending on access requirements.
 *
 * @link       padresenlanube.com/
 * @since      1.0.0
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/includes
 * @author     Padres en la Nube
 */
class PN_CUSTOMERS_MANAGER_Templates {
	/**
	 * Load the plugin templates.
	 *
	 * @since    1.0.0
	 */
	public function load_plugin_templates() {
		if ( is_admin() && ( ! class_exists( 'PN_CUSTOMERS_MANAGER_Common' ) || ! PN_CUSTOMERS_MANAGER_Common::pn_customers_manager_is_own_admin_screen() ) ) {
			return;
		}
		if ( ! is_admin() && ! PN_CUSTOMERS_MANAGER_Common::pn_customers_manager_is_crm_page() ) {
			return;
		}

		require_once PN_CUSTOMERS_MANAGER_DIR . 'templates/pn-customers-manager-footer.php';
		require_once PN_CUSTOMERS_MANAGER_DIR . 'templates/pn-customers-manager-popups.php';
	}
}