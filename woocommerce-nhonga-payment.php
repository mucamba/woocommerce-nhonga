<?php
/**
 * Plugin Name: WooCommerce Nhonga Payment Gateway
 * Plugin URI: https://nhonga.net
 * Description: Integração de pagamentos Nhonga para WooCommerce - suporte para M-Pesa, e-Mola e cartões
 * Version: 1.0.0
 * Author: Nhonga Developer
 * Author URI: https://nhonga.net
 * Text Domain: woocommerce-nhonga
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 6.4
 * WC requires at least: 5.0
 * WC tested up to: 8.5
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

// Prevenir acesso direto
if (!defined('ABSPATH')) {
    exit;
}

// Definir constantes do plugin
define('WC_NHONGA_VERSION', '1.0.0');
define('WC_NHONGA_PLUGIN_URL', plugin_dir_url(__FILE__));
define('WC_NHONGA_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('WC_NHONGA_PLUGIN_BASENAME', plugin_basename(__FILE__));

/**
 * Classe principal do plugin WooCommerce Nhonga
 */
class WC_Nhonga_Payment_Plugin {
    
    /**
     * Instância única da classe
     */
    private static $instance = null;
    
    /**
     * Obter instância única
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Construtor
     */
    private function __construct() {
        add_action('plugins_loaded', array($this, 'init'));
        add_action('init', array($this, 'load_textdomain'));
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
    }
    
    /**
     * Inicializar plugin
     */
    public function init() {
        // Verificar se WooCommerce está ativo
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', array($this, 'woocommerce_missing_notice'));
            return;
        }
        
        // Incluir arquivos necessários
        $this->includes();
        
        // Adicionar gateway de pagamento
        add_filter('woocommerce_payment_gateways', array($this, 'add_gateway_class'));
        
        // Adicionar links de ação no plugin
        add_filter('plugin_action_links_' . WC_NHONGA_PLUGIN_BASENAME, array($this, 'plugin_action_links'));
        
        // Adicionar scripts e estilos
        add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
        add_action('admin_enqueue_scripts', array($this, 'admin_enqueue_scripts'));
        
        // Webhook handler
        add_action('woocommerce_api_wc_nhonga_webhook', array($this, 'handle_webhook'));
    }
    
    /**
     * Incluir arquivos necessários
     */
    private function includes() {
        require_once WC_NHONGA_PLUGIN_PATH . 'includes/class-wc-nhonga-gateway.php';
        require_once WC_NHONGA_PLUGIN_PATH . 'includes/class-wc-nhonga-api.php';
        require_once WC_NHONGA_PLUGIN_PATH . 'includes/class-wc-nhonga-webhook.php';
        require_once WC_NHONGA_PLUGIN_PATH . 'includes/class-wc-nhonga-logger.php';
    }
    
    /**
     * Adicionar classe do gateway
     */
    public function add_gateway_class($gateways) {
        $gateways[] = 'WC_Nhonga_Gateway';
        return $gateways;
    }
    
    /**
     * Carregar traduções
     */
    public function load_textdomain() {
        load_plugin_textdomain('woocommerce-nhonga', false, dirname(plugin_basename(__FILE__)) . '/languages/');
    }
    
    /**
     * Aviso se WooCommerce não estiver ativo
     */
    public function woocommerce_missing_notice() {
        echo '<div class="error"><p><strong>' . 
             esc_html__('WooCommerce Nhonga Payment Gateway', 'woocommerce-nhonga') . 
             '</strong> ' . 
             esc_html__('requer que o WooCommerce esteja instalado e ativo.', 'woocommerce-nhonga') . 
             '</p></div>';
    }
    
    /**
     * Links de ação do plugin
     */
    public function plugin_action_links($links) {
        $settings_link = '<a href="' . admin_url('admin.php?page=wc-settings&tab=checkout&section=nhonga') . '">' . 
                        esc_html__('Configurações', 'woocommerce-nhonga') . '</a>';
        array_unshift($links, $settings_link);
        return $links;
    }
    
    /**
     * Enfileirar scripts frontend
     */
    public function enqueue_scripts() {
        if (is_checkout() || is_account_page()) {
            wp_enqueue_script(
                'wc-nhonga-checkout',
                WC_NHONGA_PLUGIN_URL . 'assets/js/checkout.js',
                array('jquery'),
                WC_NHONGA_VERSION,
                true
            );
            
            wp_localize_script('wc-nhonga-checkout', 'wc_nhonga_params', array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('wc_nhonga_nonce')
            ));
            
            wp_enqueue_style(
                'wc-nhonga-checkout',
                WC_NHONGA_PLUGIN_URL . 'assets/css/checkout.css',
                array(),
                WC_NHONGA_VERSION
            );
        }
    }
    
    /**
     * Enfileirar scripts admin
     */
    public function admin_enqueue_scripts($hook) {
        if ('woocommerce_page_wc-settings' === $hook) {
            wp_enqueue_script(
                'wc-nhonga-admin',
                WC_NHONGA_PLUGIN_URL . 'assets/js/admin.js',
                array('jquery'),
                WC_NHONGA_VERSION,
                true
            );
            
            wp_enqueue_style(
                'wc-nhonga-admin',
                WC_NHONGA_PLUGIN_URL . 'assets/css/admin.css',
                array(),
                WC_NHONGA_VERSION
            );
        }
    }
    
    /**
     * Manipular webhook
     */
    public function handle_webhook() {
        $webhook = new WC_Nhonga_Webhook();
        $webhook->handle();
    }
    
    /**
     * Ativação do plugin
     */
    public function activate() {
        // Criar tabelas necessárias se houver
        $this->create_tables();
        
        // Definir versão
        update_option('wc_nhonga_version', WC_NHONGA_VERSION);
        
        // Flush rewrite rules
        flush_rewrite_rules();
    }
    
    /**
     * Desativação do plugin
     */
    public function deactivate() {
        // Limpar cache se necessário
        wp_cache_flush();
    }
    
    /**
     * Criar tabelas necessárias
     */
    private function create_tables() {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'nhonga_transactions';
        
        $charset_collate = $wpdb->get_charset_collate();
        
        $sql = "CREATE TABLE $table_name (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            order_id bigint(20) NOT NULL,
            transaction_id varchar(100) NOT NULL,
            payment_method varchar(50) NOT NULL,
            amount decimal(10,2) NOT NULL,
            status varchar(20) NOT NULL,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY transaction_id (transaction_id),
            KEY order_id (order_id)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
    }
}

// Inicializar plugin
WC_Nhonga_Payment_Plugin::get_instance();

