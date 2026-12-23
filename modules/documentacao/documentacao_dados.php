<?php
declare(strict_types=1);

// Histórico das atualizações: seção Novidades e texto do Assistente
require_once __DIR__ . '/../../config/novidades.php';

// ══════════════════════════════════════════════════════════════
//  DOMBAG — Conteúdo da Documentação (/documentacao)
//  Ao criar uma tela em config/pages.php, descreva-a em DOC_TELAS.
//  tests/documentacao/documentacao_test.php acusa tela de menu sem descrição.
//  Nome e endereço vêm sempre de config/pages.php. Tela removida de lá some
//  daqui sozinha, por isso DOC_TELAS pode ter mais entradas que o menu.
// ══════════════════════════════════════════════════════════════

const DOC_AREAS = [
    'inicio'    => ['Início', 'O painel de abertura e o Assistente IA.'],
    'vendas'    => ['Pedido', 'Onde o pedido entra e como ele chega do ERP.'],
    'planejar'  => ['Planejamento de OPs e agendamento', 'O que será produzido e em que dia.'],
    'produzir'  => ['Produção', 'O que está acontecendo na fábrica agora.'],
    'conferir'  => ['Conferência', 'Defeitos, rastreio e fechamento da produção.'],
    'saida'     => ['Saída e estoque', 'O que saiu da fábrica e o que há em estoque.'],
    'compras'   => ['Compras', 'Requisição, cotação, aprovação e a nota de entrada da compra.'],
    'whatsapp'  => ['WhatsApp', 'Configuração do WhatsApp da empresa, modelos de mensagem e o WhatsApp dos vendedores.'],
    'cadastros' => ['Cadastros', 'Produtos e máquinas.'],
    'conta'     => ['Conta e acesso', 'Sua senha, usuários e grupos.'],
    'admin'     => ['Administração', 'Telas exclusivas de quem administra o sistema.'],
];

// Etapas reais do pedido na fábrica, na ordem em que acontecem.
const DOC_CAMINHO = [
    ['Pedido', 'Entra pelo ERP', 'vendas'],
    ['Planejamento de OPs', 'Vai para a programação', 'planejar'],
    ['Agendamento', 'Ganha dia na agenda', 'planejar'],
    ['Produção', 'Cada etapa é apontada', 'produzir'],
    ['Conferência', 'Defeitos e rastreio', 'conferir'],
    ['Saída', 'O pedido é finalizado', 'saida'],
];

// href => [área, o que a tela faz, tela cuja permissão vale aqui (opcional)]
const DOC_TELAS = [
    '/dashboard'         => ['inicio', 'Painel de Controle: o resumo do sistema em blocos (widgets), cada um vindo da tela de origem e com a mesma regra dela. Produção: bags produzidos hoje (comparados com o último dia com produção), bags no mês x meta e média por dia, sacarias no mês, quem está produzindo agora, gráfico Produção x Saída de 14 dias e O.Ps em produção. Planejamento: agenda de produção dos próximos 7 dias (com quanto do agendado de hoje ficou pronto) e entregas previstas, atrasadas ou para os próximos 7 dias (pedido todo produzido não conta como atrasado). Saída: pedidos que saíram hoje e no mês, valor finalizado no mês (sem IPI, não é NF-e) e a lista das saídas de hoje. Vendas: vendido no mês (comparado com os mesmos dias do mês anterior), carteira em aberto, orçamentos, vendido x finalizado em 12 meses e maiores clientes do mês; representante vê só os próprios pedidos. Compras: requisições que esperam por você (as suas em andamento e, para comprador e aprovador, a cotar, a aprovar e aguardando nota) e materiais em risco da Programação de Compras. Só administradores: saldo em banco, extrato sem baixa (lançamentos dos últimos 15 dias sem par no Yzidro, o mesmo da Conciliação Bancária), fluxo de caixa dos próximos 30 dias e WhatsApp sem resposta (contatos cuja última mensagem, nos últimos 7 dias, veio do cliente). Extras que cada um pode ligar: Access Points e Trello. Cada pessoa só vê os widgets das telas que o seu grupo acessa. Tudo é clicável: o KPI, cada linha, as pílulas de resumo e as barras dos gráficos abrem a tela de origem já filtrada; ao passar o mouse, uma etiqueta mostra para onde o clique leva (por exemplo, "Ir para Relatório de Produção"). Os blocos carregam separados, se atualizam sozinhos de tempos em tempos e têm o botão de atualizar no canto (aparece ao passar o mouse); Atualizar, no topo, recarrega todos. Editar painel deixa arrastar os blocos (ou usar ◀ ▶), mudar o tamanho (KPI, Pequeno, Médio, Grande, Largura total; cada bloco ocupa só o tamanho escolhido e o espaço que sobrar no fim da linha fica vazio) e remover; Salvar painel grava só para você. Quando há bags com defeito aguardando correção, um aviso aparece no topo (defeitos de pedidos já expedidos ficam de fora, porque o bag já saiu da fábrica) para quem tem acesso ao Relatório de Defeitos; clicar numa O.P do aviso abre a Rastreabilidade. O aviso vem desligado: cada pessoa liga em Parâmetros do Sistema, aba Avisos, ou em Widgets, a menos que o administrador tenha definido "Sempre vê" ou "Nunca vê".'],
    '/assistente'        => ['inicio', 'Tire dúvidas sobre como usar o sistema. Administradores e representantes também consultam dados e pedem relatórios em PDF ou Excel.'],
    '/dashboard/widgets' => ['inicio', 'Catálogo dos widgets do Dashboard, separados por área (Produção, Planejamento, Saída, Vendas, Compras, Financeiro, CRM, Rede, Trello). Ligue ou desligue cada um, escolha o tamanho e clique em Salvar; os que você ligar entram no fim do painel. Vale só para você. A ordem se muda no próprio Dashboard, em Editar painel. Widget com cadeado depende de uma tela que o seu grupo não acessa. Restaurar padrão volta ao painel padrão do seu acesso. Em Avisos, ligue ou desligue o aviso de defeitos aguardando correção (vem desligado). É a mesma escolha da aba Avisos de Parâmetros do Sistema. Se aparecer "pelo administrador", a escolha foi travada.'],

    '/vendas'            => ['vendas', 'Pedidos já importados do ERP, com a data de Saída/Faturamento da venda atacado. Clique no + de um pedido para ver a data e os itens.'],
    '/dashboard-vendas'  => ['vendas', 'Dashboard de Vendas, no menu Vendas: resumo dos pedidos de venda do ERP no período escolhido (padrão: mês atual; atalhos Este mês, Mês passado, Últimos 90 dias e Este ano), pela data de emissão. Mostra o valor vendido, o número de pedidos e o ticket médio, os clientes atendidos (cada um com a variação sobre o período anterior de mesmo tamanho), os pedidos finalizados no período (mesmo critério do Histórico de Pedidos Finalizados), a carteira em aberto (pedidos dos últimos 12 meses ainda não finalizados), os orçamentos emitidos e as peças de Bag e Sacaria vendidas. Tem o gráfico de vendido x finalizado nos últimos 12 meses, a divisão Bag x Sacaria, as vendas por representante e os 10 maiores clientes. Pedidos em digitação e cancelados ficam de fora. Os valores são de pedido, não de NF-e. Quem é representante vê só os próprios pedidos; os demais escolhem o representante no filtro. Os atalhos Vendas, Indicadores do CRM e WhatsApp, abaixo do título, levam a cada seção. A seção Indicadores do CRM usa os negócios e pedidos importados do Yzidro (a linha "Dados atualizados em" mostra a última carga) e tem dois filtros próprios, Empresa e Funil (o funil não vale para pedidos). Cartões: Novos negócios (abertos no período), Negócios abertos (hoje), Taxa de ganho (ganhos ÷ ganhos + perdidos, encerrados no período), Ciclo de venda (dias da abertura ao encerramento dos ganhos, média e mediana) e Negócios parados (abertos sem interação há 7 a 14, 15 a 29, 30 a 59 ou 60 dias ou mais). Gráficos: Funil por etapa (abertos hoje; etapa de ganho ou perda com negócio aberto aparece marcada), Novos negócios por mês e Orçado x faturado por vendedor (orçamento = status 29, faturado = status 14 com devolução negativa, pela emissão, nunca somados). Depois vêm o Ranking de vendedores e as Pendências: parados, sem cliente vinculado, etapa Negócio ganho ou Negócio perdido ainda aberta e encerrados sem resultado; o sistema não corrige nada, a correção é no Yzidro. Clique em qualquer número sublinhado, barra ou linha do ranking para ver os negócios ou pedidos que formam o número, e em Exportar CSV para baixar a lista. Sem dados para calcular, aparece "não disponível" em vez de zero. O vendedor vê só os próprios negócios e pedidos. No fim da página fica a seção WhatsApp, a única parte do CRM que o vendedor vê: o painel Meu WhatsApp, onde ele conecta o próprio WhatsApp Business pelo QR Code oficial da Meta (o celular continua funcionando normalmente); os números do período (conversas, que são os contatos diferentes com mensagem, mensagens recebidas e enviadas e total de contatos); o gráfico Conversas por dia (passe o mouse para ver recebidas e enviadas do dia); a busca Último contato com…, que acha o contato pelo número, nome ou cliente (com o DDD, acha o número com ou sem o 9) e mostra a data da última mensagem, da última recebida e da última enviada; e os 15 últimos contatos, com o cliente do ERP ligado pelo telefone. O vendedor vê só números e datas: o texto das conversas fica só com o administrador, no CRM. O administrador escolhe o vendedor no canto da seção, e o nome do contato abre a conversa no CRM.'],
    '/crm'               => ['vendas', 'CRM, no menu Vendas, só do administrador (o vendedor vê o resumo, sem o texto das conversas, na seção WhatsApp do Dashboard de Vendas e, se abrir o CRM, volta para lá) — Meus contatos: os contatos do WhatsApp Business do vendedor com a data da última mensagem, da última recebida e da última enviada, e o cliente do ERP ligado pelo telefone (comparado com celular, telefone e telefone da empresa do cliente e com os telefones dos contatos dele no Yzidro, com ou sem o 9). Busca por nome, cliente ou telefone; Só clientes do ERP mostra apenas os contatos ligados a um cliente; Exportar CSV baixa a lista completa. Clique no nome para abrir a conversa. O administrador escolhe o vendedor no canto. As abas no topo levam às outras telas do CRM. No topo fica o painel Meu WhatsApp, o mesmo que o vendedor usa no Dashboard de Vendas para conectar o celular (botão Conectar meu WhatsApp Business, pelo QR Code oficial da Meta; o celular continua funcionando normalmente). Antes de conectar: app WhatsApp Business atualizado. A janela da Meta pede para entrar com o Facebook e mostra o QR Code; na escolha do portfólio, use o indicado pela TI, nunca o portfólio Dom Bag. Aprove no celular e marque compartilhar histórico (não dá para mudar depois). Conectado, o painel mostra a cópia de contatos e histórico, o último envio pelo app e os botões Verificar, Tentar de novo e Desconectar; avisa com 10 e 13 dias sem mensagem enviada pelo app, porque a Meta desconecta quando o celular fica cerca de 14 dias sem abrir o WhatsApp Business. Para desconectar de vez: no celular, Configurações → Conta → Plataforma Comercial → Desconectar conta.'],
    '/crm/conversas'     => ['vendas', 'CRM — Conversas, só do administrador: a cópia das conversas do WhatsApp Business do vendedor escolhido, só para leitura (não dá para responder pelo sistema). À esquerda, os contatos com conversa, do mais recente para o mais antigo, com busca; à direita, as mensagens separadas por dia. Fotos, áudios e documentos aparecem só com o tipo; no histórico antigo, a mídia vem sem o arquivo. Mostra até as 500 mensagens mais recentes de cada contato.'],
    '/crm/sem-contato'   => ['vendas', 'CRM — Clientes sem contato, só do administrador: clientes que compraram do representante do vendedor escolhido nos últimos 12 meses e estão sem mensagem no seu WhatsApp há pelo menos 15, 30, 60 ou 90 dias, ou que nunca tiveram conversa. Mostra cidade, telefone do ERP, última compra, pedidos e valor dos 12 meses. Primeiro quem nunca teve conversa, depois os mais antigos. Exportar CSV baixa a lista. Precisa do representante escolhido no Cadastro de Usuários.'],
    '/crm/funil'         => ['vendas', 'CRM — Funil de oportunidades, só do administrador: quadro com as etapas Prospecção, Contato, Orçamento, Negociação, Ganho e Perdido, com a quantidade e a soma dos valores de cada uma. Nova oportunidade abre o formulário: o que está sendo negociado, cliente (digite para buscar no ERP ou escreva o nome de um cliente novo), valor, previsão de fechamento, etapa, anotações e, se perdida, o motivo. Arraste o cartão para outra coluna, ou use a lista no próprio cartão (no celular), para mudar de etapa. Previsão vencida fica em vermelho. Clique no cartão para editar ou excluir. Cada vendedor vê só as próprias oportunidades; o administrador escolhe o vendedor.'],
    '/crm/importar'      => ['vendas', 'CRM — Importação, só do administrador (aba Importação do CRM): carrega os dados da seção Indicadores do CRM do Dashboard de Vendas. Atualizar agora lê do Yzidro empresas, vendedores, clientes, negócios do CRM e pedidos emitidos desde 01/01/2025 (o mesmo que o cron faz a cada 30 minutos). Importar arquivo CSV: escolha o tipo de dado (negócios, clientes, pedidos, itens, vendedores ou empresas) e o arquivo (separador ; ou , e datas dd/mm/aaaa, até 15 MB); depois escolha qual coluna do arquivo vai em cada campo (as conhecidas já vêm escolhidas), clique em Aplicar mapeamento e conferir e veja a prévia e os problemas de cada linha. Com algum problema, nada é gravado. Reimportar atualiza pelo código, sem duplicar. Em seguida vêm o Histórico de cargas (com as linhas que deram problema) e as Mudanças de etapa detectadas, com a etapa anterior e a nova de cada negócio. O Yzidro nunca é alterado.'],
    '/crm/conectar'      => ['whatsapp', 'Números do WhatsApp (CRM), no menu WhatsApp, só do administrador (também é uma aba do CRM): situação do WhatsApp de cada vendedor (Não conectado, Conectado em DD/MM, Desconectado com o motivo, Erro), cópia de contatos e histórico, último envio pelo app e alerta de inatividade, com Verificar, Tentar de novo e Desconectar. Começa em etapa de teste: só administradores conectam (o número do administrador fica como Número de teste, conectado em Meus contatos). Depois de conferir contatos e conversas, clique em Teste concluído, liberar vendedores; Voltar ao modo de teste bloqueia de novo. Mostra também o endereço do webhook e os campos a assinar no painel da Meta. A configuração do app da Meta fica em WhatsApp → Parâmetros do WhatsApp, seção CRM de Vendas; guia em docs/crm-whatsapp.md.'],
    '/yzidro/pedidos'    => ['vendas', 'Importar Pedidos do ERP: compara os pedidos aprovados no ERP com os do sistema e importa os selecionados. Mostra a Saída/Faturamento na lista e no + de cada pedido.'],
    '/yzidro/consulta'   => ['vendas', 'Pedidos em Aberto no ERP: pedidos aprovados no ERP que ainda não foram finalizados.'],
    '/vendas/simulacao'  => ['vendas', 'Mostra a ocupação de cada máquina e a capacidade livre para novos pedidos.'],

    '/pcp/reuniao'       => ['planejar', 'Programação dos pedidos, na ordem da entrega esperada: quem entrega antes fica em cima, e pedido sem data vai para o fim. A faixa à esquerda de cada linha mostra o tipo: verde é Big Bag e roxo é Sacaria (meio a meio quando a OP tem os dois). Os botões Big Bag e Sacaria mostram ou escondem cada tipo. Os filtros acima da lista separam por mês da entrega esperada, etapa, situação (entrega atrasada, entrega nos próximos 7 dias, falta agendar, sem início da produção, produção concluída) e busca por OP, cliente ou pedido. As escolhas ficam salvas no seu navegador, e o contador mostra quantos pedidos estão na tela. Na linha de cada pedido você altera entrega esperada, início da produção e etapa, e vê o andamento com o link para o calendário. A linha inteira fica com o fundo na cor da etapa, e o seletor da etapa tem uma faixa na mesma cor. "Remover do planejamento" tira da lista um pedido adicionado por engano. A coluna Entrega, aqui e em "Adicionar Pedido à Programação", é a saída do pedido no Yzidro: a data real, se o pedido já foi faturado, ou a previsão de saída gravada no pedido (no modal, passe o mouse na data para ver qual é).'],
    '/pcp/agendamento'   => ['planejar', 'Calendário do mês com os pedidos planejados. Arraste de "A agendar" para definir o dia, divida a quantidade em vários dias e marque o realizado. Pedido sem dia na agenda fica só em "A agendar". Big Bag aparece em verde e Sacaria em roxo.'],
    '/pcp/tv'            => ['planejar', 'O calendário do Agendamento para a TV da fábrica, somente leitura. Fica no menu Planejamento e vale a permissão do Agendamento. Os pedidos do dia de hoje ficam num painel ao lado do calendário, com o que está produzindo agora primeiro, inclusive o que está em produção sem agendamento. Nos que estão produzindo agora e nos sem agendamento, o card mostra o produzido da OP sobre a quantidade a produzir, e a barra acompanha esse andamento; no calendário, o dia de hoje mostra só quantos pedidos estão no painel. Cada card do painel mostra também a etapa: "Agora:" com a etapa apontada neste momento no Yzidro (mais de uma aparecem juntas, na ordem da fábrica) ou, se nada estiver aberto, "Última etapa:" com a do apontamento mais recente. Os pedidos do Planejamento de OPs que já saíram aparecem como Finalizado, no dia da Saída/Faturamento do Yzidro. Card sem agendamento que só tem o fechamento lançado, sem produção apontada, mostra "Apontamento finalizado".', '/pcp/agendamento'],
    '/pcp/kanban'        => ['planejar', 'Quadro com os pedidos por etapa, cada coluna com a cor da etapa. Arraste um card para mudar a etapa. Cada card mostra o andamento e o link para o calendário.'],
    '/pcp/planejamento'  => ['planejar', 'Pedidos em produção, marcados no kanban antes da reunião.'],
    '/pcp/etapas'        => ['planejar', 'Cadastro das etapas usadas no Planejamento de OPs, cada uma com a sua cor. A cor aparece no Planejamento de OPs e no topo da coluna do Kanban.', '/pcp/reuniao'],
    '/pcp/status-ops'    => ['planejar', 'Situação das OPs programadas, com o andamento e o link para o calendário. Pedido todo produzido não conta como atrasado.'],

    '/pcp/tempo-real'    => ['produzir', 'Acompanhe os apontamentos abertos de todas as etapas, de bag e de sacaria, com atualização automática. Com muitas máquinas, cada quadro rola por dentro.'],
    '/pcp/painel-ops'    => ['produzir', 'Status e produção de cada ordem de produção do Yzidro, cruzados com o Planejamento de OPs. A coluna Planejamento mostra a etapa, a Entrega Esperada, o início da produção e os dias agendados de cada OP do plano, ou "Fora do planejamento". As OPs em aberto no plano aparecem mesmo emitidas fora do período escolhido. A coluna Entrega é a saída do pedido no Yzidro, como no Planejamento de OPs: a data real, se o pedido já foi faturado, ou a previsão de saída (passe o mouse na data para ver qual é; OP sem pedido mostra a entrega da própria OP). Pedido faturado conta como Finalizada. Atrasada é a OP sem produção cuja Entrega Esperada do plano já passou; sem plano, vale a saída do pedido. Os cartões do topo são clicáveis: Pendentes, Em Produção e Atrasadas mostram só as OPs daquele status, e clicar de novo no cartão marcado tira o filtro; Total no período volta a mostrar todas. O cartão Plano x Yzidro e a faixa abaixo dos cartões contam as divergências; clique em uma para filtrar: Passou da Entrega Esperada (a OP não terminou e a data do plano passou), Plano sem produção (o início planejado passou e não há apontamento), Finalizada no Yzidro (OP finalizada ou pedido faturado, mas ainda aberta no plano: falta Marcar como Finalizado) e Produzindo fora do plano (apontamento nos últimos 7 dias, ou em andamento, de OP que não está no plano). Nessas, o botão + Planejar (na linha ou no detalhe da OP) adiciona a OP ao Planejamento de OPs: a Entrega esperada vem preenchida com a saída do pedido no Yzidro e o Início da produção com o dia do primeiro apontamento; ajuste se precisar e clique em Adicionar ao planejamento. O botão só aparece para quem pode abrir o Planejamento de OPs. O filtro Planejamento separa as OPs do plano, as de fora, as com divergência ou uma divergência específica. Clique na OP para ver os dados do plano, os links para o Planejamento de OPs e o calendário e todos os apontamentos. Para imprimir a OP, use o ícone de impressora ao lado do número ou o botão Imprimir OP no detalhe: abre em outra aba as folhas A4 da OP, montadas com a composição e as etapas do Yzidro. Cada produto da OP é impresso separado: se a OP tem mais de um produto, a tela primeiro pede para escolher qual imprimir, e as folhas (materiais, corte, impressão e fechamento) saem só daquele produto; Outro produto da OP volta à escolha. A primeira folha traz pedido, cliente, saída prevista, itens, roteiro, a lista de separação de materiais para o almoxarifado e os avisos (gramatura do nome diferente da composição, consumo acima da ficha, material sem baixa, composição sem tinta, saída vencida). Sacaria tem uma ficha de corte por item, com desenho e medidas (largura, comprimento útil e de corte, dobra do fundo), consumo de tecido nas OPs anteriores e a tabela para pesar cada bobina. Big bag tem ficha técnica com desenho, plano de corte das peças (medidas com ≈ são calculadas pelo peso da composição), costura com o fio de cada etapa e a folha de análise com leitura do NSU. Produto com impressão ganha a folha de impressão com a arte do Trello: o sistema procura o cartão que tem o número do pedido no título e usa a imagem com PROVA (ou o código da prova) no nome; uma imagem com outro nome só entra se a IA confirmar que é a prova contratual, então a impressão do pedido de venda e outras imagens do cartão nunca aparecem na OP. A cópia da prova fica guardada no sistema e o rodapé com orçamento e vendedor é cortado; a IA do sistema lê da prova as cores, Pantones, áreas e margens e confere com o produto. Se a arte mudar no cartão, use Buscar a arte de novo. Itens marcados com * não estão cadastrados no Yzidro e seguem o padrão da ficha técnica. Preço, custo, comissão e frete não aparecem na impressão.', '/pcp/reuniao'],
    '/pcp/ordens'        => ['produzir', 'Lista de ordens de produção. Clique em uma ordem para ver os detalhes.'],
    '/pcp/monitor'       => ['produzir', 'Acompanhamento da produção de cada máquina em tempo real.'],
    '/pcp/fila'          => ['produzir', 'Fila de trabalho das máquinas.'],
    '/pcp/painel-funcionarios' => ['produzir', 'Produção completa de cada pessoa em todos os setores que apontam (impressão, cortes, costuras, Análise de bag, Análise de sacaria...), cada setor na sua unidade (bags ou sacarias) e com a sua média por hora. Os setores não se somam, porque a mesma peça passa por vários; bag pronto é o da Análise de bag. A aba Produção por Funcionário mostra o total de cada setor no período e, por pessoa, a produção de cada setor; clicar numa pessoa abre as OPs que ela produziu (cliente, produto, quantidade, horas e dias) e o dia a dia por setor e OP. Na Visão Simples (hoje ou mês) os cartões também abrem esse detalhe. Quem está com o apontamento aberto aparece "em andamento", porque o ERP só grava a quantidade quando o apontamento é fechado. Horas produtivas cortam cada trecho na meia-noite, para um apontamento esquecido aberto não virar horas; tempo pausado e pausas contam só pausas com motivo (sem motivo é intervalo ou fim de turno). Apontamentos cancelados ficam de fora. A aba Apontamentos mostra os 3.000 mais recentes do filtro. Gera PDF.'],
    '/pcp/bi'            => ['produzir', 'Painel ao vivo da produção para TV ou monitor, atualizado a cada 15 segundos, com o mesmo visual do Dashboard (segue o modo claro ou escuro). Bag pronto é só bag analisado (Análise de produto de bag); a sacaria que passa pela Análise conta como sacaria, não como bag. No topo: bags hoje x meta do dia (e o último dia com produção), ritmo da última hora x ritmo da meta (meta do dia ÷ jornada do BI de Eficiência), bags no mês x meta com a projeção de fechamento no ritmo atual, Meta do mês (bags por dia útil necessários para bater a meta, quanto falta e em quantos dias úteis; clicar abre Metas), sacarias prontas, quem está produzindo agora e defeitos lançados hoje (com os bags aguardando correção). No meio: bags analisados hora a hora, pela leitura de cada peça, com o último dia com produção para comparar (o topo do bloco compara só as horas já fechadas), e as etapas do dia (quanto cada etapa fez, quantas pessoas, quantas produzindo agora e quanto na última hora) com as paradas com motivo. Embaixo: OPs com apontamento aberto (prontos x pedido), produção por pessoa hoje e bags por dia nas últimas duas semanas; o gráfico de bags por mês no ano pode ser ligado. Metas: meta do mês e meta do dia da equipe (vazia ou 0 = meta do mês dividida pelos dias úteis); valem também para o Dashboard e o BI Individual. Personalizar escolhe os blocos, e a escolha fica salva no navegador (a TV e o computador podem mostrar blocos diferentes). Tudo é clicável: cada número, linha e barra abre a tela de origem já filtrada, e ao passar o mouse aparece para onde vai. Tela cheia esconde o menu; abrir com ?tv=1 já entra assim. O painel ocupa a área inteira, sem rolagem: linha que não cabe fica escondida. No celular (ou janela com menos de 900px) vira uma página que rola.'],
    '/pcp/bi-individual' => ['produzir', 'Bags produzidos (analisados) do dia contra a meta. Ao lado, o que cada pessoa fez passa como slides, uma atividade por vez (Costura alça, Análise, Impressão...), trocando a cada 12 segundos. Bag e sacaria são slides separados, pelo produto apontado: a Análise aparece como "Analisar big bag · Bag" e "Analisar big bag · Sacaria". Para fixar uma TV num deles, use ?atividade=7-SACARIA (só ?atividade=7 abre o primeiro da atividade). As bolinhas no topo levam direto a uma atividade e o botão Travar deixa a tela parada nela. A caixa Atividades, no topo, escolhe quais atividades passam nos slides; a escolha fica salva no navegador e vale também no BI de Eficiência. Com só atividades de sacaria marcadas (botão "só sacaria"), o total mostra as sacarias cortadas (o Corte é a etapa final) e, embaixo, quanto saiu em cada etapa da sacaria; a meta do dia continua sendo de bags. Para uma TV sempre na mesma atividade, abra com ?atividade=7 (Análise) ou o código da atividade; para mostrar só algumas, use ?atividades=7,8.'],
    '/pcp/bi-eficiencia' => ['produzir', 'OEE da produção no período (hoje, ontem, 7 ou 30 dias, este mês ou datas escolhidas), calculado por pessoa: Disponibilidade × Desempenho × Qualidade de cada pessoa em cada atividade. Bag e sacaria são separados pelo grupo do produto apontado (não pela atividade): cada atividade tem uma meta para bag e outra para sacaria, e quem fez os dois aparece uma vez em cada produto. A coluna Produção × meta compara o que cada pessoa produziu com a meta diária × os dias que ela trabalhou na atividade (meta 150 e 3 dias trabalhados dão meta de 450; hoje conta o dia inteiro, então a barra mostra quanto da meta do dia já foi feito). A atividade só agrupa: mostra as pessoas dela e a média delas; o OEE geral é a média das pessoas. Tem o OEE médio por hora ou por dia (no dia, cada apontamento é dividido pelas horas em que estava aberto e as peças são repartidas pelo tempo produzindo; linha de 85%, a referência de classe mundial), o ranking de pessoas e as pausas por motivo. O botão Metas define a meta diária por pessoa de cada atividade (quantas peças uma pessoa deve fazer num dia) e a jornada (padrão 8:48); o ritmo da meta é ela ÷ jornada, e a sugestão vem do ritmo dos últimos 30 dias; atividade sem meta fica fora do OEE e aparece num aviso no topo. A caixa Atividades escolhe o que entra nas contas e vale também no BI Individual. Com o período chegando até hoje, a tela se atualiza a cada minuto.'],
    '/yzidro/producao'   => ['produzir', 'Ordens finalizadas, com os itens separados por setor.'],

    '/relatorios/producao'      => ['conferir', 'Produção por máquina e por dia, com bag e sacaria somados. Gera PDF.'],
    '/relatorios/defeitos'      => ['conferir', 'Bags produzidos, com defeito, corrigidos e descartados no período. As duas tabelas ocupam a tela e rolam por dentro. Clique numa O.P para ver as peças e filtre por situação (Pendentes, Corrigidas ou Descartadas). No detalhe, as peças ficam agrupadas pela etapa que gerou o defeito (Costura alça, Costura fundo, Corte, Análise...), na ordem da fábrica; cada etapa começa fechada e abre ao clicar (ou em Expandir todas), e cada defeito mostra essa etapa e a etapa em que foi apontado, quase sempre a Análise; a peça com defeitos de etapas diferentes aparece em cada uma. O lote sem NSU aparece num cartão próprio e conta a quantidade de peças apontada. Gera PDF do período ou da O.P, respeitando o filtro escolhido.'],
    '/pcp/rastreabilidade'      => ['conferir', 'Encontre um bag, uma OP, um pedido, um lote ou os lotes de um fornecedor: quem produziu, quando e com qual material. Em Fornecedor, digite parte do nome, o nome fantasia ou o CNPJ: a lista traz os 200 lotes mais recentes desse fornecedor, com material, fabricação e quantas OPs usaram cada um; o fornecedor é o gravado no lote no Yzidro (lote sem fornecedor não aparece). Cada lote mostra o peso na entrada (o que veio na nota de compra, em kg; fio comprado em metro usa o peso em kg informado na entrada; sem esse dado aparece um traço) e o saldo atual (entradas menos saídas do lote, na unidade do material); na busca por fornecedor, o topo soma o peso recebido e o que ainda está em estoque. O pedido pode ser digitado com ou sem os zeros da frente (4154 ou 004154); a OP de cada pedido vem do vínculo gravado quando a OP é gerada do pedido no Yzidro. O lote de um bag produzido (criado no fechamento da OP) mostra o produto, a OP, o pedido, o cliente, a quantidade, quem produziu e os materiais da OP; o lote de matéria-prima mostra fornecedor, nota de compra e as OPs que o consumiram.'],
    '/relatorios/analise-bag'   => ['conferir', 'Análise dos apontamentos do ERP.'],

    '/relatorios/historico-faturamento' => ['saida', 'Pedidos que saíram no período, pela data de finalização. Valores sem IPI. Gera PDF.'],
    '/relatorios/posicao-estoque'  => ['saida', 'Saldo atual por local, vindo do ERP, com o valor do estoque a preço de custo (Total Custo). No filtro Locais você marca quais locais da empresa entram (padrão: Fábrica e Estoque); a escolha vale para o PDF e o CSV. O local Auxiliar não é estoque físico: cada produção entra nele e na Fábrica, mas a saída do faturamento quase nunca é lançada nele, então ele soma o que já foi vendido; quando marcado, a tela avisa. Gera PDF.'],
    '/relatorios/estoque-futuro'   => ['saida', 'Estoque atual mais pedidos pendentes, menos o reservado. Gera PDF.'],
    '/relatorios/controle-estoque' => ['saida', 'Planilha de controle integrada pelo Google Sheets.'],
    '/relatorios/programacao-compras' => ['saida', 'Só administradores. Projeta o estoque de cada matéria-prima dia a dia, para os próximos 15, 30, 60 ou 90 dias, com as regras definidas pela gestão em 10/12/2026: o consumo acontece 3 dias antes da saída prevista do pedido no Yzidro (saída vencida ou sem data conta hoje); a reserva do estoque é a demanda total, distribuída pelas OPs abertas na proporção do previsto em cada uma, e a reserva sem OP identificada conta hoje; as compras em aberto entram na data de entrega, e as atrasadas ou sem previsão ficam fora do gráfico e aparecem como alerta; no mesmo dia o consumo vem antes da compra. Mostra a ruptura que o Estoque Futuro esconde. A lista traz os materiais com ruptura primeiro (desmarque "Só com ruptura" para ver todos), com a maior falta e a Ação recomendada: Validar consumo antes de comprar (reserva diferente das OPs, reserva negativa ou OP sem data), Cobrar fornecedor e reavaliar, Comprar e verificar prazo, Confirmar data de entrega, Antecipar entrega ou reprogramar (a compra existe mas chega depois da ruptura) ou Acompanhar. Clicando num material: o gráfico do estoque projetado com a linha do limite de ruptura (passe o mouse para ver consumo e compra do dia), reserva, previsto nas OPs, estoque futuro, necessidade líquida, a Conferência dos dados, os pedidos de compra em aberto e as OPs com a saída e o dia do consumo.'],

    '/compras'           => ['compras', 'Requisições de Compra, no menu Compras, para qualquer usuário. Em Nova requisição, informe os itens (a busca traz o produto do cadastro do Yzidro, mas dá para escrever um item que não está cadastrado), a quantidade, para que é a compra, o setor, até quando precisa e a prioridade (Urgente sobe para o topo das listas). A requisição segue cinco etapas: 1. Requisição (aguardando comprador), 2. Cotação (o comprador cadastra os orçamentos), 3. Aprovação (o administrador decide), 4. Nota no Yzidro (compra aprovada, aguardando a nota) e 5. Entrada vinculada. Clique na requisição para ver a etapa, os orçamentos, a nota e o histórico com quem fez cada passo. Quem pediu só altera ou cancela enquanto ela aguarda o comprador; depois disso, fale com o comprador. Cada pessoa vê só as próprias requisições; comprador e administrador veem todas. Quem pediu acompanha a etapa, o fornecedor escolhido com o prazo de entrega e a nota que chegou, mas não vê valores: orçamentos, anexos, total e itens da nota ficam só para o comprador e o administrador.'],
    '/compras/cotacoes'  => ['compras', 'Cotações, no menu Compras, para o comprador (quem tem esta tela liberada é o comprador). Abas: Para cotar, Aguardando aprovação, Aguardando nota, Concluídas e Todas, com busca por número, item, setor, pessoa ou NF. Na requisição, Incluir orçamento: fornecedor (busca no cadastro do Yzidro, ou um fornecedor novo pelo nome), CNPJ, valor dos itens, frete, prazo de entrega, condição de pagamento, validade, link (endereço da proposta ou do produto; sem https:// o sistema completa), observações e o anexo da proposta (PDF, imagem, planilha ou Word, até 10 MB). Marcando Separar o preço por item, informa-se o preço unitário de cada item da requisição e o valor dos itens vira a soma (preço × quantidade); item em branco é item que o fornecedor não cotou. Com algum orçamento por item, aparece o Comparativo por item, com o menor preço de cada item em destaque. Orçamento por item que não cotou todos os itens fica marcado como incompleto e não concorre ao Menor valor. O primeiro orçamento coloca a requisição em Cotação no nome de quem cotou. Marque o orçamento recomendado (um só) e clique em Enviar para aprovação; a tabela marca o Menor valor. Ao enviar, os aprovadores escolhidos em WhatsApp → Parâmetros do WhatsApp (aba Aprovação de Compras) recebem uma mensagem no WhatsApp com o resumo e o link da requisição; se a mensagem não sair, a tela avisa e a falha fica no histórico, e aí é preciso avisar o aprovador de outro jeito. Depois da aprovação, lance a nota no Yzidro normalmente e, na requisição, vincule a entrada: as sugestões são as notas do fornecedor aprovado lançadas a partir de 15 dias antes da aprovação, com a diferença para o valor aprovado; para outra nota, busque pelo número da NF, código da entrada ou fornecedor. Itens mostra o que a nota trouxe. Entrega em mais de uma nota: vincule todas. Desvincular volta a requisição para Aguardando nota se não sobrar nenhuma. O comprador também pode cancelar a requisição até a nota ser vinculada.'],
    '/compras/aprovacao' => ['compras', 'Aprovação de Compras, no menu Compras, só administradores. Lista as requisições que o comprador enviou. Além dos administradores, aprovam os usuários escolhidos em WhatsApp → Parâmetros do WhatsApp, Aprovação de Compras: eles recebem a mensagem no WhatsApp quando o comprador envia e aprovam pelo link (ou em Requisições de Compra, aba Aguardando aprovação). Na requisição, compare os orçamentos (o recomendado pelo comprador já vem marcado), marque o que será comprado e clique em Aprovar o orçamento marcado. Devolver ao comprador volta para a cotação com o que precisa mudar; Reprovar encerra a requisição. O motivo fica no histórico. Aprovar um orçamento diferente do recomendado fica registrado no histórico.'],
    '/produtos'          => ['cadastros', 'Lista dos produtos cadastrados.'],
    '/maquinas'          => ['cadastros', 'Consulta das máquinas cadastradas no ERP.'],
    '/trello'            => ['planejar', 'Pedidos no Trello, no menu Planejamento: o quadro de pedidos do Trello dentro do sistema.'],
    '/modules/crm/whatsapp_sincronizar.php' => ['whatsapp', 'Protótipo antigo, fora do menu: conecta o WhatsApp Web do vendedor pelo serviço Node. Use a seção WhatsApp do Dashboard de Vendas (vendedor) ou o CRM (administrador).'],
    '/modules/crm/whatsapp_contatos.php'    => ['whatsapp', 'Protótipo antigo, fora do menu: agenda dos vendedores pelo serviço Node. Use a seção WhatsApp do Dashboard de Vendas (vendedor) ou o CRM (administrador).'],
    '/whatsapp/parametros' => ['whatsapp', 'Parâmetros do WhatsApp, no menu WhatsApp, só administradores (era a aba WhatsApp de Parâmetros do Sistema). A tela tem quatro abas: Conexão, Alertas automáticos, Aprovação de Compras e CRM de Vendas. O botão Salvar grava as quatro de uma vez e volta para a aba em que você estava. Ficam aqui o token (guardado criptografado), o ID do número e o ID da conta da WhatsApp Cloud API, com o botão Testar conexão. Toda a configuração da integração fica nessa tela, nada em arquivo. Um número novo, depois de adicionado na Meta e confirmado por código, fica Pendente até ser registrado em Registrar o número, com um PIN de 6 números (a verificação em duas etapas do número; se ele já tiver PIN, use o mesmo). O Testar conexão avisa quando o número ainda não foi registrado. Na mesma aba, em Alertas automáticos, fica o Alertar Apontamento em Aberto: liga ou desliga, "Alertar apontamentos com mais de" (horas), Frequência (de 30 minutos a uma vez por dia) e os usuários que recebem, pelo telefone do cadastro de usuários. O botão "Ver mensagem de agora" mostra o que seria enviado, sem enviar; o "Enviar agora" manda o alerta na hora para os usuários marcados, com o que está salvo. Na seção CRM de Vendas — WhatsApp dos vendedores fica o app da Meta usado pelo botão Conectar do CRM: ID do app, chave secreta, ID da configuração, token de verificação do webhook (botão Gerar) e versão da Graph API (em branco usa v27.0). A chave secreta e o token ficam criptografados e, em branco, mantêm o valor salvo. A seção mostra também o endereço do webhook e os campos a assinar no painel da Meta. Também ficam aqui os Alertas automáticos (Alertar Apontamento em Aberto) e a Aprovação de Compras (quem recebe a mensagem e aprova as compras, a prévia da mensagem e o botão Criar o modelo na Meta, que cria o modelo aprovacao_compra).'],
    '/whatsapp/modelos'  => ['whatsapp', 'Modelos de Mensagem, no menu WhatsApp: cadastro dos modelos de mensagem da conta do WhatsApp Business (Cloud API da Meta). Fora das 24 horas depois da última mensagem do cliente, a Meta só entrega mensagem por modelo aprovado. Novo modelo: nome (minúsculas, números e _), categoria (Utilidade para avisos de pedido, entrega, cobrança ou alerta; Marketing para promoções), idioma, cabeçalho em texto, mensagem com variáveis {{1}}, {{2}}... e um exemplo de cada, rodapé, até 3 botões de resposta e um botão de site. A prévia mostra como fica no WhatsApp. Ao salvar, o modelo vai para análise da Meta (Em análise) e depois fica Aprovado ou Rejeitado, com o motivo; clique em Atualizar para ver o status. Modelo aprovado pode ser editado (volta para análise; a Meta aceita 1 edição por dia e 10 por mês, e a categoria não muda); nome e idioma não mudam. Testar envia um modelo aprovado para um número, com os valores das variáveis. Excluir tira o modelo da conta, e a Meta bloqueia o mesmo nome por 30 dias. Modelos com imagem, vídeo, documento, telefone ou link com variável aparecem para consulta, teste e exclusão, mas são editados no Gerenciador do WhatsApp da Meta.'],

    '/minha-senha'       => ['conta', 'Altere a sua senha de acesso.'],
    '/usuarios'          => ['conta', 'Gerencie quem acessa o sistema. No cadastro de cada usuário há o campo Telefone (celular com WhatsApp, com DDD), usado pelos alertas de WhatsApp → Parâmetros do WhatsApp. Quem está no grupo Representante precisa ter o campo Representante no Yzidro preenchido (a lista aparece ao escolher o grupo e traz os representantes não bloqueados no ERP); esse usuário vê só os pedidos do próprio representante no Dashboard de Vendas e no Assistente IA.'],
    '/usuarios/grupos'   => ['conta', 'Organize os usuários em grupos para controlar as permissões. O grupo Representante já vem criado pelo sistema, com a marca Sistema, e não pode ser excluído; as permissões dele são definidas como as de qualquer grupo.'],
    '/modules/parametros/parametros.php' => ['conta', 'Na aba Aplicativo, cada usuário escolhe o ícone do sistema instalado e pode instalá-lo. Na aba Avisos, quem tem acesso ao Relatório de Defeitos liga ou desliga o aviso de defeitos do Dashboard (vem desligado); o administrador também define, para cada usuário, se o aviso fica a critério dele, sempre ligado ou desligado. Integrações, tema padrão e Assistente IA aparecem só para administradores (cada pessoa troca o próprio tema no botão Modo claro da barra lateral). A configuração do WhatsApp saiu daqui: fica no menu WhatsApp, em Parâmetros do WhatsApp.'],

    '/financeiro/precificacao' => ['admin', 'Menu Financeiro, só administradores. Calcula o preço de venda de 2027 da sacaria e do big bag, quando a CBS e o IBS substituem o PIS e a Cofins, sem perder margem e sempre no cenário mais conservador. O preço de 2026 fica em outra tela, a Precificação 2026. Regras de 2027: CBS 10,40% + IBS 0,05% estadual + 0,05% municipal (10,50%), cobrados por fora e com crédito integral; ICMS por dentro e com a CBS/IBS na base (posição conservadora; SP e PR já se manifestaram); IPI zero, salvo Zona Franca; venda SUFRAMA com ICMS de 5% ou 12% e CBS/IBS zero; compra em SP a 12% efetivo (18% com redução de base). Comissão e frete sobre o preço com ICMS. Abas: Calculadora (produto, compra, venda, IPI, comissão, frete e margem; mostra a memória da nota, o resultado da venda, a simulação de IPI dentro da base, fora da base e sem IPI, compra e custo, crédito × débito, o preço que o cliente propõe com lucro, margem e preço mínimo, e o texto para o cliente com a base, a alíquota e o valor de cada imposto), Compra 2026 × 2027, Mão de obra (folha de nov/2026 por setor e as regras de jan.–mar./2027, como a meta de R$ 14 por big bag travado), Estoque, Parâmetros (alíquotas por UF e preços editáveis) e Metodologia e validação. Custos: a composição segue o cadastro do Yzidro (tecido tubular ou plano, fundo e tampa com tecido próprio, válvulas, saia, alça, cadarço, liner e impressão). O preço 2026 de cada material é o maior entre o custo do estoque da DON CASCO (saldo × custo do cadastro) e o preço da última nota de entrada; com estoque zerado vale a última compra. A base de estoque sai direto do Yzidro (materiais com saldo e as últimas compras dos últimos 2 meses, com ICMS e PIS/Cofins de cada nota) e é refeita no máximo a cada 30 minutos; o botão Atualizar agora pelo Yzidro refaz na hora. Um código fora da lista é consultado direto, com as notas dos últimos 6 meses. Consumo real: escolhendo o produto acabado, a tela soma o que foi baixado com lote nas 3 OPs mais recentes (6 meses) e compara com a simulação. Ficha técnica do cliente (big bag): o PDF ou a foto é lido pela IA configurada no sistema (a mesma do Assistente), que preenche medidas, tecidos, válvulas, alças, cadarço e impressão e marca o que foi estimado; sem IA configurada, só PDF com texto, com uma leitura simples. O último orçamento e os parâmetros editados ficam salvos no seu usuário e voltam ao reabrir, em qualquer computador. Somente leitura do Yzidro. A calculadora veio do site Precificação 2027 da Alessa (dez/2026), com o mesmo cálculo; a planilha revisada continua fora do sistema. No topo, KPIs com o preço final, o valor do pedido, o valor sem impostos, os impostos e o lucro. Em Nome do produto você escreve o produto (ex.: "big bag CDB6 90x90x150 laminado, 4 alças azuis de 1 m, impressão 1 cor") e os campos se preenchem sozinhos; esse nome vai no texto para o cliente. Ao montar o produto, um desenho do bag ou do saco acompanha as medidas, as cores do tecido e da alça, o tamanho das alças, tampa, saia, válvulas, liner e a impressão com a logo. O desenho abre no modo Técnico: vista frontal cotada em cm (corpo, válvulas, saia, alças) com as peças numeradas; o modo Ilustração mostra o desenho colorido; com liner, o plástico aparece saindo pela boca, saia ou válvulas. O bloco Especificação técnica (opcional) recebe capacidade, fator de segurança, empilhamento, medidas das válvulas, da saia e das alças, faces impressas, reforço, passador de lacre, porta-documento, anti-UV e observações; o que fica em branco sai estimado, com *. A aba Ficha técnica monta a folha para imprimir ou salvar em PDF, com vista frontal e superior cotadas, tabelas de dimensões, tecidos, fechamento, alças, desempenho, liner, impressão e consumo de material por unidade (sem preço). Ao sair e voltar, a tela abre na mesma aba, na mesma altura e com o mesmo orçamento. O fluxo completo, com as telas e exemplos, está em Documentação → Manuais completos.'],
    '/financeiro/precificacao-2026' => ['admin', 'Menu Financeiro, só administradores. A mesma calculadora da Precificação 2027 (produto pelo nome, desenho técnico, ficha técnica, custos do Yzidro, consumo real das OPs, crédito × débito, preço proposto pelo cliente e texto para o cliente), com a conta da planilha de 2026: ICMS e PIS/Cofins dentro do preço (21,25% na venda Normal, com o ICMS na base do PIS/Cofins; na SUFRAMA só o ICMS de 12% ou 5%), material com os preços de 2026 × 0,7875 (tira o ICMS e o PIS/Cofins da compra a 12%), mão de obra da tabela 2026 (big bag: R$ 6 no CDB1 e CDB4, R$ 7 no CDB2, CDB3, CDB5 e CDB6, R$ 12 nos travados; sacaria pela tabela de processos: corte e costura, flexo, valvuladeira, liner) e preço = custo ÷ (1 − impostos − margem − comissão − frete), com comissão e frete sobre o preço com impostos. O orçamento salvo é separado do da Precificação 2027; os parâmetros e a base de estoque são os mesmos.'],
    '/financeiro/rentabilidade' => ['admin', 'Menu Financeiro, só administradores. Fechamento gerencial do mês (padrão: o último mês fechado) por pedido finalizado no Histórico de Vendas. Receita sem IPI = valor do pedido. CMV = materiais e embalagens consumidos nas OPs do pedido, pelo custo do movimento de estoque; comissão e frete = serviços 180 e 231 lançados na OP (as mesmas regras do relatório dinâmico de margem do Yzidro, sem a duplicação por item que ele tem). Metodologia aprovada: custo fixo mensal de R$ 420.000 rateado pela receita sem IPI; imposto gerencial de 21,25% sobre a venda menos o CMV; carga efetiva esperada de 9% a 11%; margem líquida alvo de 8%. Os três parâmetros podem ser alterados na tela para simular. Pedido sem OP, com OP aberta ou devolução fica fora do resultado, sem estimativa. Avisos: sem comissão na OP, sem frete na OP e CMV maior que a venda. Preço-alvo: a receita que dá a margem alvo, com CMV e frete fixos e comissão e custo fixo proporcionais. A tela mostra só a lista Pedidos do mês, com a pior margem primeiro, busca e filtro dos pedidos com aviso; não tem totais do mês, não usa NF-e nem agrupa por representante, tipo ou cliente. É uma simulação gerencial, diferente da apuração fiscal.'],
    '/financeiro/projecao-fiscal' => ['admin', 'Menu Financeiro, só administradores. Projeta ICMS, IPI, PIS e COFINS do mês nos dias 10, 20 e no fechamento, por tributo e sem compensar o crédito de um tributo com outro. Parte do saldo credor do fim do mês anterior, que vem da contabilidade (Integrale) e é informado na própria tela, em Saldo do fim do mês (credor passa para o mês; devedor é o imposto do mês anterior a pagar). Sem saldo informado, usa o fechamento calculado a partir do último informado, até 3 meses para trás; sem nenhum, parte de zero e avisa. Débitos: NF-e de saída autorizadas no Yzidro, pela emissão. Créditos: compras finalizadas, pela data de entrada, e devoluções com NF própria. Do dia de hoje até cada marco entra a estimativa: pedidos em carteira com saída prevista no mês × débito médio dos 3 meses anteriores e pedidos de compra com entrega prevista × crédito médio; pedidos com saída vencida ou sem data só entram marcando a opção. Créditos fora das notas (energia, fretes, ativo, ajustes) só aparecem pelo saldo informado, então a projeção tende a ficar acima do imposto real. Abas: Saídas e Entradas do mês, Pendências (saídas não autorizadas, entradas em digitação e NF-e recebidas sem entrada), Carteira prevista e Compras previstas.'],
    '/financeiro/conciliacao-bancaria' => ['admin', 'Menu Financeiro, só administradores. Confere, por conta e por dia, o extrato do banco com os lançamentos do Yzidro, nas contas que têm extrato do banco (Open Finance) nos últimos 60 dias: BB Dom Bag, BB Don Casco, Santander Don Casco e as outras que aparecerem. Escolha o dia (padrão: hoje). Cada conta mostra o saldo pelo extrato no fim do dia, quanto já está conciliado no Yzidro e quanto do banco ainda não tem lançamento; a conta fecha quando extrato = conciliado + banco sem lançamento, e o que sobra aparece em Sem explicação. Hoje também compara o saldo que o banco informa com o extrato importado: a diferença é movimento do banco que o Yzidro ainda não trouxe (Extrato incompleto). Situação da conta: Conferido, Falta conciliar, Extrato incompleto ou Não fecha. Divergências, com filtro de período (só o dia, 7 dias, 30 dias ou tudo em aberto) e de conta: Falta conciliar (o banco e o Yzidro têm o mesmo valor em até 3 dias, falta só ligar os dois no Yzidro), Só no banco (com sugestão de título em aberto para dar baixa quando o CNPJ e o valor batem, ou Possível quando batem o valor e o nome), Só no Yzidro (lançado na conta sem aparecer no banco) e Conciliado em outra data. A tabela Dia a dia mostra os últimos 15 dias de cada conta; clique num dia para abri-lo. A tela só lê o Yzidro: conciliar e dar baixa continuam sendo feitos lá.'],
    '/financeiro/fluxo-caixa' => ['admin', 'Menu Financeiro, só administradores. Projeta o caixa dia a dia para os próximos 15, 30, 60 ou 90 dias, da empresa DON CASCO. Começa no saldo que o Yzidro lê dos bancos hoje e soma, no vencimento: entradas (contas a receber em aberto e cheques a compensar) e saídas (contas a pagar em aberto; pagamentos agendados no banco, que são títulos já baixados no Yzidro com data de pagamento futura e que ainda não saíram da conta; e os provisionados, separados entre os gerados por pedido de compra, pela condição de pagamento, e os outros). Título ou agendamento de hoje que já aparece no extrato do dia não entra de novo, porque o saldo do banco já o inclui. Nas opções: incluir ou não os provisionados, o a pagar vencido (padrão: sim, entra hoje) e o a receber vencido (padrão: não), até 90 dias de atraso; e o Saldo mínimo. Dia crítico é o dia que termina abaixo do saldo mínimo. Mostra saldo inicial, entradas, saídas, saldo final, menor saldo e dias críticos, o gráfico (barras de entradas e saídas e a linha do saldo; clique num dia para abrir os lançamentos) e a tabela dia a dia. O que ficou fora da conta aparece em Fora da conta.'],
    '/financeiro/conferencia-pagamentos' => ['admin', 'Menu Financeiro, só administradores. Confere as contas a pagar do Yzidro (DON CASCO) com o extrato e o saldo que o Yzidro lê dos bancos. Nada é gravado: as baixas continuam sendo feitas no Yzidro. O quadro do topo resume as seis conferências; clique numa linha para ir à seção. Saldo dos bancos: saldo de cada conta e a sugestão de qual conta paga cada título dos próximos sete dias (a de maior saldo restante); o que não cabe aparece como Faltam. Vencimentos futuros: total por dia de hoje até sete dias à frente (clique num dia para filtrar), com a conta sugerida e os provisionados marcados; abaixo, os vencidos dos últimos 30 dias ainda abertos. Pagamentos realizados sem baixa: débitos dos últimos 30 dias que o Yzidro marcou como Transação não encontrada no Yzidro, cada um com o título aberto do mesmo CNPJ: Dar baixa (mesmo valor), Valor diferente ou Sem título (lançar ou conferir). Possíveis duplicidades: títulos repetidos (mesmo fornecedor, valor e vencimento, ou mesmo documento e parcela; provisionados ficam fora), títulos abertos cujo valor já saiu do banco e títulos iguais a uma baixa recente. Valor do boleto × parcela: boleto pago com valor diferente da parcela e código de barras do título com outro valor. DDA × Yzidro ainda não funciona: o DDA não chega ao Yzidro e falta definir a fonte (arquivo ou API do banco).'],
    '/admin/migrations'  => ['admin', 'Histórico das atualizações do banco de dados.'],
    '/admin/atualiza-bd' => ['admin', 'Executa SQL direto no banco. Use com cuidado: a alteração é imediata.'],
    '/whatsapp-teste'    => ['whatsapp', 'Teste WhatsApp API, no menu WhatsApp, só administradores. Testa a WhatsApp Cloud API da Meta: envia o modelo hello_world ou texto livre para um número e cria ou lista modelos de mensagem. Mostra a resposta da Meta na tela. As credenciais ficam em Parâmetros do WhatsApp.'],
    '/rede/access-points' => ['admin', 'Monitora os access points da fábrica pelo GWN.Cloud: quem está online ou offline e há quanto tempo, clientes conectados (tablets, coletores) com sinal e tráfego, uso por dia, disponibilidade e histórico de quedas. Avisa no WhatsApp quando um AP fica offline por alguns minutos e quando volta. Na Configuração ficam o APP ID e a Secret Key do GWN.Cloud e os números que recebem o aviso. Para o aviso chegar mesmo sem conversa aberta nas últimas 24 h, escolha um modelo de mensagem aprovado na lista; o botão Criar modelo de alerta cria o modelo alerta_sistema na Meta, e até ele ser aprovado o aviso sai como texto livre. A leitura roda a cada minuto com a tela aberta e, pelo cron do cPanel, a cada 5 minutos.'],
    '/admin/menus-ativos' => ['admin', 'Define quais telas aparecem no menu para todos os usuários.'],
    '/modules/usuarios/permissoes.php' => ['admin', 'Define quais telas cada grupo pode acessar.'],
];

const DOC_GUIAS = [
    ['Definir a meta de cada atividade (OEE)', [
        'Abra o BI de Eficiência e clique em Metas, no topo.',
        'Confira a jornada de um dia (padrão 8:48) e informe quantas peças uma pessoa deve fazer num dia em cada atividade, separado em Bag e Sacaria (a mesma atividade pode ter as duas metas). Ao lado aparece a sugestão pelo ritmo dos últimos 30 dias; clique nela para usar como meta, ou em "Usar a sugestão nas vazias".',
        'Clique em Salvar metas. Deixe em branco a atividade que não deve entrar no OEE.',
    ]],
    ['Escolher as atividades nos BIs', [
        'Abra o BI de Eficiência ou o BI Individual.',
        'No topo, clique em Atividades e marque ou desmarque as atividades. Os botões "só bag" e "só sacaria" marcam um grupo de uma vez.',
        'A escolha fica salva neste navegador e vale nas duas telas. Para uma TV fixa, abra o link com ?atividades=7,8 (códigos das atividades).',
    ]],
    ['Programar e agendar um pedido', [
        'Abra o Planejamento de OPs e use "Adicionar Pedido à Programação".',
        'Busque a OP, informe a entrega esperada e, se já souber, o início da produção. Depois adicione.',
        'No Agendamento de Produção, arraste o pedido de "A agendar" para o dia.',
        'No celular ou pelo teclado, abra o pedido, informe dia e quantidade e clique em Agendar.',
    ]],
    ['Tirar do planejamento um pedido adicionado por engano', [
        'No Planejamento de OPs, clique em "Remover do planejamento" na linha do pedido e confirme.',
        'O pedido sai da programação e os dias dele no Agendamento de Produção são apagados. Nada muda no ERP.',
        'Ele volta para a lista de "Adicionar Pedido à Programação" e pode ser adicionado de novo.',
        'Pedido que terminou de produzir não se remove: use "Marcar como Finalizado".',
    ]],
    ['Dividir o pedido em dias', [
        'No Agendamento de Produção, arraste o pedido de "A agendar" para o primeiro dia.',
        'Clique no card e reduza "Previsto no dia", por exemplo de 1.000 para 300.',
        'O restante volta para "A agendar". Arraste de novo para os próximos dias.',
    ]],
    ['Marcar o que foi realmente produzido', [
        'No Agendamento de Produção, clique no card de hoje ou de um dia passado.',
        'Preencha "Realizado no dia" e clique em Salvar realizado. Zero significa que nada foi produzido.',
        'O realizado substitui o número do ERP no card. O que faltou volta para "A agendar".',
        'Deixe o campo vazio e salve para voltar a mostrar o número do ERP.',
    ]],
    ['Mudar de dia um pedido que não iniciou', [
        'No Agendamento de Produção, arraste o card para hoje ou um dia à frente, mesmo que o dia previsto já tenha passado.',
        'Um dia passado só pode ser movido se não teve produção, nem realizado marcado, nem lançamento no ERP. O card sai com a quantidade inteira.',
        'Se o dia de destino já tem esse pedido, as quantidades são somadas.',
        'Se o saldo que faltou já foi agendado por "A agendar", não arraste o card antigo: a previsão passaria do total do pedido.',
    ]],
    ['Marcar início da produção e entrega esperada', [
        'No Planejamento de OPs, altere as datas na linha do pedido. Cada data salva ao ser alterada.',
        'No Agendamento, clique no pedido, altere as datas e clique em Salvar datas.',
        'As duas datas aparecem no calendário. O início aparece também na TV, com a cor da legenda.',
        'O marcador de início mostra Big Bag ou Sacaria e se a produção daquele tipo já foi iniciada. Pedido com os dois tipos tem um marcador para cada.',
        'O início pode ficar vazio. A entrega esperada é obrigatória.',
    ]],
    ['Encontrar um bag, uma OP, um pedido ou um lote', [
        'Abra a Rastreabilidade.',
        'Digite o NSU, a OP, o pedido ou o lote.',
        'Veja quem produziu, quando e com qual material.',
    ]],
    ['Ver onde foi usado o material de um fornecedor', [
        'Abra a Rastreabilidade e escolha Fornecedor no campo de busca.',
        'Digite parte do nome, o nome fantasia ou o CNPJ e clique em Buscar.',
        'Clique no lote para ver as OPs, os pedidos, os clientes e os bags que usaram aquele material.',
    ]],
    ['Colocar o Agendamento na TV da fábrica', [
        'No navegador da TV, abra o endereço de acesso da TV que o administrador do sistema passou (o endereço do sistema com a chave da TV). A TV entra sozinha, sem usuário e senha, e só a partir da rede da empresa.',
        'Por esse endereço a tela tenta abrir em tela cheia. Se a TV não deixar, aperte OK ou qualquer seta no controle uma vez. Salve o endereço como favorito: ele já guarda a chave.',
        'Esse acesso só abre o painel da TV e não altera nada. Se a TV ficar desligada por muito tempo e pedir login, abra o mesmo endereço de novo.',
        'Se abrir o endereço da TV num computador, ele fica preso no painel. Para voltar ao seu usuário, abra /login (ou Sair) e entre de novo.',
        'Sem esse endereço, entre com um usuário que tenha acesso ao Agendamento e abra /pcp/tv.',
        'A tela atualiza sozinha. O selo no alto mostra se os dados estão ao vivo ou desatualizados.',
    ]],
    ['Gerar um relatório com o Assistente IA (administradores e representantes)', [
        'Abra o Assistente IA ou o chat no canto inferior direito.',
        'Escreva o que quer saber, com o período.',
        'Peça o resultado em PDF ou Excel e baixe pelo link da resposta.',
    ]],
    ['Montar o seu Dashboard', [
        'No Dashboard, clique em Editar painel.',
        'Arraste cada bloco pela alça (ou use ◀ ▶), escolha o tamanho na lista e clique no ✕ para tirar o que não usa.',
        'Para pôr widgets novos, clique em + Adicionar widgets, ligue os que quiser e clique em Salvar.',
        'Clique em Salvar painel. Vale só para você; Restaurar padrão, na tela Widgets, volta ao painel inicial.',
    ]],
    ['Ligar o aviso de defeitos no seu Dashboard', [
        'Abra Parâmetros do Sistema, aba Avisos.',
        'Ligue "Mostrar aviso de defeitos aguardando correção" e clique em Salvar.',
        'A aba só aparece para quem tem acesso ao Relatório de Defeitos. Se a chave mostrar "pelo administrador", peça a mudança a um administrador.',
    ]],
    ['Obrigar ou impedir o aviso de defeitos para alguém (administradores)', [
        'Abra Parâmetros do Sistema, aba Avisos.',
        'Na linha da pessoa, escolha "Sempre vê", "Nunca vê" ou "O usuário escolhe" e clique em Salvar. Para mudar todos de uma vez, use "Mudar todos para".',
        'Com "Sempre vê" ou "Nunca vê", a pessoa não consegue mudar em Widgets. O aviso só aparece para quem tem acesso ao Relatório de Defeitos.',
    ]],
    ['Receber pelo WhatsApp os apontamentos esquecidos abertos (administradores)', [
        'Em Usuários, edite cada pessoa que vai receber e preencha o Telefone (celular com WhatsApp, com DDD).',
        'No menu WhatsApp, abra Parâmetros do WhatsApp, aba Alertas automáticos, e, em Alertas automáticos, ligue Alertar Apontamento em Aberto.',
        'Informe em "Alertar apontamentos com mais de" quantas horas um apontamento pode ficar aberto, escolha a Frequência e marque os usuários. Clique em Salvar.',
        'Enquanto houver apontamento aberto há mais tempo que o limite, cada pessoa marcada recebe uma mensagem com a O.P, a etapa, o funcionário e desde quando está aberto, no máximo uma vez por período da Frequência.',
        'Use "Ver mensagem de agora" para conferir a lista sem enviar nada. Usuário sem telefone aparece desligado na lista.',
    ]],
    ['Trocar entre modo claro e modo escuro', [
        'Na barra lateral, embaixo, clique em Modo claro. A tela troca na hora; clique de novo para voltar ao escuro.',
        'No celular, o botão Modo claro fica no fim do menu do topo (role para a direita).',
        'A escolha fica guardada no navegador e vale só para você. Quem nunca escolheu vê o tema padrão, que o administrador define em Parâmetros do Sistema, aba Aparência.',
        'Os BIs de Produção e Individual existem só no escuro e não mostram o botão.',
    ]],
    ['Pedir uma compra', [
        'No menu Compras, abra Requisições de Compra e clique em Nova requisição.',
        'Em cada item, comece a digitar e escolha o produto do Yzidro, ou escreva o que precisa. Informe a quantidade e a unidade. Use + Outro item para mais itens.',
        'Explique para que é a compra, informe até quando precisa e, se for o caso, marque Urgente. Clique em Salvar requisição.',
        'Acompanhe a etapa na própria requisição. Enquanto ela aguarda o comprador, você pode alterar ou cancelar. Os valores da compra não aparecem para quem pediu; depois da aprovação aparecem o fornecedor escolhido e o prazo de entrega.',
    ]],
    ['Cotar uma requisição e enviar para aprovação (comprador)', [
        'No menu Compras, abra Cotações. A aba Para cotar mostra as requisições esperando orçamento; clique em uma.',
        'Clique em Incluir orçamento para cada fornecedor e preencha valor, frete, prazo, pagamento e validade. Anexe a proposta ou cole o link, se tiver.',
        'Para comparar item a item, marque Separar o preço por item e informe o preço unitário de cada item; o valor soma sozinho e a tela mostra o Comparativo por item.',
        'Marque "Este é o orçamento que eu recomendo comprar" em um deles e clique em Enviar para aprovação.',
        'Se o administrador devolver, a requisição volta para Para cotar com o motivo no histórico.',
    ]],
    ['Aprovar uma compra (aprovador)', [
        'Quando o comprador envia, chega uma mensagem no WhatsApp com o resumo da compra. Toque no link; se pedir, entre com seu usuário e senha, e a requisição abre direto.',
        'Sem a mensagem: no menu Compras, abra Aprovação de Compras (administrador) ou Requisições de Compra, aba Aguardando aprovação, e clique na requisição.',
        'Compare os orçamentos e marque o que será comprado. O recomendado pelo comprador já vem marcado.',
        'Clique em Aprovar o orçamento marcado, Devolver ao comprador ou Reprovar.',
    ]],
    ['Escolher quem aprova as compras (administrador)', [
        'Confira se a pessoa tem telefone com WhatsApp no Cadastro de Usuários.',
        'No menu WhatsApp, abra Parâmetros do WhatsApp e, na aba Aprovação de Compras, ligue Avisar pelo WhatsApp e marque quem recebe a mensagem e aprova. Clique em Salvar.',
        'Quem é marcado passa a aprovar compras mesmo sem ser administrador.',
        'Na mesma seção, veja a prévia da mensagem e clique uma vez em Criar o modelo na Meta. A mensagem organizada em linhas (requisição, itens, quem pediu, prioridade, fornecedor recomendado, valor, número de orçamentos e link) usa o modelo aprovacao_compra, que a Meta precisa aprovar (de minutos a algumas horas). Até lá, ela chega em uma linha só, pelo modelo alerta_sistema, e o histórico da requisição avisa que foi no formato simples.',
    ]],
    ['Vincular a nota de entrada à requisição (comprador)', [
        'Lance a nota da compra no Yzidro como sempre (entrada de mercadoria).',
        'No menu Compras, abra Cotações, aba Aguardando nota, e clique na requisição.',
        'Em Entrada da mercadoria no Yzidro, confira a sugestão (fornecedor aprovado e diferença de valor) e clique em Vincular. Use Itens para ver o que a nota trouxe.',
        'Se a nota não aparecer, busque pelo número da NF, pelo código da entrada ou pelo fornecedor.',
    ]],
    ['Liberar uma tela para alguém', [
        'Em Grupos de Usuários, confira em qual grupo a pessoa está.',
        'Em Permissões por Grupo, marque a tela para esse grupo.',
        'Somente administradores podem alterar permissões.',
    ]],
];

// Manuais completos, com imagens, em página própria. [href, título, resumo, só admin]
const DOC_MANUAIS = [
    ['/documentacao/precificacao', 'Precificação 2027: fluxo completo', 'Do pedido do cliente ao preço de 2027 com CBS/IBS por fora e ICMS por dentro: passo a passo com as telas, fórmulas com exemplo, regras dos impostos, composição dos custos, de onde vêm os dados do Yzidro, cuidados e dúvidas comuns.', true],
];

const DOC_NUMEROS = [
    ['Como é calculado o OEE do BI de Eficiência?',
     'O índice é por pessoa e por produto (bag ou sacaria, pelo grupo do produto apontado): cada pessoa tem o seu OEE em cada atividade de cada produto, e a atividade só agrupa (o OEE dela é a média simples das pessoas que trabalharam nela). O OEE geral é a média das pessoas, cada uma com o seu OEE em todas as atividades com meta; quem teve menos de 1 hora produzindo no período não aparece nas listas nem entra na média. OEE = Disponibilidade × Desempenho × Qualidade. Disponibilidade = tempo produzindo ÷ (produzindo + setup + pausas com motivo). Desempenho = produzido ÷ (horas produzindo × meta diária por pessoa ÷ jornada), então meio dia de trabalho vale meia meta. Qualidade = peças sem defeito ÷ produzido. O defeito é lançado na Análise, mas o ERP guarda a atividade e a pessoa que o geraram, e é nelas que ele pesa; conta por peça, corrigida ou não, pela data do defeito. Numa pessoa que fez mais de uma atividade, cada peça vale o tempo da meta (jornada ÷ meta diária), para juntar bags e sacarias. 85% é a referência de classe mundial; acima de 100% indica meta abaixo do ritmo real.'],
    ['Por que uma atividade não entra no OEE?',
     'Porque ainda não tem meta. Clique em Metas no BI de Eficiência e informe quantas peças uma pessoa deve fazer num dia; bag e sacaria têm metas separadas, então a Análise de sacaria precisa da sua própria meta; a janela sugere o ritmo dos últimos 30 dias numa jornada inteira. Pausa sem motivo (intervalo ou fim de turno) não conta como parada, e cada trecho de tempo é cortado na meia-noite, para um apontamento esquecido aberto não virar horas. Quem teve menos de 1 hora produzindo no período não aparece na lista.'],
    ['O que conta como produzido?',
     'Só bags analisados. Desde novembro de 2026 a fábrica aponta várias etapas da mesma peça, como impressão, costuras e corte. Somar as etapas contaria o mesmo bag várias vezes, então produção, meta e média por hora usam só a Análise de bag (a mesma atividade também analisa sacaria, que não é bag). A produção de cada setor (costuras, impressão, cortes, Análise de sacaria) aparece por pessoa, na unidade de cada setor, na Produção por Funcionário e no BI Individual, mas não soma com os bags prontos.'],
    ['E a sacaria?',
     'A sacaria não entra nos bags prontos do BI, do Dashboard nem da Produção por Funcionário; nesta última ela aparece como setor próprio (Análise de sacaria), em sacarias. No Agendamento e no andamento da OP, ela segue pelo Corte apontado ou, sem Corte, pelo fechamento da OP no ERP, que costuma ser lançado de uma vez.'],
    ['Como é calculada a taxa de ganho dos Indicadores do CRM?',
     'Ganhos ÷ (ganhos + perdidos), contando os negócios encerrados no período. Negócio na etapa "Negócio ganho" sem data de encerramento continua aberto e vai para as pendências. Encerrado em outra etapa (por exemplo, Contato inicial) é "encerrado sem resultado" e fica fora da taxa. Sem nenhum encerrado no período, a taxa aparece como não disponível.'],
    ['Por que o orçado e o faturado dos Indicadores do CRM são diferentes dos cartões de vendas?',
     'Os indicadores seguem outra regra: orçado é status 29 (Orçamento) e faturado é status 14 (Faturado), os dois pela data de emissão e de todas as empresas, com devolução negativa. Os cartões do topo do Dashboard usam pedidos de venda fora de digitação e cancelados, e o finalizado pela data de saída. Orçado e faturado nunca são somados.'],
    ['Quando um negócio do CRM é considerado parado?',
     'Quando está aberto e a última interação (o último item lançado no negócio, ou a abertura se não houver nenhum) foi há 7 dias ou mais. As faixas são 7 a 14, 15 a 29, 30 a 59 e 60 dias ou mais.'],
    ['"Pedidos finalizados" é o mesmo que faturamento?',
     'Não. Pedidos finalizados usam o valor do pedido, sem IPI, na data em que ele saiu. Faturamento é o total das NF-e autorizadas. Os dois normalmente não batem.'],
    ['Por que o Relatório de Produção é diferente do BI?',
     'O Relatório de Produção soma bag e sacaria por máquina. O BI conta só bags analisados.'],
    ['Por que um pedido não aparece no calendário?',
     'O calendário mostra só pedidos com pelo menos um dia na agenda. Pedido do Planejamento de OPs sem dia marcado fica em "A agendar". Na tela cheia aparecem apenas os cards dos dias agendados.'],
    ['Por que o "Produzido no mês" do Agendamento é menor que o de outros relatórios?',
     'Ele soma só os pedidos planejados na agenda, com a produção do ERP. Os relatórios de produção somam tudo o que foi produzido. O realizado marcado à mão não entra nesse total.'],
    ['Por que uma OP agendada aparece sem produção?',
     'Em entrega parcial, a OP é encerrada e o restante vira uma nova OP. As leituras de bag costumam continuar na OP original, então a OP nova pode ficar sem produção no ERP. Nesse caso, marque o realizado no dia.'],
    ['Qual é a diferença entre Entrega e Entrega Esperada no Planejamento de OPs?',
     'Entrega vem da OP no ERP e não pode ser alterada aqui. Entrega Esperada é definida no Planejamento de OPs e é a data usada no calendário.'],
    ['O que é a Saída/Faturamento dos pedidos?',
     'É a data informada na venda atacado do ERP. Ela pode estar no futuro enquanto o pedido aguarda produção, então não significa que o pedido já saiu.'],
    ['O que muda no ERP quando uso o sistema?',
     'Nada. As consultas ao ERP Yzidro são somente leitura. Planejamento de OPs, agenda, etapas, datas e as requisições de compra ficam no sistema DOMBAG. Na compra, a nota continua sendo lançada no Yzidro e só o vínculo com a entrada fica aqui.'],
    ['Onde estão as telas que eram do menu Yzidro, Relatórios, Trello e Máquinas?',
     'O menu foi organizado pelo caminho do pedido: Planejamento, Produção, Conferência, Vendas, Saída e Estoque e Cadastros. Pedidos do ERP e Trello ficam em Vendas, Painel de OPs em Produção, Rastreabilidade e relatórios de produção e defeitos em Conferência, estoque e histórico de pedidos em Saída e Estoque, e Produtos e Máquinas em Cadastros; Parâmetros do WhatsApp, Modelos de Mensagem, Números do WhatsApp do CRM e Teste WhatsApp API no menu WhatsApp. As permissões não mudaram.'],
    ['O que o Assistente IA responde?',
     'Administradores consultam pedidos, faturamento e produção. Representantes consultam só os próprios pedidos. Os demais usuários tiram dúvidas sobre o uso do sistema, com base nesta documentação.'],
    ['O que conta no aviso de defeitos do Dashboard?',
     'Bags com defeito que ainda esperam correção, de qualquer data. Cada bag conta uma vez, mesmo com vários defeitos. Bag com defeito "sem correção" é descarte e fica fora. O aviso some quando todas as correções forem finalizadas no ERP. O link abre o Relatório de Defeitos desde o defeito pendente mais antigo, e a coluna Pendentes mostra o mesmo total.'],
    ['O lote mostrado na Rastreabilidade é sempre o físico?',
     'Nem sempre. O lote é gerado por OP no fechamento, não por bag. Em entrega parcial, o lote mostrado para um bag pode não ser o dele.'],
];

const DOC_TERMOS = [
    ['Negócio (CRM)', 'Prospecção cadastrada no CRM do Yzidro, com cliente ou contato, funil, etapa e responsável. Situação: aberto (sem data de encerramento), ganho, perdido ou encerrado sem resultado.'],
    ['Ciclo de venda', 'Dias entre a abertura e o encerramento de um negócio ganho. Os Indicadores do CRM mostram a média e a mediana.'],
    ['Carga de dados', 'Cópia dos dados do Yzidro ou de um CSV para as tabelas dos Indicadores do CRM. Cada carga é gravada inteira ou desfeita inteira; o histórico fica em CRM → Importação.'],
    ['Requisição de compra', 'Pedido interno de compra feito por qualquer usuário no menu Compras. Segue as etapas Requisição, Cotação, Aprovação, Nota no Yzidro e Entrada vinculada.'],
    ['Comprador', 'Quem tem a tela Cotações liberada no grupo (ou é administrador). Cadastra os orçamentos, envia para aprovação e vincula a nota de entrada.'],
    ['Aprovador', 'Quem decide a compra: administradores e os usuários marcados em WhatsApp → Parâmetros do WhatsApp, Aprovação de Compras. Os marcados recebem a mensagem no WhatsApp quando o comprador envia para aprovação.'],
    ['Entrada vinculada', 'A nota de entrada lançada no Yzidro (Compras → entrada de mercadoria) ligada à requisição. Uma requisição pode ter mais de uma nota.'],
    ['OEE', 'Eficiência global do equipamento: Disponibilidade × Desempenho × Qualidade. No BI de Eficiência é calculado por pessoa; a atividade e o total são médias das pessoas.'],
    ['Meta da atividade', 'Peças que uma pessoa deve fazer num dia na atividade, definida no botão Metas do BI de Eficiência. Dividida pela jornada vira o ritmo usado no Desempenho.'],
    ['Produção × meta', 'No BI de Eficiência: produzido ÷ (meta diária × dias em que a pessoa trabalhou na atividade). Ao contrário do Desempenho, que olha só o tempo produzindo, aqui pausas, setup e tempo sem apontamento também pesam.'],
    ['Jornada', 'Horas de um dia de trabalho (padrão 8:48, 44 horas semanais), usada para transformar a meta diária em ritmo. Muda na janela de metas do BI de Eficiência.'],
    ['OP', 'Ordem de produção. É a unidade de trabalho da fábrica e costuma estar ligada a um pedido.'],
    ['Apontamento', 'Registro no ERP de quem trabalhou em uma OP, com início, fim e quantidade.'],
    ['Apontamento aberto', 'Trabalho iniciado e ainda sem fim registrado, em qualquer etapa. É o que a TV marca como "Produzindo agora", no bag ou na sacaria.'],
    ['Setup', 'Status do apontamento enquanto a máquina é preparada, antes de produzir. Acontece em atividades como Impressão e Corte. Aparece em laranja no Tempo Real.'],
    ['Etapa de produção', 'Atividade apontada no ERP, como Impressão, Costura de alça, Costura de fundo, Corte ou Análise. Cada uma conta na sua unidade.'],
    ['Produzido', 'Bag analisado, a última etapa do bag. É o que entra na produção, na meta e na média por hora.'],
    ['Correção pendente', 'Bag com defeito apontado na Análise cuja correção ainda não foi finalizada no ERP. Aparece no aviso do Dashboard e na coluna Pendentes do Relatório de Defeitos.'],
    ['Outras etapas', 'O que a pessoa fez fora da Análise, como costuras, impressão ou sacaria. Aparece à parte e não conta como produzido.'],
    ['NSU', 'Número que identifica um bag individual e permite rastreá-lo.'],
    ['Ruptura', 'Dia em que o estoque projetado de um material fica abaixo de zero na Programação de Compras: as OPs vão precisar de mais material do que há, antes de a próxima compra chegar.'],
    ['Lote', 'Identificação do material consumido ou do produto gerado em uma OP.'],
    ['Agendado', 'Quantidade prevista para um dia no Agendamento de Produção.'],
    ['Produção do dia', 'Legenda dos cards do calendário. A cor preenche o card conforme o produzido alcança o previsto: vazio com borda tracejada é ainda não produzido, parte preenchida é parte produzida e cheio é tudo produzido. Borda vermelha indica dia passado abaixo do previsto.'],
    ['A agendar', 'Saldo do pedido sem dia marcado. Inclui o que faltou produzir em dias passados.'],
    ['Realizado', 'Quantidade marcada à mão como produzida no dia. No card, vale no lugar do número do ERP.'],
    ['Andamento', 'Quanto do pedido já foi produzido e quanto falta agendar, por exemplo "550 de 1.000 bags, 350 a agendar".'],
    ['Saída/Faturamento', 'Data da venda atacado no ERP, mostrada nos Pedidos de Venda.'],
    ['Em aberto no ERP', 'Quantidade de sacaria ainda esperada na OP, que não conta como produzida.'],
    ['Etapa', 'Fase do pedido no Planejamento de OPs, como no Kanban.'],
];

function docMenusDesativados(PDO $pdo): array
{
    try {
        $st = $pdo->prepare("SELECT PAR_VALOR FROM PARAMETROS WHERE PAR_CHAVE = 'sidebar_menus_desativados'");
        $st->execute();
        $valor = $st->fetchColumn();
        return $valor ? (json_decode((string) $valor, true) ?? []) : [];
    } catch (Throwable) {
        return [];
    }
}

// A Documentação em texto corrido, base das respostas do Assistente para quem não
// consulta dados. Sem as telas de administração, como a página mostra a esse usuário.
function docTextoParaIa(array $paginas, array $desativadas = []): string
{
    $partes = ['Caminho do pedido: ' . implode(' > ', array_map(
        static fn ($e) => "{$e[0]} ({$e[1]})",
        DOC_CAMINHO
    ))];

    foreach (docTelasPorArea($paginas, static fn (): bool => true, false, $desativadas) as $area) {
        $linhas = array_map(static fn ($t) => "- {$t['nome']}: {$t['texto']}", $area['telas']);
        $partes[] = "Telas de {$area['nome']}. {$area['texto']}\n" . implode("\n", $linhas);
    }
    foreach (DOC_GUIAS as [$titulo, $passos]) {
        $numerados = array_map(static fn ($n, $p) => ($n + 1) . ". {$p}", array_keys($passos), $passos);
        $partes[] = "Passo a passo: {$titulo}\n" . implode("\n", $numerados);
    }
    $partes[] = "Perguntas frequentes\n" . implode("\n", array_map(static fn ($p) => "- {$p[0]} {$p[1]}", DOC_NUMEROS));
    $partes[] = "Termos\n" . implode("\n", array_map(static fn ($t) => "- {$t[0]}: {$t[1]}", DOC_TERMOS));
    // Últimas atualizações, para responder "o que mudou no sistema?"
    $novidades = array_slice(novidadesTodas(static fn (): bool => true), 0, NOVIDADES_MAX_JANELA);
    if ($novidades) {
        $partes[] = "Novidades (atualizações recentes do sistema)\n" . implode("\n", array_map(
            static fn ($v) => "{$v['data']}" . ($v['titulo'] !== '' ? " - {$v['titulo']}" : '') . "\n"
                . implode("\n", array_map(static fn ($i) => "- {$i['rotulo']}: {$i['texto']}", $v['itens'])),
            $novidades
        ));
    }
    return implode("\n\n", $partes);
}

// Agrupa por área as telas descritas que existem no menu e o usuário pode ver.
// $pode(href) diz se a pessoa tem acesso; sem acesso a tela aparece sem link.
function docTelasPorArea(array $paginas, callable $pode, bool $admin, array $desativadas = []): array
{
    $porHref = array_column($paginas, null, 'href');
    $areas   = [];
    foreach (DOC_TELAS as $href => $doc) {
        $pagina = $porHref[$href] ?? null;
        $area   = $doc[0];
        $soAdmin = $area === 'admin' || !empty($pagina['admin_only']);
        if ($pagina === null || in_array($href, $desativadas, true) || ($soAdmin && !$admin)) {
            continue;
        }
        $areas[$area][] = [
            'href'   => $href,
            'nome'   => $pagina['label'],
            'texto'  => $doc[1],
            'acesso' => !empty($pagina['publico']) || $pode($doc[2] ?? $href),
        ];
    }

    $saida = [];
    foreach (DOC_AREAS as $id => [$nome, $texto]) {
        if (isset($areas[$id])) {
            $saida[$id] = ['nome' => $nome, 'texto' => $texto, 'telas' => $areas[$id]];
        }
    }
    return $saida;
}
