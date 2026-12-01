<?php
declare(strict_types=1);
// Página pública (sem login): Termos de Serviço — rota /termos
require __DIR__ . '/layout.php';

$email = PUBLICO_EMAIL;
publicoTopo('Termos de Serviço', 'Condições de uso do sistema interno da DOM BAG LTDA e da sua integração com o WhatsApp Business.');
?>
  <p>Estes Termos regulam o uso do sistema interno de gestão da <strong><?= PUBLICO_EMPRESA ?></strong>, CNPJ <?= PUBLICO_CNPJ ?>, com sede na <?= PUBLICO_ENDERECO ?> (“Dom Bag”), disponível em sistemadombag.com, inclusive da sua integração com a WhatsApp Business Platform, da Meta (“Sistema”). Ao acessar ou usar o Sistema, você concorda com estes Termos e com a <a href="/privacidade">Política de Privacidade</a>.</p>

  <h2 id="uso-restrito">1. Uso restrito</h2>
  <ul>
    <li>O Sistema é de uso exclusivo da Dom Bag. Ele não é vendido nem oferecido ao público.</li>
    <li>Só podem usá-lo colaboradores e pessoas autorizadas pela Dom Bag, com login próprio. Cada usuário acessa apenas as telas liberadas para o seu grupo.</li>
    <li>Só podem ser conectadas ao Sistema as contas do WhatsApp Business da própria Dom Bag ou expressamente autorizadas por ela.</li>
    <li>O login e a senha são pessoais e intransferíveis. Quem perceber uso indevido da sua conta deve avisar a Dom Bag imediatamente.</li>
  </ul>

  <h2 id="whatsapp">2. Uso do WhatsApp Business</h2>
  <p>O uso do WhatsApp pelo Sistema deve seguir os <a href="https://www.whatsapp.com/legal/business-terms" rel="noopener">Termos de Serviço do WhatsApp Business</a>, a <a href="https://www.whatsapp.com/legal/business-policy" rel="noopener">Política Comercial do WhatsApp</a> e as demais políticas da Meta aplicáveis. Em especial, é proibido:</p>
  <ul>
    <li>enviar mensagens a quem não deu permissão para ser contatado ou pediu para não receber mais mensagens;</li>
    <li>enviar spam, mensagens em massa não solicitadas ou conteúdo enganoso, ilegal, ofensivo ou discriminatório;</li>
    <li>pedir dados sensíveis desnecessários, como senhas ou dados completos de cartão;</li>
    <li>usar a integração para fins que não sejam o atendimento e a gestão comercial da Dom Bag.</li>
  </ul>

  <h2 id="responsabilidades">3. Responsabilidades</h2>
  <h3>3.1 Da Dom Bag</h3>
  <ul>
    <li>manter o Sistema e tratar os dados pessoais conforme a <a href="/privacidade">Política de Privacidade</a> e a LGPD;</li>
    <li>adotar medidas razoáveis de segurança e controle de acesso;</li>
    <li>cancelar o acesso de quem deixar de estar autorizado.</li>
  </ul>
  <h3>3.2 Dos usuários</h3>
  <ul>
    <li>usar o Sistema só nas atividades de trabalho autorizadas;</li>
    <li>manter sigilo sobre as informações de clientes, fornecedores, pedidos e produção a que tiver acesso;</li>
    <li>não tentar burlar permissões, acessar dados de outras áreas sem autorização ou prejudicar o funcionamento do Sistema;</li>
    <li>responder pelo conteúdo das mensagens que enviar.</li>
  </ul>

  <h2 id="limitacao">4. Limitação de responsabilidade</h2>
  <ul>
    <li>O Sistema é fornecido para uso interno, no estado em que se encontra. A Dom Bag busca mantê-lo disponível e correto, mas não garante funcionamento ininterrupto ou livre de erros.</li>
    <li>A Dom Bag não responde por falhas, indisponibilidades ou mudanças em serviços de terceiros, como a WhatsApp Business Platform, a internet ou a hospedagem.</li>
    <li>A Dom Bag não responde por danos causados por uso em desacordo com estes Termos, pelo conteúdo enviado pelos usuários ou por acesso feito com credenciais que o próprio usuário divulgou.</li>
    <li>Nada nestes Termos limita direitos que a lei não permite limitar.</li>
  </ul>

  <h2 id="suspensao">5. Suspensão do acesso</h2>
  <p>A Dom Bag pode suspender ou cancelar o acesso de qualquer usuário, ou desconectar contas do WhatsApp Business, em caso de descumprimento destes Termos, das políticas da Meta ou da lei, ou quando a autorização de uso terminar.</p>

  <h2 id="alteracoes">6. Alterações</h2>
  <p>Estes Termos podem ser atualizados a qualquer momento. A data da última atualização fica no topo da página. Continuar usando o Sistema depois de uma atualização significa aceitar a nova versão.</p>

  <h2 id="foro">7. Lei aplicável e foro</h2>
  <p>Estes Termos seguem as leis da República Federativa do Brasil. Fica eleito o foro da Comarca de <strong>Bariri/SP</strong> para resolver qualquer questão relacionada a eles, com renúncia a qualquer outro, por mais privilegiado que seja.</p>

  <h2 id="contato">8. Contato</h2>
  <p><?= PUBLICO_EMPRESA ?> — CNPJ <?= PUBLICO_CNPJ ?><br><?= PUBLICO_ENDERECO ?><br>E-mail: <a href="mailto:<?= $email ?>"><?= $email ?></a></p>
<?php
publicoRodape();
