<?php
// Funções da área para programadores (programadores.php), do dossiê de imprensa (dossie.php),
// do formulário de contacto (contacto.php) e do mapa de fãs no painel (painel.php).
require_once __DIR__ . '/comum.php';
require_once __DIR__ . '/seo.php';

// Sedes de distrito e das regiões autónomas (onde se desenha cada distrito no mapa de fãs).
const PRO_DIST = ['Aveiro' => [40.641, -8.654], 'Beja' => [38.015, -7.863], 'Braga' => [41.545, -8.427], 'Bragança' => [41.806, -6.757], 'Castelo Branco' => [39.823, -7.491],
  'Coimbra' => [40.211, -8.429], 'Évora' => [38.571, -7.909], 'Faro' => [37.019, -7.930], 'Guarda' => [40.537, -7.268], 'Leiria' => [39.744, -8.807], 'Lisboa' => [38.722, -9.139],
  'Portalegre' => [39.297, -7.428], 'Porto' => [41.150, -8.611], 'Santarém' => [39.236, -8.687], 'Setúbal' => [38.524, -8.893], 'Viana do Castelo' => [41.693, -8.832],
  'Vila Real' => [41.300, -7.744], 'Viseu' => [40.657, -7.914], 'Açores' => [37.741, -25.668], 'Madeira' => [32.650, -16.908]];

function pro_km($la1, $lo1, $la2, $lo2) {
  $r = M_PI / 180; $x = sin(($la2 - $la1) * $r / 2) ** 2 + cos($la1 * $r) * cos($la2 * $r) * sin(($lo2 - $lo1) * $r / 2) ** 2;
  return 12742 * asin(sqrt($x));
}
// Concelhos com coordenadas e distrito: [nome normalizado => [nome, lat, lon, distrito]].
// O distrito vem das salas desse concelho ou, se não houver, da sala com distrito mais perto.
function pro_concelhos() {
  static $C = null; if ($C !== null) return $C;
  $salas = array_values(array_filter(ler_json(__DIR__ . '/data/concertos.json', [])['salas'] ?? [], fn($s) => !empty($s['dist']) && !empty($s['lat'])));
  $voto = [];
  foreach ($salas as $s) if ($k = seo_concelho($s)) $voto[seo_norm($k)][$s['dist']] = ($voto[seo_norm($k)][$s['dist']] ?? 0) + 1;
  $C = [];
  foreach (ler_json(__DIR__ . '/data/concelhos.json', []) as [$n, $la, $lo]) {
    $k = seo_norm($n); $d = '';
    if (!empty($voto[$k])) { arsort($voto[$k]); $d = array_key_first($voto[$k]); }
    else { $md = 1e9; foreach ($salas as $s) { $x = pro_km($la, $lo, $s['lat'], $s['lon']); if ($x < $md) { $md = $x; $d = $s['dist']; } } }
    $C[$k] = [$n, $la, $lo, $d];
  }
  return $C;
}
// Concelho de um nome de terra (texto livre): [nome, lat, lon, distrito] ou null.
function pro_terra($t) {
  $t = seo_norm(preg_replace('~\s*\(.*\)$~', '', (string)$t)); if ($t === '') return null;
  $C = pro_concelhos();
  if (isset($C[$t])) return $C[$t];
  $l = trim(explode(',', $t)[0]); return $C[$l] ?? null;
}
// Terra de um músico: a que ele próprio deu (aprovadas) ou a da Wikidata/MusicBrainz.
function pro_terra_musico($v, $ap) { return pro_terra(($ap['terra'] ?? '') ?: ($v['terra'] ?? '')); }

// Contacto para contratar. «publico» = 0 quando o músico quer só o formulário (email e telefone escondidos).
// Contactos antigos, sem esta escolha, foram postos para aparecer na página: ficam públicos.
function pro_contrato($ap) {
  $k = $ap['contrato'] ?? []; if (!is_array($k)) $k = [];
  $k['publico'] = !array_key_exists('publico', $k) || !empty($k['publico']);
  return $k;
}
// Para onde vão os pedidos do formulário: o email de contratação ou, sem ele, quem gere a página.
function pro_destino($a, $ap) {
  $k = $ap['contrato'] ?? [];
  if (!empty($k['email'])) return [$k['email']];
  static $CF = null; $CF ??= ler_json(pasta_privada() . '/confiaveis.json', []);
  return array_slice($CF[$a] ?? [], 0, 3);
}
// Próximos concertos de cada músico, a partir dos dados das páginas (seo_dados, com cache).
function pro_futuros() {
  static $F = null; if ($F !== null) return $F;
  $F = [];
  foreach (seo_dados()['c'] as $id => $x) { if (($x['x'] ?? '') === 'cancelado') continue; foreach ($x['ar'] as $a) $F[$a][$id] = $x; }
  return $F;
}
// Concertos passados (setlist.fm e arquivo do Musitu): [[data, sala, terra], …], mais recentes primeiro. E o setlist.fm em bruto.
function pro_passados($a) {
  $dados = __DIR__ . '/data'; $hoje = date('Y-m-d');
  $sf = ler_json(sprintf('%s/alinhamentos/%02d.json', $dados, array_sum(array_map('ord', str_split($a))) % 32), [])[$a] ?? [];
  static $ARQ = null; $ARQ ??= ler_json("$dados/arquivo.json", []);
  $l = []; $vistos = [];
  foreach ($sf['l'] ?? [] as $e) { $vistos[$e[0] . '|' . mb_strtolower($e[2] ?: $e[1])] = 1; $l[] = [$e[0], $e[1], $e[2] . (($e[3] ?? 'PT') !== 'PT' && !empty($e[3]) ? ' (' . $e[3] . ')' : '')]; }
  foreach ($ARQ[$a] ?? [] as $e) { $k = $e[0] . '|' . mb_strtolower($e[2] ?: $e[1]); if ($e[0] < $hoje && !isset($vistos[$k])) { $vistos[$k] = 1; $l[] = $e; } }
  usort($l, fn($x, $y) => strcmp($y[0], $x[0]));
  return [$l, $sf];
}
// Géneros de um músico: [principal, …outros].
function pro_generos($a) { $G = ler_generos(); return array_values(array_filter(array_merge([$G['a'][$a] ?? ''], $G['m'][$a] ?? []), fn($k) => $k && isset($G['f'][$k]))); }

// Segredo do site (para assinar formulários), criado na primeira vez.
function pro_segredo() {
  $f = pasta_privada() . '/segredo.txt';
  if (!is_file($f)) file_put_contents($f, bin2hex(random_bytes(24)));
  return trim(file_get_contents($f));
}

// Página simples (sem a aplicação): preto, branco e um só vermelho, como o painel.
function pro_casca($titulo, $desc, $caminho, $corpo, $indexar = true, $ld = null) {
  $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
  $url = site_base() . $caminho;
  header('Content-Type: text/html; charset=utf-8');
  echo '<!doctype html><html lang="pt-PT"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>' . $h($titulo) . '</title>'
    . '<meta name="description" content="' . $h($desc) . '"><meta name="robots" content="' . ($indexar && e_publico() ? 'index, follow' : 'noindex, follow') . '">'
    . (e_publico() ? '<link rel="canonical" href="' . $h($url) . '">' : '')
    . '<meta property="og:title" content="' . $h($titulo) . '"><meta property="og:description" content="' . $h($desc) . '"><meta property="og:url" content="' . $h($url) . '"><meta property="og:image" content="' . site_base() . '/og.png">'
    . '<link rel="icon" href="/favicon.svg" type="image/svg+xml"><link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300..900&display=swap" rel="stylesheet">'
    . ($ld ? '<script type="application/ld+json">' . json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' : '')
    . '<style>' . pro_css() . '</style></head><body>'
    . '<header class="topo"><a href="/" class="marca">musi<i>tu</i></a><nav><a href="/#concertos">Concertos</a><a href="/#artistas">Músicos</a><a href="/programadores">Programadores</a></nav></header>'
    . '<main>' . $corpo . '</main><footer><p><a href="/">Musitu</a> · tu e os teus músicos · <a href="/programadores">Para programadores</a> · <a href="/painel.php">Painel dos músicos</a></p></footer></body></html>';
}
function pro_css() {
  return 'body{font:17px/1.55 Outfit,system-ui,sans-serif;max-width:1000px;margin:0 auto;padding:28px 22px 80px;background:#fff;color:#121212}a{color:inherit}'
    . '.topo{display:flex;justify-content:space-between;align-items:center;gap:16px;flex-wrap:wrap}.marca{font-weight:800;font-size:22px;text-decoration:none}.marca i{font-style:normal;color:#d92b20}'
    . '.topo nav{display:flex;gap:18px;font-size:15px}.topo nav a{text-decoration:none;color:#62626a}.topo nav a:hover{color:#121212}'
    . 'h1{font-size:clamp(38px,7vw,72px);line-height:1;margin:72px 0 14px;letter-spacing:-.02em}h2{font-size:24px;margin:72px 0 14px}h3{font-size:18px;margin:28px 0 6px}'
    . '.m,.meta{color:#62626a;font-size:15px}.lead{font-size:20px;max-width:680px}.r{color:#d92b20}.ok{color:#121212;font-weight:600}'
    . 'ul.l{list-style:none;padding:0;margin:0}ul.l>li{padding:14px 0;border-bottom:1px solid #e6e4e0}ul.l small{color:#62626a;font-size:14px}'
    . 'form.f{display:grid;grid-template-columns:repeat(auto-fit,minmax(190px,1fr));gap:10px;margin:28px 0 0}form.f label{display:flex;flex-direction:column;gap:4px;font-size:14px;color:#62626a}'
    . 'input,select,textarea,button{font:inherit}input,select,textarea{min-height:44px;border:1px solid #d8d6d2;border-radius:10px;padding:0 12px;background:#fff;color:#121212}textarea{padding:10px 12px}'
    . 'label.c{flex-direction:row!important;align-items:center;gap:8px}label.c input{min-height:0}'
    . '.btn,button{display:inline-flex;align-items:center;min-height:42px;padding:0 18px;border-radius:999px;border:1px solid #121212;background:#fff;color:#121212;cursor:pointer;font-weight:600;font-size:15px;text-decoration:none}'
    . '.btn.pri,button.pri{background:#121212;color:#fff}.res{display:flex;justify-content:space-between;gap:16px;align-items:center;flex-wrap:wrap}.res b a{text-decoration:none;font-size:20px}'
    . '.et{display:inline-block;font-size:13px;font-weight:600;border:1px solid #d92b20;color:#d92b20;border-radius:999px;padding:1px 9px;margin-left:6px;vertical-align:2px}'
    . '.grade{display:grid;grid-template-columns:repeat(auto-fit,minmax(210px,1fr));gap:12px}.cx{border:1px solid #e6e4e0;border-radius:16px;padding:16px 18px}.cx b{display:block;font-size:36px;line-height:1.1}.cx span{color:#62626a;font-size:14px}'
    . 'figure{margin:0}figure img{width:100%;height:220px;object-fit:cover;border-radius:12px;background:#f3f2f0}figcaption{font-size:13px;color:#62626a;margin-top:6px}'
    . '.fotos{display:grid;grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:16px}.capa{display:grid;grid-template-columns:1fr 340px;gap:40px;align-items:start}.capa figure img{height:340px}'
    . 'dl.k{display:grid;grid-template-columns:180px 1fr;gap:6px 18px;margin:0}dl.k dt{color:#62626a}dl.k dd{margin:0}'
    . 'footer{margin-top:96px;color:#62626a;font-size:14px}.pag{margin-top:28px;display:flex;gap:10px}'
    . '@media(max-width:720px){.capa{grid-template-columns:1fr}dl.k{grid-template-columns:1fr}dl.k dd{margin-bottom:8px}}'
    . '@media print{.topo nav,footer,.np,form{display:none!important}body{padding:0;font-size:12pt}h1{margin-top:12px}h2{margin-top:28px;break-after:avoid}figure{break-inside:avoid}a{text-decoration:none}}';
}
