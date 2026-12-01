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
