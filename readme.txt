=== WooCommerce Nhonga Payment Gateway ===
Contributors: nhonga
Tags: woocommerce, payment, gateway, mozambique, mpesa, emola, nhonga
Requires at least: 5.0
Tested up to: 6.4
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPL v2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Integração de pagamentos Nhonga para WooCommerce - suporte para M-Pesa, e-Mola e cartões de crédito/débito.

== Description ==

O plugin WooCommerce Nhonga Payment Gateway permite que você aceite pagamentos em sua loja WooCommerce usando os métodos de pagamento mais populares em Moçambique:

* **M-Pesa** - Pagamentos via mobile money da Vodacom
* **e-Mola** - Pagamentos via mobile money da Movitel  
* **Cartões de Crédito/Débito** - Visa e Mastercard

= Características Principais =

* **Dois Modos de Pagamento:**
  * **Checkout Redirect** - Cliente é redirecionado para página segura da Nhonga
  * **Pagamento Direto** - Cliente insere dados diretamente na sua loja

* **Configuração Flexível:**
  * Escolha entre ambiente de teste e produção
  * Configure URLs de callback e retorno
  * Personalize mensagens e textos

* **Segurança:**
  * Comunicação via HTTPS
  * Autenticação por chave API
  * Verificação de webhooks

* **Relatórios:**
  * Acompanhe transações em tempo real
  * Logs detalhados para debug
  * Integração com relatórios do WooCommerce

= Requisitos =

* WordPress 5.0 ou superior
* WooCommerce 5.0 ou superior
* PHP 7.4 ou superior
* Conta ativa na Nhonga.net

== Installation ==

1. Faça upload do plugin para o diretório `/wp-content/plugins/`
2. Ative o plugin através do menu 'Plugins' no WordPress
3. Vá para WooCommerce > Configurações > Pagamentos
4. Clique em "Nhonga" para configurar o gateway
5. Insira suas credenciais da API Nhonga
6. Salve as configurações

= Configuração da API =

1. Acesse sua conta em https://nhonga.net
2. Vá para Dashboard > API
3. Copie sua Chave API e Chave Secreta
4. Cole as chaves nas configurações do plugin
5. Teste a conexão

== Frequently Asked Questions ==

= Preciso de uma conta na Nhonga? =

Sim, você precisa criar uma conta gratuita em https://nhonga.net para obter as credenciais da API.

= Quais métodos de pagamento são suportados? =

O plugin suporta M-Pesa, e-Mola e cartões de crédito/débito (Visa, Mastercard).

= Posso testar antes de usar em produção? =

Sim, o plugin oferece um modo de teste que permite simular transações sem cobranças reais.

= Como funcionam os webhooks? =

Os webhooks notificam sua loja automaticamente quando um pagamento é confirmado, atualizando o status do pedido.

= O plugin é seguro? =

Sim, todas as comunicações são feitas via HTTPS e as credenciais são armazenadas de forma segura no WordPress.

== Screenshots ==

1. Configurações do gateway de pagamento
2. Opções de pagamento no checkout
3. Página de pagamento da Nhonga
4. Confirmação de pagamento

== Changelog ==

= 1.0.0 =
* Versão inicial
* Suporte para M-Pesa, e-Mola e cartões
* Modo checkout redirect e pagamento direto
* Webhooks para notificações automáticas
* Ambiente de teste e produção
* Logs detalhados

== Upgrade Notice ==

= 1.0.0 =
Versão inicial do plugin. Instale para começar a aceitar pagamentos via Nhonga.

== Support ==

Para suporte técnico, entre em contato:
* Email: suporte@nhonga.net
* Documentação: https://nhonga.net/api-docs

