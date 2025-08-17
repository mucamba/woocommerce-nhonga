jQuery(document).ready(function($) {
    'use strict';
    
    var nhongaCheckout = {
        
        /**
         * Inicializar
         */
        init: function() {
            this.bindEvents();
            this.setupPaymentMethodToggle();
        },
        
        /**
         * Vincular eventos
         */
        bindEvents: function() {
            $(document.body).on('change', '#nhonga-payment-method', this.togglePaymentFields);
            $(document.body).on('input', '#nhonga-phone', this.validatePhone);
            $(document.body).on('checkout_place_order_nhonga', this.validatePaymentFields);
            $(document.body).on('updated_checkout', this.reinitialize);
        },
        
        /**
         * Configurar alternância de método de pagamento
         */
        setupPaymentMethodToggle: function() {
            if ($('#payment_method_nhonga').length) {
                $('#payment_method_nhonga').on('change', function() {
                    if ($(this).is(':checked')) {
                        nhongaCheckout.showPaymentFields();
                    }
                });
            }
        },
        
        /**
         * Mostrar campos de pagamento
         */
        showPaymentFields: function() {
            var $fields = $('#nhonga-payment-fields');
            if ($fields.length) {
                $fields.slideDown(300);
            }
        },
        
        /**
         * Alternar campos de pagamento
         */
        togglePaymentFields: function() {
            var method = $(this).val();
            var $mobileFields = $('#nhonga-mobile-fields');
            var $cardNotice = $('#nhonga-card-notice');
            
            // Ocultar todos os campos primeiro
            $mobileFields.hide();
            $cardNotice.hide();
            
            // Mostrar campos relevantes
            if (method === 'mpesa' || method === 'emola') {
                $mobileFields.slideDown(300);
                $('#nhonga-phone').focus();
            } else if (method === 'card') {
                $cardNotice.slideDown(300);
            }
            
            // Atualizar ícone do método
            nhongaCheckout.updateMethodIcon(method);
        },
        
        /**
         * Atualizar ícone do método
         */
        updateMethodIcon: function(method) {
            var $icon = $('.nhonga-method-icon');
            $icon.removeClass('mpesa emola card').addClass(method);
        },
        
        /**
         * Validar número de telefone
         */
        validatePhone: function() {
            var phone = $(this).val();
            var $field = $(this);
            var $error = $('#nhonga-phone-error');
            
            // Remover caracteres não numéricos
            phone = phone.replace(/[^0-9]/g, '');
            
            // Aplicar máscara
            if (phone.length > 0) {
                if (phone.length <= 2) {
                    phone = phone;
                } else if (phone.length <= 5) {
                    phone = phone.substring(0, 2) + ' ' + phone.substring(2);
                } else if (phone.length <= 8) {
                    phone = phone.substring(0, 2) + ' ' + phone.substring(2, 5) + ' ' + phone.substring(5);
                } else {
                    phone = phone.substring(0, 2) + ' ' + phone.substring(2, 5) + ' ' + phone.substring(5, 8);
                }
            }
            
            $field.val(phone);
            
            // Validar formato
            var cleanPhone = phone.replace(/\s/g, '');
            var isValid = nhongaCheckout.isValidMozambiquePhone(cleanPhone);
            
            if (cleanPhone.length > 0 && !isValid) {
                if ($error.length === 0) {
                    $field.after('<div id="nhonga-phone-error" class="nhonga-error">Número de telefone inválido</div>');
                }
                $field.addClass('error');
            } else {
                $error.remove();
                $field.removeClass('error');
            }
        },
        
        /**
         * Validar número de telefone moçambicano
         */
        isValidMozambiquePhone: function(phone) {
            // Remover espaços e caracteres especiais
            phone = phone.replace(/[^0-9]/g, '');
            
            // Remover código do país se presente
            if (phone.startsWith('258')) {
                phone = phone.substring(3);
            }
            
            // Remover zero inicial se presente
            if (phone.startsWith('0')) {
                phone = phone.substring(1);
            }
            
            // Verificar se tem 9 dígitos e começa com 8
            return phone.length === 9 && phone.startsWith('8');
        },
        
        /**
         * Validar campos de pagamento
         */
        validatePaymentFields: function() {
            if (!$('#payment_method_nhonga').is(':checked')) {
                return true;
            }
            
            var method = $('#nhonga-payment-method').val();
            
            if (!method) {
                nhongaCheckout.showError('Por favor, selecione um método de pagamento.');
                return false;
            }
            
            if ((method === 'mpesa' || method === 'emola')) {
                var phone = $('#nhonga-phone').val().replace(/\s/g, '');
                
                if (!phone) {
                    nhongaCheckout.showError('Por favor, insira seu número de telefone.');
                    $('#nhonga-phone').focus();
                    return false;
                }
                
                if (!nhongaCheckout.isValidMozambiquePhone(phone)) {
                    nhongaCheckout.showError('Número de telefone inválido.');
                    $('#nhonga-phone').focus();
                    return false;
                }
            }
            
            return true;
        },
        
        /**
         * Mostrar erro
         */
        showError: function(message) {
            $('.woocommerce-error, .woocommerce-message').remove();
            
            var errorHtml = '<div class="woocommerce-error" role="alert">' + message + '</div>';
            $('.woocommerce-notices-wrapper').first().html(errorHtml);
            
            $('html, body').animate({
                scrollTop: $('.woocommerce-notices-wrapper').offset().top - 100
            }, 500);
        },
        
        /**
         * Processar pagamento mobile
         */
        processMobilePayment: function(orderId, method, phone) {
            var $button = $('.nhonga-confirm-payment');
            var originalText = $button.text();
            
            $button.prop('disabled', true).text('Processando...');
            
            $.ajax({
                url: wc_nhonga_params.ajax_url,
                type: 'POST',
                data: {
                    action: 'nhonga_process_mobile_payment',
                    order_id: orderId,
                    method: method,
                    phone: phone,
                    nonce: wc_nhonga_params.nonce
                },
                success: function(response) {
                    if (response.success) {
                        nhongaCheckout.showPaymentStatus(response.data);
                    } else {
                        nhongaCheckout.showError(response.data.message || 'Erro ao processar pagamento.');
                    }
                },
                error: function() {
                    nhongaCheckout.showError('Erro de conexão. Tente novamente.');
                },
                complete: function() {
                    $button.prop('disabled', false).text(originalText);
                }
            });
        },
        
        /**
         * Mostrar status do pagamento
         */
        showPaymentStatus: function(data) {
            var statusHtml = '<div class="nhonga-payment-status">';
            statusHtml += '<h3>Pagamento Iniciado</h3>';
            statusHtml += '<p>Verifique seu telefone e confirme o pagamento.</p>';
            statusHtml += '<div class="nhonga-status-indicator">';
            statusHtml += '<div class="spinner"></div>';
            statusHtml += '<span>Aguardando confirmação...</span>';
            statusHtml += '</div>';
            statusHtml += '</div>';
            
            $('.nhonga-payment-form').html(statusHtml);
            
            // Iniciar verificação de status
            nhongaCheckout.startStatusCheck(data.transaction_id);
        },
        
        /**
         * Iniciar verificação de status
         */
        startStatusCheck: function(transactionId) {
            var attempts = 0;
            var maxAttempts = 60; // 5 minutos (60 x 5s)
            
            var checkStatus = function() {
                attempts++;
                
                $.ajax({
                    url: wc_nhonga_params.ajax_url,
                    type: 'POST',
                    data: {
                        action: 'nhonga_check_payment_status',
                        transaction_id: transactionId,
                        nonce: wc_nhonga_params.nonce
                    },
                    success: function(response) {
                        if (response.success) {
                            var status = response.data.status;
                            
                            if (status === 'completed') {
                                nhongaCheckout.showPaymentSuccess();
                                return;
                            } else if (status === 'cancelled') {
                                nhongaCheckout.showPaymentCancelled();
                                return;
                            }
                        }
                        
                        // Continuar verificando se não excedeu tentativas
                        if (attempts < maxAttempts) {
                            setTimeout(checkStatus, 5000); // Verificar a cada 5 segundos
                        } else {
                            nhongaCheckout.showPaymentTimeout();
                        }
                    },
                    error: function() {
                        if (attempts < maxAttempts) {
                            setTimeout(checkStatus, 5000);
                        } else {
                            nhongaCheckout.showPaymentTimeout();
                        }
                    }
                });
            };
            
            setTimeout(checkStatus, 5000); // Primeira verificação após 5 segundos
        },
        
        /**
         * Mostrar sucesso do pagamento
         */
        showPaymentSuccess: function() {
            var successHtml = '<div class="nhonga-payment-success">';
            successHtml += '<div class="success-icon">✓</div>';
            successHtml += '<h3>Pagamento Confirmado!</h3>';
            successHtml += '<p>Seu pagamento foi processado com sucesso.</p>';
            successHtml += '</div>';
            
            $('.nhonga-payment-status').html(successHtml);
            
            // Redirecionar após 3 segundos
            setTimeout(function() {
                window.location.reload();
            }, 3000);
        },
        
        /**
         * Mostrar pagamento cancelado
         */
        showPaymentCancelled: function() {
            var cancelHtml = '<div class="nhonga-payment-cancelled">';
            cancelHtml += '<div class="error-icon">✗</div>';
            cancelHtml += '<h3>Pagamento Cancelado</h3>';
            cancelHtml += '<p>O pagamento foi cancelado ou expirou.</p>';
            cancelHtml += '<button type="button" class="button" onclick="location.reload()">Tentar Novamente</button>';
            cancelHtml += '</div>';
            
            $('.nhonga-payment-status').html(cancelHtml);
        },
        
        /**
         * Mostrar timeout do pagamento
         */
        showPaymentTimeout: function() {
            var timeoutHtml = '<div class="nhonga-payment-timeout">';
            timeoutHtml += '<div class="warning-icon">⚠</div>';
            timeoutHtml += '<h3>Tempo Esgotado</h3>';
            timeoutHtml += '<p>Não foi possível confirmar o pagamento. Verifique seu pedido ou tente novamente.</p>';
            timeoutHtml += '<button type="button" class="button" onclick="location.reload()">Verificar Status</button>';
            timeoutHtml += '</div>';
            
            $('.nhonga-payment-status').html(timeoutHtml);
        },
        
        /**
         * Reinicializar após atualização do checkout
         */
        reinitialize: function() {
            nhongaCheckout.setupPaymentMethodToggle();
        }
    };
    
    // Inicializar
    nhongaCheckout.init();
    
    // Expor globalmente para uso em outros scripts
    window.nhongaCheckout = nhongaCheckout;
});

