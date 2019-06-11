<?php

if(!defined('ABSPATH')) exit; // Exit if accessed directly

class WC_Backorder_Split {

	public $plugin_url;

	public $plugin_path;

	public $version;

	public $token;
	
	public $text_domain;

	public $frontend;

	private $file;

	public function __construct($file) {

		$this->file = $file;
		$this->plugin_url = trailingslashit(plugins_url('', $plugin = $file));
		$this->plugin_path = trailingslashit(dirname($file));
		$this->token = WC_BACKORDER_SPLIT_PLUGIN_TOKEN;
		$this->text_domain = WC_BACKORDER_SPLIT_TEXT_DOMAIN;
		$this->version = WC_BACKORDER_SPLIT_PLUGIN_VERSION;
		
		add_action('init', array(&$this, 'wcbs_init'), 0);
		add_action( 'admin_enqueue_scripts', array( $this, 'wcbs_admin_styles' ) );

		// Init Frontend
		if ( ! class_exists( 'WC_Backorder_Split_Frontend' ) ) {
			$this->wcbs_load_class('frontend');
			$this->frontend = new WC_Backorder_Split_Frontend();
		}

		// Add new order status in bulk actions (Order's Listing)
		add_filter( 'bulk_actions-edit-shop_order', array($this, 'wcbs_get_custom_order_status_bulk'),10, 2);

		// Register new order status
		add_filter('wc_order_statuses', array($this,'wcbs_add_backorder_order_status'));
		add_filter( 'woocommerce_register_shop_order_post_statuses', array($this,'wcbs_register_new_order_status'));

		// Force Initial Order Status
		add_action( 'woocommerce_order_status_pending', array($this,'wcbs_update_backorder_order_status'), 99, 1 );
		add_action( 'woocommerce_order_status_completed', array($this,'wcbs_update_backorder_order_status'), 99, 1 );
		add_action( 'woocommerce_order_status_processing', array($this,'wcbs_update_backorder_order_status'), 99, 1 );
		add_action( 'woocommerce_order_status_on-hold', array($this,'wcbs_update_backorder_order_status') );
		add_action( 'woocommerce_order_status_cancelled', array($this,'wcbs_update_backorder_order_status'), 99, 1 );

	}
	
	/**
	 * initilize plugin on WP init
	 */
	function wcbs_init() {
		
		// Init Text Domain
		$this->wcbs_load_plugin_textdomain();
	}

/**
   * Load Localisation files.
   *
   * Note: the first-loaded translation file overrides any following ones if the same translation is present
   *
   * @access public
   * @return void
   */
  public function wcbs_load_plugin_textdomain() {
	$locale = is_admin() && function_exists( 'get_user_locale' ) ? get_user_locale() : get_locale();
	$locale = apply_filters( 'plugin_locale', $locale, $this->token );

	unload_textdomain( $this->text_domain );
	load_textdomain( $this->text_domain, WP_LANG_DIR . '/wc-backorder-split/'.$this->text_domain.'-' . $locale . '.mo' );
	load_plugin_textdomain( $this->text_domain, false, plugin_basename( dirname( $this->file ) ) . '/languages' );
  }

	public function wcbs_load_class($class_name = '') {
		if ('' != $class_name && '' != $this->token) {
			require_once ('class-' . esc_attr($this->token) . '-' . esc_attr($class_name) . '.php');
		} // End If Statement
	}// End wcbs_load_class()
	
	/** Cache Helpers *********************************************************/

	/**
	 * Sets a constant preventing some caching plugins from caching a page. Used on dynamic pages
	 *
	 * @access public
	 * @return void
	 */
	public function wcbs_nocache() {
		if (!defined('DONOTCACHEPAGE'))
			define("DONOTCACHEPAGE", "true");
		// WP Super Cache constant
	}

	/**
	 * Enqueue styles.
	 */
	public function wcbs_admin_styles() {
		wp_enqueue_style($this->token.'-admin-css',  $this->plugin_url.'assets/admin/css/admin.css', array(), $this->version);
	}

	/**
	 * Add new order status in WC
	 *
	 * @param array $order_statuses
	 * @return array
	 */
	public function wcbs_add_backorder_order_status($order_statuses) {
		global $WC_Backorder_Split;
		$order_statuses['wc-backordered'] = _x( 'Backordered', 'Order status', $WC_Backorder_Split->text_domain );
		return $order_statuses;
	}
	
	/**
	 * Register new order status in WC
	 *
	 * @param array $order_statuses
	 * @return array
	 */
	public function wcbs_register_new_order_status($order_statuses) {
		global $WC_Backorder_Split;
		// Status must start with "wc-"
		$order_statuses['wc-backordered'] = array(
					'label'                     => _x( 'Backordered', 'Order status', $WC_Backorder_Split->text_domain ),
					'public'                    => false,
					'exclude_from_search'       => false,
					'show_in_admin_all_list'    => true,
					'show_in_admin_status_list' => true,
					/* translators: %s: number of orders */
					'label_count'               => _n_noop( 'Backordered <span class="count">(%s)</span>', 'Backordered <span class="count">(%s)</span>', $WC_Backorder_Split->text_domain ),
				);      
		return $order_statuses;
	}

	/**
	 * Update backorder status on status change
	 *
	 * @param int $order_id
	 * @return void
	 */
	public function wcbs_update_backorder_order_status($order_id) {
		$order = wc_get_order( $order_id );

		if ( ! $order ) {
			return;
		}

		$initial_order_status = get_post_meta($order_id,'_initial_order_status',true);

		if(!empty($initial_order_status) && ($initial_order_status=='backordered')) {
			// Status without the "wc-" prefix
			$order->set_status($initial_order_status);
			$order->save();
		}

	}

	/**
	 * Add new order status in bulk actions (Order's Listing)
	 *
	 * @return array
	 */
	public function wcbs_get_custom_order_status_bulk($bulk_actions) {
		// Note: "mark_" must be there instead of "wc"
		$bulk_actions['mark_backordered'] = 'Change status to backordered';
		return $bulk_actions;
	}

}