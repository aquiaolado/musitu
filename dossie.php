<?php
// Dossiê de imprensa de cada músico (/nome/dossie), para programadores: tudo numa página que se imprime ou guarda em PDF.
// Faz-se sozinho a partir dos dados do Musitu (concertos, setlist.fm, lançamentos, história e fotografias com crédito)
// e do que o próprio músico preenche no painel (contacto para contratar). Os pedidos vão por contacto.php.
require __DIR__ . '/pro_comum.php';
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$dados = __DIR__ . '/data';
$a = preg_replace('~[^a-z0-9-]~', '', (string)($_GET['a'] ?? ''));
$J = ler_json("$dados/artistas.json", ['artistas' => []]);
$v = $J['artistas'][$a] ?? null;
if (!$v && ($al = $J['alias'][$a] ?? '') && isset($J['artistas'][$al])) { header("Location: /$al/dossie", true, 301); exit; }
if (!$v) { http_response_code(404); pro_casca('Página não encontrada · Musitu', '', "/$a/dossie", '<h1>Não encontrámos este músico</h1><p><a href="/programadores">Procurar músicos</a></p>', false); exit; }
$ap = ler_json(pasta_privada() . '/aprovadas.json', [])[$a] ?? [];
$n = $v['n']; $k = pro_contrato($ap); $G = ler_generos();
$hi = ler_json(sprintf('%s/historia/%02d.json', $dados, array_sum(array_map('ord', str_split($a))) % 32), [])[$a] ?? [];
$lig = array_merge(array_filter(array_intersect_key($v, array_flip(['web', 'ig', 'fb', 'yt', 'sp', 'bc']))), array_filter($ap['lig'] ?? []));
$t = pro_terra_musico($v, $ap);
$gs = pro_generos($a);
$ver = !empty($ap['verificado']);

// ---- cabeçalho ----
$fac = [];
if ($gs) $fac[] = implode(', ', array_map(fn($x) => $G['f'][$x], array_slice($gs, 0, 3)));
if ($t) $fac[] = 'de ' . $t[0];
elseif (!empty($hi['de'])) $fac[] = 'de ' . $hi['de'];
if (!empty($hi['ini'])) $fac[] = (!empty($hi['m']) ? 'formados em ' : 'em atividade desde ') . (int)$hi['ini'];
$c = '<p class="m np" style="margin:48px 0 0">Dossiê de imprensa</p><h1 style="margin-top:6px">' . $h($n) . ($ver ? '<span class="et" style="font-size:15px;vertical-align:12px">Verificado</span>' : '') . '</h1>'
   . ($fac ? '<p class="lead">' . $h(ucfirst(implode(' · ', $fac))) . '</p>' : '')
   . '<p class="np" style="display:flex;gap:10px;flex-wrap:wrap;margin-top:24px">' . (pro_destino($a, $ap) ? '<a class="btn pri" href="#contacto">Contactar para concertos</a>' : '')
   . '<button type="button" onclick="print()">Imprimir ou guardar PDF</button><button type="button" id="copiar">Copiar a ligação</button><a class="btn" href="/' . $h($a) . '">Página no Musitu</a></p>'
   . '<script>document.getElementById("copiar").onclick=function(){navigator.clipboard&&navigator.clipboard.writeText(location.origin+location.pathname).then(()=>{this.textContent="Ligação copiada"})}</script>';

// ---- biografia e fotografia principal ----
$bio = $ap['bio'] ?? '';
$ps = $bio ? [$bio] : ($hi['t'] ?? []);
$wpu = !empty($hi['w']) ? 'https://pt.wikipedia.org/wiki/' . rawurlencode(str_replace(' ', '_', $hi['w'])) : '';
$fotos = [];  // [img, página, legenda]
if (!empty($ap['foto']['f'])) $fotos[] = ['/foto.php?a=' . $a, '/foto.php?a=' . $a, 'Fotografia enviada pelo projeto' . (!empty($ap['foto']['autor']) ? ' · © ' . $ap['foto']['autor'] : '')];
elseif (!empty($v['img']) && empty($ap['sem_foto'])) $fotos[] = ['https://commons.wikimedia.org/wiki/Special:FilePath/' . $v['img'] . '?width=900', 'https://commons.wikimedia.org/wiki/File:' . $v['img'], 'Wikimedia Commons (ver autor e licença)'];
foreach (array_reverse($hi['f'] ?? []) as [$f, $ano, $au, $lic]) $fotos[] = ['https://commons.wikimedia.org/wiki/Special:FilePath/' . rawurlencode($f) . '?width=900', 'https://commons.wikimedia.org/wiki/File:' . rawurlencode(str_replace(' ', '_', $f)), (int)$ano . ($au ? ' · ' . $au : '') . ' · ' . $lic . ' · Wikimedia Commons'];
foreach ($hi['o'] ?? [] as [$src, $ano, $au, $lic, $lu, $pag]) $fotos[] = [$src, $pag, ($ano ? (int)$ano . ' · ' : '') . ($au ? $au . ' · ' : '') . $lic];
$fig = fn($f) => '<figure><a href="' . $h($f[1]) . '" rel="noopener"><img src="' . $h($f[0]) . '" alt="' . $h($n) . '" loading="lazy"></a><figcaption>' . $h($f[2]) . '</figcaption></figure>';
if ($ps || $fotos) {
  $c .= '<div class="capa" style="margin-top:56px"><div>' . ($ps ? '<h2 style="margin-top:0">Biografia</h2>' . implode('', array_map(fn($p) => '<p>' . $h($p) . '</p>', array_slice($ps, 0, 4)))
       . (!$bio && $wpu ? '<p class="m">Texto da <a href="' . $h($wpu) . '" rel="noopener">Wikipédia</a> · CC BY-SA 4.0</p>' : '') : '') . '</div>'
       . ($fotos ? $fig($fotos[0]) : '') . '</div>';
}

// ---- para contratar ----
$dl = [];
foreach (['formacao' => 'Formação', 'duracao' => 'Duração do concerto', 'zona' => 'Zona onde tocam', 'disponivel' => 'Disponibilidade', 'cache' => 'Condições', 'agencia' => 'Agência ou agenciamento'] as $kk => $lab)
  if (!empty($k[$kk])) $dl[] = '<dt>' . $lab . '</dt><dd>' . $h($k[$kk]) . '</dd>';
if (!empty($k['rider'])) $dl[] = '<dt>Rider técnico</dt><dd><a href="' . $h($k['rider']) . '" rel="noopener">Abrir o rider</a></dd>';
if ($k['publico'] && !empty($k['email'])) $dl[] = '<dt>Email</dt><dd><a href="mailto:' . $h($k['email']) . '?subject=' . rawurlencode('Concerto · ' . $n . ' (via Musitu)') . '">' . $h($k['email']) . '</a></dd>';
if ($k['publico'] && !empty($k['tel'])) $dl[] = '<dt>Telefone</dt><dd><a href="tel:' . $h(str_replace(' ', '', $k['tel'])) . '">' . $h($k['tel']) . '</a></dd>';
if ($dl) $c .= '<h2>Para contratar</h2><dl class="k">' . implode('', $dl) . '</dl>';

// ---- concertos ----
$lista = []; $vis = [];  // o mesmo dia na mesma terra (duas fontes) só uma vez
foreach (concertos_do_musico($a, $v) as $x) { $kk = $x['d'] . '|' . seo_norm($x['cidade'] ?: $x['sala']); if (isset($vis[$kk])) continue; $vis[$kk] = 1; $lista[] = $x; }
$onde = fn($sala, $terra) => seo_norm($sala) === seo_norm($terra) || !$sala ? $terra : trim($sala . ($terra ? ", $terra" : ''), ', ');
[$pas, $sf] = pro_passados($a);
$cx = [];
$cx[] = '<div class="cx"><b>' . count($lista) . '</b><span>' . (count($lista) === 1 ? 'concerto marcado' : 'concertos marcados') . '</span></div>';
$ano = array_filter($pas, fn($e) => $e[0] >= date('Y-m-d', strtotime('-12 months')));
if ($pas) $cx[] = '<div class="cx"><b>' . count($ano) . '</b><span>concertos nos últimos 12 meses</span></div>';
$terrasP = count(array_unique(array_map(fn($e) => mb_strtolower($e[2] ?: $e[1]), array_merge($ano, array_map(fn($x) => [$x['d'], $x['sala'], $x['cidade']], $lista)))));
if ($terrasP > 1) $cx[] = '<div class="cx"><b>' . $terrasP . '</b><span>lugares diferentes no último ano e no próximo</span></div>';
$segs = count(ler_json(pasta_privada() . '/seguidores.json', [])[$a] ?? []);
if ($segs >= 5) $cx[] = '<div class="cx"><b>' . $segs . '</b><span>pessoas seguem no Musitu</span></div>';
$c .= '<h2>Em palco</h2><div class="grade">' . implode('', $cx) . '</div>';
if ($lista) {
  $c .= '<h3>Próximos concertos</h3><ul class="l">';
  foreach (array_slice($lista, 0, 12) as $x) $c .= '<li>' . seo_data($x['d']) . ' · ' . $h($onde($x['sala'], $x['cidade'])) . (!empty($x['x']) ? ' · <b>' . ($x['x'] === 'adiado' ? 'Adiado' : 'Cancelado') . '</b>' : '') . '</li>';
  $c .= '</ul>' . (count($lista) > 12 ? '<p class="m">E mais ' . (count($lista) - 12) . ' na <a href="/' . $h($a) . '">página do Musitu</a>.</p>' : '');
}
if ($pas) {
  $c .= '<h3>Concertos recentes</h3><ul class="l">';
  foreach (array_slice($pas, 0, 12) as [$dd, $sala, $terra]) $c .= '<li>' . seo_data($dd) . ' · ' . $h($onde($sala, $terra)) . '</li>';
  $c .= '</ul>' . ($sf ? '<p class="m">' . max((int)($sf['n'] ?? 0), count($pas)) . ' concertos registados. Fonte: <a href="https://www.setlist.fm/" rel="noopener">setlist.fm</a> e Musitu.</p>' : '');
}
// alinhamento e músicas mais tocadas
$comSets = array_values(array_filter($sf['l'] ?? [], fn($e) => !empty($e[6])));
if ($comSets) {
  $conta = [];
  foreach ($comSets as $e) foreach (array_unique(array_merge(...array_map(fn($s) => array_map(fn($m) => is_array($m) ? $m[0] : $m, $s[1]), $e[6]))) as $m) $conta[$m] = ($conta[$m] ?? 0) + 1;
  arsort($conta); $top = array_filter($conta, fn($x) => $x > 1);
  $u = $comSets[0];
  $c .= '<h3>Último alinhamento</h3><p class="m">' . seo_data($u[0]) . ' · ' . $h(trim($u[1] . ', ' . $u[2], ', ')) . '</p><ol>';
  foreach ($u[6] as [$enc, $ms]) foreach ($ms as $m) $c .= '<li>' . $h(is_array($m) ? $m[0] . ' (de ' . $m[1] . ')' : $m) . '</li>';
  $c .= '</ol>';
  if (count($top) >= 3) $c .= '<h3>As mais tocadas</h3><p>' . $h(implode(' · ', array_slice(array_keys($top), 0, 10))) . '</p>';
}

// ---- discos ----
$TL = ['a' => 'Álbum', 'e' => 'EP', 's' => 'Single', 'o' => 'Disco'];
$lan = array_values(array_filter(ler_json("$dados/lancamentos.json", [])['l'] ?? [], fn($x) => in_array($a, $x['a'], true)));
usort($lan, fn($x, $y) => strcmp($y['d'], $x['d']));
if ($lan) {
  $c .= '<h2>Lançamentos recentes</h2><ul class="l">';
  foreach (array_slice($lan, 0, 6) as $x) $c .= '<li><b>' . $h($x['t']) . '</b> · ' . ($TL[$x['ty']] ?? 'Disco') . ' · ' . ($x['d'] > date('Y-m-d') ? 'sai a ' : '') . seo_data($x['d']) . '</li>';
  $c .= '</ul>';
}

// ---- ouvir e ligações ----
$ouv = ler_json("$dados/ouvir.json", [])[$a] ?? [];
foreach (['sp', 'bc', 'yt'] as $kk) if (!empty($v[$kk])) $ouv[$kk] = $v[$kk];
$OUV = ['sp' => ['Spotify', 'https://open.spotify.com/artist/%s'], 'bc' => ['Bandcamp', 'https://%s.bandcamp.com/'], 'yt' => ['YouTube', 'https://www.youtube.com/channel/%s'],
  'am' => ['Apple Music', 'https://music.apple.com/pt/artist/%s'], 'dz' => ['Deezer', 'https://www.deezer.com/artist/%s'], 'sc' => ['SoundCloud', 'https://soundcloud.com/%s']];
$links = [];
foreach ($OUV as $kk => [$lab, $fmt]) if (!empty($ouv[$kk])) $links[$lab] = preg_match('~^https?://~', $ouv[$kk]) ? $ouv[$kk] : sprintf($fmt, $ouv[$kk]);
$LIG = ['web' => ['Site oficial', '%s'], 'ig' => ['Instagram', 'https://www.instagram.com/%s'], 'fb' => ['Facebook', 'https://www.facebook.com/%s'], 'loja' => ['Loja', '%s'], 'pat' => ['Apoiar (Patreon)', '%s']];
foreach ($LIG as $kk => [$lab, $fmt]) if (!empty($lig[$kk])) $links[$lab] = preg_match('~^https?://~', $lig[$kk]) ? $lig[$kk] : sprintf($fmt, $lig[$kk]);
if ($wpu) $links['Wikipédia'] = $wpu;
if ($links) $c .= '<h2>Ouvir e ligações</h2><p>' . implode(' · ', array_map(fn($l, $u) => '<a href="' . $h($u) . '" rel="noopener">' . $h($l) . '</a>', array_keys($links), $links)) . '</p>';

// ---- membros e fotografias ----
if (!empty($hi['m'])) {
  $c .= '<h2>Membros</h2><p>' . $h(implode(' · ', array_map(fn($m) => $m[0] . (($m[2] || $m[3]) ? ' (' . implode('–', array_filter([$m[2], $m[3]])) . ')' : ''), $hi['m']))) . '</p>';
}
if (count($fotos) > 1) {
  $c .= '<h2>Fotografias</h2><p class="m">Usar sempre com o crédito indicado. Carrega numa fotografia para a ver em tamanho grande, com a licença.</p><div class="fotos">' . implode('', array_map($fig, array_slice($fotos, 1, 9))) . '</div>';
}

// ---- contacto ----
$dest = pro_destino($a, $ap);
$c .= '<h2 id="contacto">Contacto para concertos</h2>';
if (($_GET['enviado'] ?? '') === '1') $c .= '<p class="ok">Pedido enviado. Quem gere ' . $h($n) . ' responde diretamente para o teu email.</p>';
elseif (!empty($_GET['erro'])) $c .= '<p class="r">' . $h(limpa($_GET['erro'], 160)) . '</p>';
if ($dest) {
  $tt = time(); $s = hash_hmac('sha256', "$a|$tt", pro_segredo());
  $c .= '<p class="m">O pedido vai diretamente para quem gere o projeto' . ($k['publico'] && !empty($k['email']) ? '' : ' (o email não fica à vista)') . '. Responde-te para o email que deixares.</p>'
     . '<form class="f" method="post" action="/contacto.php"><input type="hidden" name="a" value="' . $h($a) . '"><input type="hidden" name="t" value="' . $tt . '"><input type="hidden" name="s" value="' . $s . '">'
     . '<label>O teu nome<input name="nome" required maxlength="80"></label><label>Sala, câmara, festival ou associação<input name="entidade" maxlength="120"></label>'
     . '<label>Email<input type="email" name="email" required maxlength="120"></label><label>Telefone (opcional)<input name="tel" maxlength="20"></label>'
     . '<label>Data ou datas<input name="data" maxlength="80" placeholder="Ex.: 12 de junho de 2027"></label><label>Local<input name="local" maxlength="120" placeholder="Ex.: Cine-Teatro de Viseu"></label>'
     . '<label style="grid-column:1/-1">Mensagem<textarea name="msg" rows="5" required maxlength="2000" placeholder="Tipo de evento, público, condições, orçamento…"></textarea></label>'
     . '<label style="position:absolute;left:-5000px" aria-hidden="true">Não preencher<input name="website" tabindex="-1" autocomplete="off"></label>'
     . '<div><button class="pri">Enviar pedido</button></div></form>';
} else {
  $pub = array_intersect_key($links, array_flip(['Site oficial', 'Instagram', 'Facebook']));
  $c .= '<p>' . $h($n) . ' ainda não gere a sua página no Musitu, por isso não temos um contacto direto.' . ($pub ? ' Contactos públicos: ' . implode(' · ', array_map(fn($l, $u) => '<a href="' . $h($u) . '" rel="noopener">' . $h($l) . '</a>', array_keys($pub), $pub)) . '.' : '') . '</p>'
     . '<p class="m np">É deste projeto? Na <a href="/' . $h($a) . '">página do Musitu</a> carrega em «Esta página é minha» para receberes pedidos de programadores.</p>';
}
$c .= '<p class="m" style="margin-top:56px">Dossiê feito pelo Musitu a partir dos concertos, do setlist.fm, da Wikipédia, da Wikimedia Commons e do que o projeto preencheu. Atualizado a ' . seo_data(date('Y-m-d')) . '. ' . $h(site_base() . "/$a/dossie") . '</p>';

$desc = "Dossiê de imprensa de $n para programadores: biografia, fotografias com crédito, concertos marcados e recentes, alinhamentos, lançamentos e contacto.";
pro_casca("$n · dossiê de imprensa · Musitu", $desc, "/$a/dossie", $c, false);
