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
    '2026-12-03' => [
        'titulo' => 'Monitor dos access points',
        'itens'  => [
            ['novo', 'Administradores têm a tela Access Points, no novo menu Rede: status dos APs da fábrica pelo GWN.Cloud, clientes conectados, tráfego por dia, disponibilidade e histórico de quedas, com aviso no WhatsApp quando um AP cai e quando volta.', '/rede/access-points'],
            ['novo', 'Novo widget Access Points no Dashboard, com o status e os clientes de cada AP. Ligue em Widgets do Dashboard.', '/rede/access-points'],
            ['novo', 'Parâmetros do Sistema tem a aba WhatsApp: o administrador cola ali o token da WhatsApp Cloud API e os IDs do número e da conta, e testa a conexão, sem mexer em arquivo no servidor.', '/modules/parametros/parametros.php'],
            ['novo', 'Na Configuração da tela Access Points, o modelo de mensagem do aviso é escolhido numa lista com os modelos da conta do WhatsApp, e o botão Criar modelo de alerta cria o modelo na Meta. Com o modelo aprovado, o aviso de queda chega mesmo sem conversa recente.', '/rede/access-points'],
            ['correcao', 'No Relatório de Defeitos, a tabela Totais por O.P ganhou rolagem própria: todas as O.Ps aparecem, com o cabeçalho fixo no topo.', '/relatorios/defeitos'],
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
