<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Classe para integração com API Nhonga
 */
class WC_Nhonga_API {
    
    /**
     * URL base da API
     */
    const API_BASE_URL = 'https://nhonga.net/api';
    
    /**
     * Chave da API
     */
    private $api_key;
    
    /**
     * Chave secreta
     */
    private $secret_key;
    
    /**
     * Ambiente (dev/prod)
     */
    private $environment;
    
    /**
     * Logger
     */
    private $logger;
    
    /**
     * Construtor
     */
    public function __construct($api_key, $secret_key, $environment = 'prod') {
        $this->api_key = $api_key;
        $this->secret_key = $secret_key;
        $this->environment = $environment;
        $this->logger = new WC_Nhonga_Logger();
    }
    
    /**
     * Criar pagamento via checkout redirect
     */
    public function create_payment($order) {
        $data = array(
            'amount' => floatval($order->get_total()),
            'context' => sprintf(
                __('Pagamento do pedido #%s - %s', 'woocommerce-nhonga'),
                $order->get_order_number(),
                get_bloginfo('name')
            ),
            'callbackUrl' => WC()->api_request_url('wc_nhonga_webhook'),
            'returnUrl' => $this->get_return_url($order),
            'currency' => $order->get_currency(),
            'environment' => $this->environment
        );
        
        $response = $this->make_request('payment/create', $data);
        
        if ($response && isset($response['success']) && $response['success']) {
            // Salvar ID da transação no pedido
            $order->update_meta_data('_nhonga_transaction_id', $response['id']);
            $order->save();
            
            $this->logger->log('info', 'Pagamento criado com sucesso', array(
                'order_id' => $order->get_id(),
                'transaction_id' => $response['id'],
                'amount' => $data['amount']
            ));
            
            return $response;
        }
        
        $this->logger->log('error', 'Falha ao criar pagamento', array(
            'order_id' => $order->get_id(),
            'response' => $response
        ));
        
        return false;
    }
    
    /**
     * Criar pagamento direto (mobile)
     */
    public function create_mobile_payment($order, $method, $phone) {
        $data = array(
            'method' => $method,
            'amount' => floatval($order->get_total()),
            'context' => sprintf(
                __('Pagamento do pedido #%s - %s', 'woocommerce-nhonga'),
                $order->get_order_number(),
                get_bloginfo('name')
            ),
            'useremail' => $order->get_billing_email(),
            'userwhatsApp' => $this->format_phone($phone),
            'phone' => $this->format_phone($phone)
        );
        
        $response = $this->make_request('payment/mobile', $data);
        
        if ($response && isset($response['success']) && $response['success']) {
            // Salvar ID da transação no pedido
            $order->update_meta_data('_nhonga_transaction_id', $response['id']);
            $order->update_meta_data('_nhonga_payment_method', $method);
            $order->update_meta_data('_nhonga_phone', $phone);
            $order->save();
            
            $this->logger->log('info', 'Pagamento mobile criado com sucesso', array(
                'order_id' => $order->get_id(),
                'transaction_id' => $response['id'],
                'method' => $method,
                'phone' => $phone,
                'amount' => $data['amount']
            ));
            
            return $response;
        }
        
        $this->logger->log('error', 'Falha ao criar pagamento mobile', array(
            'order_id' => $order->get_id(),
            'method' => $method,
            'phone' => $phone,
            'response' => $response
        ));
        
        return false;
    }
    
    /**
     * Verificar status do pagamento
     */
    public function check_payment_status($transaction_id) {
        $data = array(
            'id' => $transaction_id
        );
        
        $response = $this->make_request('payment/status', $data);
        
        if ($response && isset($response['success']) && $response['success']) {
            $this->logger->log('info', 'Status verificado com sucesso', array(
                'transaction_id' => $transaction_id,
                'status' => $response['status']
            ));
            
            return $response;
        }
        
        $this->logger->log('error', 'Falha ao verificar status', array(
            'transaction_id' => $transaction_id,
            'response' => $response
        ));
        
        return false;
    }
    
    /**
     * Fazer requisição para API
     */
    private function make_request($endpoint, $data) {
        $url = self::API_BASE_URL . '/' . $endpoint;
        
        $headers = array(
            'apiKey' => $this->api_key,
            'Content-Type' => 'application/json'
        );
        
        $args = array(
            'method' => 'POST',
            'headers' => $headers,
            'body' => json_encode($data),
            'timeout' => 30,
            'sslverify' => true
        );
        
        $this->logger->log('debug', 'Fazendo requisição para API', array(
            'url' => $url,
            'data' => $data
        ));
        
        $response = wp_remote_post($url, $args);
        
        if (is_wp_error($response)) {
            $this->logger->log('error', 'Erro na requisição HTTP', array(
                'error' => $response->get_error_message(),
                'url' => $url
            ));
            return false;
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        
        $this->logger->log('debug', 'Resposta da API recebida', array(
            'code' => $response_code,
            'body' => $response_body
        ));
        
        if ($response_code !== 200) {
            $this->logger->log('error', 'Código de resposta inválido', array(
                'code' => $response_code,
                'body' => $response_body
            ));
            return false;
        }
        
        $decoded_response = json_decode($response_body, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->logger->log('error', 'Erro ao decodificar JSON', array(
                'error' => json_last_error_msg(),
                'body' => $response_body
            ));
            return false;
        }
        
        return $decoded_response;
    }
    
    /**
     * Formatar número de telefone
     */
    private function format_phone($phone) {
        // Remover caracteres não numéricos
        $phone = preg_replace('/[^0-9]/', '', $phone);
        
        // Se começar com 258, remover
        if (substr($phone, 0, 3) === '258') {
            $phone = substr($phone, 3);
        }
        
        // Se começar com 0, remover
        if (substr($phone, 0, 1) === '0') {
            $phone = substr($phone, 1);
        }
        
        // Garantir que tenha 9 dígitos
        if (strlen($phone) === 9) {
            return $phone;
        }
        
        return false;
    }
    
    /**
     * Obter URL de retorno
     */
    private function get_return_url($order) {
        return add_query_arg(array(
            'order_id' => $order->get_id(),
            'key' => $order->get_order_key()
        ), wc_get_endpoint_url('order-received', '', wc_get_checkout_url()));
    }
    
    /**
     * Validar webhook
     */
    public function validate_webhook($headers, $body) {
        if (!isset($headers['secretkey'])) {
            $this->logger->log('error', 'Webhook sem chave secreta');
            return false;
        }
        
        if ($headers['secretkey'] !== $this->secret_key) {
            $this->logger->log('error', 'Chave secreta inválida no webhook');
            return false;
        }
        
        $data = json_decode($body, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $this->logger->log('error', 'JSON inválido no webhook');
            return false;
        }
        
        return $data;
    }
    
    /**
     * Testar conexão com API
     */
    public function test_connection() {
        // Criar um pagamento de teste pequeno para verificar credenciais
        $test_data = array(
            'amount' => 1,
            'context' => 'Teste de conexão API',
            'callbackUrl' => home_url(),
            'returnUrl' => home_url(),
            'currency' => 'MZN',
            'environment' => 'dev'
        );
        
        $response = $this->make_request('payment/create', $test_data);
        
        if ($response && isset($response['success'])) {
            return $response['success'];
        }
        
        return false;
    }
}

