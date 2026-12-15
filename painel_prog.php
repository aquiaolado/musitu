<?php
// Parte do painel (painel.php): contacto para programadores, ligação ao dossiê e pedidos recebidos (contacto.php).
// Usa $a, $v, $ap, $csrf, $h e $c do painel.
if (!isset($csrf)) exit;
$k = pro_contrato($ap);
$dos = site_base() . "/$a/dossie";
$campo = fn($n, $lab, $ph = '', $tipo = 'text', $col = false) => '<label style="display:flex;flex-direction:column;gap:4px;font-size:14px;color:#62626a' . ($col ? ';grid-column:1/-1' : '') . '">' . $lab
  . '<input type="' . $tipo . '" name="' . $n . '" value="' . $h($k[$n] ?? '') . '" placeholder="' . $h($ph) . '" style="color:#121212"></label>';
$c .= '<h2 id="programadores">Para programadores</h2>'
   . '<p class="m">Salas, câmaras e festivais procuram músicos em <a href="/programadores">musitu.pt/programadores</a>. O teu dossiê de imprensa faz-se sozinho (biografia, fotografias, concertos, alinhamentos, discos) e junta o que puseres aqui.</p>'
   . '<p><a href="/' . $h($a) . '/dossie" target="_blank">Ver o teu dossiê</a> · <span class="m">' . $h($dos) . '</span></p>'
   . '<form method="post" class="novo" style="margin-top:20px"><input type="hidden" name="k" value="' . $csrf . '"><input type="hidden" name="a" value="' . $h($a) . '"><input type="hidden" name="acao" value="contrato">'
   . $campo('email', 'Email para concertos', 'agenda@…', 'email') . $campo('tel', 'Telefone', '+351 …') . $campo('agencia', 'Agência ou agente', 'Ex.: Produções X, Ana Silva')
   . $campo('formacao', 'Formação', 'Ex.: quarteto, 4 músicos') . $campo('duracao', 'Duração do concerto', 'Ex.: 75 a 90 minutos') . $campo('zona', 'Zona onde tocam', 'Ex.: todo o país, Centro')
   . $campo('disponivel', 'Disponibilidade', 'Ex.: datas livres na primavera de 2027') . $campo('cache', 'Condições', 'Ex.: sob consulta; com som próprio')
   . $campo('rider', 'Rider técnico (ligação)', 'https://…', 'url', true)
   . '<label class="c" style="grid-column:1/-1"><input type="checkbox" name="publico" value="1"' . ($k['publico'] ? ' checked' : '') . '> Mostrar o email e o telefone no dossiê e na página. Sem isto, os programadores escrevem-te por um formulário e o teu email fica escondido.</label>'
   . '<div><button class="sim">Guardar</button></div></form>';
if (empty($k['email'])) $c .= '<p class="zs">Sem email para concertos, os pedidos do formulário chegam ao email com que entraste no painel.</p>';
$ped = array_reverse(ler_json(pasta_privada() . '/contactos.json', [])[$a] ?? []);
if ($ped) {
  $c .= '<h3 style="margin:36px 0 6px">Pedidos recebidos</h3><ul>';
  foreach (array_slice($ped, 0, 10) as $x)
    $c .= '<li><span><small>' . $h(substr($x['quando'], 0, 10)) . ($x['data'] ? ' · para ' . $h($x['data']) : '') . ($x['local'] ? ' · ' . $h($x['local']) : '') . '</small><br><b>' . $h($x['nome']) . '</b>' . ($x['entidade'] ? ' · ' . $h($x['entidade']) : '')
       . '<br><span class="m">' . nl2br($h(mb_substr($x['msg'], 0, 400))) . '</span></span><span><a href="mailto:' . $h($x['email']) . '?subject=' . rawurlencode('Re: concerto de ' . $v['n']) . '">Responder</a></span></li>';
  $c .= '</ul>';
}
