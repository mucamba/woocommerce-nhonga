<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Classe para manipular webhooks da Nhonga
 */
class WC_Nhonga_Webhook {
    
    /**
     * Logger
     */
    private $logger;
    
    /**
     * Construtor
     */
    public function __construct() {
        $this->logger = new WC_Nhonga_Logger();
    }
    
    /**
     * Manipular webhook
     */
    public function handle() {
        // Verificar método HTTP
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $this->logger->log('error', 'Webhook com método inválido', array(
                'method' => $_SERVER['REQUEST_METHOD']
            ));
            $this->send_response(405, 'Method not allowed');
            return;
        }
        
        // Obter cabeçalhos
        $headers = $this->get_headers();
        
        // Obter corpo da requisição
        $body = file_get_contents('php://input');
        
        if (empty($body)) {
            $this->logger->log('error', 'Webhook com corpo vazio');
            $this->send_response(400, 'Empty body');
            return;
        }
        
        // Obter configurações
        $settings = get_option('woocommerce_nhonga_settings', array());
        $api_key = isset($settings['api_key']) ? $settings['api_key'] : '';
        $secret_key = isset($settings['secret_key']) ? $settings['secret_key'] : '';
        $environment = isset($settings['environment']) ? $settings['environment'] : 'prod';
        
        if (empty($api_key) || empty($secret_key)) {
            $this->logger->log('error', 'Credenciais da API não configuradas');
            $this->send_response(500, 'API credentials not configured');
            return;
        }
        
        // Validar webhook
        $api = new WC_Nhonga_API($api_key, $secret_key, $environment);
        $data = $api->validate_webhook($headers, $body);
        
        if (!$data) {
            $this->logger->log('error', 'Webhook inválido');
            $this->send_response(401, 'Invalid webhook');
            return;
        }
        
        // Processar webhook
        $this->process_webhook($data);
        
        // Responder com sucesso
        $this->send_response(200, 'OK');
    }
    
    /**
     * Processar dados do webhook
     */
    private function process_webhook($data) {
        $this->logger->log_webhook($data['id'], 'received', $data);
        
        // Validar dados obrigatórios
        if (!isset($data['id']) || !isset($data['paid'])) {
            $this->logger->log('error', 'Dados obrigatórios ausentes no webhook', $data);
            return;
        }
        
        $transaction_id = sanitize_text_field($data['id']);
        $amount_paid = floatval($data['paid']);
        $amount_received = isset($data['received']) ? floatval($data['received']) : $amount_paid;
        $fee = isset($data['fee']) ? floatval($data['fee']) : 0;
        $method = isset($data['method']) ? sanitize_text_field($data['method']) : '';
        
        // Encontrar pedido pela transaction_id
        $orders = wc_get_orders(array(
            'meta_key' => '_nhonga_transaction_id',
            'meta_value' => $transaction_id,
            'limit' => 1
        ));
        
        if (empty($orders)) {
            $this->logger->log('error', 'Pedido não encontrado para transação', array(
                'transaction_id' => $transaction_id
            ));
            return;
        }
        
        $order = $orders[0];
        
        // Verificar se o pagamento já foi processado
        if ($order->is_paid()) {
            $this->logger->log('info', 'Pagamento já processado anteriormente', array(
                'order_id' => $order->get_id(),
                'transaction_id' => $transaction_id
            ));
            return;
        }
        
        // Verificar valor do pagamento
        $order_total = floatval($order->get_total());
        
        if ($amount_paid < $order_total) {
            $this->logger->log('error', 'Valor pago insuficiente', array(
                'order_id' => $order->get_id(),
                'transaction_id' => $transaction_id,
                'order_total' => $order_total,
                'amount_paid' => $amount_paid
            ));
            
            $order->add_order_note(sprintf(
                __('Pagamento Nhonga incompleto. Valor esperado: %s, Valor pago: %s', 'woocommerce-nhonga'),
                wc_price($order_total),
                wc_price($amount_paid)
            ));
            
            return;
        }
        
        // Processar pagamento
        $this->complete_payment($order, $data);
    }
    
    /**
     * Completar pagamento
     */
    private function complete_payment($order, $data) {
        $transaction_id = $data['id'];
        $amount_paid = floatval($data['paid']);
        $amount_received = isset($data['received']) ? floatval($data['received']) : $amount_paid;
        $fee = isset($data['fee']) ? floatval($data['fee']) : 0;
        $method = isset($data['method']) ? sanitize_text_field($data['method']) : '';
        
        // Atualizar meta dados do pedido
        $order->update_meta_data('_nhonga_payment_completed', 'yes');
        $order->update_meta_data('_nhonga_amount_paid', $amount_paid);
        $order->update_meta_data('_nhonga_amount_received', $amount_received);
        $order->update_meta_data('_nhonga_fee', $fee);
        $order->update_meta_data('_nhonga_payment_method_used', $method);
        $order->update_meta_data('_nhonga_webhook_processed', current_time('mysql'));
        
        // Definir ID da transação
        $order->set_transaction_id($transaction_id);
        
        // Completar pagamento
        $order->payment_complete($transaction_id);
        
        // Adicionar nota ao pedido
        $note = sprintf(
            __('Pagamento Nhonga confirmado via %s. ID da transação: %s. Valor pago: %s', 'woocommerce-nhonga'),
            $this->get_method_name($method),
            $transaction_id,
            wc_price($amount_paid)
        );
        
        if ($fee > 0) {
            $note .= sprintf(
                __(' (Taxa: %s, Recebido: %s)', 'woocommerce-nhonga'),
                wc_price($fee),
                wc_price($amount_received)
            );
        }
        
        $order->add_order_note($note);
        
        // Salvar pedido
        $order->save();
        
        // Salvar na tabela de transações
        $this->save_transaction($order, $data);
        
        $this->logger->log_transaction(
            $order->get_id(),
            $transaction_id,
            'completed',
            array(
                'method' => $method,
                'amount_paid' => $amount_paid,
                'amount_received' => $amount_received,
                'fee' => $fee
            )
        );
        
        // Disparar ação personalizada
        do_action('wc_nhonga_payment_completed', $order, $data);
    }
    
    /**
     * Salvar transação na tabela personalizada
     */
    private function save_transaction($order, $data) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'nhonga_transactions';
        
        $wpdb->insert(
            $table_name,
            array(
                'order_id' => $order->get_id(),
                'transaction_id' => $data['id'],
                'payment_method' => isset($data['method']) ? $data['method'] : '',
                'amount' => floatval($data['paid']),
                'status' => 'completed'
            ),
            array('%d', '%s', '%s', '%f', '%s')
        );
    }
    
    /**
     * Obter cabeçalhos HTTP
     */
    private function get_headers() {
        $headers = array();
        
        // Tentar diferentes métodos para obter cabeçalhos
        if (function_exists('getallheaders')) {
            $all_headers = getallheaders();
            foreach ($all_headers as $key => $value) {
                $headers[strtolower($key)] = $value;
            }
        } else {
            // Fallback para servidores que não suportam getallheaders
            foreach ($_SERVER as $key => $value) {
                if (substr($key, 0, 5) === 'HTTP_') {
                    $header_key = strtolower(str_replace('_', '-', substr($key, 5)));
                    $headers[$header_key] = $value;
                }
            }
        }
        
        return $headers;
    }
    
    /**
     * Enviar resposta HTTP
     */
    private function send_response($code, $message) {
        http_response_code($code);
        echo $message;
        exit;
    }
    
    /**
     * Obter nome do método de pagamento
     */
    private function get_method_name($method) {
        $methods = array(
            'mpesa' => 'M-Pesa',
            'emola' => 'e-Mola',
            'card' => 'Cartão',
            'visa' => 'Visa',
            'mastercard' => 'Mastercard'
        );
        
        return isset($methods[$method]) ? $methods[$method] : ucfirst($method);
    }
}

