<?php

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Classe de logger para Nhonga
 */
class WC_Nhonga_Logger {
    
    /**
     * Instância do logger WooCommerce
     */
    private $logger;
    
    /**
     * Contexto do log
     */
    private $context;
    
    /**
     * Construtor
     */
    public function __construct() {
        $this->logger = wc_get_logger();
        $this->context = array('source' => 'nhonga-payment');
    }
    
    /**
     * Log de informação
     */
    public function log($level, $message, $data = array()) {
        if (!$this->is_logging_enabled()) {
            return;
        }
        
        $formatted_message = $this->format_message($message, $data);
        
        switch ($level) {
            case 'debug':
                $this->logger->debug($formatted_message, $this->context);
                break;
            case 'info':
                $this->logger->info($formatted_message, $this->context);
                break;
            case 'notice':
                $this->logger->notice($formatted_message, $this->context);
                break;
            case 'warning':
                $this->logger->warning($formatted_message, $this->context);
                break;
            case 'error':
                $this->logger->error($formatted_message, $this->context);
                break;
            case 'critical':
                $this->logger->critical($formatted_message, $this->context);
                break;
            case 'alert':
                $this->logger->alert($formatted_message, $this->context);
                break;
            case 'emergency':
                $this->logger->emergency($formatted_message, $this->context);
                break;
            default:
                $this->logger->info($formatted_message, $this->context);
        }
    }
    
    /**
     * Formatar mensagem do log
     */
    private function format_message($message, $data = array()) {
        $formatted = '[' . date('Y-m-d H:i:s') . '] ' . $message;
        
        if (!empty($data)) {
            $formatted .= ' | Data: ' . json_encode($data, JSON_UNESCAPED_UNICODE);
        }
        
        return $formatted;
    }
    
    /**
     * Verificar se logging está habilitado
     */
    private function is_logging_enabled() {
        $settings = get_option('woocommerce_nhonga_settings', array());
        return isset($settings['debug']) && 'yes' === $settings['debug'];
    }
    
    /**
     * Log de transação
     */
    public function log_transaction($order_id, $transaction_id, $status, $data = array()) {
        $this->log('info', sprintf(
            'Transação %s para pedido #%d: %s',
            $transaction_id,
            $order_id,
            $status
        ), $data);
    }
    
    /**
     * Log de webhook
     */
    public function log_webhook($transaction_id, $status, $data = array()) {
        $this->log('info', sprintf(
            'Webhook recebido para transação %s: %s',
            $transaction_id,
            $status
        ), $data);
    }
    
    /**
     * Log de erro de API
     */
    public function log_api_error($endpoint, $error, $data = array()) {
        $this->log('error', sprintf(
            'Erro na API %s: %s',
            $endpoint,
            $error
        ), $data);
    }
    
    /**
     * Obter logs recentes
     */
    public function get_recent_logs($limit = 100) {
        if (!$this->is_logging_enabled()) {
            return array();
        }
        
        $log_files = $this->get_log_files();
        $logs = array();
        
        foreach ($log_files as $file) {
            $file_logs = $this->parse_log_file($file, $limit);
            $logs = array_merge($logs, $file_logs);
        }
        
        // Ordenar por data (mais recente primeiro)
        usort($logs, function($a, $b) {
            return strtotime($b['timestamp']) - strtotime($a['timestamp']);
        });
        
        return array_slice($logs, 0, $limit);
    }
    
    /**
     * Obter arquivos de log
     */
    private function get_log_files() {
        $upload_dir = wp_upload_dir();
        $log_dir = $upload_dir['basedir'] . '/wc-logs/';
        
        if (!is_dir($log_dir)) {
            return array();
        }
        
        $files = glob($log_dir . 'nhonga-payment-*.log');
        
        // Ordenar por data de modificação (mais recente primeiro)
        usort($files, function($a, $b) {
            return filemtime($b) - filemtime($a);
        });
        
        return $files;
    }
    
    /**
     * Analisar arquivo de log
     */
    private function parse_log_file($file, $limit) {
        if (!file_exists($file)) {
            return array();
        }
        
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        $logs = array();
        
        foreach (array_reverse($lines) as $line) {
            if (count($logs) >= $limit) {
                break;
            }
            
            $parsed = $this->parse_log_line($line);
            if ($parsed) {
                $logs[] = $parsed;
            }
        }
        
        return $logs;
    }
    
    /**
     * Analisar linha de log
     */
    private function parse_log_line($line) {
        // Formato: YYYY-MM-DD HH:MM:SS LEVEL [source] message
        $pattern = '/^(\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2})\s+(\w+)\s+\[([^\]]+)\]\s+(.+)$/';
        
        if (preg_match($pattern, $line, $matches)) {
            return array(
                'timestamp' => $matches[1],
                'level' => $matches[2],
                'source' => $matches[3],
                'message' => $matches[4]
            );
        }
        
        return false;
    }
    
    /**
     * Limpar logs antigos
     */
    public function cleanup_old_logs($days = 30) {
        $log_files = $this->get_log_files();
        $cutoff_time = time() - ($days * 24 * 60 * 60);
        
        foreach ($log_files as $file) {
            if (filemtime($file) < $cutoff_time) {
                unlink($file);
            }
        }
    }
}

