# Widgets do Dashboard

Cada arquivo `<chave>.php` desta pasta é um widget. O Dashboard, a tela
`/dashboard/widgets` e as permissões encontram o arquivo sozinhos: para criar
um widget novo, basta criar o arquivo. A chave é o nome do arquivo
(minúsculas, números e `_`).

O arquivo devolve um array:

| Campo       | Obrigatório | O que é |
|-------------|-------------|---------|
| `label`     | sim | Nome na tela Widgets e no modo de edição |
| `render`    | sim | `static function (array $c): string`, que devolve o HTML |
| `desc`      | não | Descrição na tela Widgets |
| `secao`     | não | Seção da tela Widgets (ver `DASH_SECOES`) |
| `icon`      | não | Conteúdo interno de um SVG 24×24 |
| `pagina`    | não | Tela de onde vêm os dados. Quem não abre essa tela não vê o widget. `null` = todos |
| `admin`     | não | `true` = só administrador |
| `tamanho`   | não | Tamanho padrão: `kpi`, `p`, `m`, `g` ou `total` (3, 4, 6, 8 e 12 colunas de 12) |
| `tamanhos`  | não | Tamanhos que o usuário pode escolher |
| `padrao`    | não | `true` = entra no painel de quem nunca personalizou |
| `ordem`     | não | Posição no painel padrão e na tela Widgets |
| `erp`       | não | `true` = abre a conexão com o Yzidro em `$c['pg']`; sem ERP, o widget mostra "ERP offline" |
| `atualizar` | não | Segundos entre atualizações automáticas (0 = só ao abrir) |

`$c` traz `uid`, `admin`, `tamanho`, `hoje` (Y-m-d) e `pg`.

## Regras

- Monte o HTML com as funções de `dashboard_ui.php` (`dwKpi`, `dwPainel`,
  `dwLinha`, `dwPilulas`, `dwGrafico`, `dwVazio`). Assim todos ficam iguais.
- Tudo deve ser clicável e levar à tela de origem já filtrada. Para link a
  uma tela diferente da `pagina`, use `dwLink($c, $href, $alternativa)`: ele
  devolve `null` se o usuário não pode abrir a tela.
- Consultas ao ERP passam por `dashCache($chave, $segundos, fn)`; se depender do
  usuário (ex.: representante), ponha isso na chave.
- Use as mesmas regras das telas de origem (funções de `shared/` e dos
  `*_dados.php`), nunca uma conta nova.
- Novo widget visível? Atualize a Documentação (`/dashboard`) e o
  "O que mudou" (`config/novidades.php`).
