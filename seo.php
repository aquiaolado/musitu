<?php
// Páginas para o Google (verificação na Search Console: google56db59c89a8fdb65.html na raiz): cada concerto (/concerto/id), cada género (/genero/nome) e cada concelho (/terra/nome),
// com dados estruturados schema.org (MusicEvent) para os concertos aparecerem nas pesquisas.
// Junta as três listas de concertos como a aplicação (assets/app.js) e guarda o resultado uma vez por dia.

function seo_norm($s) {
  $s = (string)$s;
  if (class_exists('Normalizer')) $s = preg_replace('~\p{Mn}+~u', '', Normalizer::normalize($s, Normalizer::FORM_D));
  return mb_strtolower($s);
}
function seo_slug($s) { return trim(preg_replace('~[^a-z0-9]+~', '-', seo_norm($s)), '-'); }
// O mesmo número que hash() em assets/app.js, para o concerto ter o mesmo endereço no site e na aplicação.
function seo_hash($t) {
  $a = 7;
  foreach (preg_split('//u', (string)$t, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
    $u = mb_convert_encoding($ch, 'UTF-16BE', 'UTF-8');
    $a = ($a * 31 + ((ord($u[0]) << 8) | ord($u[1]))) & 0xFFFFFFFF;
  }
  return base_convert((string)$a, 10, 36);
}

// Todos os concertos futuros, com o id, os músicos e a sala. Recalcula quando os dados mudam.
function seo_dados() {
  static $D = null; if ($D) return $D;
  $dados = __DIR__ . '/data';
  $fx = ["$dados/concertos.json", "$dados/concertos_fontes.json", "$dados/concertos_musicos.json", "$dados/artistas.json"];
  $fx[] = pasta_privada() . '/aprovadas.json';  // correções dos músicos («cancelado», «não é nosso»)
  $chave = md5(implode('|', array_map(fn($f) => @filemtime($f) . ':' . @filesize($f), $fx)) . '|' . date('Y-m-d') . '|v10');
  $cache = pasta_privada() . '/seo_cache.json';
  $D = ler_json($cache, []);
  if (($D['k'] ?? '') === $chave) return $D;

  $hoje = date('Y-m-d');
  $dc = ler_json($fx[0], []); $df = ler_json($fx[1], []); $dm = ler_json($fx[2], []);
  // dia em que a fonte o mostrou pela última vez (os das fontes trazem o seu; os outros são da recolha desse dia)
  foreach ([&$dc, &$df, &$dm] as &$dd) foreach ($dd['concertos'] ?? [] as $i => $c) $dd['concertos'][$i]['vf'] = ($c['vf'] ?? '') ?: ($dd['gerado'] ?? '');
  unset($dd);
  $A = ler_json($fx[3], ['artistas' => []])['artistas'] ?? [];
  $C = $dc['concertos'] ?? []; $S = $dc['salas'] ?? [];
  $curta = fn($c) => substr(preg_replace('~[^a-z0-9]~', '', seo_norm($c['n'])), 0, 22);
  $ja = []; foreach ($C as $i => $c) foreach ($c['d'] as $d) $ja["$d|" . $curta($c)] = $i;
  foreach ($df['concertos'] ?? [] as $c) {
    $k = $c['d'][0] . '|' . $curta($c);
    if (isset($ja[$k])) { if (!empty($c['x']) && empty($c['xq'])) $c['xq'] = $c['f'] ?? ''; seo_herda($C[$ja[$k]], $c); continue; }  // já está: fica o estado que esta fonte der
    if (empty($df['salas'][$c['l']])) continue;
    $ja[$k] = count($C); $S[$c['l']] = $df['salas'][$c['l']]; $C[] = $c;
  }
  // ligar aos músicos pelo nome (como na aplicação)
  $nomes = [];
  foreach ($A as $k => $v) {
    if (!empty($v['fim'])) continue;
    $n = trim(seo_norm($v['n'])); if (mb_strlen($n) < 5) continue;
    $varias = preg_match('~\s~u', $n) && mb_strlen($n) >= 6; $q = preg_quote($n, '~');
    $nomes[] = [$k, $n, $varias ? "~(^|[^a-z0-9])$q([^a-z0-9]|$)~u" : "~^$q\s*([-–—:|,(/+&]|e\s|$)~u", $varias];
  }
  $porArt = [];
  foreach ($C as &$c) {
    $c['ar'] = array_values(array_filter($c['a'] ?? [], fn($a) => isset($A[$a])));
    $t = seo_norm($c['n'] . ' ' . ($c['s'] ?? '')); $t1 = trim(seo_norm($c['n']));
    foreach ($nomes as [$k, $n, $re, $varias]) {
      $alvo = $varias ? $t : $t1;
      if (strpos($alvo, $n) === false || in_array($k, $c['ar'], true)) continue;
      if (preg_match($re, $alvo)) $c['ar'][] = $k;
    }
    foreach ($c['ar'] as $a) $porArt[$a][] = $c['d'];
  }
  unset($c);
  foreach ($dm['concertos'] ?? [] as $c) {
    $a = $c['a'][0] ?? ''; if (!isset($A[$a])) continue;
    $tem = false; foreach ($porArt[$a] ?? [] as $ds) if (in_array($c['d'][0], $ds, true)) $tem = true;
    if ($tem) continue;
    $S[$c['l']] = $dm['salas'][$c['l']]; $c['ar'] = [$a]; $C[] = $c; $porArt[$a][] = $c['d'];
  }
  // correções dos próprios músicos, como na aplicação
  foreach (ler_json($fx[4], []) as $a => $ap) foreach ($ap['esconder'] ?? [] as $e) {
    $k = $e['d'] . '|' . mb_strtolower(trim((string)$e['sala']));
    foreach ($C as $i => $c) {
      if (!in_array($a, $c['ar'], true) || !in_array($e['d'], $c['d'], true) || mb_strtolower(trim($S[$c['l']]['n'] ?? '')) !== mb_strtolower(trim((string)$e['sala']))) continue;
      if ($e['m'] === 'cancelado') { $C[$i]['x'] = 'cancelado'; $C[$i]['xq'] = $A[$a]['n'] ?? ''; continue; }  // fica, marcado como cancelado
      $C[$i]['ar'] = array_values(array_diff($c['ar'], [$a]));
      if (!$C[$i]['ar'] && ($c['f'] ?? '') === 'o próprio músico') unset($C[$i]);
    }
  }
  $C = array_values($C);
  // o mesmo concerto de duas fontes (mesmos dias, sala e músicos ou nome): fica um só
  $visto = []; $lista = [];
  foreach ($C as $i => $c) {
    $s = $S[$c['l']] ?? [];
    $ar = $c['ar']; sort($ar);
    $k = implode(',', $c['d']) . '|' . (substr(preg_replace('~[^a-z0-9]~', '', seo_norm($s['n'] ?? '')), 0, 10) ?: seo_norm($s['c'] ?? '')) . '|'
       . ($ar ? implode('+', $ar) : substr(preg_replace('~[^a-z0-9]~', '', seo_norm($c['n'])), 0, 18));
    if (isset($visto[$k])) {  // fica o que tem imagem, preço ou página do Lagenda, como na aplicação
      $o = $visto[$k]; $m = fn($z) => [!empty($z['i']), !empty($z['p']), !empty($z['pg'])];
      if ($m($c) > $m($C[$o])) { unset($lista[$C[$o]['_id'] ?? '']); $c['b'] = ($c['b'] ?? '') ?: ($C[$o]['b'] ?? ''); seo_herda($c, $C[$o]); $C[$o] = $c; $c['_o'] = $o; } else { if (($id0 = $C[$o]['_id'] ?? '') && isset($lista[$id0])) { if (!empty($c['b']) && !$lista[$id0]['b']) $lista[$id0]['b'] = $c['b']; seo_herda($lista[$id0], $c); } continue; }
    } else $visto[$k] = $i;
    $fut = array_values(array_filter($c['d'], fn($d) => $d >= $hoje));
    if (!$fut || !$s) continue;
    $id = ($c['pg'] ?? '') ?: preg_replace('~[^a-z0-9-]~i', '', $c['l'] . '-' . seo_hash($c['n'] . $c['d'][0]));
    $C[$c['_o'] ?? $i]['_id'] = $id;
    $terra = $s['c'] ?: (seo_concelho($s) ?: $s['n']);  // sem terra na fonte: o concelho, e não o nome da sala
    if ($terra === mb_strtolower($terra)) $terra = mb_convert_case($terra, MB_CASE_TITLE);
    $terra = preg_replace_callback('~ (De|Da|Do|Dos|Das|E) ~u', fn($m) => ' ' . mb_strtolower($m[1]) . ' ', $terra);
    $lista[$id] = ['n' => $c['n'], 'd' => $fut, 'h' => $c['h'] ?? '', 'p' => $c['p'] ?? '', 'g' => !empty($c['g']), 'b' => empty($c['g']) ? ($c['b'] ?? '') : '', 'i' => $c['i'] ?? '',
      'u' => ($c['u'] ?? '') ?: (($c['pg'] ?? '') ? "https://lagenda.pt/e/{$c['pg']}.html" : ''), 'ar' => $c['ar'], 'cat' => $c['c'] ?? [],
      'sala' => $s['n'] ?? '', 'cid' => $terra, 't' => seo_slug($terra), 'dist' => $s['dist'] ?? '',
      'lat' => $s['lat'] ?? null, 'lon' => $s['lon'] ?? null, 'web' => $s['web'] ?? '', 'mor' => $s['mor'] ?? '',
      'l' => $c['l'], 'ss' => seo_sala_slug($s), 'conc' => seo_concelho($s),
      'x' => $c['x'] ?? '', 'xq' => ($c['xq'] ?? '') ?: (($c['f'] ?? '') ?: (($c['pg'] ?? '') ? 'Lagenda' : '')), 'dm' => $c['dm'] ?? [], 'vf' => $c['vf'] ?? '', 'f' => ($c['f'] ?? '') ?: (($c['pg'] ?? '') ? 'Lagenda' : '')];
  }
  seo_juntar($lista);
  uasort($lista, fn($x, $y) => strcmp($x['d'][0], $y['d'][0]));
  $D = ['k' => $chave, 'c' => $lista];
  gravar_json($cache, $D);
  seo_registar($lista);
  return $D;
}

// Registo de todos os concertos que já tiveram página (musitu_privado/seo_ids.json): o endereço depende do título e da sala,
// por isso muda quando a fonte os reescreve. Com o registo, o endereço antigo leva ao novo e os concertos passados
// continuam a ter página, em vez de «não encontrado». 'm' = dia da última mudança a sério (para o lastmod do sitemap).
// data/concertos_antigos.json tem os endereços de 10 dez 2026 a 1 jan 2027, tirados do histórico do repositório.
const SEO_REG = ['n', 'd', 'h', 'sala', 'cid', 't', 'dist', 'conc', 'ss', 'ar'];
function seo_registo() {
  $f = pasta_privada() . '/seo_ids.json';
  return is_file($f) ? ler_json($f, []) : ler_json(__DIR__ . '/data/concertos_antigos.json', []);
}
function seo_registar($lista) {
  $R = seo_registo(); $hoje = date('Y-m-d'); $novo = !$R;
  foreach ($lista as $id => $x) {
    $e = array_intersect_key($x, array_flip(SEO_REG)) + ['x' => $x['x'] ?? '']; $o = $R[$id] ?? null;
    $e['m'] = $o['m'] ?? ($novo ? '' : $hoje);
    // dias que já passaram não contam como mudança
    if ($o) { $dias = fn($z) => array_values(array_filter($z['d'], fn($d) => $d >= $hoje)); foreach (['n', 'h', 'sala', 'x'] as $k) if (($o[$k] ?? '') !== $e[$k]) $e['m'] = $hoje; if ($dias($o) !== $dias($e)) $e['m'] = $hoje; }
    $R[$id] = $e;
  }
  $lim = date('Y-m-d', strtotime('-400 days'));
  gravar_json(pasta_privada() . '/seo_ids.json', array_filter($R, fn($e) => end($e['d']) >= $lim));
}
// O mesmo concerto com endereço novo (a fonte mudou o título ou a sala), pelas mesmas regras que juntam repetidos.
function seo_sucessor($e) {
  $hoje = date('Y-m-d');
  $e['d'] = array_values(array_filter($e['d'], fn($d) => $d >= $hoje));
  if (!$e['d']) return '';
  $e += ['i' => '', 'p' => '', 'u' => '', 'b' => '', 'x' => '', 'vf' => '', 'dm' => []];
  foreach (seo_dados()['c'] as $id => $x) {
    if (!array_intersect($e['d'], $x['d'])) continue;
    $y = $x; $y['d'] = $e['d'];
    if ($e['conc'] && $e['conc'] === $x['conc']) $y['dist'] = $e['dist'];
    $T = ['velho' => $e, 'novo' => $y]; seo_juntar($T);
    if (count($T) === 1) return (string)$id;
  }
  return '';
}

// O mesmo concerto de duas fontes: se uma diz que foi cancelado ou mudou de data, fica dito; «confirmado» é o mais recente (como herda() em app.js).
function seo_herda(&$fica, $sai) {
  foreach (['x', 'xq', 'dm'] as $k) if (empty($fica[$k]) && !empty($sai[$k])) $fica[$k] = $sai[$k];
  if (($sai['vf'] ?? '') > ($fica['vf'] ?? '')) $fica['vf'] = $sai['vf'];
}
// Estado de um concerto em texto: «Cancelado», «Adiado», «Data mudada (antes: 12 de dezembro)».
function seo_estado($x, $en = false) {
  if (($x['x'] ?? '') === 'cancelado') return $en ? 'Cancelled' : 'Cancelado';
  if (($x['x'] ?? '') === 'adiado') return $en ? 'Postponed' : 'Adiado';
  if (!empty($x['dm'])) return $en ? 'Date changed (was ' . implode(', ', array_map(fn($d) => date('j M', strtotime($d)), $x['dm'])) . ')'
    : 'Data mudada (antes: ' . implode(', ', array_map(fn($d) => seo_data($d, false), $x['dm'])) . ')';
  return '';
}
// «Confirmado na fonte a 15 de dezembro de 2026»
function seo_confirmado($x, $en = false) {
  if (empty($x['vf'])) return '';
  return $en ? 'Last confirmed at the source on ' . date('j F Y', strtotime($x['vf'])) : 'Confirmado na fonte a ' . seo_data($x['vf']);
}

// Concelho de uma sala, igual a concelhos() em assets/app.js: freguesias de Lisboa e Porto, nome da terra ou da sala,
// ou o centro de concelho mais perto (até 40 km). Se mudar lá, mudar aqui (o endereço /sala/<nome> depende disto).
function seo_concelho($s) {
  static $CON = null, $FREG = null;
  if ($CON === null) {
    $CON = []; foreach (ler_json(__DIR__ . '/data/concelhos.json', []) as [$n, $la, $lo]) $CON[seo_norm($n)] = [$n, $la, $lo];
    $FREG = [];
    foreach (['Lisboa' => 'Ajuda,Alcântara,Alvalade,Areeiro,Arroios,Avenidas Novas,Beato,Belém,Benfica,Campo de Ourique,Campolide,Carnide,Estrela,Lumiar,Marvila,Misericórdia,Olivais,Parque das Nações,Penha de França,Santa Clara,Santa Maria Maior,Santo António,São Domingos de Benfica,São Vicente,Campo Grande,Chiado,Baixa,Bairro Alto,Alfama,Graça,Cais do Sodré,Saldanha',
      'Porto' => 'Bonfim,Campanhã,Paranhos,Ramalde,Aldoar,Foz do Douro,Nevogilde,Lordelo do Ouro,Massarelos,Cedofeita,Santo Ildefonso,Sé,Miragaia,São Nicolau,Vitória,Ribeira,Boavista'] as $c => $t)
      foreach (explode(',', $t) as $f) $FREG[seo_norm($f)] = $c;
  }
  $c = preg_replace('~\s*\(.*\)$~', '', seo_norm($s['c'] ?? '')); $parts = explode(',', seo_norm($s['n'] ?? '')); $n = trim(end($parts));
  $r = (isset($FREG[$c]) && (empty($s['dist']) || $s['dist'] === $FREG[$c])) ? $FREG[$c] : '';
  $r = $r ?: ($CON[$c][0] ?? $CON[$n][0] ?? $CON[seo_norm($s['n'] ?? '')][0] ?? '');
  if (!$r && !empty($s['lat'])) {
    $md = 1e9;
    foreach ($CON as [$k, $la, $lo]) {
      $ra = M_PI / 180; $x = sin(($la - $s['lat']) * $ra / 2) ** 2 + cos($s['lat'] * $ra) * cos($la * $ra) * sin(($lo - $s['lon']) * $ra / 2) ** 2;
      $d = 12742 * asin(sqrt($x)); if ($d < $md) { $md = $d; $r = $k; }
    }
    if ($md > 40) $r = '';
  }
  return $r;
}
// É uma sala a sério (e não só o nome de uma terra, como nas agendas das câmaras)?
function seo_e_sala($s) {
  $n = seo_norm(trim($s['n'] ?? '')); if ($n === '') return false;
  static $CON = null; $CON ??= array_flip(array_map(fn($x) => seo_norm($x[0]), ler_json(__DIR__ . '/data/concelhos.json', [])));
  return !isset($CON[$n]) && $n !== seo_norm($s['c'] ?? '') && $n !== seo_norm($s['dist'] ?? '');
}
// Endereço da sala: /sala/<nome>-<concelho> (o mesmo em assets/app.js, slugSala). A mesma sala vinda de fontes diferentes fica junta.
function seo_sala_slug($s) {
  if (!seo_e_sala($s)) return '';
  $a = seo_slug(preg_replace('~\s*\([^)]*\)\s*$~', '', $s['n'])); $b = seo_slug(seo_concelho($s) ?: ($s['dist'] ?? ''));
  if ($a === '' || $a === $b) return '';
  return $b && strpos("-$a-", "-$b-") === false ? "$a-$b" : $a;
}
// Ligações para juntar ao calendário: Google Calendar e ficheiro .ics (calendario.php, para Apple, Outlook e outros).
function seo_cal($n, $d, $h, $onde, $u = '') {
  $m = preg_match('~(\d{1,2})h(\d{2})?~', (string)$h, $mm);
  $dt = str_replace('-', '', $d);
  $dates = $m ? sprintf('%sT%02d%02d00/%sT%02d%02d00', $dt, $mm[1], $mm[2] ?? 0, $dt, min(23, $mm[1] + 2), $mm[2] ?? 0) : $dt . '/' . date('Ymd', strtotime("$d +1 day"));
  $g = 'https://calendar.google.com/calendar/render?' . http_build_query(['action' => 'TEMPLATE', 'text' => $n, 'dates' => $dates, 'ctz' => 'Europe/Lisbon', 'location' => $onde, 'details' => 'Visto no Musitu' . ($u ? " · $u" : '')]);
  $i = '/calendario.php?' . http_build_query(array_filter(['n' => $n, 'd' => $d, 'h' => $h, 'o' => $onde, 'u' => $u]));
  return [$g, $i];
}

// Segunda passagem, como na aplicação (app.js): o mesmo concerto com títulos e salas escritos de outra maneira em
// fontes diferentes («Black Heritage Choir» no CCB, Belém / «BLACK HERITAGE GOSPEL CHOIR» no CCB, Lisboa).
// Mesmo dia e distrito; na mesma terra ou sala chegam 60% das palavras do título, em terras diferentes são precisas 2.
function seo_juntar(&$L) {
  static $VAZ = null;
  $VAZ ??= array_flip(explode(' ', 'concerto concertos natal de do da dos das the and e o a os as em no na com para pelo pela um uma ano novo fim gala noite tarde especial ao vivo live tour anos musica musicas espetaculo seg ter qua qui sex sab dom'));
  $pal = function ($t) use ($VAZ) {
    $t = preg_replace('~\d{1,2}[-./ ]\w{3,}[-./ ]\d{2,4}~', ' ', seo_norm($t));
    return array_values(array_unique(array_filter(preg_split('~[^a-z0-9]+~', $t), fn($w) => strlen($w) >= 3 && !isset($VAZ[$w]) && !ctype_digit($w))));
  };
  $igual = fn($a, $b) => $a === $b || (strlen($a) >= 4 && strlen($b) >= 4 && (str_starts_with($a, $b) || str_starts_with($b, $a))) || (strlen($a) >= 6 && strlen($b) >= 6 && substr($a, 0, 5) === substr($b, 0, 5));
  $comuns = function ($x, $y) use ($igual) { $n = 0; foreach ($x as $a) foreach ($y as $b) if ($igual($a, $b)) { $n++; break; } return $n; };
  $horas = function ($h) { preg_match_all('~(\d{1,2})\s*(?:h|:)\s*(\d\d)?~', (string)$h, $m, PREG_SET_ORDER); return array_values(array_unique(array_map(fn($x) => (int)$x[1] * 60 + (int)($x[2] ?? 0), $m))); };
  $grupos = [];
  foreach ($L as $id => $x) $grupos[$x['d'][0] . '|' . seo_norm($x['dist'] ?: $x['cid'])][] = $id;
  foreach ($grupos as $ids) {
    $n = count($ids); if ($n < 2) continue;
    for ($i = 0; $i < $n; $i++) for ($j = $i + 1; $j < $n; $j++) {
      if (!isset($L[$ids[$i]], $L[$ids[$j]])) continue;
      $x = $L[$ids[$i]]; $y = $L[$ids[$j]];
      [$cu, $lo] = count($x['d']) <= count($y['d']) ? [$ids[$i], $ids[$j]] : [$ids[$j], $ids[$i]];
      if (array_diff($L[$cu]['d'], $L[$lo]['d'])) continue;
      $partilham = $x['ar'] && $y['ar'] && array_intersect($x['ar'], $y['ar']);
      $mesmaTerra = seo_norm($x['cid']) === seo_norm($y['cid']);
      $hx = $horas($x['h']); $hy = $horas($y['h']);
      if ($hx && $hy && !array_intersect($hx, $hy) && !($partilham && $mesmaTerra)) continue;
      $px = $pal($x['n']); $py = $pal($y['n']); $sx = $pal($x['sala']); $sy = $pal($y['sala']);
      $soTerra = fn($z) => seo_norm($z['sala']) === seo_norm($z['cid']) || !$z['sala'];
      $mesmaSala = !$soTerra($x) && !$soTerra($y) && (seo_norm($x['sala']) === seo_norm($y['sala']) || ($sx && $sy && $comuns($sx, $sy) / min(count($sx), count($sy)) >= 0.5));
      $c = ($px && $py) ? $comuns($px, $py) : 0;
      $mesmos = ($mesmaTerra || $mesmaSala)
        ? ($partilham || (($px && $py) ? $c / min(count($px), count($py)) >= 0.6 : $mesmaSala))
        : ($c >= 2 && $c / min(count($px), count($py)) >= 0.6);
      if (!$mesmos) continue;
      $melhor = fn($z) => [!empty($z['i']), !empty($z['p'])];
      if (count($x['d']) !== count($y['d'])) [$fica, $sai] = [$lo, $cu];
      elseif (!$px !== !$py) [$fica, $sai] = $px ? [$ids[$i], $ids[$j]] : [$ids[$j], $ids[$i]];
      else [$fica, $sai] = $melhor($y) > $melhor($x) ? [$ids[$j], $ids[$i]] : [$ids[$i], $ids[$j]];
      $L[$fica]['ar'] = array_values(array_unique(array_merge($L[$fica]['ar'], $L[$sai]['ar'])));
      foreach (['i', 'p', 'h', 'u', 'b'] as $k) if (empty($L[$fica][$k]) && !empty($L[$sai][$k])) $L[$fica][$k] = $L[$sai][$k];
      seo_herda($L[$fica], $L[$sai]);
      unset($L[$sai]);
    }
  }
}

// Dados estruturados de um concerto: um evento (ou um por dia, quando os dias não são seguidos).
function seo_eventos($id, $x, $A) {
  $base = site_base();
  $tz = new DateTimeZone('Europe/Lisbon');
  $hora = preg_match('~^(\d{1,2})h(\d{2})?~', $x['h'], $m) ? sprintf('%02d:%02d', $m[1], $m[2] ?? 0) : '';
  $quando = function ($d) use ($hora, $tz) { return $hora ? (new DateTime("$d $hora", $tz))->format('c') : $d; };
  $ds = $x['d'];
  $seguidos = count($ds) > 1 && (strtotime(end($ds)) - strtotime($ds[0])) / 86400 == count($ds) - 1;
  $blocos = $seguidos ? [[$ds[0], end($ds)]] : array_map(fn($d) => [$d, $d], array_slice($ds, 0, 10));
  $img = $x['i'];
  if (!$img) foreach ($x['ar'] as $a) if (!empty($A[$a]['img'])) { $img = 'https://commons.wikimedia.org/wiki/Special:FilePath/' . $A[$a]['img'] . '?width=1200'; break; }
  $lugar = ['@type' => 'Place', 'name' => $x['sala'] ?: $x['cid'],
    'address' => array_filter(['@type' => 'PostalAddress', 'streetAddress' => $x['mor'], 'addressLocality' => $x['cid'], 'addressRegion' => $x['dist'], 'addressCountry' => 'PT'])]
    + ($x['lat'] ? ['geo' => ['@type' => 'GeoCoordinates', 'latitude' => $x['lat'], 'longitude' => $x['lon']]] : []);
  $artistas = array_map(fn($a) => ['@type' => 'MusicGroup', 'name' => $A[$a]['n'], 'url' => "$base/$a"], array_values(array_filter($x['ar'], fn($a) => isset($A[$a]))));
  $preco = preco_minimo($x['p']);
  $oferta = $x['g'] ? ['@type' => 'Offer', 'price' => 0, 'priceCurrency' => 'EUR', 'url' => $x['u'] ?: "$base/concerto/$id"]
    : ($preco !== null || $x['u'] ? array_filter(['@type' => 'Offer', 'price' => $preco, 'priceCurrency' => $preco !== null ? 'EUR' : null, 'url' => $x['u'],
        'availability' => ($x['b'] ?? '') === 'esgotado' ? 'https://schema.org/SoldOut' : (($x['b'] ?? '') === 'ultimos' ? 'https://schema.org/LimitedAvailability' : null)], fn($v) => $v !== null && $v !== '') : null);
  $desc = $x['n'] . ' em ' . seo_onde($x) . ($x['g'] ? '. Entrada livre.' : '.');
  // estado dito pela fonte: cancelado, adiado ou com data mudada (Google mostra-o nos resultados)
  $estado = ($x['x'] ?? '') === 'cancelado' ? 'EventCancelled' : (($x['x'] ?? '') === 'adiado' ? 'EventPostponed' : (!empty($x['dm']) ? 'EventRescheduled' : 'EventScheduled'));
  $ev = [];
  foreach ($blocos as [$i, $f]) {
    $ev[] = array_filter(['@context' => 'https://schema.org', '@type' => 'MusicEvent', 'name' => $x['n'], 'description' => $desc,
      'startDate' => $quando($i), 'endDate' => $f !== $i ? $f : null,
      'eventStatus' => "https://schema.org/$estado", 'previousStartDate' => $estado === 'EventRescheduled' ? array_map($quando, $x['dm']) : null, 'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
      'location' => $lugar, 'image' => [$img ?: "$base/og.png"], 'performer' => $artistas ?: null, 'offers' => $oferta,
      'isAccessibleForFree' => $x['g'] ?: null,
      'organizer' => ['@type' => 'Organization', 'name' => $x['sala'] ?: $x['cid']] + ($x['web'] ? ['url' => $x['web']] : []),
      'url' => "$base/concerto/$id"], fn($v) => $v !== null);
  }
  return $ev;
}

// «em Lisboa», mas «no Porto», «na Covilhã»: concelhos que levam artigo.
function seo_artigo($t) {
  static $O = null, $A = null;
  $O ??= array_flip(['porto', 'funchal', 'seixal', 'barreiro', 'montijo', 'cartaxo', 'entroncamento', 'fundao', 'sabugal', 'bombarral', 'cadaval', 'crato', 'redondo', 'alandroal', 'gaviao', 'sardoal', 'marco de canaveses', 'peso da regua', 'nordeste', 'porto santo', 'porto moniz', 'corvo', 'alvito', 'porto de mos']);
  $A ??= array_flip(['amadora', 'maia', 'moita', 'covilha', 'guarda', 'nazare', 'lourinha', 'figueira da foz', 'batalha', 'mealhada', 'murtosa', 'lousa', 'trofa', 'chamusca', 'golega', 'serta', 'azambuja', 'ribeira grande', 'praia da vitoria', 'povoa de varzim', 'povoa de lanhoso', 'vidigueira', 'calheta', 'madalena', 'horta', 'ponta do sol', 'ribeira brava', 'lagoa', 'anadia', 'marinha grande', 'ericeira', 'vila nova de cerveira']);
  $k = trim(seo_norm($t));
  return isset($O[$k]) ? 'o' : (isset($A[$k]) ? 'a' : '');
}
function seo_em($t) { $a = seo_artigo($t); return ($a ? "n$a " : 'em ') . $t; }
function seo_de($t) { $a = seo_artigo($t); return ($a ? "d$a " : 'de ') . $t; }
// Títulos escritos todos em maiúsculas ficam mais legíveis no Google: «13º FESTIVAL…» → «13º Festival…».
function seo_titulo($t) {
  $up = preg_match_all('~\p{Lu}~u', $t); $lo = preg_match_all('~\p{Ll}~u', $t);
  if ($up < 6 || $lo * 4 > $up) return $t;
  $t = mb_convert_case(mb_strtolower($t), MB_CASE_TITLE);
  $t = preg_replace_callback('~(?<=\s)(De|Da|Do|Dos|Das|E|Em|No|Na|Com|O|A|Os|As|Para|Ao)(?=\s)~u', fn($m) => mb_strtolower($m[1]), $t);
  $t = preg_replace_callback('~(?<=\d)\p{Lu}~u', fn($m) => mb_strtolower($m[0]), $t);  // 13º, 2ª
  return preg_replace_callback('~\b[IVXLC][ivxlc]+\b~u', fn($m) => preg_match('~^M{0,3}(CM|CD|D?C{0,3})(XC|XL|L?X{0,3})(IX|IV|V?I{0,3})$~', mb_strtoupper($m[0])) ? mb_strtoupper($m[0]) : $m[0], $t);  // XIX
}

$GLOBALS['SEO_MESES'] = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
function seo_data($d, $ano = true) { $M = $GLOBALS['SEO_MESES']; return (int)substr($d, 8) . ' de ' . $M[(int)substr($d, 5, 2)] . ($ano ? ' de ' . substr($d, 0, 4) : ''); }
function seo_onde($x) { return seo_norm($x['sala']) === seo_norm($x['cid']) || !$x['sala'] ? $x['cid'] : trim($x['sala'] . ', ' . $x['cid'], ', '); }
function seo_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
// Uma linha de concerto com ligação para a sua página.
function seo_linha($id, $x) {
  $e = seo_estado($x);
  return '<li><a href="/concerto/' . seo_h($id) . '">' . seo_data($x['d'][0], false) . ($x['h'] ? ', ' . seo_h($x['h']) : '') . ' · ' . seo_h($x['n']) . '</a> · '
    . seo_h(seo_onde($x)) . ($e ? ' · <strong>' . seo_h($e) . '</strong>' : '') . '</li>';
}
// Listas de eventos para as páginas de concelho e de género: resumo com ligação para cada concerto.
function seo_lista_ld($itens, $titulo) {
  $base = site_base(); $l = []; $i = 1;
  foreach ($itens as $id => $x) $l[] = ['@type' => 'ListItem', 'position' => $i++, 'url' => "$base/concerto/$id"];
  return ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => $titulo, 'itemListElement' => $l];
}

function pagina_concerto($id) {
  $id = preg_replace('~[^a-zA-Z0-9-]~', '', (string)$id);
  $A = ler_json(__DIR__ . '/data/artistas.json', ['artistas' => []])['artistas'] ?? [];
  $L = seo_dados()['c'];
  $x = $L[$id] ?? null;
  if (!$x && ($e = seo_registo()[$id] ?? null)) {
    if ($s = seo_sucessor($e)) { header("Location: /concerto/$s", true, 301); return; }
    if (end($e['d']) < date('Y-m-d')) { pagina_concerto_passado($id, $e, $A, $L); return; }
  }
  if (!$x) { http_response_code(404); casca('Concerto não encontrado · Musitu', 'Este concerto já aconteceu ou saiu da agenda. Vê os próximos concertos no Musitu.', "/concerto/$id", '<h1>Concerto não encontrado</h1><p>Já aconteceu ou saiu da agenda. <a href="/#concertos">Ver os próximos concertos</a>.</p>'); return; }
  $onde = seo_onde($x);
  $dias = implode(', ', array_map('seo_data', array_slice($x['d'], 0, 6)));
  [$gcal, $ics] = seo_cal($x['n'], $x['d'][0], $x['h'], $onde, $x['u']);
  $c = '<h1>' . seo_h($x['n']) . '</h1><p>' . $dias . ($x['h'] ? ' · ' . seo_h($x['h']) : '') . '<br>'
     . ($x['ss'] ? '<a href="/sala/' . seo_h($x['ss']) . '">' . seo_h($x['sala']) . '</a>' . (seo_norm($x['sala']) !== seo_norm($x['cid']) ? ', ' . seo_h($x['cid']) : '') : seo_h($onde)) . '</p>'
     . (seo_estado($x) ? '<p><strong>' . seo_h(seo_estado($x)) . '</strong>' . ($x['x'] ? ', segundo ' . seo_h($x['xq'] ?: 'a fonte') : '') . '.</p>' : '')
     . ($x['g'] ? '<p>Entrada livre.</p>' : (($x['b'] || $x['p']) ? '<p>' . implode(' · ', array_filter([estado_bilhetes($x['b']), seo_h(preco_curto($x['p']))])) . '</p>' : ''))
     . ($x['u'] ? '<p><a href="' . seo_h($x['u']) . '" rel="nofollow">Bilhetes e informação</a></p>' : '')
     . '<p>Adicionar ao calendário: <a href="' . seo_h($gcal) . '" rel="nofollow">Google Calendar</a> · <a href="' . seo_h($ics) . '" rel="nofollow">Apple, Outlook e outros (.ics)</a></p>'
     . ($x['f'] ? '<p><small>Fonte: ' . seo_h($x['f']) . (seo_confirmado($x) ? ' · ' . seo_confirmado($x) : '') . '</small></p>' : '');
  if ($fs = seo_festival_de($id)) $c .= '<p>Faz parte do festival <a href="/festival/' . $fs . '">' . seo_h(seo_fest_lista()[$fs]['n']) . '</a>.</p>';
  $mus = array_values(array_filter($x['ar'], fn($a) => isset($A[$a])));
  if ($mus) $c .= '<h2>Músicos</h2><ul>' . implode('', array_map(fn($a) => '<li><a href="/' . seo_h($a) . '">' . seo_h($A[$a]['n']) . '</a></li>', $mus)) . '</ul>';
  $mais = array_slice(array_filter($L, fn($y, $k) => $k !== $id && $y['t'] === $x['t'], ARRAY_FILTER_USE_BOTH), 0, 10, true);
  if ($mais) $c .= '<h2>Mais concertos ' . seo_h(seo_em($x['cid'])) . '</h2><ul>' . implode('', array_map('seo_linha', array_keys($mais), $mais)) . '</ul><p><a href="/terra/' . seo_h($x['t']) . '">Música ' . seo_h(seo_em($x['cid'])) . '</a></p>';
  // o que se pesquisa: «nome + terra», «nome + bilhetes», «nome + data»
  $nm = $mus ? implode(', ', array_map(fn($a) => $A[$a]['n'], array_slice($mus, 0, 2))) : '';
  $desc = (seo_estado($x) ? seo_estado($x) . '. ' : '') . ($x['g'] ? 'Entrada livre. ' : '') . seo_data($x['d'][0]) . (count($x['d']) > 1 ? ' (e mais ' . (count($x['d']) - 1) . (count($x['d']) > 2 ? ' datas)' : ' data)') : '') . ($x['h'] ? ', ' . $x['h'] : '') . ", $onde."
        . ($nm && mb_stripos($x['n'], $nm) === false ? " Com $nm." : '') . (!$x['g'] && $x['b'] ? ' ' . estado_bilhetes($x['b']) . '.' : '') . ($x['p'] && !$x['g'] ? ' ' . ucfirst(rtrim(mb_substr(preco_curto($x['p']), 0, 40), '. ')) . '.' : '')
        . ($x['u'] ? ' Hora, bilhetes e mais concertos ' . seo_em($x['cid']) . '.' : ' Hora, morada e mais concertos ' . seo_em($x['cid']) . '.');
  $ev = seo_eventos($id, $x, $A);
  $tit = mb_strlen($x['n']) > 55 ? rtrim(mb_substr($x['n'], 0, 52)) . '…' : $x['n']; $tit = seo_titulo($tit);
  casca($tit . ' · ' . $x['cid'] . ', ' . seo_data($x['d'][0]) . ' · Musitu', $desc, "/concerto/$id", $c, count($ev) === 1 ? $ev[0] : $ev, $ev[0]['image'][0] ?? '');
}

// Concerto que já aconteceu: diz isso logo e mostra as próximas datas dos mesmos músicos e da mesma terra.
function pagina_concerto_passado($id, $e, $A, $L) {
  if ($e['conc'] && $e['t'] === seo_slug($e['sala'])) { $e['cid'] = $e['conc']; $e['t'] = seo_slug($e['conc']); }  // registos antigos com a sala em vez da terra
  $onde = seo_onde($e); $ult = end($e['d']); $mus = array_values(array_filter($e['ar'], fn($a) => isset($A[$a])));
  $c = '<h1>' . seo_h($e['n']) . '</h1><p>' . implode(', ', array_map('seo_data', array_slice($e['d'], 0, 6))) . ($e['h'] ? ' · ' . seo_h($e['h']) : '') . '<br>' . seo_h($onde) . '</p>'
     . '<p><strong>' . (($e['x'] ?? '') === 'cancelado' ? 'Este concerto foi cancelado' : 'Este concerto já aconteceu') . '.</strong></p>';
  foreach ($mus as $a) {
    $p = array_slice(array_filter($L, fn($y) => in_array($a, $y['ar'], true)), 0, 8, true);
    $lig = '<a href="/' . seo_h($a) . '">' . seo_h($A[$a]['n']) . '</a>';
    $c .= $p ? "<h2>Próximos concertos: $lig</h2><ul>" . implode('', array_map('seo_linha', array_keys($p), $p)) . '</ul>' : "<p>$lig ainda não tem outras datas marcadas.</p>";
  }
  $mais = array_slice(array_filter($L, fn($y) => $y['t'] === $e['t']), 0, 10, true);
  if ($mais) $c .= '<h2>Próximos concertos ' . seo_h(seo_em($e['cid'])) . '</h2><ul>' . implode('', array_map('seo_linha', array_keys($mais), $mais)) . '</ul><p><a href="/terra/' . seo_h($e['t']) . '">Música ' . seo_h(seo_em($e['cid'])) . '</a></p>';
  $tit = mb_strlen($e['n']) > 55 ? rtrim(mb_substr($e['n'], 0, 52)) . '…' : $e['n'];
  casca(seo_titulo($tit) . ' · ' . $e['cid'] . ', ' . seo_data($ult) . ' · Musitu', "Já aconteceu: " . seo_data($ult) . ", $onde. Vê as próximas datas" . ($mus ? ' de ' . $A[$mus[0]]['n'] : '') . ' e os concertos que aí vêm ' . seo_em($e['cid']) . '.',
    "/concerto/$id", $c, null, '', $ult < date('Y-m-d', strtotime('-45 days')));
}

function pagina_genero($g) {
  $g = preg_replace('~[^a-z0-9-]~', '', (string)$g);
  $dados = __DIR__ . '/data';
  $G = ler_generos();
  $nome = $G['f'][$g] ?? null;
  if (!$nome) { http_response_code(404); casca('Género não encontrado · Musitu', 'Os músicos portugueses por género.', "/genero/$g"); return; }
  $A = ler_json("$dados/artistas.json", ['artistas' => []])['artistas'] ?? [];
  $mus = [];
  foreach ($G['a'] ?? [] as $a => $f) if ($f === $g && isset($A[$a])) $mus[$a] = 2;
  foreach ($G['m'] ?? [] as $a => $fs) if (in_array($g, $fs, true) && isset($A[$a]) && !isset($mus[$a])) $mus[$a] = 1;
  $L = seo_dados()['c'];
  $con = array_slice(array_filter($L, fn($x) => array_intersect($x['ar'], array_keys($mus))), 0, 60, true);
  $tem = []; foreach ($L as $x) foreach ($x['ar'] as $a) $tem[$a] = 1;
  uksort($mus, fn($a, $b) => [isset($tem[$b]), $mus[$b], !empty($A[$b]['img'])] <=> [isset($tem[$a]), $mus[$a], !empty($A[$a]['img'])] ?: strcmp($A[$a]['n'], $A[$b]['n']));
  $c = '<h1>' . seo_h($nome) . '</h1><p>' . count($mus) . ' músicos e bandas portuguesas de ' . seo_h(mb_strtolower($nome)) . ($con ? ' e os próximos concertos' : '') . '.</p>';
  if ($con) $c .= '<h2>Próximos concertos</h2><ul>' . implode('', array_map('seo_linha', array_keys($con), $con)) . '</ul>';
  $c .= '<h2>Músicos</h2><ul>' . implode('', array_map(fn($a) => '<li><a href="/' . seo_h($a) . '">' . seo_h($A[$a]['n']) . '</a></li>', array_slice(array_keys($mus), 0, 400))) . '</ul>';
  $c .= '<p>Outros géneros: ' . implode(' · ', array_map(fn($k, $n) => '<a href="/genero/' . $k . '">' . seo_h($n) . '</a>', array_keys($G['f']), $G['f'])) . '</p>';
  $ex = implode(', ', array_map(fn($a) => $A[$a]['n'], array_slice(array_keys($mus), 0, 4)));
  $nc = count(array_filter($L, fn($x) => array_intersect($x['ar'], array_keys($mus))));
  casca("$nome: concertos " . date('Y') . " e músicos portugueses · Musitu",
    ($nc ? "$nc concertos de " . mb_strtolower($nome) . ' marcados em Portugal, o próximo a ' . seo_data(reset($con)['d'][0], false) . ' em ' . reset($con)['cid'] . '. ' : '')
    . count($mus) . " músicos e bandas, como $ex. Agenda sempre atualizada.", "/genero/$g", $c, $con ? seo_lista_ld($con, "Concertos de $nome") : null);
}

function pagina_terra($t) {
  $t = preg_replace('~[^a-z0-9-]~', '', (string)$t);
  $dados = __DIR__ . '/data';
  $A = ler_json("$dados/artistas.json", ['artistas' => []])['artistas'] ?? [];
  $x = ler_json("$dados/terras.json", [])[$t] ?? null;
  $L = seo_dados()['c'];
  $con = array_filter($L, fn($y) => $y['t'] === $t);
  // endereço antigo com o nome da sala em vez da terra (ex.: /terra/basilica-da-estrela)
  if (!$x && !$con) foreach (seo_registo() as $y) if ($y['t'] === $t && $y['conc'] && ($n = seo_slug($y['conc'])) !== $t) { header("Location: /terra/$n", true, 301); return; }
  if (!$x && !$con) { http_response_code(404); casca('Concelho não encontrado · Musitu', 'Concertos e músicos de Portugal.', "/terra/$t"); return; }
  $nome = $x['n'] ?? reset($con)['cid'];
  $mus = array_values(array_filter($x['m'] ?? [], fn($a) => isset($A[$a])));
  $c = '<h1>Música ' . seo_h(seo_em($nome)) . '</h1><p>' . ($con ? count($con) . ' concertos marcados' . ($mus ? ' e ' : '') : '') . ($mus ? count($mus) . ' músicos e bandas ' . seo_h(seo_de($nome)) : '') . '.</p>';
  if ($con) $c .= '<h2>Próximos concertos ' . seo_h(seo_em($nome)) . '</h2><ul>' . implode('', array_map('seo_linha', array_keys(array_slice($con, 0, 80, true)), array_slice($con, 0, 80, true))) . '</ul>';
  $salas = []; foreach ($con as $y) if ($y['ss']) $salas[$y['ss']] = $y['sala'];
  if ($salas) $c .= '<h2>Salas ' . seo_h(seo_em($nome)) . '</h2><p>' . implode(' · ', array_map(fn($k, $n) => '<a href="/sala/' . seo_h($k) . '">' . seo_h($n) . '</a>', array_keys($salas), $salas)) . '</p>';
  if ($mus) { $c .= '<h2>Músicos ' . seo_h(seo_de($nome)) . '</h2><ul>'; foreach (array_slice($mus, 0, 300) as $a) $c .= '<li><a href="/' . seo_h($a) . '">' . seo_h($A[$a]['n']) . '</a></li>'; $c .= '</ul>'; }
  $fes = array_filter(seo_fest_lista(), fn($f) => seo_slug($f['terra'] ?? '') === $t);
  if ($fes) $c .= '<h2>Festivais ' . seo_h(seo_em($nome)) . '</h2><p>' . implode(' · ', array_map(fn($k, $f) => '<a href="/festival/' . $k . '">' . seo_h($f['n']) . '</a>', array_keys($fes), $fes)) . '</p>';
  $meses = seo_meses($con);
  if ($meses) $c .= '<h2>Por mês</h2><p>' . implode(' · ', array_map(fn($m, $n) => '<a href="/terra/' . $t . '/' . $m . '">' . seo_h(seo_mes($m)) . "</a> ($n)", array_keys($meses), $meses)) . '</p>';
  $c = str_replace('</h1>', '</h1>' . seo_migalhas([['Concertos por terra', '/#concertos'], [$nome, '']]), $c);
  $desc = $con ? 'Agenda de concertos ' . seo_em($nome) . ': ' . (count($con) === 1 ? '1 marcado, a ' : count($con) . ' marcados, o próximo a ') . seo_data(reset($con)['d'][0], false) . ' (' . seo_titulo(reset($con)['n']) . '). Datas, salas e bilhetes.' . ($mus ? ' E ' . count($mus) . ' músicos e bandas do concelho.' : '')
               : 'Músicos, bandas, filarmónicas e coros ' . seo_de($nome) . ', e os próximos concertos no concelho.';
  $m2 = array_slice(array_keys($meses), 0, 2);
  $um = count(array_unique(array_map(fn($m) => substr($m, 0, 4), $m2))) === 1;
  $tit = $con ? 'Concertos ' . seo_em($nome) . ': agenda ' . implode(' e ', array_map(fn($m) => seo_mes($m, false) . ($um ? '' : ' ' . substr($m, 0, 4)), $m2)) . ($um ? ' ' . substr($m2[0], 0, 4) : '') . ' · Musitu'
              : 'Música ' . seo_em($nome) . ': músicos e bandas do concelho · Musitu';
  casca($tit, $desc, "/terra/$t", $c, $con ? seo_lista_ld(array_slice($con, 0, 80, true), "Concertos " . seo_em($nome)) : null);
}

// Meses com concertos (cada concerto conta no mês de cada dia futuro), por ordem.
function seo_meses($con) {
  $m = []; foreach ($con as $x) foreach (array_unique(array_map(fn($d) => substr($d, 0, 7), $x['d'])) as $k) $m[$k] = ($m[$k] ?? 0) + 1;
  ksort($m); return $m;
}
function seo_mes($m, $ano = true) { return $GLOBALS['SEO_MESES'][(int)substr($m, 5, 2)] . ($ano ? ' de ' . substr($m, 0, 4) : ''); }
// Caminho visível (Início › Terra › Mês) e os mesmos dados para o Google (BreadcrumbList).
function seo_migalhas($itens) {
  $l = ['<a href="/">Início</a>']; foreach ($itens as [$n, $u]) $l[] = $u ? '<a href="' . seo_h($u) . '">' . seo_h($n) . '</a>' : seo_h($n);
  return '<p style="font-size:.85em">' . implode(' › ', $l) . '</p>';
}
function seo_migalhas_ld($itens) {
  $base = site_base(); $l = [['@type' => 'ListItem', 'position' => 1, 'name' => 'Musitu', 'item' => "$base/"]]; $i = 2;
  foreach ($itens as [$n, $u]) $l[] = ['@type' => 'ListItem', 'position' => $i++, 'name' => $n] + ($u ? ['item' => $base . $u] : []);
  return ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $l];
}
// Terras e meses que valem uma página própria (para o sitemap): pelo menos 2 concertos nesse mês.
function seo_terra_meses() {
  $r = []; $por = [];
  foreach (seo_dados()['c'] as $x) $por[$x['t']][] = $x;
  foreach ($por as $t => $con) foreach (seo_meses($con) as $m => $n) if ($n >= 2) $r[] = "$t/$m";
  return $r;
}

// «Concertos em Lisboa em dezembro de 2026» (/terra/lisboa/2026-12): é assim que muita gente pesquisa.
function pagina_terra_mes($t, $m) {
  $t = preg_replace('~[^a-z0-9-]~', '', (string)$t);
  if (!preg_match('~^(\d{4})-(0[1-9]|1[0-2])$~', (string)$m)) { http_response_code(404); casca('Página não encontrada · Musitu', 'Concertos e músicos de Portugal.', "/terra/$t"); return; }
  $L = seo_dados()['c'];
  $todos = array_filter($L, fn($y) => $y['t'] === $t);
  $con = [];
  foreach ($todos as $id => $y) { $ds = array_values(array_filter($y['d'], fn($d) => substr($d, 0, 7) === $m)); if ($ds) $con[$id] = ['d' => $ds] + $y; }
  uasort($con, fn($a, $b) => strcmp($a['d'][0], $b['d'][0]));
  $x = ler_json(__DIR__ . '/data/terras.json', [])[$t] ?? null;
  if (!$todos && !$x) { http_response_code(404); casca('Concelho não encontrado · Musitu', 'Concertos e músicos de Portugal.', "/terra/$t/$m"); return; }
  $nome = $x['n'] ?? reset($todos)['cid'];
  $mes = seo_mes($m);
  $meses = seo_meses($todos);
  $em = seo_em($nome);
  $mig = [['Concertos ' . $em, "/terra/$t"], [ucfirst($mes), '']];
  $c = '<h1>Concertos ' . seo_h($em) . ' em ' . seo_h($mes) . '</h1>' . seo_migalhas($mig);
  if ($con) {
    $livres = count(array_filter($con, fn($y) => $y['g']));
    $salas = array_values(array_unique(array_filter(array_map(fn($y) => seo_norm($y['sala']) === seo_norm($y['cid']) ? '' : $y['sala'], $con))));
    $c .= '<p>' . count($con) . (count($con) === 1 ? ' concerto marcado ' : ' concertos marcados ') . seo_h($em) . ' em ' . seo_h(seo_mes($m, false)) . ($livres ? ", $livres de entrada livre" : '') . '.'
        . ($salas ? ' Em ' . seo_h(implode(', ', array_slice($salas, 0, 5))) . (count($salas) > 5 ? ' e outras salas' : '') . '.' : '') . '</p>';
    // agrupados por dia
    $dia = '';
    foreach ($con as $id => $y) {
      if ($y['d'][0] !== $dia) { $c .= ($dia ? '</ul>' : '') . '<h2>' . seo_h(seo_dia_semana($y['d'][0])) . '</h2><ul>'; $dia = $y['d'][0]; }
      $c .= seo_linha($id, $y);
    }
    $c .= '</ul>';
  } else $c .= '<p>Ainda não há concertos marcados ' . seo_h($em) . ' em ' . seo_h(seo_mes($m, false)) . '. <a href="/terra/' . $t . '">Ver todos os próximos concertos ' . seo_h($em) . '</a>.</p>';
  $outros = array_diff_key($meses, [$m => 1]);
  if ($outros) $c .= '<h2>Outros meses</h2><p>' . implode(' · ', array_map(fn($k, $n) => '<a href="/terra/' . $t . '/' . $k . '">' . seo_h(seo_mes($k)) . "</a> ($n)", array_keys($outros), $outros)) . '</p>';
  $c .= '<p><a href="/terra/' . $t . '">Música ' . seo_h($em) . ': todos os concertos e músicos do concelho</a></p>';
  // páginas sem concertos ou de meses passados não interessam ao Google
  $vazia = !$con || $m < date('Y-m');
  $prim = reset($con);
  $desc = $con ? count($con) . (count($con) === 1 ? ' concerto ' : ' concertos ') . $em . ' em ' . seo_mes($m, false) . ', a começar a ' . seo_data($prim['d'][0], false) . ' com ' . seo_titulo($prim['n']) . '. Datas, horas, salas e bilhetes, sempre atualizados.'
               : "Concertos $em em $mes: a agenda ainda está vazia. Vê os próximos concertos no concelho.";
  $ld = ['@context' => 'https://schema.org', '@graph' => [seo_migalhas_ld($mig)]];
  if ($con) { $il = seo_lista_ld(array_slice($con, 0, 100, true), "Concertos $em em $mes"); unset($il['@context']); $ld['@graph'][] = $il; }
  unset($ld['@graph'][0]['@context']);
  if ($vazia) { http_response_code($con ? 200 : 404); header('X-Robots-Tag: noindex, follow'); }
  casca("Concertos $em em $mes" . ($con ? ' (' . count($con) . ')' : '') . ' · Musitu', $desc, "/terra/$t/$m", $c, $ld);
}
function seo_dia_semana($d) {
  static $S = ['domingo', 'segunda-feira', 'terça-feira', 'quarta-feira', 'quinta-feira', 'sexta-feira', 'sábado'];
  return ucfirst($S[(int)date('w', strtotime($d))]) . ', ' . seo_data($d, false);
}

// Página de uma sala (/sala/<nome>-<concelho>): morada, mapa, próximos concertos e dados estruturados (MusicVenue).
function pagina_sala($k) {
  $k = preg_replace('~[^a-z0-9-]~', '', (string)$k);
  $A = ler_json(__DIR__ . '/data/artistas.json', ['artistas' => []])['artistas'] ?? [];
  $L = seo_dados()['c'];
  $con = array_filter($L, fn($y) => $y['ss'] === $k);
  if (!$con) { http_response_code(404); casca('Sala sem concertos marcados · Musitu', 'Os próximos concertos em Portugal, sala a sala.', "/sala/$k", '<h1>Sala sem concertos marcados</h1><p>Esta sala não tem concertos na agenda. <a href="/semana">Ver os concertos desta semana</a>.</p>'); return; }
  // os dados da sala: o nome mais comum e a morada, o site e as coordenadas de quem as tiver
  $nomes = array_count_values(array_column($con, 'sala')); arsort($nomes); $nome = array_key_first($nomes);
  $x = reset($con);
  foreach (['mor', 'web', 'lat', 'lon', 'dist'] as $f) foreach ($con as $y) if (!empty($y[$f])) { $x[$f] = $y[$f]; break; }
  $terra = $x['conc'] ?: $x['cid']; $ter = $x['t'];
  foreach ($L as $y) if ($y['t'] === seo_slug($terra)) { $ter = $y['t']; break; }
  $mapa = $x['lat'] ? 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($x['lat'] . ',' . $x['lon']) : 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode("$nome, $terra");
  $c = '<h1>' . seo_h($nome) . '</h1><p>' . seo_h(trim(($x['mor'] ? $x['mor'] . ', ' : '') . $terra . ($x['dist'] && seo_norm($x['dist']) !== seo_norm($terra) ? ' · ' . $x['dist'] : ''), ', ')) . '</p>'
     . '<p><a href="' . seo_h($mapa) . '" rel="nofollow">Como chegar</a>' . ($x['web'] ? ' · <a href="' . seo_h($x['web']) . '" rel="nofollow">Site da sala</a>' : '') . '</p>'
     . '<h2>Próximos concertos em ' . seo_h($nome) . ' (' . count($con) . ')</h2><ul>' . implode('', array_map('seo_linha', array_keys(array_slice($con, 0, 100, true)), array_slice($con, 0, 100, true))) . '</ul>';
  $outras = []; foreach ($L as $y) if (($y['conc'] ?: $y['cid']) === $terra && $y['ss'] && $y['ss'] !== $k) $outras[$y['ss']] = $y['sala'];
  if ($outras) $c .= '<h2>Outras salas em ' . seo_h($terra) . '</h2><p>' . implode(' · ', array_map(fn($a, $b) => '<a href="/sala/' . seo_h($a) . '">' . seo_h($b) . '</a>', array_keys(array_slice($outras, 0, 30, true)), array_slice($outras, 0, 30, true))) . '</p>';
  $c .= '<p><a href="/terra/' . seo_h($ter) . '">Música em ' . seo_h($terra) . '</a></p>';
  $ev = []; foreach (array_slice($con, 0, 20, true) as $id => $y) foreach (seo_eventos($id, $y, $A) as $e) { unset($e['@context']); $ev[] = $e; }
  $ld = ['@context' => 'https://schema.org', '@type' => 'MusicVenue', 'name' => $nome, 'url' => site_base() . "/sala/$k",
    'address' => array_filter(['@type' => 'PostalAddress', 'streetAddress' => $x['mor'], 'addressLocality' => $terra, 'addressRegion' => $x['dist'], 'addressCountry' => 'PT'])]
    + ($x['lat'] ? ['geo' => ['@type' => 'GeoCoordinates', 'latitude' => $x['lat'], 'longitude' => $x['lon']]] : []) + ($x['web'] ? ['sameAs' => [$x['web']]] : []) + ['event' => array_slice($ev, 0, 20)];
  $prox = reset($con);
  $desc = "Concertos em $nome, $terra: " . count($con) . (count($con) === 1 ? ' marcado' : ' marcados') . ', o próximo a ' . seo_data($prox['d'][0], false) . ' (' . $prox['n'] . '). Morada, mapa e bilhetes no Musitu.';
  casca("$nome · concertos e agenda · $terra · Musitu", $desc, "/sala/$k", $c, $ld);
}

// «Esta semana em Portugal» (/semana): os concertos dos próximos 7 dias, dia a dia. Feita para partilhar.
function seo_semana() {
  $L = seo_dados()['c']; $ini = date('Y-m-d'); $fim = date('Y-m-d', strtotime('+6 days'));
  $dias = [];
  foreach ($L as $id => $x) foreach ($x['d'] as $d) if ($d >= $ini && $d <= $fim) { $dias[$d][$id] = $x; break; }
  ksort($dias);
  // em cada dia: primeiro os que têm músicos portugueses com página, depois pela hora
  $hr = fn($x) => preg_match('~(\d{1,2})h(\d{2})?~', $x['h'], $m) ? (int)$m[1] * 60 + (int)($m[2] ?? 0) : 9999;
  foreach ($dias as &$l) uasort($l, fn($a, $b) => [!$a['ar'], $hr($a)] <=> [!$b['ar'], $hr($b)]);
  return [$ini, $fim, $dias];
}
function seo_intervalo($ini, $fim) {
  $M = $GLOBALS['SEO_MESES'];
  return substr($ini, 5, 2) === substr($fim, 5, 2) ? (int)substr($ini, 8) . ' a ' . seo_data($fim, false) : seo_data($ini, false) . ' a ' . seo_data($fim, false);
}
function pagina_semana() {
  [$ini, $fim, $dias] = seo_semana();
  $n = array_sum(array_map('count', $dias)); $W = ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'];
  $terras = []; foreach ($dias as $l) foreach ($l as $x) $terras[$x['cid']] = 1;
  $c = '<h1>Esta semana em Portugal</h1><p>' . $n . ' concertos de ' . seo_intervalo($ini, $fim) . ', em ' . count($terras) . ' terras.</p>';
  $todos = [];
  foreach ($dias as $d => $l) {
    $c .= '<h2>' . ucfirst($W[(int)date('w', strtotime($d))]) . ', ' . seo_data($d, false) . '</h2><ul>' . implode('', array_map('seo_linha', array_keys($l), $l)) . '</ul>';
    $todos += $l;
  }
  $A = ler_json(__DIR__ . '/data/artistas.json', ['artistas' => []])['artistas'] ?? [];
  $ex = []; foreach ($todos as $x) foreach ($x['ar'] as $a) if (isset($A[$a]) && count($ex) < 4) $ex[$a] = $A[$a]['n'];
  $desc = "$n concertos em Portugal de " . seo_intervalo($ini, $fim) . ($ex ? ', com ' . implode(', ', $ex) . ' e muito mais' : '') . '. A agenda da semana, dia a dia, no Musitu.';
  casca('Esta semana em Portugal: ' . $n . ' concertos, ' . seo_intervalo($ini, $fim) . ' · Musitu', $desc, '/semana', $c, seo_lista_ld(array_slice($todos, 0, 100, true), 'Concertos esta semana em Portugal'), site_base() . '/semana.png?' . $ini);
}

// Conteúdo da página inicial para quem a lê sem JavaScript: géneros, terras e próximos concertos.
function seo_inicio() {
  $dados = __DIR__ . '/data';
  $G = ler_json("$dados/generos.json", [])['f'] ?? [];
  $L = seo_dados()['c'];
  $ter = []; foreach ($L as $x) $ter[$x['t']] = [$x['cid'], ($ter[$x['t']][1] ?? 0) + 1];
  uasort($ter, fn($a, $b) => $b[1] <=> $a[1]);
  $c = '<h1>Musitu · os músicos portugueses e os seus concertos</h1>'
     . '<h2>Géneros</h2><p>' . implode(' · ', array_map(fn($k, $n) => '<a href="/genero/' . $k . '">' . seo_h($n) . '</a>', array_keys($G), $G)) . '</p>'
     . '<h2>Concertos por terra</h2><p>' . implode(' · ', array_map(fn($k, $v) => '<a href="/terra/' . $k . '">' . seo_h($v[0]) . '</a>', array_keys(array_slice($ter, 0, 40, true)), array_slice($ter, 0, 40, true))) . '</p>'
     . '<h2>Próximos concertos</h2><ul>' . implode('', array_map('seo_linha', array_keys(array_slice($L, 0, 40, true)), array_slice($L, 0, 40, true))) . '</ul>';
  $base = site_base();
  $ld = ['@context' => 'https://schema.org', '@graph' => [
    ['@type' => 'WebSite', '@id' => "$base/#site", 'url' => "$base/", 'name' => 'Musitu', 'inLanguage' => 'pt-PT', 'description' => 'O portal dos músicos portugueses e dos seus concertos.'],
    ['@type' => 'Organization', '@id' => "$base/#org", 'name' => 'Musitu', 'url' => "$base/", 'logo' => "$base/icone-512.png", 'slogan' => 'tu e os teus músicos']]];
  return [$c, $ld];
}

// Lançamentos novos (/lancamentos): discos e singles dos músicos portugueses, data/lancamentos.json (scripts/lancamentos.py)
function pagina_lancamentos() {
  $A = ler_json(__DIR__ . '/data/artistas.json', ['artistas' => []])['artistas'] ?? [];
  $l = array_values(array_filter(ler_json(__DIR__ . '/data/lancamentos.json', [])['l'] ?? [], fn($x) => array_filter($x['a'], fn($s) => isset($A[$s]))));
  $T = ['a' => 'Álbum', 'e' => 'EP', 's' => 'Single', 'o' => 'Disco'];
  $hoje = date('Y-m-d'); $sem = date('Y-m-d', strtotime('-7 days'));
  $quem = fn($x) => implode(', ', array_map(fn($s) => '<a href="/' . seo_h($s) . '">' . seo_h($A[$s]['n']) . '</a>', array_filter($x['a'], fn($s) => isset($A[$s]))));
  $linha = fn($x) => '<li>' . seo_data($x['d']) . ' · ' . $quem($x) . ': ' . seo_h($x['t']) . ' (' . ($T[$x['ty']] ?? 'Disco') . (!empty($x['v']) ? ' ao vivo' : '') . ')</li>';
  $breve = array_reverse(array_filter($l, fn($x) => $x['d'] > $hoje));
  $esta = array_filter($l, fn($x) => $x['d'] <= $hoje && $x['d'] > $sem);
  $antes = array_slice(array_filter($l, fn($x) => $x['d'] <= $sem), 0, 150);
  $c = '<h1>Lançamentos novos de músicos portugueses</h1><p>' . count($esta) . ' discos e singles saíram esta semana. Datas da MusicBrainz e do Discogs.</p>';
  if ($breve) $c .= '<h2>Para breve</h2><ul>' . implode('', array_map($linha, $breve)) . '</ul>';
  if ($esta) $c .= '<h2>Saiu esta semana</h2><ul>' . implode('', array_map($linha, $esta)) . '</ul>';
  if ($antes) $c .= '<h2>Antes</h2><ul>' . implode('', array_map($linha, $antes)) . '</ul>';
  $ex = []; foreach (array_merge($esta, $antes) as $x) { $s = $x['a'][0]; if (isset($A[$s]) && count($ex) < 4) $ex[$s] = $A[$s]['n']; }
  $base = site_base(); $itens = [];
  foreach (array_slice(array_merge($esta, $antes), 0, 60) as $i => $x) {
    $s = array_values(array_filter($x['a'], fn($s) => isset($A[$s])))[0];
    $itens[] = ['@type' => 'ListItem', 'position' => $i + 1, 'item' => ['@type' => 'MusicAlbum', 'name' => $x['t'], 'datePublished' => $x['d'],
      'byArtist' => ['@type' => 'MusicGroup', 'name' => $A[$s]['n'], 'url' => "$base/$s"]] + (!empty($x['c']) ? ['image' => "https://coverartarchive.org/release-group/{$x['mb']}/front-250"] : [])];
  }
  $ld = ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => 'Lançamentos novos de músicos portugueses', 'itemListElement' => $itens];
  casca('Lançamentos novos: discos e singles portugueses desta semana · Musitu', 'Os discos e singles novos dos músicos portugueses' . ($ex ? ', com ' . implode(', ', $ex) . ' e mais' : '') . '. Atualizado todos os dias no Musitu.', '/lancamentos', $c, $ld);
}

// ---------- Festivais (/festivais e /festival/<nome>; dados em data/festivais.json, feitos por scripts/festivais.py) ----------
function seo_fest_lista() {
  static $F = null;
  return $F ??= ler_json(__DIR__ . '/data/festivais.json', ['f' => []])['f'] ?? [];
}
// Início e fim de uma edição (d = intervalo, dias = dias soltos, mes = só o mês anunciado).
function seo_fest_ini_fim($e) {
  if (!empty($e['d'])) return [$e['d'][0], end($e['d'])];
  if (!empty($e['dias'])) return [$e['dias'][0], end($e['dias'])];
  if (!empty($e['mes'])) return [$e['mes'] . '-01', date('Y-m-t', strtotime($e['mes'] . '-01'))];
  return ['', ''];
}
// «8 a 10 de julho de 2027», «30 de julho a 2 de agosto de 2027», «8, 9 e 10 e 15 a 17 de julho», «julho de 2027».
function seo_fest_quando($e) {
  if (!empty($e['mes']) && empty($e['d']) && empty($e['dias'])) return seo_mes($e['mes']);
  if (!empty($e['dias'])) {
    $ds = $e['dias']; $mesmo = substr($ds[0], 0, 7) === substr(end($ds), 0, 7);
    $t = array_map(fn($d) => $mesmo ? (string)(int)substr($d, 8) : seo_data($d, false), $ds);
    $u = array_pop($t);
    return implode(', ', $t) . ' e ' . $u . ($mesmo ? ' de ' . seo_mes(substr($ds[0], 0, 7)) : ' de ' . substr($ds[0], 0, 4));
  }
  [$i, $f] = seo_fest_ini_fim($e);
  if (!$i) return '';
  if ($i === $f) return seo_data($i);
  $e2 = (strtotime($f) - strtotime($i)) / 86400 == 1 ? ' e ' : ' a ';
  if (substr($i, 0, 7) === substr($f, 0, 7)) return (int)substr($i, 8) . $e2 . seo_data($f);
  return seo_data($i, false) . $e2 . seo_data($f);
}
// A edição a mostrar: a próxima (ou a que está a decorrer); se não houver, a mais recente.
function seo_fest_edicao($f) {
  $hoje = date('Y-m-d'); $eds = $f['ed'] ?? []; ksort($eds);
  foreach ($eds as $y => $e) { [, $fim] = seo_fest_ini_fim($e); if ($fim >= $hoje) return [(string)$y, $e, true]; }
  if (!$eds) return ['', [], false];
  $y = array_key_last($eds); return [(string)$y, $eds[$y], false];
}
function seo_fest_onde($f) {
  $t = $f['terra'] ?? ''; $l = $f['local'] ?? '';
  return trim($l . ($t && seo_norm($t) !== seo_norm($l) && strpos(seo_norm($l), seo_norm($t)) === false ? ($l ? ', ' : '') . $t : ''), ', ');
}
// Concertos da agenda que fazem parte do festival: o nome (ou um dos «busca») no título, nos dias da edição.
function seo_fest_concertos($f, $e) {
  $termos = $f['busca'] ?? [];
  $n = trim(preg_replace('~[^a-z0-9&]+~', ' ', seo_norm($f['n'])));
  if (!$termos && (mb_strlen($n) >= 8 && strpos($n, ' ') !== false)) $termos = [$n];
  if (!$termos) return [];
  [$i, $fim] = seo_fest_ini_fim($e);
  $r = [];
  foreach (seo_dados()['c'] as $id => $x) {
    $t = ' ' . trim(preg_replace('~[^a-z0-9&]+~', ' ', seo_norm($x['n']))) . ' ';
    $ok = false; foreach ($termos as $q) if (strpos($t, ' ' . trim(preg_replace('~[^a-z0-9&]+~', ' ', seo_norm($q))) . ' ') !== false) { $ok = true; break; }
    if (!$ok) continue;
    if ($i && !array_filter($x['d'], fn($d) => $d >= date('Y-m-d', strtotime("$i -1 day")) && $d <= date('Y-m-d', strtotime("$fim +1 day")))) continue;
    $r[$id] = $x;
  }
  return $r;
}
// Festivais onde um músico português está no cartaz da próxima edição (para a página do músico).
function seo_festivais_do($a) {
  $r = [];
  foreach (seo_fest_lista() as $s => $f) {
    [$y, $e, $prox] = seo_fest_edicao($f);
    if (!$prox) continue;
    foreach ($e['cartaz'] ?? [] as [$n, $k]) if ($k === $a) { $r[$s] = [$f['n'], $y, seo_fest_quando($e), seo_fest_ini_fim($e)[0]]; break; }
  }
  uasort($r, fn($x, $z) => strcmp($x[3], $z[3]));
  return $r;
}
// Festival a que pertence um concerto (para a página do concerto).
function seo_festival_de($id) {
  foreach (seo_fest_lista() as $s => $f) {
    [$y, $e] = seo_fest_edicao($f);
    if ($e && isset(seo_fest_concertos($f, $e)[$id])) return $s;
  }
  return '';
}
function seo_fest_nome($n, $a, $A) { return $a && isset($A[$a]) ? '<a href="/' . seo_h($a) . '">' . seo_h($n) . '</a>' : seo_h($n); }
function seo_fest_fontes($e) {
  $l = [];
  foreach ($e['fontes'] ?? [] as $u) { $h = preg_replace('~^www\.~', '', parse_url($u, PHP_URL_HOST) ?: ''); if ($h) $l[] = '<a href="' . seo_h($u) . '" rel="nofollow noopener">' . seo_h($h) . '</a>'; }
  return $l ? '<p style="font-size:.85em">Datas e cartaz anunciados: ' . implode(' · ', $l) . '. Podem mudar: confirma no site do festival antes de comprar bilhete.</p>' : '';
}

function pagina_festival($s) {
  $s = preg_replace('~[^a-z0-9-]~', '', (string)$s);
  $F = seo_fest_lista(); $f = $F[$s] ?? null;
  if (!$f) { http_response_code(404); casca('Festival não encontrado · Musitu', 'Os festivais de música em Portugal.', "/festival/$s", '<h1>Festival não encontrado</h1><p><a href="/festivais">Ver todos os festivais</a>.</p>'); return; }
  $A = ler_json(__DIR__ . '/data/artistas.json', ['artistas' => []])['artistas'] ?? [];
  [$y, $e, $prox] = seo_fest_edicao($f);
  $quando = $e ? seo_fest_quando($e) : ''; $onde = seo_fest_onde($f); $t = $f['terra'] ?? '';
  $ondeH = seo_h($f['local'] ?? '') . ($t ? (($f['local'] ?? '') ? ', ' : '') . '<a href="/terra/' . seo_slug($t) . '">' . seo_h($t) . '</a>' : '');
  if (!$t && !($f['local'] ?? '')) $ondeH = '';
  $cart = $e['cartaz'] ?? [];
  $pt = array_values(array_filter($cart, fn($c) => $c[1] && isset($A[$c[1]])));
  $con = $e ? seo_fest_concertos($f, $e) : [];
  // portugueses: os do cartaz e os dos concertos do festival já na agenda
  $ja = array_column($pt, 1);
  foreach ($con as $x) foreach ($x['ar'] as $a) if (isset($A[$a]) && !in_array($a, $ja, true)) { $ja[] = $a; $pt[] = [$A[$a]['n'], $a]; }
  $mig = [['Festivais', '/festivais'], [$f['n'], '']];
  $c = '<h1>' . seo_h($f['n']) . ($y && $prox ? ' ' . $y : '') . '</h1>' . seo_migalhas($mig)
     . '<p>' . ($quando ? ($prox ? seo_h(ucfirst($quando)) : 'Última edição anunciada: ' . seo_h($quando)) : 'Datas da próxima edição ainda por anunciar.') . ($ondeH ? '<br>' . $ondeH : '') . '</p>'
     . (!empty($f['site']) ? '<p><a href="' . seo_h($f['site']) . '" rel="nofollow noopener">Site oficial e bilhetes</a></p>' : '')
     . (!empty($f['desde']) ? '<p>Desde ' . (int)$f['desde'] . '.</p>' : '');
  if ($pt) $c .= '<h2>Músicos portugueses no cartaz</h2><ul>' . implode('', array_map(fn($x) => '<li>' . seo_fest_nome($x[0], $x[1], $A) . '</li>', $pt)) . '</ul>';
  if (!empty($e['por_dia'])) {
    $c .= '<h2>Cartaz' . ($y ? " $y" : '') . ' por dia</h2>';
    foreach ($e['por_dia'] as $d => $ns) $c .= '<h3>' . seo_h(seo_dia_semana($d)) . '</h3><p>' . implode(' · ', array_map(fn($x) => seo_fest_nome($x[0], $x[1], $A), $ns)) . '</p>';
    $resto = array_filter($cart, function ($x) use ($e) { foreach ($e['por_dia'] as $ns) foreach ($ns as $z) if ($z[0] === $x[0]) return false; return true; });
    if ($resto) $c .= '<h3>Dia por anunciar</h3><p>' . implode(' · ', array_map(fn($x) => seo_fest_nome($x[0], $x[1], $A), $resto)) . '</p>';
  } elseif ($cart) $c .= '<h2>Cartaz' . ($y ? " $y" : '') . '</h2><p>' . implode(' · ', array_map(fn($x) => seo_fest_nome($x[0], $x[1], $A), $cart)) . '</p>';
  elseif ($prox) $c .= '<p>O cartaz ainda não foi anunciado. Esta página atualiza-se sozinha quando sair.</p>';
  if ($con) $c .= '<h2>Na agenda</h2><ul>' . implode('', array_map('seo_linha', array_keys($con), $con)) . '</ul>';
  if ($e) $c .= seo_fest_fontes($e);
  if (!empty($f['wp'])) $c .= '<p><a href="https://pt.wikipedia.org/wiki/' . seo_h(rawurlencode(str_replace(' ', '_', $f['wp']))) . '" rel="noopener">' . seo_h($f['n']) . ' na Wikipédia</a></p>';
  // outros festivais no mesmo mês
  $mes = $e ? substr(seo_fest_ini_fim($e)[0], 0, 7) : ''; $out = [];
  if ($mes) foreach ($F as $k => $g) { if ($k === $s) continue; [$gy, $ge, $gp] = seo_fest_edicao($g); if ($gp && substr(seo_fest_ini_fim($ge)[0], 0, 7) === $mes) $out[$k] = $g['n']; }
  if ($out) $c .= '<h2>Outros festivais em ' . seo_h(seo_mes($mes, false)) . '</h2><p>' . implode(' · ', array_map(fn($k, $n) => '<a href="/festival/' . $k . '">' . seo_h($n) . '</a>', array_keys($out), $out)) . '</p>';
  $c .= '<p><a href="/festivais">Todos os festivais de música em Portugal</a></p>';
  // dados estruturados: Festival (só com datas da próxima edição)
  $base = site_base();
  $img = !empty($f['img']) ? 'https://commons.wikimedia.org/wiki/Special:FilePath/' . rawurlencode($f['img']) . '?width=1200' : '';
  if (!$img) foreach ($pt as $x) if (!empty($A[$x[1]]['img'])) { $img = 'https://commons.wikimedia.org/wiki/Special:FilePath/' . $A[$x[1]]['img'] . '?width=1200'; break; }
  $ld = ['@context' => 'https://schema.org', '@graph' => [seo_migalhas_ld($mig)]]; unset($ld['@graph'][0]['@context']);
  if ($prox && $e && $onde) {
    [$i, $fim] = seo_fest_ini_fim($e);
    if (!empty($e['mes']) && empty($e['d']) && empty($e['dias'])) { $i = $e['mes']; $fim = $e['mes']; }
    $ld['@graph'][] = array_filter(['@type' => 'Festival', 'name' => $f['n'] . " $y", 'startDate' => $i, 'endDate' => $fim,
      'eventStatus' => 'https://schema.org/EventScheduled', 'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
      'location' => ['@type' => 'Place', 'name' => $f['local'] ?: $t, 'address' => array_filter(['@type' => 'PostalAddress', 'addressLocality' => $t, 'addressRegion' => $f['dist'] ?? '', 'addressCountry' => 'PT'])],
      'image' => [$img ?: "$base/og.png"], 'description' => $f['n'] . " $y: " . $quando . ", $onde.",
      'performer' => $cart ? array_map(fn($x) => ['@type' => 'MusicGroup', 'name' => $x[0]] + ($x[1] && isset($A[$x[1]]) ? ['url' => "$base/{$x[1]}"] : []), $cart) : null,
      'offers' => !empty($f['site']) ? ['@type' => 'Offer', 'url' => $f['site']] : null,
      'url' => "$base/festival/$s"], fn($v) => $v !== null && $v !== '');
  }
  $nomes = array_map(fn($x) => $x[0], $cart);
  $desc = $f['n'] . ($y && $prox ? " $y" : '') . ': ' . ($quando && $prox ? $quando : 'datas por anunciar') . ($onde ? ", $onde" : '') . '. '
        . ($nomes ? 'Cartaz: ' . implode(', ', array_slice($nomes, 0, 5)) . (count($nomes) > 5 ? ' e mais ' . (count($nomes) - 5) : '') . '. ' : ($prox ? 'Cartaz por anunciar. ' : ''))
        . ($pt ? 'Portugueses: ' . implode(', ', array_map(fn($x) => $x[0], array_slice($pt, 0, 4))) . '.' : 'Datas, local, cartaz e bilhetes no Musitu.');
  if (!$prox && !$cart && !$con) header('X-Robots-Tag: noindex, follow');  // página ainda vazia
  casca($f['n'] . ($y && $prox ? " $y: cartaz, datas e bilhetes" : ': cartaz, datas e bilhetes') . ' · Musitu', $desc, "/festival/$s", $c, $ld, $img);
}

function pagina_festivais() {
  $F = seo_fest_lista(); $A = ler_json(__DIR__ . '/data/artistas.json', ['artistas' => []])['artistas'] ?? [];
  $prox = []; $sem = [];
  foreach ($F as $s => $f) { [$y, $e, $p] = seo_fest_edicao($f); if ($p) $prox[$s] = [$f, $y, $e, seo_fest_ini_fim($e)[0]]; else $sem[$s] = $f; }
  uasort($prox, fn($a, $b) => strcmp($a[3], $b[3]));
  $anos = array_values(array_unique(array_map(fn($x) => $x[1], $prox)));
  $titulo = 'Festivais de música em Portugal' . ($anos ? ' ' . implode(' e ', array_slice($anos, 0, 2)) : '');
  $c = '<h1>' . seo_h($titulo) . '</h1><p>' . count($prox) . ' festivais com datas anunciadas: cartaz, local e os músicos portugueses de cada um.</p>';
  $mes = '';
  foreach ($prox as $s => [$f, $y, $e, $i]) {
    $m = substr($i, 0, 7);
    if ($m !== $mes) { $c .= ($mes ? '</ul>' : '') . '<h2>' . seo_h(ucfirst(seo_mes($m))) . '</h2><ul>'; $mes = $m; }
    $npt = count(array_filter($e['cartaz'] ?? [], fn($x) => $x[1] && isset($A[$x[1]])));
    $c .= '<li><a href="/festival/' . $s . '">' . seo_h($f['n']) . '</a> · ' . seo_h(seo_fest_quando($e)) . (seo_fest_onde($f) ? ' · ' . seo_h(seo_fest_onde($f)) : '') . ($npt ? " · $npt " . ($npt === 1 ? 'português' : 'portugueses') . ' no cartaz' : '') . '</li>';
  }
  if ($mes) $c .= '</ul>';
  if ($sem) $c .= '<h2>Datas por anunciar</h2><p>' . implode(' · ', array_map(fn($k, $f) => '<a href="/festival/' . $k . '">' . seo_h($f['n']) . '</a>', array_keys($sem), $sem)) . '</p>';
  $base = site_base(); $l = []; $i = 1;
  foreach ($prox as $s => $x) $l[] = ['@type' => 'ListItem', 'position' => $i++, 'url' => "$base/festival/$s", 'name' => $x[0]['n']];
  $ex = implode(', ', array_map(fn($x) => $x[0]['n'], array_slice($prox, 0, 4)));
  casca("$titulo: datas e cartazes · Musitu", count($prox) . " festivais de música em Portugal com datas anunciadas, como $ex. Cartaz, local, bilhetes e os músicos portugueses de cada um.",
    '/festivais', $c, ['@context' => 'https://schema.org', '@type' => 'ItemList', 'name' => $titulo, 'itemListElement' => $l]);
}

// Cities for visitors: English name and the slug of the Portuguese /terra/ page. Matched by municipality (concelho).
const EN_CIDADES = [
  'lisbon' => ['Lisbon', 'lisboa', 'Lisboa'], 'porto' => ['Porto', 'porto', 'Porto'], 'coimbra' => ['Coimbra', 'coimbra', 'Coimbra'],
  'braga' => ['Braga', 'braga', 'Braga'], 'faro' => ['Faro', 'faro', 'Faro'], 'funchal' => ['Funchal (Madeira)', 'funchal', 'Funchal'],
  'evora' => ['Évora', 'evora', 'Évora'], 'aveiro' => ['Aveiro', 'aveiro', 'Aveiro'], 'guimaraes' => ['Guimarães', 'guimaraes', 'Guimarães'],
  'sintra' => ['Sintra', 'sintra', 'Sintra'], 'cascais' => ['Cascais', 'cascais', 'Cascais'], 'lagos' => ['Lagos', 'lagos', 'Lagos'],
  'albufeira' => ['Albufeira', 'albufeira', 'Albufeira'], 'portimao' => ['Portimão', 'portimao', 'Portimão'], 'loule' => ['Loulé', 'loule', 'Loulé'],
  'tavira' => ['Tavira', 'tavira', 'Tavira'], 'ponta-delgada' => ['Ponta Delgada (Azores)', 'ponta-delgada', 'Ponta Delgada'],
  'setubal' => ['Setúbal', 'setubal', 'Setúbal'], 'viseu' => ['Viseu', 'viseu', 'Viseu'], 'leiria' => ['Leiria', 'leiria', 'Leiria'],
  'viana-do-castelo' => ['Viana do Castelo', 'viana-do-castelo', 'Viana do Castelo'], 'obidos' => ['Óbidos', 'obidos', 'Óbidos'],
  'almada' => ['Almada', 'almada', 'Almada'], 'matosinhos' => ['Matosinhos', 'matosinhos', 'Matosinhos'],
];
// Página em inglês equivalente a uma página portuguesa (hreflang em casca()): concerto, cidade, fado e início.
function en_par($caminho) {
  if (http_response_code() !== 200 && http_response_code() !== false) return '';
  if ($caminho === '/') return '/en';
  if ($caminho === '/genero/fado') return '/en/fado';
  if (preg_match('~^/concerto/([a-zA-Z0-9-]+)$~', $caminho, $m)) return '/en/concert/' . $m[1];
  if (preg_match('~^/terra/([a-z0-9-]+)$~', $caminho, $m)) foreach (EN_CIDADES as $k => $v) if ($v[1] === $m[1]) return "/en/$k";
  return '';
}
// Fado: the title or description says so, or a fado artist plays (data/generos.json).
function en_e_fado($x) {
  static $G = null; $G ??= ler_generos();
  if (preg_match('~\bfados?\b|\bfadistas?\b~u', seo_norm($x['n']))) return true;
  foreach ($x['ar'] as $a) if (($G['a'][$a] ?? '') === 'fado') return true;
  return false;
}
