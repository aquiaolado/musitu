<?php
// /programadores: salas, câmaras, festivais e associações à procura de quem contratar.
// Procura por género, distrito, distância a uma terra e dia livre; cada músico tem um dossiê de imprensa (/nome/dossie).
// «De passagem»: músicos que já vão tocar perto nesses dias (mais fácil e barato de trazer).
require __DIR__ . '/pro_comum.php';
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$dados = __DIR__ . '/data';
$ART = ler_json("$dados/artistas.json", ['artistas' => []])['artistas'] ?? [];
$AP = ler_json(pasta_privada() . '/aprovadas.json', []);
$G = ler_generos();
$ORD = ler_json("$dados/ordem.json", [])['o'] ?? [];
$FUT = pro_futuros();
$CON = pro_concelhos();
$hoje = date('Y-m-d');

// ---- filtros ----
$g = preg_replace('~[^a-z0-9-]~', '', (string)($_GET['g'] ?? '')); if (!isset($G['f'][$g])) $g = '';
$dists = array_keys(PRO_DIST);
$d = (string)($_GET['d'] ?? ''); if (!in_array($d, $dists, true)) $d = '';
$de = limpa($_GET['de'] ?? '', 60); $deT = $de !== '' ? pro_terra($de) : null;
$km = (int)($_GET['km'] ?? 60); if (!in_array($km, [25, 60, 120, 250], true)) $km = 60;
$dia = preg_match('~^\d{4}-\d{2}-\d{2}$~', $_GET['dia'] ?? '') && $_GET['dia'] >= $hoje ? $_GET['dia'] : '';
$so = in_array($_GET['so'] ?? '', ['c', 'v'], true) ? $_GET['so'] : '';
$q = seo_norm(limpa($_GET['q'] ?? '', 60));
$pg = max(1, (int)($_GET['p'] ?? 1));
$filtrou = $g || $d || $deT || $dia || $so || $q;

// ---- procura ----
$res = [];
foreach ($ART as $a => $v) {
  if (!empty($v['fim'])) continue;
  $ap = $AP[$a] ?? []; $k = pro_contrato($ap);
  $contacto = !empty($k['email']) || !empty($k['tel']) || pro_destino($a, $ap);
  $ver = !empty($ap['verificado']);
  if ($so === 'c' && !$contacto) continue;
  if ($so === 'v' && !$ver) continue;
  if ($q !== '' && strpos(seo_norm($v['n']), $q) === false) continue;
  $gs = pro_generos($a);
  if ($g && !in_array($g, $gs, true)) continue;
  $fut = $FUT[$a] ?? [];
  $t = pro_terra_musico($v, $ap);
  if (!$gs && !$t && !$fut && !$contacto) continue;  // sem nada para dizer a um programador
  $not = (float)($ORD[$a][0] ?? 0);
  $p = $not + ($contacto ? 30 : 0) + ($ver ? 15 : 0) + min(count($fut), 10);
  $porque = [];
  // dia livre: sem concerto marcado nesse dia
  if ($dia) { foreach ($fut as $x) if (in_array($dia, $x['d'], true)) continue 2; }
  // distrito: a terra é lá, tocam lá (concertos marcados) ou dizem que tocam nessa zona
  if ($d) {
    $la = $t && $t[3] === $d;
    $toca = (bool)array_filter($fut, fn($x) => $x['dist'] === $d);
    $zona = !empty($k['zona']) && strpos(seo_norm($k['zona']), seo_norm($d)) !== false;
    if (!$la && !$toca && !$zona) continue;
    if (!$la && $toca) $porque[] = 'Tocam no distrito em breve';
    if (!$la && !$toca) $porque[] = 'Tocam nesta zona';
  }
  // distância a uma terra: da terra do músico, ou de um concerto já marcado perto (de passagem)
  $dist = null; $passa = null;
  if ($deT) {
    if ($t) $dist = pro_km($deT[1], $deT[2], $t[1], $t[2]);
    foreach ($fut as $x) {
      if (empty($x['lat'])) continue;
      $kx = pro_km($deT[1], $deT[2], $x['lat'], $x['lon']); if ($kx > max($km, 60)) continue;
      foreach ($x['d'] as $dd) if (!$dia || abs(strtotime($dd) - strtotime($dia)) <= 3 * 86400) { if (!$passa || $dd < $passa[0]) $passa = [$dd, $x['cid'] ?: $x['sala'], $kx]; }
    }
    if (($dist === null || $dist > $km) && !$passa) continue;
    if ($dist !== null && $dist <= $km) $p += 25 * (1 - $dist / $km);
    if ($passa) { $p += 12; $porque[] = 'De passagem: tocam em ' . $passa[1] . ' a ' . seo_data($passa[0], false); }
  }
  $res[$a] = ['p' => $p, 'gs' => $gs, 't' => $t, 'dist' => $dist, 'fut' => count($fut), 'k' => $contacto, 'v' => $ver, 'porque' => $porque, 'kz' => $k];
}
uasort($res, fn($x, $y) => $y['p'] <=> $x['p']);
$total = count($res);
$porPag = 40;
$mostra = array_slice($res, ($pg - 1) * $porPag, $porPag, true);

// ---- página ----
$opt = fn($val, $txt, $sel) => '<option value="' . $h($val) . '"' . ($val === $sel ? ' selected' : '') . '>' . $h($txt) . '</option>';
$gens = $G['f']; asort($gens);
$terras = array_map(fn($x) => $x[0], $CON); sort($terras);
$c = '<h1>Para programadores</h1>'
  . '<p class="lead">Salas, câmaras, festivais, associações e festas: encontra músicos e bandas portuguesas para contratar. Cada um tem um dossiê de imprensa sempre atualizado, com biografia, fotografias, concertos recentes e contacto.</p>'
  . '<form class="f" method="get" action="/programadores">'
  . '<label>Género<select name="g"><option value="">Todos</option>' . implode('', array_map(fn($k, $n) => $opt($k, $n, $g), array_keys($gens), $gens)) . '</select></label>'
  . '<label>Distrito<select name="d"><option value="">Todo o país</option>' . implode('', array_map(fn($x) => $opt($x, $x, $d), $dists)) . '</select></label>'
  . '<label>Perto de (concelho)<input name="de" list="terras" value="' . $h($de) . '" placeholder="Ex.: Viseu"></label>'
  . '<label>Até<select name="km">' . implode('', array_map(fn($x) => $opt((string)$x, "$x km", (string)$km), [25, 60, 120, 250])) . '</select></label>'
  . '<label>Livres no dia<input type="date" name="dia" min="' . $hoje . '" value="' . $h($dia) . '"></label>'
  . '<label>Mostrar<select name="so">' . $opt('', 'Todos', $so) . $opt('c', 'Só com contacto', $so) . $opt('v', 'Só páginas verificadas', $so) . '</select></label>'
  . '<label>Nome<input name="q" value="' . $h($_GET['q'] ?? '') . '" placeholder="Procurar pelo nome"></label>'
  . '<div style="display:flex;align-items:end;gap:10px"><button class="pri">Procurar</button>' . ($filtrou ? '<a class="btn" href="/programadores">Limpar</a>' : '') . '</div>'
  . '<datalist id="terras">' . implode('', array_map(fn($x) => '<option value="' . $h($x) . '">', $terras)) . '</datalist></form>';
if ($de !== '' && !$deT) $c .= '<p class="r">Não encontrámos o concelho «' . $h($de) . '». Escolhe um da lista.</p>';
$c .= '<p class="m" style="margin-top:28px">' . number_format($total, 0, ',', ' ') . ' ' . ($total === 1 ? 'músico ou banda' : 'músicos e bandas')
  . ($dia ? ' sem concerto marcado a ' . seo_data($dia) : '') . '. Primeiro os que deixaram contacto e as páginas verificadas pelo próprio projeto'
  . ($deT ? '; depois os mais perto de ' . $h($deT[0]) . ' e os que já lá vão estar perto' : '') . '.</p>';
if ($mostra) {
  $c .= '<ul class="l">';
  foreach ($mostra as $a => $r) {
    $v = $ART[$a];
    $info = array_filter([
      $r['gs'] ? $G['f'][$r['gs'][0]] : '',
      $r['t'] ? $r['t'][0] . ($r['dist'] !== null ? ' (' . round($r['dist']) . ' km)' : '') : '',
      $r['fut'] ? $r['fut'] . ' ' . ($r['fut'] === 1 ? 'concerto marcado' : 'concertos marcados') : '',
      !empty($r['kz']['formacao']) ? $r['kz']['formacao'] : '',
    ]);
    $c .= '<li><div class="res"><div><b><a href="/' . $h($a) . '/dossie">' . $h($v['n']) . '</a></b>'
      . ($r['v'] ? '<span class="et">Verificado</span>' : '') . ($r['k'] ? '<span class="et">Contacto</span>' : '')
      . '<br><small>' . $h(implode(' · ', $info)) . '</small>'
      . ($r['porque'] ? '<br><small class="r">' . $h(implode(' · ', $r['porque'])) . '</small>' : '') . '</div>'
      . '<div><a class="btn" href="/' . $h($a) . '/dossie">Dossiê</a>' . ($r['k'] ? ' <a class="btn pri" href="/' . $h($a) . '/dossie#contacto">Contactar</a>' : '') . '</div></div></li>';
  }
  $c .= '</ul>';
  $qs = fn($p) => '/programadores?' . http_build_query(array_filter(['g' => $g, 'd' => $d, 'de' => $de, 'km' => $deT ? $km : '', 'dia' => $dia, 'so' => $so, 'q' => $_GET['q'] ?? '', 'p' => $p > 1 ? $p : '']));
  $c .= '<div class="pag">' . ($pg > 1 ? '<a class="btn" href="' . $h($qs($pg - 1)) . '">Anteriores</a>' : '') . ($total > $pg * $porPag ? '<a class="btn" href="' . $h($qs($pg + 1)) . '">Mais</a>' : '') . '</div>';
} else $c .= '<p>Não encontrámos músicos com estes filtros. Experimenta mais quilómetros, outro género ou todo o país.</p>';

$c .= '<h2>Como funciona</h2><p class="m" style="max-width:680px">O Musitu junta todos os dias os concertos das bilheteiras, salas, câmaras e dos próprios músicos. O dossiê de cada projeto atualiza-se sozinho com isso: concertos marcados, onde já tocaram, alinhamentos, discos novos e fotografias com crédito. '
  . 'Os pedidos feitos pelo formulário vão diretamente para quem gere o projeto; o Musitu não mostra emails que os músicos não quiseram mostrar.</p>'
  . '<h2>És músico?</h2><p class="m" style="max-width:680px">Na tua página do Musitu carrega em «Esta página é minha». Depois, no teu painel, preenche o contacto para contratar (agência, formação, duração, rider técnico) e escolhe se o email fica à vista ou só o formulário.</p>'
  . '<p><a class="btn" href="/painel.php">Abrir o painel</a></p>';

$titulo = 'Contratar músicos portugueses: para programadores, salas, câmaras e festivais · Musitu';
$desc = 'Encontra músicos e bandas portuguesas para contratar por género, distrito, distância e dia livre. Dossiê de imprensa sempre atualizado e contacto direto.';
if ($filtrou) $titulo = 'Músicos para contratar' . ($g ? ': ' . $G['f'][$g] : '') . ($d ? ' · ' . $d : '') . ($deT ? ' · perto de ' . $deT[0] : '') . ' · Musitu';
pro_casca($titulo, $desc, '/programadores', $c, !$filtrou,
  ['@context' => 'https://schema.org', '@type' => 'WebPage', 'name' => 'Para programadores', 'description' => $desc, 'url' => site_base() . '/programadores']);
