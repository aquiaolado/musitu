<?php
// Página de um músico (/nome) ou de um concelho (/terra/nome), já com o conteúdo escrito,
// para os motores de busca e para as pré-visualizações quando se partilha uma ligação.
require __DIR__ . '/comum.php';
require __DIR__ . '/casca.php';
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$dados = __DIR__ . '/data';
$artistas = ler_json("$dados/artistas.json", ['artistas' => []])['artistas'] ?? [];
$M = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$foto = fn($v) => !empty($v['img']) ? 'https://commons.wikimedia.org/wiki/Special:FilePath/' . $v['img'] . '?width=800' : '';

require __DIR__ . '/seo.php';
if (isset($_GET['t'], $_GET['m'])) { pagina_terra_mes($_GET['t'], $_GET['m']); exit; }
if (isset($_GET['t'])) { pagina_terra($_GET['t']); exit; }
if (isset($_GET['c'])) { pagina_concerto($_GET['c']); exit; }
if (isset($_GET['g'])) { pagina_genero($_GET['g']); exit; }
if (isset($_GET['s'])) { pagina_sala($_GET['s']); exit; }
if (isset($_GET['w'])) { pagina_semana(); exit; }
if (isset($_GET['fs'])) { pagina_festivais(); exit; }
if (isset($_GET['f'])) { pagina_festival($_GET['f']); exit; }
if (isset($_GET['l'])) { pagina_lancamentos(); exit; }

$a = preg_replace('~[^a-z0-9-]~', '', (string)($_GET['a'] ?? ''));
$v = $artistas[$a] ?? null;
if (!$v && ($al = ler_json("$dados/artistas.json", [])['alias'][$a] ?? '') && isset($artistas[$al])) { header("Location: /$al", true, 301); exit; }  // página junta a outra
if (!$v) { http_response_code(404); casca('Página não encontrada · Musitu', 'Os concertos de todos os músicos portugueses.', "/$a"); exit; }
$ap = ler_json(pasta_privada() . '/aprovadas.json', [])[$a] ?? [];
if (!empty($ap['sem_foto'])) unset($v['img']);
if (!empty($ap['foto']['f'])) $foto = fn($w) => site_base() . "/foto.php?a=$a";  // fotografia enviada pelo próprio projeto
$lista = concertos_do_musico($a, $v);
$bio = $ap['bio'] ?? '';
$n = $v['n'];
$prox = $lista[0] ?? null;
// as pesquisas que trazem gente são «nome + concertos», «bilhetes + nome», «nome + agenda» e «nome + terra» (Search Console, dez 2026)
$anos = array_values(array_unique(array_map(fn($x) => substr($x['d'], 0, 4), $lista)));
$cur = fn($x) => (int)substr($x['d'], 8) . ' ' . mb_substr($M[(int)substr($x['d'], 5, 2)], 0, 3) . ' em ' . ($x['cidade'] ?: $x['sala']);
$desc = $prox ? "Próximos concertos de $n: " . implode(', ', array_map($cur, array_slice($lista, 0, 3))) . (count($lista) > 3 ? ' e mais ' . (count($lista) - 3) : '') . '. Bilhetes, horas e salas, sempre atualizados.' : '';
$titulo = $prox ? "$n: concertos " . implode(' e ', array_slice($anos, 0, 2)) . ', agenda e bilhetes · Musitu' : '';  // sem datas: ver no fim, conforme o que a página tem
$eventos = []; $feitos = [];
// história e fotografias (data/historia/NN.json, feito por scripts/historia.py; NN = soma dos códigos das letras % 32)
$hi = ler_json(sprintf('%s/historia/%02d.json', $dados, array_sum(array_map('ord', str_split($a))) % 32), [])[$a] ?? [];
$wpu = !empty($hi['w']) ? 'https://pt.wikipedia.org/wiki/' . rawurlencode(str_replace(' ', '_', $hi['w'])) : '';
$cred = $wpu ? '<p><small>Texto da <a href="' . $h($wpu) . '" rel="noopener">Wikipédia</a> · CC BY-SA 4.0</small></p>' : '';
$c = '<h1>' . $h($n) . '</h1>' . (!empty($ap['verificado']) ? '<p>Página verificada: gerida pelo próprio projeto.</p>' : '') . ($bio ? '<p>' . $h($bio) . '</p>' : '');
if (!$bio && !empty($hi['t'])) $c .= implode('', array_map(fn($p) => '<p>' . $h($p) . '</p>', $hi['t'])) . (empty($hi['h']) ? $cred : '');
$fac = [];
if (!empty($hi['ini'])) $fac[] = (!empty($hi['g']) || !empty($hi['m']) ? 'Formados em ' : 'Em atividade desde ') . (int)$hi['ini'] . (!empty($hi['de']) && (!empty($hi['g']) || !empty($hi['m'])) ? ', em ' . $h($hi['de']) : '');
if (!empty($hi['fim'])) $fac[] = (!empty($hi['g']) || !empty($hi['m']) ? 'Separaram-se em ' : 'Até ') . (int)$hi['fim'];
// idade (data/idades.json, da Wikidata, por scripts/idades.py)
[$nas, $mor] = (ler_json("$dados/idades.json", [])[$a] ?? []) + ['', ''];
$dpt = fn($d) => strlen($d) === 10 ? 'a ' . (int)substr($d, 8) . ' de ' . $M[(int)substr($d, 5, 2)] . ' de ' . substr($d, 0, 4) : "em $d";
$idade = strlen($nas) === 10 && (!$mor || strlen($mor) === 10) ? (new DateTime($nas))->diff(new DateTime($mor ?: 'today'))->y : 0;
if ($nas) $c .= '<p>Nasceu ' . $dpt($nas) . ($idade && !$mor ? " ($idade anos)" : '') . ($mor ? '. Morreu ' . $dpt($mor) . ($idade ? ", com $idade anos" : '') : '') . '. <small>Fonte: <a href="https://www.wikidata.org/wiki/' . $h($v['q'] ?? '') . '" rel="noopener">Wikidata</a></small></p>';
if ($fac) $c .= '<p>' . implode(' · ', $fac) . '</p>';
if ($lista) {
  // cada concerto com ligação para a sua página e dados estruturados completos (sala, morada, bilhetes)
  $meus = array_filter(seo_dados()['c'], fn($y) => in_array($a, $y['ar'], true));
  $c .= '<h2>Próximos concertos</h2><ul>';
  foreach ($lista as $x) {
    $id = ''; foreach ($meus as $k => $y) if (in_array($x['d'], $y['d'], true)) { $id = $k; break; }
    $txt = (int)substr($x['d'], 8) . ' de ' . $M[(int)substr($x['d'], 5, 2)] . ' de ' . substr($x['d'], 0, 4) . ($x['h'] ? ', ' . $h($x['h']) : '') . ' · ' . $h($x['n']);
    $c .= '<li>' . ($id ? '<a href="/concerto/' . $h($id) . '">' . $txt . '</a>' : $txt) . ' · ' . $h(trim($x['sala'] . ', ' . $x['cidade'], ', ')) . (!empty($x['x']) ? ' · <strong>' . ($x['x'] === 'adiado' ? 'Adiado' : 'Cancelado') . '</strong>' : '') . '</li>';
    if ($id && !isset($feitos[$id])) { $feitos[$id] = 1; foreach (seo_eventos($id, $meus[$id], $artistas) as $e) { unset($e['@context']); $eventos[] = $e; } continue; }
    $ini = $x['d'] . (preg_match('~^(\d{1,2})h(\d{2})?~', $x['h'], $m) ? (new DateTime(sprintf('%s %02d:%02d', $x['d'], $m[1], $m[2] ?? 0), new DateTimeZone('Europe/Lisbon')))->format('c') : '');
    if ($id) continue;
    $eventos[] = ['@type' => 'MusicEvent', 'name' => $x['n'], 'startDate' => $ini, 'eventStatus' => 'https://schema.org/' . (($x['x'] ?? '') === 'cancelado' ? 'EventCancelled' : (($x['x'] ?? '') === 'adiado' ? 'EventPostponed' : 'EventScheduled')),
      'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
      'location' => ['@type' => 'Place', 'name' => $x['sala'] ?: $x['cidade'], 'address' => ['@type' => 'PostalAddress', 'addressLocality' => $x['cidade'], 'addressCountry' => 'PT']],
      'performer' => ['@type' => 'MusicGroup', 'name' => $n, 'url' => site_base() . "/$a"], 'url' => $x['u'] ?: site_base() . "/$a"]
      + ($x['g'] ? ['isAccessibleForFree' => true] : []);
  }
  $c .= '</ul>';
}
if (!empty($hi['h'])) {
  $c .= '<h2>História</h2>';
  foreach ($hi['h'] as $i => [$tit, $ps]) $c .= ($i === 0 && preg_match('~^hist[oó]ria$~iu', $tit) ? '' : '<h3>' . $h($tit) . '</h3>') . implode('', array_map(fn($p) => '<p>' . $h($p) . '</p>', $ps));
  $c .= $cred;
}
if (!empty($hi['f'])) {
  $c .= '<h2>Ao longo dos anos</h2>';
  foreach ($hi['f'] as [$f, $ano, $au, $lic, $lu])
    $c .= '<figure><a href="https://commons.wikimedia.org/wiki/File:' . $h(rawurlencode(str_replace(' ', '_', $f))) . '" rel="noopener"><img src="https://commons.wikimedia.org/wiki/Special:FilePath/' . $h(rawurlencode($f)) . '?width=480" alt="' . $h("$n em $ano") . '" loading="lazy" width="480"></a><figcaption>' . (int)$ano . ($au ? ' · ' . $h($au) : '') . ' · ' . $h($lic) . ' · Wikimedia Commons</figcaption></figure>';
}
if (!empty($hi['o'])) {
  if (empty($hi['f'])) $c .= '<h2>Fotografias</h2>';
  foreach ($hi['o'] as [$src, $ano, $au, $lic, $lu, $pag])
    $c .= '<figure><a href="' . $h($pag) . '" rel="noopener"><img src="' . $h($src) . '" alt="' . $h($n . ($ano ? " em $ano" : '')) . '" loading="lazy"></a><figcaption>' . ($ano ? (int)$ano . ' · ' : '') . ($au ? $h($au) . ' · ' : '') . $h($lic) . '</figcaption></figure>';
}
if (!empty($hi['m'])) {
  $c .= '<h2>Membros</h2><ul>';
  foreach ($hi['m'] as [$mn, $mq, $mi, $mf]) $c .= '<li>' . $h($mn) . (($mi || $mf) ? ' (' . implode('–', array_filter([$mi, $mf])) . ')' : '') . '</li>';
  $c .= '</ul>';
}
// discos e membros do Discogs (data/discos/NN.json, NN = id % 32), como discogsHtml() em app.js
$dx = !empty($v['dg']) ? (ler_json(sprintf('%s/discos/%02d.json', $dados, $v['dg'] % 32), [])[$v['dg']] ?? []) : [];
$dis = $dx['d'] ?? [];
if (empty($hi['m'])) foreach (['m' => 'Membros', 'gr' => 'Fez parte de'] as $k => $t) if (!empty($dx[$k])) $c .= "<h2>$t</h2><ul>" . implode('', array_map(fn($x) => '<li>' . $h($x) . '</li>', array_slice($dx[$k], 0, 30))) . '</ul>';
if ($dis) $c .= '<h2>Discos</h2><ul>' . implode('', array_map(fn($x) => '<li>' . ($x[0] ? (int)$x[0] . ' · ' : '') . $h($x[1]) . (!empty($x[2]) ? ' · ' . $h($x[2]) : '') . '</li>', array_slice($dis, 0, 60))) . '</ul>';
if ($dx) $c .= '<p><small>Data provided by <a href="https://www.discogs.com/artist/' . (int)$v['dg'] . '" rel="noopener">Discogs</a></small></p>';
$fes = seo_festivais_do($a);
if ($fes) $c .= '<h2>Festivais</h2><ul>' . implode('', array_map(fn($k, $x) => '<li><a href="/festival/' . $h($k) . '">' . $h($x[0] . ' ' . $x[1]) . '</a> · ' . $h($x[2]) . '</li>', array_keys($fes), $fes)) . '</ul>';
if (empty($v['fim'])) $c .= '<p><a href="/' . $h($a) . '/dossie">Dossiê de imprensa e contacto para programadores</a></p>';
$G = ler_generos();
$gl = array_values(array_unique(array_filter(array_merge([$G['a'][$a] ?? ''], $G['m'][$a] ?? []), fn($k) => isset($G['f'][$k]))));
if ($gl) $c .= '<p>Géneros: ' . implode(' · ', array_map(fn($k) => '<a href="/genero/' . $k . '">' . $h($G['f'][$k]) . '</a>', $gl)) . '</p>';
// onde ouvir (data/ouvir.json), concertos passados (data/arquivo.json) e músicos parecidos (data/generos.json)
$ouv = (ler_json("$dados/ouvir.json", [])[$a] ?? []);
foreach (['sp', 'bc', 'yt'] as $k) if (!empty($v[$k])) $ouv[$k] = $v[$k];
$OUV = ['sp' => ['Spotify', 'https://open.spotify.com/artist/%s'], 'bc' => ['Bandcamp', 'https://%s.bandcamp.com/'], 'yt' => ['YouTube', 'https://www.youtube.com/channel/%s'],
  'am' => ['Apple Music', 'https://music.apple.com/pt/artist/%s'], 'dz' => ['Deezer', 'https://www.deezer.com/artist/%s'], 'sc' => ['SoundCloud', 'https://soundcloud.com/%s']];
$ouvir = [];
foreach ($OUV as $k => [$lab, $fmt]) if (!empty($ouv[$k])) $ouvir[$lab] = preg_match('~^https?://~', $ouv[$k]) ? $ouv[$k] : sprintf($fmt, $ouv[$k]);
if ($ouvir) {
  $c .= '<h2>Ouvir</h2><ul>';
  foreach ($ouvir as $lab => $u) $c .= '<li><a href="' . $h($u) . '" rel="noopener">' . $h($lab) . '</a></li>';
  $c .= '</ul>';
}
$hoje = date('Y-m-d');
// lançamentos dos últimos 120 dias e anunciados (data/lancamentos.json)
$lan = array_filter(ler_json("$dados/lancamentos.json", [])['l'] ?? [], fn($x) => in_array($a, $x['a'], true) && $x['d'] > date('Y-m-d', strtotime('-120 days')));
if ($lan) {
  $TL = ['a' => 'Álbum', 'e' => 'EP', 's' => 'Single', 'o' => 'Disco'];
  $c .= '<h2>Lançamentos recentes</h2><ul>';
  foreach ($lan as $x) $c .= '<li>' . $h($x['t']) . ' · ' . ($TL[$x['ty']] ?? 'Disco') . ' · ' . ($x['d'] > $hoje ? 'sai a ' : '') . (int)substr($x['d'], 8) . ' de ' . $M[(int)substr($x['d'], 5, 2)] . ' de ' . substr($x['d'], 0, 4) . '</li>';
  $c .= '</ul><p><a href="/lancamentos">Todos os lançamentos novos</a></p>';
}
$arq = ler_json("$dados/arquivo.json", []);
$passados = []; $vistos = [];
// concertos passados do setlist.fm (data/alinhamentos/NN.json), com o último alinhamento
$sf = ler_json(sprintf('%s/alinhamentos/%02d.json', $dados, array_sum(array_map('ord', str_split($a))) % 32), [])[$a] ?? [];
foreach ($sf['l'] ?? [] as $e) { $vistos[$e[0] . '|' . mb_strtolower($e[2] ?: $e[1])] = 1; $passados[] = [$e[0], $e[1], $e[2]]; }
$ult = current(array_filter($sf['l'] ?? [], fn($e) => !empty($e[6])));
if ($ult) {
  $c .= '<h2>Último alinhamento</h2><p>' . (int)substr($ult[0], 8) . ' de ' . $M[(int)substr($ult[0], 5, 2)] . ' de ' . substr($ult[0], 0, 4) . ' · ' . $h(trim($ult[1] . ', ' . $ult[2], ', ')) . '</p><ol>';
  foreach ($ult[6] as [$enc, $ms]) foreach ($ms as $m) $c .= '<li>' . $h(is_array($m) ? $m[0] . ' (de ' . $m[1] . ')' : $m) . '</li>';
  $c .= '</ol><p><small>Alinhamentos: <a href="https://www.setlist.fm/" rel="noopener">setlist.fm</a></small></p>';
}
foreach ($arq[$a] ?? [] as $e) { $k = $e[0] . '|' . mb_strtolower($e[2] ?: $e[1]); if ($e[0] < $hoje && !isset($vistos[$k])) { $vistos[$k] = 1; $passados[] = $e; } }
if ($passados) {
  usort($passados, fn($x, $y) => strcmp($y[0], $x[0]));
  $c .= '<h2>Já tocou em</h2><ul>';
  foreach (array_slice($passados, 0, 30) as [$d, $sala, $terra])
    $c .= '<li>' . (int)substr($d, 8) . ' de ' . $M[(int)substr($d, 5, 2)] . ' de ' . substr($d, 0, 4) . ' · ' . $h(trim($sala . ($terra && $terra !== $sala ? ", $terra" : ''), ', ')) . '</li>';
  $c .= '</ul>';
}
$gen = ler_generos();
if (!empty($gen['a'][$a])) {
  $gs = fn($s) => array_values(array_filter(array_merge([$gen['a'][$s] ?? ''], $gen['m'][$s] ?? [])));
  $meus = $gs($a); $ter = mb_strtolower($v['terra'] ?? ''); $par = [];
  foreach ($gen['a'] as $s => $g0) {
    if ($s === $a || !isset($artistas[$s])) continue;
    $os = $gs($s); $p = 0;
    if ($os[0] === $meus[0]) $p += 3; elseif (in_array($meus[0], $os) || in_array($os[0], $meus)) $p += 2;
    $p += count(array_intersect(array_slice($os, 1), array_slice($meus, 1)));
    if (!$p) continue;
    if ($ter && mb_strtolower($artistas[$s]['terra'] ?? '') === $ter) $p += 1.5;
    if (isset($arq[$s])) $p += 1;
    if (!empty($artistas[$s]['wp'])) $p += 1;
    if (!empty($artistas[$s]['sp']) || !empty($artistas[$s]['bc'])) $p += 0.5;
    if (!empty($artistas[$s]['img'])) $p += 0.5;
    if (!empty($artistas[$s]['fim'])) $p -= 1;
    $par[$s] = $p + (crc32($a . $s) % 100) / 1000;
  }
  arsort($par);
  if ($par) {
    $c .= '<h2>Músicos parecidos</h2><ul>';
    foreach (array_slice(array_keys($par), 0, 10) as $s) $c .= '<li><a href="/' . $h($s) . '">' . $h($artistas[$s]['n']) . '</a></li>';
    $c .= '</ul>';
  }
}
$mesmo = array_values(array_filter([$v['web'] ?? '', !empty($v['ig']) ? 'https://www.instagram.com/' . $v['ig'] : '', !empty($v['fb']) ? 'https://www.facebook.com/' . $v['fb'] : '',
  !empty($v['sp']) ? 'https://open.spotify.com/artist/' . $v['sp'] : '', !empty($v['q']) ? 'https://www.wikidata.org/wiki/' . $v['q'] : '', !empty($v['mb']) ? 'https://musicbrainz.org/artist/' . $v['mb'] : '']));
$mesmo = array_values(array_unique(array_merge($mesmo, array_values($ouvir))));
// Sem datas marcadas, o título e o resumo dizem só o que a página tem mesmo (nada de «agenda 2027»).
if (!$prox) {
  $tem = array_filter([$passados ? 'concertos' : '', $dis ? 'discos' : '', $ouvir ? 'onde ouvir' : '', !empty($hi['h']) || !empty($hi['t']) ? 'história' : '']);
  if (!$passados && empty($v['fim'])) $tem[] = 'concertos';
  $tem = array_slice(array_values($tem), 0, 3);
  $titulo = "$n: " . ($tem ? (count($tem) > 1 ? implode(', ', array_slice($tem, 0, -1)) . ' e ' : '') . end($tem) : 'música portuguesa') . ' · Musitu';
  $f = [];
  $ds = array_values(array_filter(array_column($dis, 0)));
  if ($dis) $f[] = count($dis) . (count($dis) === 1 ? ' disco' : ' discos') . ($ds ? (min($ds) === max($ds) ? ' (' . min($ds) . ')' : ' (' . min($ds) . ' a ' . max($ds) . ')') : '') . ', como «' . mb_substr($dis[count($dis) - 1][1], 0, 50) . '»';
  if ($passados) $f[] = 'último concerto a ' . (int)substr($passados[0][0], 8) . ' de ' . $M[(int)substr($passados[0][0], 5, 2)] . ' de ' . substr($passados[0][0], 0, 4) . (($passados[0][2] ?: $passados[0][1]) ? ' em ' . ($passados[0][2] ?: $passados[0][1]) : '');
  if ($idade && !$mor) array_unshift($f, "$idade anos, nasceu " . $dpt($nas));
  $desc = $n . ($gl ? ' (' . mb_strtolower($G['f'][$gl[0]]) . (!empty($v['terra']) ? ', ' . $v['terra'] : '') . ')' : (!empty($v['terra']) ? " ({$v['terra']})" : '')) . ($f ? ': ' . implode('; ', $f) : '') . '.'
    . (empty($v['fim']) ? ' Sem concertos marcados neste momento: segue para saberes do próximo.' : '');
}
$ld = ['@context' => 'https://schema.org', '@type' => $nas ? ['Person', 'MusicGroup'] : 'MusicGroup', 'name' => $n, 'url' => site_base() . "/$a", 'sameAs' => $mesmo] + ($nas ? ['birthDate' => $nas] : []) + ($mor ? ['deathDate' => $mor] : []) + ($foto($v) ? ['image' => $foto($v)] : []) + ($bio ? ['description' => $bio] : (!empty($hi['t'][0]) ? ['description' => $hi['t'][0]] : [])) + (!empty($hi['ini']) ? ['foundingDate' => (string)$hi['ini']] : []) + (!empty($hi['f']) ? ['image' => array_values(array_filter(array_merge([$foto($v)], array_map(fn($x) => 'https://commons.wikimedia.org/wiki/Special:FilePath/' . rawurlencode($x[0]) . '?width=800', array_slice($hi['f'], -3)))))] : []) + ($eventos ? ['event' => array_slice($eventos, 0, 30)] : []) + ($gl ? ['genre' => array_map(fn($k) => $G['f'][$k], $gl)] : []);
casca($titulo, $desc, "/$a", $c, $ld, $foto($v) ?: ($hi['o'][0][0] ?? ''));
