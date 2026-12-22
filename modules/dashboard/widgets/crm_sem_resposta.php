<?php
// Conversas de WhatsApp cuja última mensagem veio do cliente e ainda não teve resposta.
return [
    'label'     => 'WhatsApp sem resposta',
    'desc'      => 'Contatos dos vendedores cuja última mensagem, nos últimos 7 dias, veio do cliente e ainda não foi respondida. Clique para abrir a conversa no CRM.',
    'secao'     => 'CRM',
    'icon'      => '<path d="M21 11.5a8.38 8.38 0 0 1-.9 3.8 8.5 8.5 0 0 1-7.6 4.7 8.38 8.38 0 0 1-3.8-.9L3 21l1.9-5.7a8.38 8.38 0 0 1-.9-3.8 8.5 8.5 0 0 1 4.7-7.6 8.38 8.38 0 0 1 3.8-.9h.5a8.48 8.48 0 0 1 8 8v.5z"/>',
    'pagina'    => '/crm',
    'tamanho'   => 'p',
    'tamanhos'  => ['p', 'm', 'g'],
    'padrao'    => true,
    'ordem'     => 500,
    'erp'       => false,
    'atualizar' => 300,
    'render'    => static function (array $c): string {
        $r = dashCrmSemResposta(7, 8);
        $h = '';
        foreach ($r['lista'] as $t) {
            $nome = $t['WCT_NOME'] ?: ($t['WCT_PERFIL'] ?: ($t['WCT_CLI_NOME'] ?: '(sem nome)'));
            $min = max(0, (int) round((time() - strtotime((string) $t['WCT_ULT_ENTRADA'])) / 60));
            $ha = $min < 60 ? $min . ' min' : ($min < 1440 ? intdiv($min, 60) . 'h' : intdiv($min, 1440) . 'd');
            $h .= dwLinha([
                'href'   => '/crm/conversas?' . http_build_query(['usu' => $t['USU_CODIGO'], 'wct' => $t['WCT_CODIGO']]),
                'titulo' => $nome,
                'sub'    => dwE(trim((string) $t['USU_NOME']) . ($t['WCT_CLI_NOME'] && $t['WCT_CLI_NOME'] !== $nome ? ' · ' . $t['WCT_CLI_NOME'] : '')),
                'valor'  => 'há ' . $ha,
                'valor_sub' => 'esperando',
            ]);
        }
        return dwPainel('WhatsApp sem resposta <span class="dw-cont' . ($r['total'] ? ' alerta' : '') . '">' . $r['total'] . '</span>',
            $h ?: dwVazio('Nenhum cliente esperando resposta nos últimos 7 dias.'),
            '/crm/conversas', 'Conversas');
    },
];
