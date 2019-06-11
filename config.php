<?php

if ( ! defined( 'ABSPATH' ) ) exit;

class WC_Backorder_Split_Config {
    
    public function __construct() {
        $this->define_constants();
    }
    
    /**
     * Define constant if not already set.
     *
     * @param string      $name  Constant name.
     * @param string|bool $value Constant value.
     */
    private function define( $name, $value ) {
        if ( ! defined( $name ) ) {
                define( $name, $value );
        }
    }

    /**
     * Define Plugin Constants.
     */
    private function define_constants() {
        if( !function_exists('get_plugin_data') ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }

        $plugin_data = get_plugin_data( dirname( __FILE__ ). '/wc-backorder-split.php');

        if(!empty($plugin_data)) {
            $this->define( 'WC_BACKORDER_SPLIT_PLUGIN_DIR', plugin_dir_path( __FILE__ ));
            $this->define( 'WC_BACKORDER_SPLIT_PLUGIN_TOKEN', 'wc-backorder-split' );
            $this->define( 'WC_BACKORDER_SPLIT_TEXT_DOMAIN', $plugin_data['TextDomain'] );            
            $this->define( 'WC_BACKORDER_SPLIT_PLUGIN_VERSION', $plugin_data['Version'] );
        }
    }
}

new WC_Backorder_Split_Config();