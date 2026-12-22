# CRM de Vendas: WhatsApp Business dos vendedores

Guia da TI para configurar e operar o CRM do menu Vendas.

No CRM, **cada vendedor conecta o próprio WhatsApp Business** pelo QR Code oficial da Meta, no Cadastro Incorporado padrão de **coexistência** (entra com o Facebook e lê o QR Code com o celular). O vendedor continua usando o app no celular e o sistema recebe uma cópia:

- os contatos da agenda;
- o histórico de até 6 meses;
- as mensagens novas, enviadas e recebidas.

Com essa cópia, o CRM tem quatro abas:

- **Meus contatos:** cada contato é ligado ao cliente do ERP pelo telefone.
- **Conversas:** só leitura.
- **Clientes sem contato:** quem comprou do representante e está sem conversa.
- **Funil de oportunidades.**

Documentação oficial consultada em 14/12/2026 (Graph API v27.0):

- Onboarding de usuários do WhatsApp Business app: `developers.facebook.com/docs/whatsapp/embedded-signup/custom-flows/onboarding-business-app-users`
- Cadastro Incorporado: `.../embedded-signup/implementation` e `.../embedded-signup/version-4`
- Webhooks: `.../webhooks/create-webhook-endpoint` e `.../webhooks/reference/account_update`
- Reconexão automática: `.../embedded-signup/reconnect-offboarded-coexistence-clients`
- Login do app WhatsApp Business (beta, só dispensa o Facebook; **não é necessário**, confirmado pela Meta em 18/12/2026): `.../embedded-signup/whatsapp-business-app-login`

## Regra principal: o celular do vendedor não pode parar

O código protege o número do vendedor de quatro formas:

- **Só o fluxo de coexistência.** O botão sempre abre o Cadastro Incorporado com `featureType: 'whatsapp_business_app_onboarding'`.
- **Só a conclusão certa.** O sistema aceita apenas a conclusão `FINISH_WHATSAPP_BUSINESS_APP_ONBOARDING`, ou `FINISH` com `is_wa_login_user: true` (o login do app em beta; aprovado pela TI em 14/12/2026). Com qualquer outra, a linha fica em **Erro** com "Conexão feita pelo fluxo errado — não conclua, fale com a TI", e nada é enviado à Meta.
- **Lista fixa de chamadas.** `wcxGraph()` (em `shared/crm_whatsapp.php`) só faz as chamadas da tabela abaixo e recusa qualquer outra antes de chegar à rede.
- **O botão Desconectar não chama a Meta.**

| Chamada | Quando | Efeito |
|---|---|---|
| `GET /oauth/access_token` | Ao concluir a conexão | Troca o código pelo token. Só leitura. |
| `POST /{waba_id}/subscribed_apps` | Ao concluir, uma vez | Passa a mandar os eventos ao webhook. |
| `POST /{phone_id}/smb_app_data` com `sync_type: smb_app_state_sync` | Logo depois, **uma vez** | Pede a cópia dos contatos. |
| `POST /{phone_id}/smb_app_data` com `sync_type: history` | Logo depois, **uma vez** | Pede a cópia do histórico. |
| `GET /{phone_id}` | Ao concluir e no botão Verificar | Lê o número e o nome. Só leitura. |
| `GET /{waba_id}/phone_numbers` | Só se a Meta não informar o número na conclusão | Lê o número da conta. Só leitura. |

**Nunca usados:** `/register`, `/deregister`, verificação em duas etapas (PIN), envio de mensagens e `DELETE /subscribed_apps`.

A documentação da Meta confirma:

- **`/register` não é usado:** *"skip the phone number registration step, as the number is already registered"*.
- **`/deregister` não pode ser usado** em número com coexistência.

## 1. Configurar o app na Meta (uma vez)

Em **developers.facebook.com**, no app do tipo Empresa (a Dom Bag já é Tech Provider aprovado):

1. **Produtos:** o app precisa ter **WhatsApp** e **Login do Facebook para Empresas**.
2. **Permissões com Acesso Avançado** (Análise do App): `whatsapp_business_management` e `whatsapp_business_messaging`. Sem o Acesso Avançado, a conta do cliente não consegue conceder a permissão e as chamadas falham com o erro 200.
3. **Modo do app:** **Ativo** (Live). Alguns webhooks só chegam com o app ativo.
4. **Configuração do Cadastro Incorporado.** Em Login do Facebook para Empresas → Configurações, crie uma configuração do tipo **Cadastro Incorporado do WhatsApp** e os produtos do WhatsApp (Cloud API). Copie o **ID da configuração**.
5. **Portfólio dos números.** O portfólio **Dom Bag** é o dono do app e **nunca** pode ser o portfólio do cliente (resposta da Meta, 18/12/2026). Na janela da Meta, escolha ou crie **outro portfólio** (ex.: "Dom Bag Vendas"); as contas do WhatsApp dos números ficam nele. Ele só precisa de forma de pagamento própria para mensagens pagas pela API, e o CRM não envia mensagens. Não é preciso allowlist.
6. **Domínios.** Em Login do Facebook para Empresas → Configurações:
   - ative **Login com o SDK do JavaScript**;
   - em **Domínios permitidos para o SDK do JavaScript** e em **URIs de redirecionamento do OAuth válidos**, inclua `https://sistemadombag.com`.
7. **Configurações do app → Básico:**
   - domínio do app: `sistemadombag.com`;
   - Política de Privacidade: `https://sistemadombag.com/privacidade`;
   - Termos: `https://sistemadombag.com/termos`.
8. **Webhook.** Em WhatsApp → Configuração:
   - URL de retorno: `https://sistemadombag.com/webhooks/whatsapp`;
   - Token de verificação: o mesmo valor salvo em Parâmetros do Sistema (passo 2). Salve lá **antes** de clicar em Verificar e salvar;
   - clique em **Verificar e salvar**;
   - assine os campos `messages`, `smb_message_echoes`, `history`, `smb_app_state_sync` e `account_update`.

## 2. Configurar o servidor (uma vez)

Em **WhatsApp → Parâmetros do WhatsApp → aba CRM de Vendas** (só administrador), sem mexer em arquivos:

| Campo | De onde vem |
|---|---|
| ID do app | Configurações do app → Básico |
| Chave secreta do app | mesma tela (Mostrar). Confere a assinatura do webhook e troca o código |
| ID da configuração | Login do Facebook para Empresas → Configurações (Cadastro Incorporado do WhatsApp) |
| Token de verificação do webhook | botão **Gerar**; copie o mesmo valor para o painel da Meta |
| Versão da Graph API | em branco usa `v27.0` |

A chave secreta e o token de verificação são gravados criptografados na tabela `PARAMETROS` e nunca aparecem inteiros na tela. Em branco mantém o valor salvo; a caixa **Remover** apaga.

As chaves antigas do `dombag.env.php` (`META_APP_ID`, `META_APP_SECRET`, `META_CONFIG_ID`, `META_GRAPH_VERSION`, `WA_WEBHOOK_VERIFY_TOKEN`) continuam aceitas só como reserva, para o campo que estiver vazio na tela.

- **Criptografia:** a chave secreta, o token de verificação e o token de cada vendedor são gravados em AES-256-GCM com a chave que o sistema já usa (`DOMBAG_CHAVE_APP`). Não há chave separada. Se essa chave for trocada, os valores salvos ficam ilegíveis: digite de novo a chave secreta e o token em Parâmetros e conecte os números de novo. Com XAMPP e produção no mesmo banco, salve pela tela de produção.
- **Logs:** os eventos ficam no banco (`CRM_WA_WEBHOOK_LOG`), não em arquivo dentro da pasta do site.

**Cron no cPanel**, a cada 5 minutos. Ele reprocessa o que falhou e apaga os eventos já processados há mais de 30 dias. As mensagens continuam guardadas.

```
*/5 * * * * /usr/local/bin/php /home/<usuário>/sistemadombag.com/cron/crm_webhook.php >/dev/null 2>&1
```

## 3. Testar com um número antes dos vendedores

O CRM começa em **etapa de teste**: só administradores conectam, e o número de um administrador que não é vendedor fica marcado como **Número de teste**. Antes de testar, dê ao grupo Representante a permissão da tela **CRM** em Permissões por Grupo; a permissão de `/crm` vale para todas as abas.

1. **Prepare o celular de teste.** WhatsApp Business atualizado, com algumas conversas, e o número fora de qualquer Página do Facebook ou conta comercial.
2. **Entre com o Facebook** quando a janela da Meta pedir e escolha o portfólio separado do passo 5 da seção 1, nunca o portfólio Dom Bag.
3. **Conecte.** Em **Vendas → CRM**, no painel **Meu WhatsApp**, clique em **Conectar meu WhatsApp Business**, informe o número e siga a janela: leia o QR Code, toque em **Conectar à Plataforma Comercial** no celular, escolha **compartilhar o histórico** (a escolha não muda depois) e conclua.
4. **Confira a conexão.** Ela deve mostrar **Conectado em DD/MM**, com Contatos e Histórico como "pedido", depois "recebendo", até "concluído".
5. **Confira os dados.** Em **Meus contatos** e **Conversas**, os contatos e as mensagens devem aparecer, e os clientes do ERP com o telefone cadastrado ficam ligados.
6. **Teste os dois sentidos.** Mande uma mensagem **para** o número e responda **pelo celular**. As duas aparecem em Conversas, e "Último envio pelo app" é atualizado.
7. **Confira o celular.** O WhatsApp Business continua funcionando normalmente.
8. **Libere os vendedores.** Na aba **Números (admin)**, clique em **Teste concluído, liberar vendedores**. A partir daí, cada vendedor conecta o próprio número no painel **Meu WhatsApp** da tela principal do CRM.

**Se aparecer "Conexão feita pelo fluxo errado — não conclua, fale com a TI":** o sistema não chamou a Meta. Confira se o ID da configuração é o do Cadastro Incorporado do WhatsApp e se a janela foi a de coexistência (com QR Code).

**Para conferir se os eventos estão chegando:** `SELECT WWL_RECEBIDO_EM, WWL_CAMPOS, WWL_PROCESSADO, WWL_ERRO FROM CRM_WA_WEBHOOK_LOG ORDER BY WWL_CODIGO DESC LIMIT 20;`

**Se a cópia falhar:** o botão **Tentar de novo** aparece se a inscrição ou um pedido de cópia falhou. A Meta aceita cada pedido **uma vez** e só nas **primeiras 24 horas**. Depois disso, o vendedor desconecta pelo celular e conecta de novo.

## 4. Requisitos e limitações da coexistência

**Requisitos:**

- O vendedor usa o app **WhatsApp Business** (não o WhatsApp comum) **atualizado**.
- O número não pode estar ligado a uma Página do Facebook, a um portfólio comercial (Meta Business Suite) nem já ter sido conectado a coexistência ou Cloud API por outro parceiro.
- **Depois de conectar, nunca registrar o número pela API** (`/register`): isso o desconecta do app. O código não faz essa chamada.
- **Erro #3441077** ("ainda não se qualifica"): a Meta não informa motivo nem prazo. Tentar mais tarde ou usar outro número.
- A Meta não exige tempo mínimo de uso do número nem número mínimo de conversas.
- A documentação não traz lista de países. O teste com o número da TI confirma que funciona no Brasil.

**Atividade:**

- O celular precisa abrir o WhatsApp Business pelo menos a cada **14 dias**. Sem isso a Meta desconecta o número do sistema (`PARTNER_REMOVED`, motivo `PRIMARY_INACTIVITY`).
- Aparelhos conectados (companions) inativos por cerca de 30 dias também são desconectados.
- **A Meta não avisa antes.** A tela usa como sinal a última mensagem **enviada pelo app** e mostra alerta amarelo com 10 dias e vermelho com 13. Isso é só uma aproximação: um vendedor que só recebe mensagens pode aparecer como inativo.

**O que muda no celular:**

- **Aparelhos conectados:** ao conectar, a Meta desconecta **todos os aparelhos conectados** (WhatsApp Web, computador). O celular continua funcionando e o vendedor conecta o WhatsApp Web de novo.
- **WhatsApp para Windows** e **WearOS** não funcionam junto.
- **Troca de aparelho ou reinstalação do app:** a Meta desconecta e reconecta sozinha em poucos minutos (`ACCOUNT_OFFBOARDED` → `ACCOUNT_RECONNECTED`). Nesse intervalo o app fica brevemente indisponível e o histórico daquele período não é copiado.

**O que não vem para o sistema:**

- grupos e ligações de voz e vídeo;
- listas de transmissão (ficam só para leitura no app);
- mensagens temporárias e de visualização única (ficam desligadas nas conversas individuais) e localização em tempo real;
- catálogo, etiquetas, respostas rápidas e mensagens de saudação ou ausência.

**Outros pontos:**

- **Mídia:** no histórico, fotos, vídeos e documentos chegam como `media_placeholder`, sem o arquivo. O id da mídia só vem para os últimos 14 dias.
- **Contatos sem telefone:** a Meta às vezes identifica o contato só pelo `user_id`, sem o telefone. Esses contatos aparecem na consulta sem número.
- **Custo:** mensagens enviadas pelo app continuam grátis.
- **Limite:** 20 mensagens por segundo por número.

## 5. Como o vendedor desconecta

A Meta não oferece API para o parceiro desconectar um número em coexistência. A desconexão é feita pelo vendedor:

1. **No celular:** WhatsApp Business → **Configurações → Conta → Plataforma Comercial → Desconectar conta**.
2. **No sistema:** a Meta manda `account_update` com `PARTNER_REMOVED`, e a linha passa na hora para **Desconectado**, com o motivo.

O botão **Desconectar** da tela só faz o sistema parar de usar o número (apaga o token e ignora os eventos). Ele não chama a Meta e não mexe no celular.

## Onde fica cada parte

| Parte | Arquivo |
|---|---|
| Meus contatos e painel Meu WhatsApp (o vendedor conecta ali) | `modules/crm/contatos.php` → `/crm` |
| Conversas (só leitura) | `modules/crm/conversas.php` → `/crm/conversas` |
| Clientes sem contato | `modules/crm/sem_contato.php` → `/crm/sem-contato` |
| Funil de oportunidades | `modules/crm/funil.php` → `/crm/funil` |
| Números do WhatsApp (só administrador: todos os números e liberação) | `modules/crm/conectar.php` → `/crm/conectar` |
| Painel e script da conexão (usados pelas duas telas) | `shared/crm_conectar_ui.php` |
| Regras da conexão e lista de chamadas | `shared/crm_whatsapp.php` |
| Dados das telas, ligação com o ERP, funil | `shared/crm_dados.php` |
| Webhook (público, assinatura obrigatória) | `modules/crm/webhook.php` → `/webhooks/whatsapp` |
| Leitura e gravação dos eventos | `shared/crm_webhook.php` |
| Retentativa | `cron/crm_webhook.php` |
| Tabelas | `migrations/2026_12_14_02_crm_whatsapp.php`: `CRM_WA_CONEXAO`, `CRM_WA_CONTATO`, `CRM_WA_MENSAGEM`, `CRM_WA_WEBHOOK_LOG`, `CRM_OPORTUNIDADE` |
| Testes | `php tests/whatsapp/crm_whatsapp_test.php` |

O protótipo antigo (**Contatos WhatsApp** e **Sincronizar WhatsApp**, pelo serviço Node com WhatsApp Web) saiu do menu Cadastros. Os arquivos continuam em `modules/crm/whatsapp_*.php` e `whatsapp-service/`.
