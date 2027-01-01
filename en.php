<?php
// Musitu in English: a simple version of the concert listings and fado for visitors (searches such as «fado Lisbon tonight»
// or «concerts Porto this weekend"). Not a translation of the whole site: the hub (/en), cities (/en/lisbon), fado (/en/fado,
// /en/fado/lisbon) and each concert (/en/concert/<id>), with hreflang to the Portuguese pages, structured data and sitemap.
// Same data as the Portuguese pages (seo_dados() in seo.php). Concert titles stay as the sources write them.
require __DIR__ . '/comum.php';
require __DIR__ . '/seo.php';

$hoje = date('Y-m-d');
$L = seo_dados()['c'];
$A = ler_json(__DIR__ . '/data/artistas.json', ['artistas' => []])['artistas'] ?? [];

if (isset($_GET['c'])) { en_concerto($_GET['c']); exit; }
$fado = isset($_GET['fado']);
$cid = preg_replace('~[^a-z-]~', '', (string)($_GET['city'] ?? ''));
if ($cid !== '' && !isset(EN_CIDADES[$cid])) { en_404(); exit; }
en_lista($cid, $fado);

// ---------------------------------------------------------------- pages

function en_lista($cid, $fado) {
  global $L, $hoje;
  $base = site_base();
  $nome = $cid ? EN_CIDADES[$cid][0] : 'Portugal';
  $em = $cid ? "in $nome" : 'in Portugal';
  $todos = array_filter($L, fn($x) => (!$cid || en_na_cidade($x, $cid)) && (!$fado || en_e_fado($x)));
  [$fi, $ff] = en_fim_de_semana();
  $lim = date('Y-m-d', strtotime('+30 days'));
  $hojeL = array_filter($todos, fn($x) => in_array($hoje, $x['d'], true));
  uasort($hojeL, fn($a, $b) => [en_hora($a['h']) === '', (int)en_hora($a['h']) < 6, sprintf('%05s', en_hora($a['h']))] <=> [en_hora($b['h']) === '', (int)en_hora($b['h']) < 6, sprintf('%05s', en_hora($b['h']))]);
  $fds = array_filter($todos, fn($x, $k) => !isset($hojeL[$k]) && array_filter($x['d'], fn($d) => $d >= $fi && $d <= $ff), ARRAY_FILTER_USE_BOTH);
  $mais = array_filter($todos, fn($x, $k) => !isset($hojeL[$k]) && !isset($fds[$k]) && $x['d'][0] <= $lim, ARRAY_FILTER_USE_BOTH);
  $n30 = count(array_filter($todos, fn($x) => $x['d'][0] <= $lim));
  $path = '/en' . ($fado ? '/fado' : '') . ($cid ? "/$cid" : '');

  if ($fado) {
    $h1 = $cid ? "Fado in $nome: tonight and coming up" : 'Fado tonight in Lisbon, Porto, Coimbra and across Portugal';
    $tit = $cid ? "Fado in $nome tonight and this week · live fado listings · Musitu" : 'Fado tonight: live fado in Lisbon, Porto and Portugal · Musitu';
    $intro = 'Fado is the song of Portugal, inscribed by UNESCO as Intangible Cultural Heritage. Besides concerts in theatres and halls, '
      . 'fado houses (casas de fado), mostly in Lisbon’s Alfama, Mouraria and Bairro Alto and in Coimbra, hold fado nights almost every evening, usually over dinner. '
      . 'Below are the fado concerts and nights announced ' . $em . ' by venues, ticket offices and city agendas, updated every morning.';
  } else {
    $h1 = "Concerts $em: tonight, this weekend and coming up";
    $tit = $cid ? "Concerts in $nome tonight and this weekend · live music listings · Musitu" : 'Concerts in Portugal tonight and this weekend · live music listings · Musitu';
    $intro = "Live music $em, from Portuguese and visiting artists, gathered every morning from venues, ticket offices and city agendas. "
      . ($n30 ? "$n30 concerts listed for the next 30 days." : 'No concerts listed for the next 30 days yet.');
  }
  $c = '<h1>' . seo_h($h1) . '</h1><p class="intro">' . seo_h($intro) . '</p>';
  $c .= en_bloco('Tonight · ' . date('l j F', strtotime($hoje)), $hojeL, $fado ? 'No fado listed for tonight' . ($cid ? " in $nome" : '') . '.' : 'Nothing listed for tonight.');
  $c .= en_bloco('This weekend · ' . en_intervalo($fi, $ff), $fds, 'Nothing listed for the weekend yet.', $fi);
  $c .= en_bloco('Coming up', array_slice($mais, 0, 80, true), $fado ? '' : 'Nothing else listed for the next 30 days.');

  // ligações: cidades, fado, português
  $cs = [];
  foreach (EN_CIDADES as $k => [$n]) if ($k !== $cid && array_filter($L, fn($x) => en_na_cidade($x, $k) && (!$fado || en_e_fado($x)))) $cs[] = '<a href="/en' . ($fado ? '/fado' : '') . "/$k\">" . seo_h($n) . '</a>';
  if ($cs) $c .= '<h2>' . ($fado ? 'Fado in other cities' : 'Other cities') . '</h2><p class="cidades">' . implode(' · ', $cs) . '</p>';
  $temFado = !$fado && array_filter($todos, 'en_e_fado');
  if ($temFado) $c .= '<p><a href="/en/fado' . ($cid ? "/$cid" : '') . '">Fado ' . seo_h($em) . '</a></p>';
  elseif ($fado && $cid) $c .= '<p><a href="/en/' . $cid . '">All concerts in ' . seo_h($nome) . '</a> · <a href="/en/fado">Fado across Portugal</a></p>';
  elseif ($fado) $c .= '<p><a href="/en">All concerts in Portugal</a></p>';

  $pt = $fado ? ($cid ? '' : '/genero/fado') : ($cid ? '/terra/' . EN_CIDADES[$cid][1] : '/');
  $itens = $hojeL + $fds + array_slice($mais, 0, 80, true);
  $ld = ['@context' => 'https://schema.org', '@graph' => [
    ['@type' => 'CollectionPage', 'name' => $h1, 'url' => $base . $path, 'inLanguage' => 'en', 'isPartOf' => ['@type' => 'WebSite', 'name' => 'Musitu', 'url' => "$base/"]],
    ['@type' => 'ItemList', 'name' => $h1, 'itemListElement' => array_values(array_map(fn($k, $i) => ['@type' => 'ListItem', 'position' => $i + 1, 'url' => "$base/en/concert/$k"], array_keys($itens), array_keys(array_keys($itens))))]]];
  $vazio = !$todos && $cid;
  $desc = ($fado ? 'Live fado ' . $em . ' tonight, this weekend and in the coming weeks' : "What's on $em tonight, this weekend and in the coming weeks")
    . ($hojeL ? ': ' . count($hojeL) . ' tonight' : '') . '. Times, venues, prices and tickets, updated every morning.';
  en_casca($tit, $desc, $path, $c, $ld, $pt, $vazio);
}

function en_concerto($id) {
  global $L, $A, $hoje;
  $id = preg_replace('~[^a-zA-Z0-9-]~', '', (string)$id);
  $x = $L[$id] ?? null;
  if (!$x && ($e = seo_registo()[$id] ?? null) && ($s = seo_sucessor($e))) { header("Location: /en/concert/$s", true, 301); return; }
  if (!$x) { en_404('This concert has already happened or is no longer listed.'); return; }
  $base = site_base();
  $onde = seo_onde($x);
  $hora = en_hora($x['h']);
  $dias = implode(', ', array_map(fn($d) => date('l j F Y', strtotime($d)), array_slice($x['d'], 0, 6))) . (count($x['d']) > 6 ? '…' : '');
  [$gcal, $ics] = seo_cal($x['n'], $x['d'][0], $x['h'], $onde, $x['u']);
  $est = seo_estado($x, true);
  $mus = array_values(array_filter($x['ar'], fn($a) => isset($A[$a])));
  $c = '<p class="volta"><a href="/en' . (en_cidade_de($x) ? '/' . en_cidade_de($x) : '') . '">← ' . seo_h(en_cidade_de($x) ? 'Concerts in ' . EN_CIDADES[en_cidade_de($x)][0] : 'All concerts in Portugal') . '</a></p>'
     . '<h1' . ($x['x'] ? ' class="riscado"' : '') . '>' . seo_h(seo_titulo($x['n'])) . '</h1>'
     . ($est ? '<p><span class="tag">' . seo_h($est) . '</span>' . ($x['x'] ? ' according to ' . seo_h(en_fonte($x['xq'] ?: $x['f'])) : '') . '</p>' : '')
     . '<p class="quando">' . $dias . ($hora ? ' · ' . $hora : '') . '</p>'
     . '<p>' . seo_h($onde) . '</p>'
     . (en_preco($x) ? '<p>' . seo_h(en_preco($x)) . '</p>' : '')
     . ($x['u'] ? '<p><a class="btn" href="' . seo_h($x['u']) . '" rel="nofollow noopener" target="_blank">' . ($x['g'] ? 'More information' : 'Tickets and information') . '</a></p>' : '')
     . '<p>Add to calendar: <a href="' . seo_h($gcal) . '" rel="nofollow">Google Calendar</a> · <a href="' . seo_h($ics) . '" rel="nofollow">Apple, Outlook and others (.ics)</a></p>';
  if ($mus) $c .= '<h2>Artists</h2><ul>' . implode('', array_map(fn($a) => '<li><a href="/' . seo_h($a) . '" hreflang="pt-PT">' . seo_h($A[$a]['n']) . '</a></li>', $mus)) . '</ul>';
  if ($x['f']) $c .= '<p class="fonte">Source: ' . seo_h(en_fonte($x['f'])) . (seo_confirmado($x, true) ? ' · ' . seo_h(seo_confirmado($x, true)) : '') . '. Always check the time and tickets with the venue.</p>';
  $mais = array_slice(array_filter($L, fn($y, $k) => $k !== $id && $y['conc'] === $x['conc'] && $x['conc'], ARRAY_FILTER_USE_BOTH), 0, 10, true);
  if ($mais) $c .= '<h2>More concerts in ' . seo_h(en_nome_cidade($x['conc'])) . '</h2>' . en_bloco('', $mais, '');
  $ev = seo_eventos($id, $x, $A);
  foreach ($ev as &$e) { $e['url'] = "$base/en/concert/$id"; $e['inLanguage'] = 'en';
    $e['description'] = seo_titulo($x['n']) . ' at ' . $onde . ($x['g'] ? '. Free entry.' : '.'); }
  unset($e);
  $nm = $mus ? implode(', ', array_map(fn($a) => $A[$a]['n'], array_slice($mus, 0, 2))) : '';
  $desc = ($est ? "$est. " : '') . date('l j F Y', strtotime($x['d'][0])) . ($hora ? ", $hora" : '') . ", $onde."
    . ($nm && mb_stripos($x['n'], $nm) === false ? " With $nm." : '') . (en_preco($x) ? ' ' . en_preco($x) . '.' : '') . ' Tickets, time and more concerts in ' . en_nome_cidade($x['conc'] ?: $x['cid']) . '.';
  $tit = mb_strlen($x['n']) > 55 ? rtrim(mb_substr($x['n'], 0, 52)) . '…' : $x['n'];
  en_casca(seo_titulo($tit) . ' · ' . en_nome_cidade($x['conc'] ?: $x['cid']) . ', ' . date('j M Y', strtotime($x['d'][0])) . ' · Musitu', $desc, "/en/concert/$id", $c, count($ev) === 1 ? $ev[0] : $ev, "/concerto/$id", false, $ev[0]['image'][0] ?? '');
}

function en_404($msg = 'Page not found.') {
  http_response_code(404);
  en_casca('Not found · Musitu', $msg, $_SERVER['REQUEST_URI'] ?? '/en', '<h1>Not found</h1><p>' . seo_h($msg) . ' <a href="/en">See upcoming concerts in Portugal</a>.</p>', null, '', true);
}

// ---------------------------------------------------------------- pieces

function en_na_cidade($x, $k) { return seo_norm($x['conc'] ?: $x['cid']) === seo_norm(EN_CIDADES[$k][2]); }
function en_cidade_de($x) { foreach (EN_CIDADES as $k => $_) if (en_na_cidade($x, $k)) return $k; return ''; }
function en_nome_cidade($t) { foreach (EN_CIDADES as [$n, , $pt]) if (seo_norm($pt) === seo_norm($t)) return preg_replace('~ \(.*~', '', $n); return $t; }

function en_fim_de_semana() {
  $w = (int)date('N');  // 1 = Monday … 7 = Sunday
  $ini = $w >= 5 ? date('Y-m-d') : date('Y-m-d', strtotime('next friday'));
  return [$ini, date('Y-m-d', strtotime($w === 7 ? 'today' : 'next sunday'))];
}
function en_intervalo($i, $f) { return $i === $f ? date('l j F', strtotime($i)) : date('D j', strtotime($i)) . (substr($i, 5, 2) !== substr($f, 5, 2) ? date(' M', strtotime($i)) : '') . ' – ' . date('D j M', strtotime($f)); }
function en_hora($h) { return preg_match('~^(\d{1,2})h(\d{2})?~', (string)$h, $m) ? sprintf('%d:%02d', $m[1], $m[2] ?? 0) : ''; }
function en_preco($x) {
  $b = ($x['b'] ?? '') === 'esgotado' ? 'Sold out' : (($x['b'] ?? '') === 'ultimos' ? 'Last tickets' : '');
  if ($x['g']) return 'Free entry';
  $ns = preco_numeros($x['p']); $p = '';
  if ($ns) { $lo = min($ns); $p = ($lo == (int)$lo ? (int)$lo : sprintf('%.2f', $lo)) . ' €'; if (max($ns) > $lo) $p = "from $p"; }
  return implode(' · ', array_filter([$b, $p]));
}
// «agenda da Câmara Municipal de Faro» → «Faro city council agenda»
function en_fonte($f) {
  if (preg_match('~^agenda da Câmara Municipal de (.+)$~u', $f, $m)) return "$m[1] city council agenda";
  if ($f === 'o próprio músico' || $f === 'site do músico') return "the artist's website";
  return $f;
}
function en_linha($id, $x, $desde = '') {
  global $hoje;
  $d = current(array_filter($x['d'], fn($y) => $y >= ($desde ?: $hoje))) ?: $x['d'][0];
  $est = seo_estado($x, true);
  return '<li><span class="d">' . date('D j M', strtotime($d)) . (en_hora($x['h']) ? '<b>' . en_hora($x['h']) . '</b>' : '') . '</span><span>'
    . '<a href="/en/concert/' . seo_h($id) . '"' . ($x['x'] ? ' class="riscado"' : '') . '>' . seo_h(seo_titulo($x['n'])) . '</a>'
    . '<small>' . seo_h(seo_onde($x)) . (en_preco($x) ? ' · ' . seo_h(en_preco($x)) : '') . '</small>'
    . ($est ? '<span class="tag">' . seo_h($est) . '</span>' : '') . '</span></li>';
}
function en_bloco($titulo, $itens, $vazio, $desde = '') {
  if (!$itens && !$vazio) return '';
  return ($titulo ? '<h2>' . seo_h($titulo) . '</h2>' : '') . ($itens ? '<ul class="lista">' . implode('', array_map(fn($k, $x) => en_linha($k, $x, $desde), array_keys($itens), $itens)) . '</ul>' : '<p class="m">' . seo_h($vazio) . '</p>');
}

// Page shell: plain, light, in English. Portuguese counterpart in hreflang (x-default = Portuguese).
function en_casca($titulo, $desc, $path, $corpo, $ld, $pt, $noindex = false, $img = '') {
  $base = site_base(); $h = 'seo_h';
  preg_match('~<svg viewBox="5\.40[^>]*class="logo".*?</svg>~s', (string)@file_get_contents(__DIR__ . '/index.html'), $lg);
  $nav = [['/en/lisbon', 'Lisbon'], ['/en/porto', 'Porto'], ['/en/fado', 'Fado'], ['/en', 'All Portugal']];
  header('Content-Type: text/html; charset=utf-8');
  echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
    . '<title>' . $h($titulo) . '</title><meta name="description" content="' . $h($desc) . '">'
    . '<meta name="robots" content="' . (e_publico() && !$noindex ? 'index, follow' : 'noindex, nofollow') . '">'
    . (e_publico() && !$noindex ? '<link rel="canonical" href="' . $h($base . $path) . '">' : '')
    . '<link rel="alternate" hreflang="en" href="' . $h($base . $path) . '">'
    . ($pt ? '<link rel="alternate" hreflang="pt-PT" href="' . $h($base . $pt) . '"><link rel="alternate" hreflang="x-default" href="' . $h($base . $pt) . '">' : '')
    . '<meta property="og:title" content="' . $h($titulo) . '"><meta property="og:description" content="' . $h($desc) . '"><meta property="og:url" content="' . $h($base . $path) . '">'
    . '<meta property="og:image" content="' . $h($img ?: "$base/og.png") . '"><meta property="og:locale" content="en_GB"><meta name="theme-color" content="#111111">'
    . '<link rel="icon" href="/favicon.svg?v=3" type="image/svg+xml"><link rel="icon" href="/favicon-32.png" sizes="32x32" type="image/png"><link rel="apple-touch-icon" href="/apple-touch-icon.png?v=2">'
    . '<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300..800&display=swap" rel="stylesheet">'
    . ($ld ? '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' : '')
    . '<style>
:root{color-scheme:light dark;--papel:light-dark(#fff,#0f0f10);--tinta:light-dark(#121212,#f2f2f0);--suave:light-dark(#62626a,#a5a5ad);--linha:light-dark(#e6e4e0,#2a2a2e);--palco:light-dark(#d92b20,#ff6a5f)}
*{box-sizing:border-box}body{margin:0;background:var(--papel);color:var(--tinta);font:17px/1.5 Outfit,system-ui,sans-serif}
a{color:inherit}header,main,footer{max-width:860px;margin:0 auto;padding:0 20px}
header{display:flex;align-items:center;gap:24px;flex-wrap:wrap;padding-top:22px;padding-bottom:22px}
header .logo{height:34px;width:auto;display:block;color:var(--tinta)}header nav{display:flex;gap:18px;flex-wrap:wrap;font-weight:600}header nav a{text-decoration:none}
header .pt{margin-left:auto;font-size:14px;color:var(--suave)}
h1{font-size:clamp(30px,5vw,46px);line-height:1.08;letter-spacing:-.02em;margin:28px 0 14px}h2{font-size:22px;margin:44px 0 10px}
.intro{color:var(--suave);max-width:640px}.m,.fonte,.volta{color:var(--suave)}.volta a{text-decoration:none}
.lista{list-style:none;margin:0;padding:0}.lista li{display:grid;grid-template-columns:96px 1fr;gap:16px;padding:14px 0;border-top:1px solid var(--linha)}
.lista .d{font-size:14px;color:var(--suave)}.lista .d b{display:block;color:var(--tinta);font-size:17px}
.lista a{font-weight:700;text-decoration:none}.lista a:hover{text-decoration:underline}.lista small{display:block;color:var(--suave);font-size:15px}
.tag{display:inline-block;margin-top:4px;font-size:13px;font-weight:700;color:#fff;background:var(--palco);border-radius:999px;padding:2px 10px}
.riscado{text-decoration:line-through;color:var(--suave)}.quando{font-size:20px;font-weight:600}
.btn{display:inline-block;background:var(--tinta);color:var(--papel);text-decoration:none;font-weight:700;border-radius:999px;padding:10px 20px}
footer{color:var(--suave);font-size:14px;padding-top:40px;padding-bottom:40px;margin-top:40px;border-top:1px solid var(--linha)}
</style></head><body><header><a href="/en" aria-label="Musitu, concerts in Portugal">' . ($lg[0] ?? 'musitu') . '</a><nav>'
    . implode('', array_map(fn($n) => '<a href="' . $n[0] . '"' . ($n[0] === $path ? ' aria-current="page"' : '') . '>' . $n[1] . '</a>', $nav)) . '</nav>'
    . ($pt ? '<a class="pt" href="' . $h($pt) . '" hreflang="pt-PT" lang="pt-PT">Português</a>' : '<a class="pt" href="/" hreflang="pt-PT" lang="pt-PT">Português</a>') . '</header><main>' . $corpo . '</main>'
    . '<footer><p><b>musitu</b> lists the concerts of the whole of Portugal and has a page for every Portuguese musician (in Portuguese). Listings are gathered every morning from venues, ticket offices and city agendas; always check the time and tickets with the venue.</p></footer></body></html>';
}
