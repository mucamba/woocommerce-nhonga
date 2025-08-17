<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Classe principal do gateway Nhonga
 */
class WC_Nhonga_Gateway extends WC_Payment_Gateway {
    
    /**
     * Instância da API
     */
    private $api;
    
    /**
     * Logger
     */
    private $logger;
    
    /**
     * Construtor
     */
    public function __construct() {
        $this->id = 'nhonga';
        $this->icon = WC_NHONGA_PLUGIN_URL . 'assets/images/nhonga-logo.png';
        $this->has_fields = true;
        $this->method_title = __('Nhonga Payment Gateway', 'woocommerce-nhonga');
        $this->method_description = __('Aceite pagamentos via M-Pesa, e-Mola e cartões usando a API Nhonga.net', 'woocommerce-nhonga');
        $this->supports = array(
            'products',
            'refunds'
        );
        
        // Carregar configurações
        $this->init_form_fields();
        $this->init_settings();
        
        // Definir propriedades
        $this->title = $this->get_option('title');
        $this->description = $this->get_option('description');
        $this->enabled = $this->get_option('enabled');
        $this->api_key = $this->get_option('api_key');
        $this->secret_key = $this->get_option('secret_key');
        $this->environment = $this->get_option('environment', 'prod');
        $this->payment_mode = $this->get_option('payment_mode', 'redirect');
        $this->debug = 'yes' === $this->get_option('debug', 'no');
        
        // Inicializar API e logger
        $this->api = new WC_Nhonga_API($this->api_key, $this->secret_key, $this->environment);
        $this->logger = new WC_Nhonga_Logger();
        
        // Hooks
        add_action('woocommerce_update_options_payment_gateways_' . $this->id, array($this, 'process_admin_options'));
        add_action('woocommerce_api_wc_gateway_nhonga', array($this, 'check_response'));
        add_action('wp_enqueue_scripts', array($this, 'payment_scripts'));
        add_action('woocommerce_receipt_' . $this->id, array($this, 'receipt_page'));
        
        // AJAX hooks para pagamento direto
        add_action('wp_ajax_nhonga_process_mobile_payment', array($this, 'ajax_process_mobile_payment'));
        add_action('wp_ajax_nopriv_nhonga_process_mobile_payment', array($this, 'ajax_process_mobile_payment'));
        add_action('wp_ajax_nhonga_check_payment_status', array($this, 'ajax_check_payment_status'));
        add_action('wp_ajax_nopriv_nhonga_check_payment_status', array($this, 'ajax_check_payment_status'));
    }
    
    /**
     * Inicializar campos do formulário
     */
    public function init_form_fields() {
        $this->form_fields = array(
            'enabled' => array(
                'title' => __('Ativar/Desativar', 'woocommerce-nhonga'),
                'type' => 'checkbox',
                'label' => __('Ativar Nhonga Payment Gateway', 'woocommerce-nhonga'),
                'default' => 'no'
            ),
            'title' => array(
                'title' => __('Título', 'woocommerce-nhonga'),
                'type' => 'text',
                'description' => __('Título que o cliente verá durante o checkout.', 'woocommerce-nhonga'),
                'default' => __('Pagamento Nhonga', 'woocommerce-nhonga'),
                'desc_tip' => true
            ),
            'description' => array(
                'title' => __('Descrição', 'woocommerce-nhonga'),
                'type' => 'textarea',
                'description' => __('Descrição que o cliente verá durante o checkout.', 'woocommerce-nhonga'),
                'default' => __('Pague com M-Pesa, e-Mola ou cartão de forma segura.', 'woocommerce-nhonga'),
                'desc_tip' => true
            ),
            'api_credentials' => array(
                'title' => __('Credenciais da API', 'woocommerce-nhonga'),
                'type' => 'title',
                'description' => __('Obtenha suas credenciais em https://nhonga.net/dashboard', 'woocommerce-nhonga')
            ),
            'api_key' => array(
                'title' => __('Chave da API', 'woocommerce-nhonga'),
                'type' => 'text',
                'description' => __('Sua chave da API Nhonga.', 'woocommerce-nhonga'),
                'default' => '',
                'desc_tip' => true
            ),
            'secret_key' => array(
                'title' => __('Chave Secreta', 'woocommerce-nhonga'),
                'type' => 'password',
                'description' => __('Sua chave secreta da API Nhonga.', 'woocommerce-nhonga'),
                'default' => '',
                'desc_tip' => true
            ),
            'environment' => array(
                'title' => __('Ambiente', 'woocommerce-nhonga'),
                'type' => 'select',
                'description' => __('Selecione o ambiente para processar pagamentos.', 'woocommerce-nhonga'),
                'default' => 'prod',
                'options' => array(
                    'dev' => __('Teste (Sandbox)', 'woocommerce-nhonga'),
                    'prod' => __('Produção (Live)', 'woocommerce-nhonga')
                ),
                'desc_tip' => true
            ),
            'payment_settings' => array(
                'title' => __('Configurações de Pagamento', 'woocommerce-nhonga'),
                'type' => 'title'
            ),
            'payment_mode' => array(
                'title' => __('Modo de Pagamento', 'woocommerce-nhonga'),
                'type' => 'select',
                'description' => __('Escolha como os clientes farão o pagamento.', 'woocommerce-nhonga'),
                'default' => 'redirect',
                'options' => array(
                    'redirect' => __('Redirecionar para Nhonga (Recomendado)', 'woocommerce-nhonga'),
                    'direct' => __('Pagamento Direto na Loja', 'woocommerce-nhonga'),
                    'both' => __('Permitir Ambos', 'woocommerce-nhonga')
                ),
                'desc_tip' => true
            ),
            'allowed_methods' => array(
                'title' => __('Métodos Permitidos', 'woocommerce-nhonga'),
                'type' => 'multiselect',
                'description' => __('Selecione os métodos de pagamento disponíveis.', 'woocommerce-nhonga'),
                'default' => array('mpesa', 'emola', 'card'),
                'options' => array(
                    'mpesa' => __('M-Pesa', 'woocommerce-nhonga'),
                    'emola' => __('e-Mola', 'woocommerce-nhonga'),
                    'card' => __('Cartões (Visa/Mastercard)', 'woocommerce-nhonga')
                ),
                'desc_tip' => true
            ),
            'advanced_settings' => array(
                'title' => __('Configurações Avançadas', 'woocommerce-nhonga'),
                'type' => 'title'
            ),
            'order_status' => array(
                'title' => __('Status do Pedido', 'woocommerce-nhonga'),
                'type' => 'select',
                'description' => __('Status do pedido após pagamento bem-sucedido.', 'woocommerce-nhonga'),
                'default' => 'processing',
                'options' => array(
                    'processing' => __('Processando', 'woocommerce-nhonga'),
                    'completed' => __('Concluído', 'woocommerce-nhonga')
                ),
                'desc_tip' => true
            ),
            'auto_redirect' => array(
                'title' => __('Redirecionamento Automático', 'woocommerce-nhonga'),
                'type' => 'checkbox',
                'label' => __('Redirecionar automaticamente após confirmar pedido', 'woocommerce-nhonga'),
                'description' => __('Se ativado, o cliente será redirecionado imediatamente para o pagamento.', 'woocommerce-nhonga'),
                'default' => 'yes',
                'desc_tip' => true
            ),
            'debug' => array(
                'title' => __('Log de Debug', 'woocommerce-nhonga'),
                'type' => 'checkbox',
                'label' => __('Ativar logging', 'woocommerce-nhonga'),
                'description' => __('Salvar logs de debug para solução de problemas.', 'woocommerce-nhonga'),
                'default' => 'no',
                'desc_tip' => true
            ),
            'test_connection' => array(
                'title' => __('Testar Conexão', 'woocommerce-nhonga'),
                'type' => 'title',
                'description' => $this->get_connection_test_html()
            )
        );
    }
    
    /**
     * HTML para teste de conexão
     */
    private function get_connection_test_html() {
        ob_start();
        ?>
        <div id="nhonga-connection-test">
            <button type="button" id="test-nhonga-connection" class="button-secondary">
                <?php esc_html_e('Testar Conexão', 'woocommerce-nhonga'); ?>
            </button>
            <div id="connection-test-result" style="margin-top: 10px;"></div>
        </div>
        <script>
        jQuery(document).ready(function($) {
            $('#test-nhonga-connection').on('click', function() {
                var button = $(this);
                var result = $('#connection-test-result');
                
                button.prop('disabled', true).text('<?php esc_html_e('Testando...', 'woocommerce-nhonga'); ?>');
                result.html('');
                
                $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'nhonga_test_connection',
                        api_key: $('#woocommerce_nhonga_api_key').val(),
                        secret_key: $('#woocommerce_nhonga_secret_key').val(),
                        environment: $('#woocommerce_nhonga_environment').val(),
                        nonce: '<?php echo wp_create_nonce('nhonga_test_connection'); ?>'
                    },
                    success: function(response) {
                        if (response.success) {
                            result.html('<span style="color: green;">✓ ' + response.data.message + '</span>');
                        } else {
                            result.html('<span style="color: red;">✗ ' + response.data.message + '</span>');
                        }
                    },
                    error: function() {
                        result.html('<span style="color: red;">✗ <?php esc_html_e('Erro na requisição', 'woocommerce-nhonga'); ?></span>');
                    },
                    complete: function() {
                        button.prop('disabled', false).text('<?php esc_html_e('Testar Conexão', 'woocommerce-nhonga'); ?>');
                    }
                });
            });
        });
        </script>
        <?php
        return ob_get_clean();
    }
    
    /**
     * Validar campos admin
     */
    public function validate_fields() {
        $errors = array();
        
        // Validar chave da API
        if (empty($_POST['woocommerce_nhonga_api_key'])) {
            $errors[] = __('Chave da API é obrigatória.', 'woocommerce-nhonga');
        }
        
        // Validar chave secreta
        if (empty($_POST['woocommerce_nhonga_secret_key'])) {
            $errors[] = __('Chave secreta é obrigatória.', 'woocommerce-nhonga');
        }
        
        // Exibir erros
        if (!empty($errors)) {
            foreach ($errors as $error) {
                WC_Admin_Settings::add_error($error);
            }
            return false;
        }
        
        return true;
    }
    
    /**
     * Processar opções admin
     */
    public function process_admin_options() {
        if (!$this->validate_fields()) {
            return false;
        }
        
        return parent::process_admin_options();
    }
    
    /**
     * Verificar se gateway está disponível
     */
    public function is_available() {
        if ($this->enabled !== 'yes') {
            return false;
        }
        
        if (empty($this->api_key) || empty($this->secret_key)) {
            return false;
        }
        
        return true;
    }
    
    /**
     * Campos de pagamento
     */
    public function payment_fields() {
        if ($this->description) {
            echo wpautop(wptexturize($this->description));
        }
        
        if ($this->payment_mode === 'direct' || $this->payment_mode === 'both') {
            $this->direct_payment_fields();
        }
    }
    
    /**
     * Campos de pagamento direto
     */
    private function direct_payment_fields() {
        $allowed_methods = $this->get_option('allowed_methods', array('mpesa', 'emola', 'card'));
        ?>
        <div id="nhonga-payment-fields">
            <p class="form-row form-row-wide">
                <label for="nhonga-payment-method"><?php esc_html_e('Método de Pagamento', 'woocommerce-nhonga'); ?> <span class="required">*</span></label>
                <select id="nhonga-payment-method" name="nhonga_payment_method" class="select">
                    <option value=""><?php esc_html_e('Selecione um método', 'woocommerce-nhonga'); ?></option>
                    <?php if (in_array('mpesa', $allowed_methods)): ?>
                        <option value="mpesa"><?php esc_html_e('M-Pesa', 'woocommerce-nhonga'); ?></option>
                    <?php endif; ?>
                    <?php if (in_array('emola', $allowed_methods)): ?>
                        <option value="emola"><?php esc_html_e('e-Mola', 'woocommerce-nhonga'); ?></option>
                    <?php endif; ?>
                    <?php if (in_array('card', $allowed_methods)): ?>
                        <option value="card"><?php esc_html_e('Cartão de Crédito/Débito', 'woocommerce-nhonga'); ?></option>
                    <?php endif; ?>
                </select>
            </p>
            
            <div id="nhonga-mobile-fields" style="display: none;">
                <p class="form-row form-row-wide">
                    <label for="nhonga-phone"><?php esc_html_e('Número de Telefone', 'woocommerce-nhonga'); ?> <span class="required">*</span></label>
                    <input id="nhonga-phone" name="nhonga_phone" type="tel" class="input-text" placeholder="84xxxxxxx" />
                    <small><?php esc_html_e('Digite seu número sem o código do país (258)', 'woocommerce-nhonga'); ?></small>
                </p>
            </div>
            
            <div id="nhonga-card-notice" style="display: none;">
                <p><em><?php esc_html_e('Você será redirecionado para inserir os dados do cartão de forma segura.', 'woocommerce-nhonga'); ?></em></p>
            </div>
        </div>
        
        <script>
        jQuery(document).ready(function($) {
            $('#nhonga-payment-method').on('change', function() {
                var method = $(this).val();
                var mobileFields = $('#nhonga-mobile-fields');
                var cardNotice = $('#nhonga-card-notice');
                
                mobileFields.hide();
                cardNotice.hide();
                
                if (method === 'mpesa' || method === 'emola') {
                    mobileFields.show();
                } else if (method === 'card') {
                    cardNotice.show();
                }
            });
        });
        </script>
        <?php
    }
    
    /**
     * Validar campos
     */
    public function validate_fields() {
        if ($this->payment_mode === 'direct' || $this->payment_mode === 'both') {
            $payment_method = isset($_POST['nhonga_payment_method']) ? sanitize_text_field($_POST['nhonga_payment_method']) : '';
            
            if (empty($payment_method)) {
                wc_add_notice(__('Por favor, selecione um método de pagamento.', 'woocommerce-nhonga'), 'error');
                return false;
            }
            
            if (($payment_method === 'mpesa' || $payment_method === 'emola') && empty($_POST['nhonga_phone'])) {
                wc_add_notice(__('Por favor, insira seu número de telefone.', 'woocommerce-nhonga'), 'error');
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Processar pagamento
     */
    public function process_payment($order_id) {
        $order = wc_get_order($order_id);
        
        if (!$order) {
            return array(
                'result' => 'failure',
                'messages' => __('Pedido não encontrado.', 'woocommerce-nhonga')
            );
        }
        
        // Determinar modo de pagamento
        $payment_method = isset($_POST['nhonga_payment_method']) ? sanitize_text_field($_POST['nhonga_payment_method']) : '';
        
        if ($this->payment_mode === 'direct' && !empty($payment_method)) {
            return $this->process_direct_payment($order, $payment_method);
        } else {
            return $this->process_redirect_payment($order);
        }
    }
    
    /**
     * Processar pagamento por redirecionamento
     */
    private function process_redirect_payment($order) {
        $response = $this->api->create_payment($order);
        
        if ($response && isset($response['redirectUrl'])) {
            // Marcar pedido como pendente
            $order->update_status('pending', __('Aguardando pagamento via Nhonga.', 'woocommerce-nhonga'));
            
            // Limpar carrinho
            WC()->cart->empty_cart();
            
            if ($this->get_option('auto_redirect') === 'yes') {
                return array(
                    'result' => 'success',
                    'redirect' => $response['redirectUrl']
                );
            } else {
                return array(
                    'result' => 'success',
                    'redirect' => $order->get_checkout_payment_url(true)
                );
            }
        }
        
        wc_add_notice(__('Erro ao processar pagamento. Tente novamente.', 'woocommerce-nhonga'), 'error');
        return array('result' => 'failure');
    }
    
    /**
     * Processar pagamento direto
     */
    private function process_direct_payment($order, $method) {
        if ($method === 'card') {
            // Para cartões, usar redirecionamento
            return $this->process_redirect_payment($order);
        }
        
        $phone = isset($_POST['nhonga_phone']) ? sanitize_text_field($_POST['nhonga_phone']) : '';
        
        if (empty($phone)) {
            wc_add_notice(__('Número de telefone é obrigatório.', 'woocommerce-nhonga'), 'error');
            return array('result' => 'failure');
        }
        
        $response = $this->api->create_mobile_payment($order, $method, $phone);
        
        if ($response && isset($response['success']) && $response['success']) {
            // Marcar pedido como pendente
            $order->update_status('pending', sprintf(
                __('Aguardando confirmação do pagamento %s.', 'woocommerce-nhonga'),
                $method === 'mpesa' ? 'M-Pesa' : 'e-Mola'
            ));
            
            // Limpar carrinho
            WC()->cart->empty_cart();
            
            return array(
                'result' => 'success',
                'redirect' => add_query_arg(array(
                    'nhonga_direct_payment' => '1',
                    'transaction_id' => $response['id']
                ), $order->get_checkout_order_received_url())
            );
        }
        
        $error_message = isset($response['error']) ? $response['error'] : __('Erro ao processar pagamento. Tente novamente.', 'woocommerce-nhonga');
        wc_add_notice($error_message, 'error');
        return array('result' => 'failure');
    }
    
    /**
     * Página de recibo
     */
    public function receipt_page($order_id) {
        $order = wc_get_order($order_id);
        $transaction_id = $order->get_meta('_nhonga_transaction_id');
        
        if ($transaction_id) {
            $response = $this->api->create_payment($order);
            
            if ($response && isset($response['redirectUrl'])) {
                echo '<p>' . esc_html__('Redirecionando para o pagamento...', 'woocommerce-nhonga') . '</p>';
                echo '<script>window.location.href = "' . esc_url($response['redirectUrl']) . '";</script>';
                echo '<p><a href="' . esc_url($response['redirectUrl']) . '" class="button">' . esc_html__('Clique aqui se não for redirecionado automaticamente', 'woocommerce-nhonga') . '</a></p>';
            }
        }
    }
    
    /**
     * Scripts de pagamento
     */
    public function payment_scripts() {
        if (!is_checkout()) {
            return;
        }
        
        wp_enqueue_script(
            'wc-nhonga-checkout',
            WC_NHONGA_PLUGIN_URL . 'assets/js/checkout.js',
            array('jquery'),
            WC_NHONGA_VERSION,
            true
        );
        
        wp_localize_script('wc-nhonga-checkout', 'wc_nhonga_params', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('wc_nhonga_nonce'),
            'payment_mode' => $this->payment_mode
        ));
    }
}

