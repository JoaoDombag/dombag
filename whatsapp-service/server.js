require('dotenv').config();
const express = require('express');
const cors = require('cors');
const QRCode = require('qrcode');
const { Client, LocalAuth } = require('whatsapp-web.js');

const PORT = process.env.PORT || 3001;
const ALLOWED_ORIGIN = process.env.ALLOWED_ORIGIN || 'http://localhost';

const app = express();
app.use(cors({ origin: ALLOWED_ORIGIN }));
app.use(express.json());

// whatsapp-web.js/Puppeteer às vezes derruba uma promise fora de qualquer
// rota (ex.: "Execution context was destroyed" durante o client.initialize(),
// quando o WhatsApp Web recarrega a própria página no meio da injeção do
// script). Sem isso, o processo inteiro cai e derruba a sessão de todos os
// vendedores, não só a de quem estava conectando.
process.on('unhandledRejection', (err) => {
  console.error('[whatsapp-service] unhandledRejection:', err?.message || err);
});
process.on('uncaughtException', (err) => {
  console.error('[whatsapp-service] uncaughtException:', err?.message || err);
});

// Tudo em memória, só para teste — nada é persistido em banco de dados.
// Reiniciar o serviço perde o estado (a sessão do WhatsApp em si continua
// salva em .wwebjs_auth/, então não precisa reler o QR toda vez).
const clients = new Map();  // usuCodigo -> Client
const estado = new Map();   // usuCodigo -> { status, qr, contatos }

function setEstado(usuCodigo, patch) {
  const atual = estado.get(usuCodigo) || { status: 'desconectado', qr: null, contatos: [] };
  estado.set(usuCodigo, { ...atual, ...patch });
}

function montarCliente(usuCodigo) {
  const client = new Client({
    authStrategy: new LocalAuth({ clientId: `usu_${usuCodigo}` }),
    puppeteer: { headless: true, args: ['--no-sandbox', '--disable-setuid-sandbox'] },
  });

  client.on('qr', async (qr) => {
    const dataUrl = await QRCode.toDataURL(qr);
    setEstado(usuCodigo, { status: 'aguardando_qr', qr: dataUrl });
  });

  client.on('ready', () => {
    setEstado(usuCodigo, { status: 'conectado', qr: null });
  });

  client.on('disconnected', () => {
    setEstado(usuCodigo, { status: 'desconectado', qr: null, contatos: [] });
    clients.delete(usuCodigo);
  });

  client.on('auth_failure', () => {
    setEstado(usuCodigo, { status: 'falha_autenticacao', qr: null });
    clients.delete(usuCodigo);
  });

  return client;
}

// client.initialize() pode rejeitar por instabilidade do Puppeteer/WhatsApp
// Web (ex.: "Execution context was destroyed", quando o WhatsApp Web
// recarrega a própria página no meio da injeção do script) sem disparar
// nenhum dos eventos acima. Nesses casos o client fica num estado
// inconsistente, então descarta e monta um Client novo do zero pra tentar
// de novo, em vez de reusar o mesmo.
async function criarCliente(usuCodigo, tentativa = 1) {
  const client = montarCliente(usuCodigo);
  clients.set(usuCodigo, client);

  try {
    await client.initialize();
  } catch (err) {
    console.error(`[whatsapp-service] usu ${usuCodigo} — falha ao iniciar (tentativa ${tentativa}):`, err?.message || err);
    try { await client.destroy(); } catch {}

    if (clients.get(usuCodigo) !== client) return; // já foi substituído por outra tentativa/conexão

    if (tentativa < 3) {
      clients.delete(usuCodigo);
      setTimeout(() => criarCliente(usuCodigo, tentativa + 1), 3000);
      return;
    }

    setEstado(usuCodigo, { status: 'falha_autenticacao', qr: null });
    clients.delete(usuCodigo);
  }
}

// ── POST /session/:usuCodigo/start — inicia (ou reaproveita) a sessão ─────────
app.post('/session/:usuCodigo/start', (req, res) => {
  const usuCodigo = Number(req.params.usuCodigo);
  if (!usuCodigo) return res.status(400).json({ erro: 'usuCodigo inválido' });

  if (!clients.has(usuCodigo)) {
    setEstado(usuCodigo, { status: 'aguardando_qr', qr: null });
    criarCliente(usuCodigo);
  }
  res.json({ ok: true });
});

// ── GET /session/:usuCodigo/status — status atual + QR (se houver) ───────────
app.get('/session/:usuCodigo/status', (req, res) => {
  const usuCodigo = Number(req.params.usuCodigo);
  if (!usuCodigo) return res.status(400).json({ erro: 'usuCodigo inválido' });

  const e = estado.get(usuCodigo) || { status: 'desconectado', qr: null, contatos: [] };
  res.json({ status: e.status, qr: e.qr });
});

// ── POST /session/:usuCodigo/sync — lê getContacts() e devolve a lista ───────
// Não grava nada em banco — só retorna os contatos para exibir na página.
app.post('/session/:usuCodigo/sync', async (req, res) => {
  const usuCodigo = Number(req.params.usuCodigo);
  const client = clients.get(usuCodigo);
  if (!client) return res.status(409).json({ erro: 'sessão não conectada' });

  try {
    const contatos = await client.getContacts();

    // Um telefone de verdade (com DDI) tem entre 10 e 13 dígitos. Contatos
    // migrados pro sistema "lid" do WhatsApp às vezes aparecem com server
    // "c.us" mas number sendo o id lid interno (bem mais comprido) — não dá
    // pra montar "@c.us" com isso (erro "No LID for user"), então descarta.
    const pareceTelefone = (numero) => /^\d{10,13}$/.test(numero || '');

    const contatosUnicos = contatos
      .filter((c) => c.isMyContact && c.isUser && c.id.server === 'c.us' && pareceTelefone(c.number))
      .map((c) => ({
        nome: c.name || c.pushname || c.number,
        numero: c.number,
        negocio: !!c.isBusiness,
      }));

    // Tipos de mensagem que não são conversa de verdade — ex.: o aviso "As
    // mensagens são protegidas com criptografia" que o WhatsApp cria com a
    // hora ATUAL na primeira vez que a sessão abre aquele chat. Sem filtrar
    // isso, todo contato aparecia com "última conversa" = agora.
    const TIPOS_SISTEMA = new Set(['e2e_notification', 'notification_template', 'gp2', 'call_log', 'ciphertext', 'protocol']);

    // Pra cada contato, busca a data da última mensagem trocada de verdade
    // (via getChatById + fetchMessages) em vez de usar a hora da sincronização.
    // Contato sem nenhuma conversa (só salvo na agenda) fica sem data — mas
    // se o próprio id for inválido ("No LID for user": um "lid" fantasma que
    // não dá pra tratar como @c.us, mesmo com número de tamanho normal), o
    // contato é descartado da lista de vez, não só sem data.
    const salvos = [];
    for (const c of contatosUnicos) {
      let ultimaConversa = null;
      try {
        const chat = await client.getChatById(`${c.numero}@c.us`);
        const recentes = chat ? await chat.fetchMessages({ limit: 10 }) : [];
        const ultima = recentes.reverse().find((m) => !TIPOS_SISTEMA.has(m.type));
        if (ultima) ultimaConversa = ultima.timestamp; // segundos (unix)
      } catch (e) {
        const msg = String(e?.message || e);
        if (msg.includes('No LID for user')) {
          console.error(`[whatsapp-service] usu ${usuCodigo} — descartando contato com id inválido (${c.numero}): ${msg}`);
          continue;
        }
        console.error(`[whatsapp-service] usu ${usuCodigo} — falha ao buscar última conversa de ${c.numero}:`, e);
      }
      salvos.push({ ...c, ultimaConversa });
    }

    setEstado(usuCodigo, { contatos: salvos });
    res.json({ ok: true, contatos: salvos });
  } catch (e) {
    console.error(`[whatsapp-service] usu ${usuCodigo} — erro em /sync:`, e);
    res.status(500).json({ erro: String(e?.message || e) });
  }
});

// ── POST /session/:usuCodigo/logout — encerra a sessão ────────────────────────
app.post('/session/:usuCodigo/logout', async (req, res) => {
  const usuCodigo = Number(req.params.usuCodigo);
  const client = clients.get(usuCodigo);
  if (client) {
    await client.logout();
    clients.delete(usuCodigo);
  }
  setEstado(usuCodigo, { status: 'desconectado', qr: null, contatos: [] });
  res.json({ ok: true });
});

app.listen(PORT, () => {
  console.log(`[whatsapp-service] rodando em http://localhost:${PORT}`);
});
