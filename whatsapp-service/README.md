# DOMBAG — WhatsApp Service

Serviço Node.js separado que mantém uma sessão do WhatsApp Web por vendedor
(via [whatsapp-web.js](https://wwebjs.dev)) e devolve os contatos sincronizados
para a página exibir.

**Nada é salvo em banco de dados.** Status, QR Code e contatos ficam só em
memória enquanto o serviço roda; reiniciar o processo perde esse estado (a
sessão do WhatsApp em si continua salva em `.wwebjs_auth/`, então não precisa
reler o QR toda vez). Do lado do DOMBAG, a lista de contatos sincronizados
(nome, número, vendedor de origem, data do último contato) fica no
`localStorage` do navegador — some se trocar de máquina/navegador ou limpar
os dados do site.

Duas páginas do DOMBAG conversam com este serviço via HTTP (fetch no navegador):

- `modules/crm/whatsapp_sincronizar.php` — conecta a sessão de cada vendedor
  (mostra o QR Code, acompanha o status, permite desconectar).
- `modules/crm/whatsapp_contatos.php` — dispara a sincronização de contatos
  de um vendedor conectado e mostra a lista consolidada, com filtros.

## Não é uma API oficial da Meta

`whatsapp-web.js` controla uma sessão real do WhatsApp Web via navegador
headless (Puppeteer). Não é afiliado nem autorizado pela Meta/WhatsApp — use
por sua conta e risco, e não em escala/produção sem avaliar esse ponto.

## Pré-requisitos

- [Node.js](https://nodejs.org) 18+ instalado.

## Instalação

```bash
cd whatsapp-service
npm install
copy .env.example .env    # Windows (ou: cp .env.example .env)
```

## Rodando

```bash
npm start
```

O serviço sobe em `http://localhost:3001` (ajustável via `PORT` no `.env`).
Deixe rodando enquanto usa as páginas de WhatsApp no DOMBAG.

Na primeira conexão de cada vendedor, um QR Code aparece na tela do DOMBAG —
leia com **WhatsApp → Aparelhos conectados → Conectar um aparelho** no celular
do vendedor.

## Endpoints

| Rota | Método | Descrição |
|---|---|---|
| `/session/:usuCodigo/start` | POST | Inicia (ou reaproveita) a sessão do vendedor |
| `/session/:usuCodigo/status` | GET | Status atual (`desconectado`, `aguardando_qr`, `conectado`, `falha_autenticacao`) + QR Code em data URL |
| `/session/:usuCodigo/sync` | POST | Lê `client.getContacts()`, filtra contatos salvos (`isMyContact && isUser`, sem duplicatas de `@lid`) e, para cada um, busca a data da última mensagem trocada de verdade (via `getChatById` + `fetchMessages`) — contato sem nenhuma conversa fica com data `null`. Não grava nada; pode demorar alguns segundos com muitos contatos. |
| `/session/:usuCodigo/logout` | POST | Encerra a sessão do vendedor |

## Limitações conhecidas deste protótipo

- Sem persistência — cada `sync` mostra o instantâneo atual dos contatos
  daquele vendedor; a "última sincronização" salva no navegador (localStorage)
  não é atualizada automaticamente, só quando alguém clica em Sincronizar.
- Uma sessão por processo em memória — se o serviço reiniciar, é preciso
  clicar em "Conectar" de novo na página (a autenticação salva evita reler o
  QR, mas o `Client` só é recriado sob demanda).
- Sem fila/retry em `sync` — se `getContacts()` falhar (rede instável, sessão
  caindo), a página só mostra o erro; é preciso tentar de novo manualmente.
- CORS liberado só para `ALLOWED_ORIGIN` (padrão `http://localhost`) — ajuste
  se o DOMBAG rodar em outro host/porta.
