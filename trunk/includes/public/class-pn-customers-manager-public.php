<?php

/**
 * The public-facing functionality of the plugin.
 *
 * Defines the plugin name, version, and two examples hooks for how to enqueue the public-facing stylesheet and JavaScript.
 *
 * @link       padresenlanube.com/
 * @since      1.0.0
 * @package    PN_CUSTOMERS_MANAGER
 * @subpackage PN_CUSTOMERS_MANAGER/public
 * @author     Padres en la Nube
 */
class PN_CUSTOMERS_MANAGER_Public {
	/**
	 * The ID of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $plugin_name    The ID of this plugin.
	 */
	private $plugin_name;

	/**
	 * The version of this plugin.
	 *
	 * @since    1.0.0
	 * @access   private
	 * @var      string    $version    The current version of this plugin.
	 */
	private $version;

	/**
	 * Initialize the class and set its properties.
	 *
	 * @since    1.0.0
	 * @param      string    $plugin_name       The name of the plugin.
	 * @param      string    $version    The version of this plugin.
	 */
	public function __construct($plugin_name, $version) {
		$this->plugin_name = $plugin_name;
		$this->version = $version;
	}

	/**
	 * Register the stylesheets for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function pn_customers_manager_enqueue_styles() {
		if ( ! PN_CUSTOMERS_MANAGER_Common::pn_customers_manager_should_enqueue() ) {
			return;
		}

		wp_enqueue_style($this->plugin_name . '-public', PN_CUSTOMERS_MANAGER_URL . 'assets/css/public/pn-customers-manager-public.css', [], $this->version, 'all');
	}

	/**
	 * Register the JavaScript for the public-facing side of the site.
	 *
	 * @since    1.0.0
	 */
	public function pn_customers_manager_enqueue_scripts() {
		if ( ! PN_CUSTOMERS_MANAGER_Common::pn_customers_manager_should_enqueue() ) {
			return;
		}

		wp_enqueue_script($this->plugin_name . '-public', PN_CUSTOMERS_MANAGER_URL . 'assets/js/public/pn-customers-manager-public.js', ['jquery'], $this->version, false);
	}
}