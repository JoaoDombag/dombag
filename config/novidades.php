<?php
// ══════════════════════════════════════════════════════════════
//  DOMBAG — Novidades do sistema ("O que mudou")
//  A cada atualização que o usuário percebe, acrescente uma versão NO TOPO.
//  Na primeira tela que a pessoa abrir depois do deploy, aparece uma janela
//  com tudo o que mudou desde a última versão que ela viu (shared/novidades.php).
//  O histórico completo fica na Documentação, seção Novidades.
//
//  Chave da versão: data do deploy 'AAAA-MM-DD'. Dois deploys no mesmo dia:
//  'AAAA-MM-DD.2', '.3'... A ordem é a ordem de texto da chave.
//  Cada item: [tipo, texto, tela (href de config/pages.php) ou null, gif opcional].
//  O gif é o caminho a partir da raiz do site (ex.: '/public/img/novidades/x.gif')
//  e mostra a novidade funcionando. Se o arquivo não existir, o item sai sem imagem.
//  Tipos: 'novo', 'melhoria', 'correcao'. Item com tela só aparece para
//  quem tem acesso a ela; item sem tela aparece para todos.
// ══════════════════════════════════════════════════════════════

const NOVIDADES = [
    '2026-12-23.7' => [
        'titulo' => 'Anexos dos cartões do Trello voltaram a aparecer',
        'itens'  => [
            ['correcao', 'Em Pedidos no Trello, as imagens anexadas ao cartão (como a prova) apareciam quebradas, principalmente no celular. Agora a miniatura e a imagem ampliada abrem normalmente, e Abrir em nova aba também funciona.', '/trello'],
        ],
    ],
    '2026-12-23.5' => [
        'titulo' => 'Impressão da OP por produto e só com a prova do Trello',
        'itens'  => [
            ['melhoria', 'OP com mais de um produto agora é impressa um produto por vez: ao abrir a impressão, escolha o produto, e as folhas de materiais, corte, impressão e fechamento saem só dele.', '/pcp/painel-ops'],
            ['correcao', 'A folha de impressão da OP mostra só a prova contratual do cartão do Trello. A impressão do pedido de venda e outras imagens do cartão não aparecem mais; sem prova, a folha avisa que ela falta.', '/pcp/painel-ops'],
        ],
    ],
    '2026-12-23.4' => [
        'titulo' => 'Impressão da OP com corte, impressão e arte do Trello',
        'itens'  => [
            ['novo', 'No Painel de OPs, o ícone de impressora ao lado do número da OP (ou o botão Imprimir OP no detalhe) abre as folhas A4 da OP: pedido e materiais para separar, ficha de corte com desenho e medidas, plano de corte e costura do big bag, qualidade e fechamento. Tudo vem da composição e das etapas da OP no Yzidro, sem preço nem custo.', '/pcp/painel-ops'],
            ['novo', 'Produto com impressão traz a arte aprovada do cartão do pedido no Trello (o número do pedido no título do cartão), com as cores, Pantones, áreas e margens lidas da prova e a conferência com o tamanho do produto.', '/pcp/painel-ops'],
            ['novo', 'A impressão da OP avisa o que precisa de atenção antes de produzir: consumo de tecido acima da ficha nas OPs anteriores, material sem baixa, gramatura do nome diferente da composição e composição sem tinta.', '/pcp/painel-ops'],
        ],
    ],
    '2026-12-23.3' => [
        'titulo' => 'Painel de OPs acompanha o Planejamento de OPs',
        'itens'  => [
            ['melhoria', 'O Painel de OPs agora mostra, ao lado de cada OP do Yzidro, a etapa, a Entrega Esperada, o início e os dias agendados do Planejamento de OPs. As OPs do plano aparecem mesmo emitidas fora do período, e Atrasada passa a usar a Entrega Esperada.', '/pcp/painel-ops'],
            ['melhoria', 'No Painel de OPs, a coluna Entrega agora é a saída do pedido no Yzidro, como no Planejamento de OPs: a data real, se o pedido já foi faturado, ou a previsão de saída. Pedido faturado conta como Finalizada. As colunas Máquinas Ativas e Operadores Ativos saíram; quem está apontando continua no detalhe da OP.', '/pcp/painel-ops'],
            ['novo', 'Novo cartão Plano x Yzidro com as divergências: passou da Entrega Esperada, plano sem produção, finalizada no Yzidro mas aberta no plano e produzindo fora do plano. Clique em uma para ver só essas OPs, ou use o novo filtro Planejamento.', '/pcp/painel-ops'],
            ['melhoria', 'Os cartões do topo do Painel de OPs agora são clicáveis: Pendentes, Em Produção e Atrasadas filtram a lista por esse status, e clicar de novo tira o filtro. Total no período volta a mostrar todas.', '/pcp/painel-ops'],
            ['novo', 'OP produzindo fora do plano agora tem o botão + Planejar no Painel de OPs: ele adiciona a OP ao Planejamento de OPs com a entrega esperada e o início já preenchidos pelo Yzidro (saída do pedido e primeiro apontamento), e você pode ajustar antes de confirmar.', '/pcp/painel-ops'],
        ],
    ],
    '2026-12-23.2' => [
        'titulo' => 'Reunião de Planejamento agora se chama Planejamento de OPs',
        'itens'  => [
            ['melhoria', 'A tela Reunião de Planejamento mudou de nome para Planejamento de OPs, no menu Planejamento e nos links das outras telas. O endereço e o funcionamento continuam os mesmos.', '/pcp/reuniao'],
        ],
    ],
    '2026-12-23' => [
        'titulo' => 'Entrega do pedido na Reunião de Planejamento',
        'itens'  => [
            ['melhoria', 'Na Reunião de Planejamento e em "Adicionar Pedido à Programação", a coluna Entrega agora mostra a saída do pedido no Yzidro: a data real, se o pedido já foi faturado, ou a previsão de saída. Antes ela ficava vazia. Passe o mouse no título da coluna para ver a regra.', '/pcp/reuniao'],
            ['correcao', 'Agendar um pedido no Agendamento de Produção não dá mais o erro "Unknown column \'DATA_PREVIA_PRODUCAO\'".', '/pcp/agendamento'],
        ],
    ],
    '2026-12-22.5' => [
        'titulo' => 'Tamanho dos blocos do Dashboard',
        'itens'  => [
            ['correcao', 'Em Editar painel, trocar o tamanho de um bloco agora muda a largura na hora, em qualquer posição da linha, e o gráfico acompanha. Cada bloco ocupa só o tamanho escolhido; o espaço que sobrar no fim da linha fica vazio.', '/dashboard'],
        ],
    ],
    '2026-12-22.4' => [
        'titulo' => 'BI da Produção refeito',
        'itens'  => [
            ['novo', 'O BI da Produção foi refeito. No topo: bags hoje x meta do dia, ritmo da última hora, bags no mês com a projeção de fechamento, sacarias, quem está produzindo agora e defeitos de hoje. No meio: bags analisados hora a hora (comparados com o último dia com produção) e o que cada etapa fez hoje, com as paradas. Embaixo: OPs em produção, produção por pessoa e bags por dia. O visual é o mesmo do Dashboard e segue o modo claro ou escuro.', '/pcp/bi'],
            ['novo', 'Cartão Meta do mês no BI da Produção: quantos bags por dia útil faltam para bater a meta, quanto falta no total e a média do mês até agora. Clique nele para ver ou mudar as metas.', '/pcp/bi'],
            ['correcao', 'O BI da Produção passa a contar como bag só o bag analisado. Antes, a sacaria que passa pela Análise entrava junto e inflava os bags do mês. Confira a meta do mês em Metas: ela pode ter sido definida sobre a conta antiga.', '/pcp/bi'],
            ['novo', 'Tudo no BI é clicável no computador: cada número, linha e barra abre a tela de origem já filtrada. Em Personalizar, escolha os blocos (fica salvo no navegador, então a TV pode mostrar outros). Abra com ?tv=1 para já entrar em tela cheia.', '/pcp/bi'],
        ],
    ],
    '2026-12-22.3' => [
        'titulo' => 'Dashboard novo: modular e todo clicável',
        'itens'  => [
            ['novo', 'O Dashboard foi refeito. Agora reúne o que importa de todo o sistema: produção (bags e sacarias, quem está produzindo, O.Ps em andamento), planejamento (agenda dos próximos 7 dias e entregas previstas ou atrasadas), saída, vendas (vendido no mês, carteira, orçamentos, 12 meses e maiores clientes), compras (materiais em risco) e, para administradores, saldo em banco, fluxo de caixa de 30 dias, extrato sem baixa e WhatsApp sem resposta. Cada pessoa vê só o que o seu acesso permite.', '/dashboard'],
            ['novo', 'Tudo é clicável: o número do KPI, cada linha das listas, as pílulas de resumo e as barras dos gráficos abrem a tela de origem já filtrada (por exemplo, clicar numa barra do gráfico Produção x Saída abre aquele dia). Ao passar o mouse, uma etiqueta mostra para onde o clique leva, como "Ir para Relatório de Produção".', '/dashboard'],
            ['novo', 'Monte o seu painel: em Editar painel, arraste os blocos (ou use ◀ ▶), escolha o tamanho de cada um e remova o que não usa; depois clique em Salvar painel. Em + Adicionar widgets (ou Parâmetros → Widgets do Dashboard) ligue os widgets novos, separados por área.', '/dashboard'],
            ['melhoria', 'O painel abre na hora e cada bloco aparece quando fica pronto; os números se atualizam sozinhos de tempos em tempos e cada bloco tem o botão de atualizar (passe o mouse no canto).', '/dashboard'],
        ],
    ],
    '2026-12-22.2' => [
        'titulo' => 'Rastreabilidade: busca por fornecedor e peso dos lotes',
        'itens'  => [
            ['novo', 'Na Rastreabilidade, escolha Fornecedor no campo de busca e digite parte do nome, o nome fantasia ou o CNPJ: aparecem os lotes desse fornecedor (os 200 mais recentes), com material, data de fabricação e quantas O.Ps usaram cada um. Clique no lote para ver as O.Ps, os pedidos, os clientes e os bags que usaram aquele material.', '/pcp/rastreabilidade'],
            ['novo', 'A Rastreabilidade mostra o peso dos lotes: o peso que entrou na nota de compra (para fio comprado em metro, o peso em kg informado na entrada) e o saldo atual do lote. Aparece na lista de lotes, na ficha do lote e nos materiais consumidos pela O.P e pelo bag. Na busca por fornecedor, o topo da lista soma os kg recebidos e os que ainda estão em estoque.', '/pcp/rastreabilidade'],
        ],
    ],
    '2026-12-22' => [
        'titulo' => 'Precificação 2027: manual completo na Documentação',
        'itens'  => [
            ['novo', 'A Documentação ganhou o manual completo da Precificação 2027, só para administradores: o fluxo do pedido ao preço, o passo a passo com as telas de verdade, as fórmulas com exemplo, as regras dos impostos, a composição dos custos, de onde vêm os dados do Yzidro, cuidados e dúvidas comuns. Abra em Documentação → Manuais completos.', '/financeiro/precificacao'],
        ],
    ],
    '2026-12-21.3' => [
        'titulo' => 'Precificação 2027: ficha técnica do produto',
        'itens'  => [
            ['novo', 'Na Precificação 2027, o desenho do produto ganhou o modo Técnico: vista frontal cotada em cm, com largura, altura, válvulas, saia e alças, e cada peça numerada e explicada (tecido e gramatura do corpo, fundo e tampa, válvulas, flap, alças, cadarço, passador de lacre, porta-documento, liner e impressão). O botão Ilustração volta para o desenho colorido.', '/financeiro/precificacao'],
            ['novo', 'Nova aba Ficha técnica na Precificação 2027: uma folha para imprimir ou salvar em PDF com vista frontal e superior cotadas, tabelas de dimensões, tecidos, fechamento, alças, desempenho (capacidade, fator de segurança e carga de ruptura), liner, impressão e consumo de material por unidade. O bloco Especificação técnica, no cartão Produto, recebe as medidas que a ficha do cliente pede; o que ficar em branco sai estimado, marcado com *.', '/financeiro/precificacao'],
            ['melhoria', 'Com liner, o desenho do bag mostra o plástico saindo pela boca, pela saia ou pelas válvulas.', '/financeiro/precificacao'],
            ['melhoria', 'Ao sair da Precificação 2027 e voltar, a tela abre na mesma aba, na mesma altura da página e com o orçamento como você deixou, mesmo que tenha saído logo depois de mudar um campo.', '/financeiro/precificacao'],
        ],
    ],
    '2026-12-21.2' => [
        'titulo' => 'Precificação 2027: nome do produto e KPIs no topo',
        'itens'  => [
            ['novo', 'Na Precificação 2027, o novo campo Nome do produto monta o produto conforme você escreve: "Big bag CDB6 90x90x150 laminado bege, 4 alças azuis de 1 m 1,5 t, liner, impressão 1 cor azul" preenche o tipo, as medidas, o tecido e a cor, tampa, saia, válvulas, as alças, o cadarço, o liner e a impressão, e o desenho acompanha. Esse nome vai no texto para o cliente.', '/financeiro/precificacao'],
            ['melhoria', 'O topo da Precificação 2027 virou cartões de KPI (preço final, valor do pedido, sem impostos, impostos e lucro) e a tela usa a largura toda: em telas largas, o formulário, o desenho e o resultado ficam lado a lado, com o desenho sempre à vista.', '/financeiro/precificacao'],
        ],
    ],
    '2026-12-21' => [
        'titulo' => 'Precificação 2027: desenho do produto',
        'itens'  => [
            ['novo', 'Na Precificação 2027, ao montar o big bag ou a sacaria, aparece o desenho do produto, que muda a cada campo: as medidas mudam a proporção, a cor do tecido e a nova Cor da alça pintam o desenho, os metros de alça aumentam ou diminuem os laços, e tampa, saia, válvulas, cadarço, travas e liner aparecem quando escolhidos. Com impressão, a logo da Dom Bag vai na frente, na cor citada (ex.: "1 cor azul"). Enquanto você rola o formulário, uma cópia pequena fica no canto da tela.', '/financeiro/precificacao'],
            ['melhoria', 'A Precificação 2027 ficou mais limpa no topo: sem a barra com o nome da tela e sem o título, só o preço final, o valor do pedido, o valor sem impostos e o lucro.', '/financeiro/precificacao'],
        ],
    ],
    '2026-12-18.2' => [
        'titulo' => 'Precificação 2027 de sacaria e big bag',
        'itens'  => [
            ['novo', 'Nova tela Precificação 2027, no menu Financeiro, só para administradores. Você monta a sacaria ou o big bag, informa a compra, a venda (normal ou SUFRAMA), o IPI, a comissão, o frete e a margem, e sai o preço de 2027 com a CBS e o IBS por fora e o ICMS por dentro. A tela mostra a memória da nota, o crédito × débito, a simulação de IPI, o preço mínimo para o preço que o cliente propõe e o texto pronto para explicar os impostos ao cliente. É a mesma calculadora do site da Alessa, agora com os custos lidos direto do Yzidro (estoque e últimas notas de entrada da DON CASCO), o consumo real das OPs e o último orçamento salvo no seu usuário. No big bag, a ficha técnica do cliente em PDF ou foto preenche as medidas com a IA do sistema.', '/financeiro/precificacao'],
        ],
    ],
    '2026-12-18' => [
        'titulo' => 'Reunião de Planejamento: remover pedido e linha na cor da etapa',
        'itens'  => [
            ['melhoria', 'Na Reunião de Planejamento, o novo botão "Remover do planejamento" tira da programação um pedido adicionado por engano. Os dias dele no Agendamento de Produção também saem, e o pedido volta para a lista de pedidos que podem ser adicionados. Nada muda no ERP. Para pedido que terminou de produzir, continue usando "Marcar como Finalizado".', '/pcp/reuniao'],
            ['melhoria', 'Na Reunião de Planejamento, a linha inteira de cada pedido fica com o fundo na cor da etapa de produção, para ver a etapa de longe. A faixa verde (Big Bag) e roxa (Sacaria) continua na ponta esquerda da linha.', '/pcp/reuniao'],
        ],
    ],
    '2026-12-17.3' => [
        'titulo' => 'Dashboard de Vendas e WhatsApp do vendedor',
        'itens'  => [
            ['novo', 'Novo Dashboard de Vendas, no menu Vendas: valor vendido, pedidos, ticket médio e clientes do período comparados com o período anterior, pedidos finalizados, carteira em aberto, orçamentos, gráfico dos últimos 12 meses, Bag x Sacaria, vendas por representante e maiores clientes. Representante vê só os próprios pedidos.', '/dashboard-vendas'],
            ['melhoria', 'O vendedor passa a ver o WhatsApp só no Dashboard de Vendas, na nova seção WhatsApp: conecta o próprio número ali, vê as conversas por dia, os 15 últimos contatos e busca o último contato com um número, nome ou cliente. Ele vê só números e datas; as conversas completas e as telas do CRM (Conversas, Clientes sem contato e Funil) ficam só com o administrador.', '/dashboard-vendas'],
        ],
    ],
    '2026-12-17.2' => [
        'titulo' => 'CRM de Vendas e novo menu WhatsApp',
        'itens'  => [
            ['novo', 'Novo CRM no menu Vendas. O vendedor conecta o próprio WhatsApp Business ali mesmo, na tela do CRM, pelo QR Code oficial da Meta, e continua usando o app no celular; o sistema recebe uma cópia. Abas: Meus contatos (com o cliente do ERP ligado pelo telefone), Conversas (só leitura), Clientes sem contato (quem comprou e está sem conversa há 15 a 90 dias) e Funil de oportunidades.', '/crm'],
            ['novo', 'Novo menu WhatsApp, com tudo o que é ligado ao WhatsApp da empresa: Parâmetros do WhatsApp (abas Conexão, Alertas automáticos e CRM de Vendas), Modelos de Mensagem, Números do WhatsApp do CRM e Teste WhatsApp API (saiu de Administrador).', '/whatsapp/parametros'],
            ['novo', 'Toda a configuração do WhatsApp fica em Parâmetros do WhatsApp, nada em arquivo no servidor: o token da WhatsApp Cloud API (guardado criptografado), os IDs do número e da conta, o registro de um número novo na Meta (com PIN) e o botão Testar conexão.', '/whatsapp/parametros'],
            ['novo', 'Alertar Apontamento em Aberto, na aba Alertas automáticos: avisa pelo WhatsApp os usuários escolhidos quando um apontamento fica aberto há mais horas que o limite, na frequência definida. O botão Ver mensagem de agora mostra o que seria enviado, sem enviar.', '/whatsapp/parametros'],
            ['novo', 'Novo cadastro de Modelos de Mensagem do WhatsApp: cria, edita, testa e exclui os modelos da conta do WhatsApp Business, com prévia de como a mensagem chega e o status da aprovação da Meta.', '/whatsapp/modelos'],
            ['novo', 'O Cadastro de Usuários ganhou o campo Telefone (celular com WhatsApp), usado para receber os alertas. O grupo Representante já vem pronto em Grupos de Usuários; quem fica nele escolhe o seu representante no Yzidro e, no CRM, vê só os clientes dele.', '/usuarios'],
            ['correcao', 'Nos campos de token e chave secreta de Parâmetros do Sistema e de Parâmetros do WhatsApp, o navegador não oferece mais as senhas de login salvas (evita gravar a senha de alguém como token). O botão Testar conexão aparece só na aba Conexão.', '/whatsapp/parametros'],
        ],
    ],
    '2026-12-17' => [
        'titulo' => 'Defeitos por lote, Posição de Estoque e Rentabilidade só por pedido',
        'itens'  => [
            ['correcao', 'No detalhe da O.P do Relatório de Defeitos, o lote sem NSU agora conta a quantidade apontada (um lote de 9 conta 9 peças, e não 1), e os totais por etapa e por situação batem com a tabela.', '/relatorios/defeitos'],
            ['melhoria', 'A Posição de Estoque (tela e PDF) não mostra mais o card Total Venda, que multiplicava o saldo pelo preço de venda do cadastro e dava um valor sem sentido para matéria-prima. O valor do estoque fica no Total Custo.', '/relatorios/posicao-estoque'],
            ['melhoria', 'A Rentabilidade Mensal ficou só com a lista Pedidos do mês: saíram os cards e o resultado do mês, a conferência com as NF-e e as abas por representante, tipo de produto e cliente.', '/financeiro/rentabilidade'],
        ],
    ],
    '2026-12-15' => [
        'titulo' => 'Programação de Compras',
        'itens'  => [
            ['novo', 'Nova Programação de Compras, em Saída e Estoque: o estoque de cada matéria-prima dia a dia, com o consumo 3 dias antes da saída prevista dos pedidos e a entrega das compras. Mostra o dia da ruptura, a maior falta, a ação recomendada (comprar, antecipar, cobrar o fornecedor ou validar o consumo) e um gráfico por material.', '/relatorios/programacao-compras'],
        ],
    ],
    '2026-12-14' => [
        'titulo' => 'Novo menu Financeiro',
        'itens'  => [
            ['novo', 'Nova Rentabilidade Mensal, no menu Financeiro: o resultado de cada pedido finalizado no mês, com CMV, comissão, frete, imposto gerencial e custo fixo rateado, a margem líquida contra o alvo de 8% e o preço-alvo. Separa os pedidos com fonte incompleta e confere o Histórico com as NF-e.', '/financeiro/rentabilidade'],
            ['novo', 'Nova Projeção Fiscal, no menu Financeiro: ICMS, IPI, PIS e COFINS do mês nos dias 10, 20 e no fechamento, com o que já saiu nas notas e a estimativa do que falta faturar e comprar. O saldo credor do mês anterior é informado na tela, a partir do fechamento da contabilidade.', '/financeiro/projecao-fiscal'],
            ['novo', 'Nova Conciliação Bancária, no menu Financeiro: para cada banco, o saldo do dia conferido entre o extrato e o Yzidro e a lista do que falta, separando o que só falta conciliar, o que está só no banco (com sugestão do título para dar baixa) e o que está só no Yzidro.', '/financeiro/conciliacao-bancaria'],
            ['novo', 'Novo Fluxo de Caixa, no menu Financeiro: o saldo dos bancos projetado dia a dia com o que entra e o que sai, separando o que já está agendado no banco, o provisionado e os pedidos de compra. Mostra o menor saldo e os dias críticos abaixo do saldo mínimo que você define.', '/financeiro/fluxo-caixa'],
            ['novo', 'Novo menu Financeiro com a Conferência de Pagamentos: saldo dos bancos com a conta sugerida para cada pagamento, vencimentos dos próximos sete dias, pagamentos feitos no banco ainda sem baixa no Yzidro, possíveis duplicidades e boletos com valor diferente da parcela.', '/financeiro/conferencia-pagamentos'],
        ],
    ],
    '2026-12-11' => [
        'titulo' => 'Produção por Funcionário com todos os setores, defeitos por etapa e ajustes de tela',
        'itens'  => [
            ['melhoria', 'Produção por Funcionário mostra a produção completa: cada pessoa em todos os setores que apontam (impressão, cortes, costuras, Análise de bag e de sacaria), cada um na sua unidade e com a média por hora, e o total de cada setor no período.', '/pcp/painel-funcionarios'],
            ['melhoria', 'Clicando numa pessoa, abre o detalhe com as OPs que ela produziu (cliente, produto, quantidade, horas e dias) e o dia a dia por setor e OP. Na Visão Simples os cartões também abrem o detalhe.', '/pcp/painel-funcionarios'],
            ['correcao', 'Produção por Funcionário (e o PDF) contava a sacaria passada na Análise como bag analisado. Agora só bag entra em Bags prontos e na média por hora; a sacaria aparece como setor próprio, a Análise de sacaria.', '/pcp/painel-funcionarios'],
            ['correcao', 'Produção por Funcionário: apontamento esquecido aberto não soma mais a noite como hora produtiva, o tempo pausado conta só pausas com motivo e apontamentos cancelados ficam de fora.', '/pcp/painel-funcionarios'],
            ['correcao', 'O BI da Produção volta a caber inteiro na tela do computador, sem barra de rolagem, em qualquer tamanho de janela.', '/pcp/bi'],
            ['melhoria', 'No Relatório de Defeitos, as tabelas Totais por O.P e Apontamentos por tipo ocupam a tela até embaixo e rolam por dentro, com o cabeçalho sempre visível.', '/relatorios/defeitos'],
            ['melhoria', 'No detalhe da O.P do Relatório de Defeitos, as peças ficam agrupadas pela etapa que gerou o defeito (Costura alça, Corte, Análise...), cada etapa abre e fecha com um clique (ou Expandir todas), e cada defeito mostra a etapa em que foi gerado e em que foi apontado. O PDF da O.P ganhou a coluna Etapa que gerou.', '/relatorios/defeitos'],
        ],
    ],
    '2026-12-10' => [
        'titulo' => 'Nova identidade visual e modo claro',
        'itens'  => [
            ['melhoria', 'O sistema ganhou a identidade visual da Dom Bag: logo oficial na barra lateral e no login, cores Azul Escuro, Azul Claro e ciano da marca e a fonte Encode Sans em todas as telas.', null],
            ['novo', 'Botão Modo claro na barra lateral (no celular, no fim do menu do topo): cada pessoa escolhe entre claro e escuro, e a escolha fica guardada no navegador.', null],
            ['melhoria', 'A identidade visual chegou a todas as telas: BIs, TV da fábrica, Trello, gráficos (que acompanham o modo claro e escuro), gavetas laterais, chat do Assistente e página de manutenção.', null],
            ['melhoria', 'PDFs e impressões (Produção diária, Funcionários, Defeitos, Estoque, Histórico de Faturamento e relatórios do Assistente) saem com o logo Dom Bag ISO 9001:2015, a fonte Encode Sans e as cores da marca.', null],
            ['novo', 'Novo ícone Marca para o aplicativo instalado, em Parâmetros do Sistema, aba Aplicativo: o símbolo Dom Bag sobre o Azul Escuro.', '/modules/parametros/parametros.php'],
        ],
    ],
    '2026-12-08' => [
        'titulo' => 'Produção × meta no BI de Eficiência',
        'itens'  => [
            ['melhoria', 'No BI de Eficiência, a coluna Produção × meta mostra quanto cada pessoa produziu contra a meta do período (meta diária × dias trabalhados na atividade), com barra e porcentagem, na tabela por atividade e no ranking de pessoas.', '/pcp/bi-eficiencia'],
        ],
    ],
    '2026-12-04.3' => [
        'titulo' => 'Lote do bag produzido',
        'itens'  => [
            ['melhoria', 'Na Rastreabilidade, o lote de um bag produzido aparece como produto produzido: O.P, pedido, cliente, quantidade, data e quem fechou, quem produziu os bags e os materiais consumidos. Antes aparecia como se fosse um tecido, sem informação.', '/pcp/rastreabilidade'],
        ],
    ],
    '2026-12-04.2' => [
        'titulo' => 'Rastreabilidade por pedido',
        'itens'  => [
            ['correcao', 'Na Rastreabilidade, a busca por pedido encontra a O.P pelo vínculo do pedido no Yzidro, e não só pelo campo de referência da O.P, que às vezes vem errado (o pedido 4154 não era encontrado). Aceita o número com zeros na frente.', '/pcp/rastreabilidade'],
        ],
    ],
    '2026-12-04' => [
        'titulo' => 'BI de Eficiência',
        'itens'  => [
            ['novo', 'Novo BI de Eficiência, no menu Produção, com o OEE calculado por pessoa: disponibilidade, desempenho contra a meta diária e qualidade de cada pessoa em cada atividade. A atividade agrupa as pessoas e mostra a média delas; tem também o ranking de pessoas e as pausas por motivo.', '/pcp/bi-eficiencia'],
            ['novo', 'No BI de Eficiência, o botão Metas define a meta diária por pessoa de cada atividade e a jornada do dia, com a sugestão do ritmo dos últimos 30 dias.', '/pcp/bi-eficiencia'],
            ['melhoria', 'No BI Individual, bag e sacaria viram slides separados pelo produto apontado: a Análise de sacaria não se mistura mais com a de bag.', '/pcp/bi-individual'],
            ['melhoria', 'O aviso de defeitos aguardando correção, no topo do Dashboard, ignora os defeitos de pedidos que já foram expedidos.', '/dashboard'],
            ['melhoria', 'O BI de Eficiência separa bag e sacaria pelo produto apontado, não pela atividade: a Análise de sacaria não se mistura com a de bag. Cada atividade tem uma meta para bag e outra para sacaria, e quem fez os dois aparece uma vez em cada produto.', '/pcp/bi-eficiencia'],
            ['melhoria', 'No BI Individual, a caixa Atividades, no topo, escolhe quais atividades passam nos slides e substitui os botões Bag, Sacaria e Os dois (use "só bag" ou "só sacaria"). A escolha fica salva e vale também no BI de Eficiência.', '/pcp/bi-individual'],
        ],
    ],
    '2026-12-01.3' => [
        'titulo' => 'Teste da WhatsApp Cloud API',
        'itens'  => [
            ['novo', 'Administradores têm a tela Teste WhatsApp API, no menu Administrador: envia o modelo hello_world ou texto livre e cria ou lista modelos de mensagem, mostrando a resposta da Meta.', '/whatsapp-teste'],
        ],
    ],
    '2026-12-01.2' => [
        'titulo' => 'Aviso e filtro de defeitos',
        'itens'  => [
            ['novo', 'O aviso de defeitos vem desligado. Para ligar, abra Parâmetros do Sistema, aba Avisos, ou Widgets do Dashboard. O administrador pode deixar o aviso sempre ligado ou desligado para cada usuário.', '/modules/parametros/parametros.php', '/public/img/novidades/parametros-ligar-aviso.gif'],
            ['melhoria', 'No Relatório de Defeitos, ao abrir uma O.P, filtre as peças por situação: pendentes, corrigidas ou descartadas. O PDF da O.P sai com o mesmo filtro.', '/relatorios/defeitos', '/public/img/novidades/defeitos-filtro-situacao.gif'],
            ['novo', 'O Dashboard pode mostrar um aviso no topo quando há bags com defeito aguardando correção, com as O.Ps e um link para o Relatório de Defeitos.', '/relatorios/defeitos', '/public/img/novidades/dashboard-aviso-defeitos.gif'],
        ],
    ],
    '2026-12-01' => [
        'titulo' => 'Política de Privacidade e Termos de Serviço',
        'itens'  => [
            ['novo', 'A tela de login tem links para a Política de Privacidade e os Termos de Serviço, que abrem sem login.', null],
        ],
    ],
    '2026-11-27' => [
        'titulo' => 'Aplicativo instalável e sistema no celular',
        'itens'  => [
            ['novo', 'Em Parâmetros você escolhe o ícone do aplicativo e instala o sistema no computador ou no celular.', '/modules/parametros/parametros.php'],
            ['melhoria', 'Durante uma atualização do sistema aparece um aviso de que ele volta em instantes, no lugar da tela de erro. A página tenta de novo sozinha.', null],
            ['melhoria', 'Sistema mais fácil de usar no celular: tabelas largas viram cartões, filtros e indicadores em duas colunas, letras e botões maiores, e o botão do Assistente sai da frente enquanto você rola a tela.', null],
            ['novo', 'No rodapé do login e do menu aparece a data da última atualização do sistema.', null],
            ['novo', 'Esta janela: depois de cada atualização, ela mostra o que mudou na primeira vez que você entra. O histórico fica na Documentação.', '/documentacao'],
        ],
    ],
];

const NOVIDADES_TIPOS = [
    'novo'     => 'Novo',
    'melhoria' => 'Melhoria',
    'correcao' => 'Correção',
];

// Quantas versões a janela mostra de uma vez (quem ficou muito tempo sem entrar
// vê as mais recentes; o resto está na Documentação).
const NOVIDADES_MAX_JANELA = 5;

if (!function_exists('novidadesUltima')) {
    function novidadesUltima(): string
    {
        $versoes = array_keys(NOVIDADES);
        rsort($versoes, SORT_STRING);
        return (string) ($versoes[0] ?? '');
    }

    // '2026-11-24.2' → '24/11/2026'
    function novidadesData(string $versao): string
    {
        $d = DateTime::createFromFormat('!Y-m-d', substr($versao, 0, 10));
        return $d ? $d->format('d/m/Y') : $versao;
    }

    // Todas as versões, mais nova primeiro, só com os itens que a pessoa pode ver.
    // $pode(href) diz se ela tem acesso à tela. Versão sem item visível sai da lista.
    function novidadesTodas(callable $pode): array
    {
        $versoes = NOVIDADES;
        krsort($versoes, SORT_STRING);
        $saida = [];
        foreach ($versoes as $versao => $v) {
            $itens = [];
            foreach ($v['itens'] as $item) {
                [$tipo, $texto, $href] = $item;
                if ($href !== null && !$pode($href)) {
                    continue;
                }
                $midia = $item[3] ?? null;
                $itens[] = [
                    'tipo'  => $tipo,
                    'rotulo'=> NOVIDADES_TIPOS[$tipo] ?? $tipo,
                    'texto' => $texto,
                    'href'  => $href,
                    'midia' => is_string($midia) && is_file(dirname(__DIR__) . $midia) ? $midia : null,
                ];
            }
            if ($itens) {
                $saida[] = [
                    'versao' => (string) $versao,
                    'data'   => novidadesData((string) $versao),
                    'titulo' => $v['titulo'] ?? '',
                    'itens'  => $itens,
                ];
            }
        }
        return $saida;
    }

    // O que a janela mostra para quem viu por último a versão $vista.
    // Nunca viu nenhuma (usuário novo ou primeira vez da janela): só a mais recente.
    function novidadesPendentes(?string $vista, callable $pode): array
    {
        $todas = novidadesTodas($pode);
        if ($vista === null || $vista === '') {
            return array_slice($todas, 0, 1);
        }
        $novas = array_filter($todas, static fn ($v) => strcmp($v['versao'], $vista) > 0);
        return array_slice(array_values($novas), 0, NOVIDADES_MAX_JANELA);
    }
}
