<?php
declare(strict_types=1);
// Página pública (sem login): Política de Privacidade — rota /privacidade
require __DIR__ . '/layout.php';

$email = PUBLICO_EMAIL;
publicoTopo('Política de Privacidade', 'Como a DOM BAG LTDA trata dados pessoais no seu sistema interno e na integração com o WhatsApp Business, conforme a LGPD.');
?>
  <p>Esta Política explica como a <strong><?= PUBLICO_EMPRESA ?></strong>, inscrita no CNPJ <?= PUBLICO_CNPJ ?>, com sede na <?= PUBLICO_ENDERECO ?> (“Dom Bag”, “nós”), trata dados pessoais no seu sistema interno de gestão (sistemadombag.com) e na integração com a WhatsApp Business Platform, da Meta. Ela segue a Lei nº 13.709/2018, a Lei Geral de Proteção de Dados Pessoais (LGPD).</p>

  <div class="caixa">O sistema é de uso interno da Dom Bag. Ele não é oferecido ao público e só é usado por colaboradores e contas autorizadas.</div>

  <h2 id="controlador">1. Quem é o controlador</h2>
  <p>A Dom Bag é a controladora dos dados pessoais tratados no sistema. Para qualquer assunto sobre seus dados, inclusive para falar com o encarregado pelo tratamento de dados pessoais, escreva para <a href="mailto:<?= $email ?>"><?= $email ?></a>.</p>

  <h2 id="dados">2. Quais dados tratamos</h2>
  <h3>2.1 Dados da integração com o WhatsApp Business</h3>
  <ul>
    <li><strong>Contas do WhatsApp Business conectadas:</strong> identificadores da conta e do número de telefone comercial, nome de exibição e os tokens de acesso necessários para a integração.</li>
    <li><strong>Contatos:</strong> nome de perfil e número de telefone de clientes, fornecedores e demais pessoas que trocam mensagens com os números comerciais da Dom Bag.</li>
    <li><strong>Mensagens:</strong> conteúdo das mensagens recebidas e enviadas pela WhatsApp Business Platform (texto e, quando houver, arquivos de mídia), com data, hora e situação de entrega.</li>
  </ul>
  <h3>2.2 Dados dos usuários do sistema</h3>
  <ul>
    <li>Nome, login, senha (guardada apenas de forma criptografada), grupo de acesso e registros de uso necessários à segurança do sistema.</li>
  </ul>
  <p>Não pedimos dados pessoais sensíveis (art. 5º, II, da LGPD). Se alguém enviar esse tipo de dado por mensagem, ele será tratado só no limite necessário ao atendimento.</p>

  <h2 id="finalidade">3. Para que usamos os dados</h2>
  <ul>
    <li>Gestão comercial interna: acompanhar pedidos, orçamentos, produção, entregas e o relacionamento com clientes e fornecedores.</li>
    <li>Atendimento: responder mensagens, tirar dúvidas e dar retorno sobre pedidos pelo WhatsApp.</li>
    <li>Segurança e controle de acesso do sistema.</li>
    <li>Cumprimento de obrigações legais e regulatórias.</li>
  </ul>
  <p>Não usamos os dados para publicidade de terceiros nem para decisões tomadas unicamente por meios automatizados.</p>

  <h2 id="base-legal">4. Base legal</h2>
  <p>Tratamos os dados com base nas hipóteses do art. 7º da LGPD:</p>
  <ul>
    <li><strong>Execução de contrato ou de procedimentos preliminares</strong> (inciso V), quando a conversa trata de pedidos, orçamentos, compras ou entregas;</li>
    <li><strong>Legítimo interesse</strong> (inciso IX), para a gestão comercial, o atendimento e a segurança do sistema, sempre respeitando os direitos e as expectativas do titular;</li>
    <li><strong>Cumprimento de obrigação legal ou regulatória</strong> (inciso II), quando a lei exige guardar registros.</li>
  </ul>

  <h2 id="compartilhamento">5. Com quem compartilhamos</h2>
  <ul>
    <li><strong>Meta Platforms</strong> (WhatsApp): as mensagens trafegam pela WhatsApp Business Platform, que a Meta opera. Nesse serviço, a Meta atua como operadora, conforme os termos e políticas do WhatsApp Business. Os servidores da Meta podem ficar fora do Brasil; essa transferência internacional acontece nos termos do art. 33 da LGPD e das garantias contratuais oferecidas pela Meta.</li>
    <li><strong>Prestadores de infraestrutura</strong>, como a hospedagem do sistema, que tratam os dados apenas conforme nossas instruções.</li>
    <li><strong>Autoridades públicas</strong>, quando houver obrigação legal ou ordem judicial.</li>
  </ul>
  <p><strong>Não vendemos, alugamos nem cedemos dados pessoais.</strong></p>

  <h2 id="retencao">6. Por quanto tempo guardamos</h2>
  <p>Guardamos os dados pelo tempo necessário às finalidades acima, enquanto durar o relacionamento comercial. Depois disso, os dados são eliminados ou anonimizados, exceto quando a guarda for exigida por lei ou necessária ao exercício regular de direitos (art. 16 da LGPD). Ao desconectar uma conta do WhatsApp Business, os tokens de acesso dela deixam de ser usados e são apagados.</p>

  <h2 id="seguranca">7. Segurança</h2>
  <p>Adotamos medidas técnicas e administrativas para proteger os dados, entre elas:</p>
  <ul>
    <li>acesso ao sistema apenas com login e senha, com permissões por grupo de usuários;</li>
    <li>conexão criptografada (HTTPS);</li>
    <li>senhas guardadas apenas de forma criptografada;</li>
    <li>acesso aos dados restrito a colaboradores que precisam deles para trabalhar.</li>
  </ul>
  <p>Se houver um incidente de segurança que possa causar risco ou dano relevante aos titulares, comunicaremos a Autoridade Nacional de Proteção de Dados (ANPD) e os titulares afetados, conforme o art. 48 da LGPD.</p>

  <h2 id="direitos">8. Seus direitos</h2>
  <p>Pelo art. 18 da LGPD, você pode pedir, a qualquer momento:</p>
  <ol>
    <li>confirmação de que tratamos seus dados;</li>
    <li>acesso aos dados;</li>
    <li>correção de dados incompletos, inexatos ou desatualizados;</li>
    <li>anonimização, bloqueio ou eliminação de dados desnecessários, excessivos ou tratados em desconformidade com a LGPD;</li>
    <li>portabilidade dos dados a outro fornecedor de serviço ou produto;</li>
    <li>eliminação dos dados tratados com o seu consentimento, quando for o caso;</li>
    <li>informação sobre as entidades públicas e privadas com as quais compartilhamos dados;</li>
    <li>informação sobre a possibilidade de não fornecer consentimento e as consequências da negativa;</li>
    <li>revogação do consentimento, quando for o caso.</li>
  </ol>
  <p>Para exercer esses direitos, escreva para <a href="mailto:<?= $email ?>"><?= $email ?></a>. Você também pode apresentar reclamação à ANPD (<a href="https://www.gov.br/anpd" rel="noopener">gov.br/anpd</a>).</p>

  <h2 id="exclusao">9. Como pedir a exclusão dos seus dados</h2>
  <p>Para pedir a exclusão dos seus dados, inclusive dos contatos e das mensagens recebidos pelo WhatsApp Business:</p>
  <ol>
    <li>Envie um e-mail para <a href="mailto:<?= $email ?>?subject=Exclus%C3%A3o%20de%20dados"><?= $email ?></a> com o assunto <strong>“Exclusão de dados”</strong>.</li>
    <li>Informe seu nome e o número de telefone usado para falar com a Dom Bag pelo WhatsApp. Podemos pedir uma confirmação simples para ter certeza de que o pedido é seu.</li>
    <li>Concluiremos a exclusão em até <strong>15 (quinze) dias</strong> a partir do recebimento do pedido e avisaremos você por e-mail quando terminar.</li>
  </ol>
  <p>Alguns dados podem ser mantidos quando a lei exigir a guarda ou para o exercício regular de direitos (art. 16 da LGPD), por exemplo registros de pedidos e notas fiscais. Nesse caso, a resposta explicará quais dados ficaram guardados e por quê.</p>

  <h2 id="alteracoes">10. Alterações desta Política</h2>
  <p>Podemos atualizar esta Política para refletir mudanças no sistema ou na legislação. A data da última atualização fica no topo da página.</p>

  <h2 id="contato">11. Contato</h2>
  <p><?= PUBLICO_EMPRESA ?> — CNPJ <?= PUBLICO_CNPJ ?><br><?= PUBLICO_ENDERECO ?><br>E-mail: <a href="mailto:<?= $email ?>"><?= $email ?></a></p>
<?php
publicoRodape();
