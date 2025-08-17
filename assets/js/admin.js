jQuery(document).ready(function($) {
    'use strict';
    
    var nhongaAdmin = {
        
        /**
         * Inicializar
         */
        init: function() {
            this.bindEvents();
            this.setupConditionalFields();
        },
        
        /**
         * Vincular eventos
         */
        bindEvents: function() {
            $(document).on('click', '#test-nhonga-connection', this.testConnection);
            $(document).on('change', '#woocommerce_nhonga_payment_mode', this.togglePaymentModeFields);
            $(document).on('change', '#woocommerce_nhonga_environment', this.toggleEnvironmentNotice);
            $(document).on('change', '#woocommerce_nhonga_debug', this.toggleDebugInfo);
        },
        
        /**
         * Configurar campos condicionais
         */
        setupConditionalFields: function() {
            this.togglePaymentModeFields();
            this.toggleEnvironmentNotice();
            this.toggleDebugInfo();
        },
        
        /**
         * Testar conexão com API
         */
        testConnection: function(e) {
            e.preventDefault();
            
            var $button = $(this);
            var $result = $('#connection-test-result');
            var originalText = $button.text();
            
            // Obter valores dos campos
            var apiKey = $('#woocommerce_nhonga_api_key').val();
            var secretKey = $('#woocommerce_nhonga_secret_key').val();
            var environment = $('#woocommerce_nhonga_environment').val();
            
            // Validar campos obrigatórios
            if (!apiKey || !secretKey) {
                $result.html('<span style="color: red;">✗ Por favor, preencha a chave da API e chave secreta.</span>');
                return;
            }
            
            // Desabilitar botão e mostrar loading
            $button.prop('disabled', true).text('Testando...');
            $result.html('<span style="color: #666;">⏳ Testando conexão...</span>');
            
            // Fazer requisição AJAX
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'nhonga_test_connection',
                    api_key: apiKey,
                    secret_key: secretKey,
                    environment: environment,
                    nonce: $('#nhonga_test_nonce').val()
                },
                timeout: 30000,
                success: function(response) {
                    if (response.success) {
                        $result.html('<span style="color: green;">✓ ' + response.data.message + '</span>');
                        nhongaAdmin.showConnectionDetails(response.data);
                    } else {
                        $result.html('<span style="color: red;">✗ ' + (response.data.message || 'Erro desconhecido') + '</span>');
                    }
                },
                error: function(xhr, status, error) {
                    var message = 'Erro na requisição';
                    if (status === 'timeout') {
                        message = 'Timeout - Verifique sua conexão';
                    } else if (xhr.responseJSON && xhr.responseJSON.data) {
                        message = xhr.responseJSON.data.message;
                    }
                    $result.html('<span style="color: red;">✗ ' + message + '</span>');
                },
                complete: function() {
                    $button.prop('disabled', false).text(originalText);
                }
            });
        },
        
        /**
         * Mostrar detalhes da conexão
         */
        showConnectionDetails: function(data) {
            if (data.details) {
                var detailsHtml = '<div class="nhonga-connection-details" style="margin-top: 10px; padding: 10px; background: #f0f8f0; border-left: 4px solid #46b450;">';
                detailsHtml += '<strong>Detalhes da Conexão:</strong><br>';
                detailsHtml += 'Ambiente: ' + (data.details.environment === 'dev' ? 'Teste (Sandbox)' : 'Produção') + '<br>';
                detailsHtml += 'Métodos Disponíveis: ' + (data.details.methods || 'M-Pesa, e-Mola, Cartões') + '<br>';
                detailsHtml += 'Status: Operacional';
                detailsHtml += '</div>';
                
                $('#connection-test-result').append(detailsHtml);
            }
        },
        
        /**
         * Alternar campos do modo de pagamento
         */
        togglePaymentModeFields: function() {
            var mode = $('#woocommerce_nhonga_payment_mode').val();
            var $allowedMethods = $('#woocommerce_nhonga_allowed_methods').closest('tr');
            var $autoRedirect = $('#woocommerce_nhonga_auto_redirect').closest('tr');
            
            if (mode === 'direct') {
                $allowedMethods.show();
                $autoRedirect.hide();
                nhongaAdmin.showModeNotice('direct');
            } else if (mode === 'redirect') {
                $allowedMethods.hide();
                $autoRedirect.show();
                nhongaAdmin.showModeNotice('redirect');
            } else if (mode === 'both') {
                $allowedMethods.show();
                $autoRedirect.show();
                nhongaAdmin.showModeNotice('both');
            }
        },
        
        /**
         * Mostrar aviso do modo
         */
        showModeNotice: function(mode) {
            $('.nhonga-mode-notice').remove();
            
            var notice = '';
            var color = '#0073aa';
            
            switch (mode) {
                case 'direct':
                    notice = 'Modo Direto: Clientes inserem dados de pagamento diretamente na sua loja. Requer validação adicional.';
                    break;
                case 'redirect':
                    notice = 'Modo Redirect: Clientes são redirecionados para página segura da Nhonga. Recomendado para maior segurança.';
                    color = '#46b450';
                    break;
                case 'both':
                    notice = 'Modo Ambos: Clientes podem escolher entre pagamento direto ou redirect. Oferece máxima flexibilidade.';
                    color = '#f56e28';
                    break;
            }
            
            if (notice) {
                var noticeHtml = '<tr class="nhonga-mode-notice">';
                noticeHtml += '<td colspan="2" style="padding: 10px; background: ' + color + '20; border-left: 4px solid ' + color + ';">';
                noticeHtml += '<strong>ℹ️ ' + notice + '</strong>';
                noticeHtml += '</td></tr>';
                
                $('#woocommerce_nhonga_payment_mode').closest('tr').after(noticeHtml);
            }
        },
        
        /**
         * Alternar aviso do ambiente
         */
        toggleEnvironmentNotice: function() {
            var environment = $('#woocommerce_nhonga_environment').val();
            
            $('.nhonga-env-notice').remove();
            
            if (environment === 'dev') {
                var noticeHtml = '<tr class="nhonga-env-notice">';
                noticeHtml += '<td colspan="2" style="padding: 10px; background: #fff3cd; border-left: 4px solid #ffc107;">';
                noticeHtml += '<strong>⚠️ Ambiente de Teste Ativo</strong><br>';
                noticeHtml += 'Nenhuma cobrança real será processada. Use este modo apenas para testes.';
                noticeHtml += '</td></tr>';
                
                $('#woocommerce_nhonga_environment').closest('tr').after(noticeHtml);
            }
        },
        
        /**
         * Alternar informações de debug
         */
        toggleDebugInfo: function() {
            var debug = $('#woocommerce_nhonga_debug').is(':checked');
            
            $('.nhonga-debug-info').remove();
            
            if (debug) {
                var infoHtml = '<tr class="nhonga-debug-info">';
                infoHtml += '<td colspan="2" style="padding: 10px; background: #e7f3ff; border-left: 4px solid #0073aa;">';
                infoHtml += '<strong>🔧 Debug Ativado</strong><br>';
                infoHtml += 'Logs detalhados serão salvos em WooCommerce > Status > Logs.<br>';
                infoHtml += 'Desative em produção para melhor performance.';
                infoHtml += '</td></tr>';
                
                $('#woocommerce_nhonga_debug').closest('tr').after(infoHtml);
            }
        },
        
        /**
         * Validar formulário antes de salvar
         */
        validateForm: function() {
            var errors = [];
            
            // Validar chave da API
            var apiKey = $('#woocommerce_nhonga_api_key').val();
            if (!apiKey || apiKey.length < 10) {
                errors.push('Chave da API inválida ou muito curta.');
            }
            
            // Validar chave secreta
            var secretKey = $('#woocommerce_nhonga_secret_key').val();
            if (!secretKey || secretKey.length < 10) {
                errors.push('Chave secreta inválida ou muito curta.');
            }
            
            // Validar métodos permitidos se modo direto
            var paymentMode = $('#woocommerce_nhonga_payment_mode').val();
            if ((paymentMode === 'direct' || paymentMode === 'both')) {
                var allowedMethods = $('#woocommerce_nhonga_allowed_methods').val();
                if (!allowedMethods || allowedMethods.length === 0) {
                    errors.push('Selecione pelo menos um método de pagamento para o modo direto.');
                }
            }
            
            // Mostrar erros se houver
            if (errors.length > 0) {
                alert('Por favor, corrija os seguintes erros:\n\n' + errors.join('\n'));
                return false;
            }
            
            return true;
        }
    };
    
    // Inicializar
    nhongaAdmin.init();
    
    // Validar formulário ao salvar
    $('form').on('submit', function(e) {
        if ($(this).find('#woocommerce_nhonga_api_key').length) {
            if (!nhongaAdmin.validateForm()) {
                e.preventDefault();
                return false;
            }
        }
    });
    
    // Adicionar nonce para teste de conexão
    if ($('#test-nhonga-connection').length && !$('#nhonga_test_nonce').length) {
        $('body').append('<input type="hidden" id="nhonga_test_nonce" value="' + 
                        (typeof wc_nhonga_admin_params !== 'undefined' ? wc_nhonga_admin_params.test_nonce : '') + '">');
    }
});

