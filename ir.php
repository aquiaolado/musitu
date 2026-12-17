<?php
// Ferramentas para ir a concertos (assets/ir.js). Nada aqui diz quem é quem: só alcunhas que as pessoas escrevem
// (opcionais), músicos e contagens.
//
// Combinar com amigos (grupos, musitu_privado/grupos.json; um grupo apaga-se 90 dias depois da última mexida):
//   POST {acao:"grupo-novo"}                              → {g}
//   GET  ?g=ID                                            → {p:[{n, a[], gs[], z, eu}], criado}
//   POST {acao:"grupo-juntar", g, id, n, a[], gs[], z}    → junta (ou atualiza) a minha parte
//   POST {acao:"grupo-sair", g, id}                       → tira a minha parte
// Vou sozinho? (musitu_privado/sozinhos.json):
//   GET  ?s=ID_CONCERTO&id=…                              → {n, eu, de:{distrito: n}} (só distritos com 2 ou mais)
//   POST {acao:"sozinho", c, id, on, de}                  → marca ou desmarca
require __DIR__ . '/comum.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function ir_sai($d, $cod = 200) { http_response_code($cod); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); }
$p = pasta_privada();
$eu = fn($x) => ($r = preg_replace('~[^a-z0-9]~', '', (string)$x)) && strlen($r) >= 10 ? substr(hash('sha256', $r . 'musitu-ir'), 0, 16) : '';
$cid = fn($x) => substr(preg_replace('~[^a-zA-Z0-9-]~', '', (string)$x), 0, 80);
$gid = fn($x) => preg_match('~^[a-z0-9]{10}$~', (string)$x) ? (string)$x : '';
$slug = fn($x) => substr(preg_replace('~[^a-z0-9-]~', '', (string)$x), 0, 80);
$dist = function ($z) { $z = limpa($z, 40); return preg_match('~^[\p{L} .-]{2,40}$~u', $z) ? $z : ''; };

// para ler e escrever um ficheiro sem perder o que outra pessoa escreveu ao mesmo tempo
function ir_mexer($f, $fn) {
  $fp = fopen("$f.lock", 'c'); flock($fp, LOCK_EX);
  $d = ler_json($f, []); $r = $fn($d); gravar_json($f, $d);
  flock($fp, LOCK_UN); return $r;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  if ($g = $gid($_GET['g'] ?? '')) {
    $x = ler_json("$p/grupos.json", [])[$g] ?? null;
    if (!$x) ir_sai(['erro' => 'Este grupo já não existe.'], 404);
    $me = $eu($_GET['id'] ?? '');
    ir_sai(['criado' => $x['criado'], 'p' => array_values(array_map(fn($k, $v) => ['n' => $v['n'], 'a' => $v['a'], 'gs' => $v['gs'], 'z' => $v['z'], 'eu' => $k === $me], array_keys($x['p']), $x['p']))]);
  }
  if ($c = $cid($_GET['s'] ?? '')) {
    $x = ler_json("$p/sozinhos.json", [])[$c] ?? [];
    $me = $eu($_GET['id'] ?? ''); $de = [];
    foreach ($x as $v) if ($v['de'] !== '') $de[$v['de']] = ($de[$v['de']] ?? 0) + 1;
    ir_sai(['n' => count($x), 'eu' => $me && isset($x[$me]) ? ['de' => $x[$me]['de']] : null, 'de' => (object)array_filter($de, fn($n) => $n >= 2)]);
  }
  ir_sai(['erro' => 'Pedido inválido'], 400);
}

$d = json_decode(file_get_contents('php://input'), true) ?: [];
$acao = (string)($d['acao'] ?? '');
// limite por endereço IP, como em vou.php
$ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . 'ir'); $t = time();
$demais = ir_mexer("$p/limites_ir.json", function (&$lim) use ($ip, $t, $acao) {
  foreach ($lim as $k => $v) { $lim[$k] = array_values(array_filter($v, fn($x) => abs($x) > $t - 3600)); if (!$lim[$k]) unset($lim[$k]); }
  $novos = count(array_filter($lim[$ip] ?? [], fn($x) => $x < 0));
  if (count($lim[$ip] ?? []) >= 120 || ($acao === 'grupo-novo' && $novos >= 20)) return true;
  $lim[$ip][] = $acao === 'grupo-novo' ? -$t : $t; return false;  // negativos: grupos criados
});
if ($demais) ir_sai(['erro' => 'Demasiados pedidos. Tenta daqui a bocado.'], 429);

if ($acao === 'grupo-novo') {
  $g = ir_mexer("$p/grupos.json", function (&$gr) {
    // limpa grupos parados há mais de 90 dias
    $velho = date('Y-m-d', strtotime('-90 days'));
    foreach ($gr as $k => $x) if (($x['mexido'] ?? $x['criado']) < $velho) unset($gr[$k]);
    if (count($gr) >= 20000) return '';
    do { $g = substr(str_replace(['+', '/', '='], '', strtolower(base64_encode(random_bytes(12)))), 0, 10); } while (!preg_match('~^[a-z0-9]{10}$~', $g) || isset($gr[$g]));
    $gr[$g] = ['criado' => date('Y-m-d'), 'mexido' => date('Y-m-d'), 'p' => []];
    return $g;
  });
  $g ? ir_sai(['g' => $g]) : ir_sai(['erro' => 'Não foi possível criar o grupo.'], 503);
}

if ($acao === 'grupo-juntar' || $acao === 'grupo-sair') {
  $g = $gid($d['g'] ?? ''); $me = $eu($d['id'] ?? '');
  if (!$g || !$me) ir_sai(['erro' => 'Pedido inválido'], 400);
  $art = ler_json(__DIR__ . '/data/artistas.json', ['artistas' => []])['artistas'] ?? [];
  $gens = array_keys(ler_json(__DIR__ . '/data/generos.json', [])['f'] ?? []);
  $parte = ['n' => limpa(preg_replace('~[<>"\']~', '', (string)($d['n'] ?? '')), 24),
            'a' => array_slice(array_values(array_unique(array_filter(array_map($slug, (array)($d['a'] ?? [])), fn($x) => isset($art[$x])))), 0, 80),
            'gs' => array_slice(array_values(array_intersect(array_unique(array_map($slug, (array)($d['gs'] ?? []))), $gens)), 0, 8),
            'z' => $dist($d['z'] ?? '')];
  $r = ir_mexer("$p/grupos.json", function (&$gr) use ($g, $me, $parte, $acao) {
    if (!isset($gr[$g])) return 'nao';
    if ($acao === 'grupo-sair') unset($gr[$g]['p'][$me]);
    else { if (!isset($gr[$g]['p'][$me]) && count($gr[$g]['p']) >= 12) return 'cheio'; $gr[$g]['p'][$me] = $parte; }
    $gr[$g]['mexido'] = date('Y-m-d');
    return 'ok';
  });
  if ($r === 'nao') ir_sai(['erro' => 'Este grupo já não existe.'], 404);
  if ($r === 'cheio') ir_sai(['erro' => 'Este grupo já tem 12 pessoas.'], 409);
  ir_sai(['ok' => true]);
}

if ($acao === 'sozinho') {
  $c = $cid($d['c'] ?? ''); $me = $eu($d['id'] ?? '');
  if (!$c || !$me) ir_sai(['erro' => 'Pedido inválido'], 400);
  $de = $dist($d['de'] ?? ''); $on = !empty($d['on']);
  $n = ir_mexer("$p/sozinhos.json", function (&$s) use ($c, $me, $de, $on) {
    if ($on) $s[$c][$me] = ['d' => date('Y-m-d'), 'de' => $de]; else unset($s[$c][$me]);
    if (empty($s[$c])) unset($s[$c]);
    if (mt_rand(1, 50) === 1) { $velho = date('Y-m-d', strtotime('-120 days')); foreach ($s as $k => $v) if (max(array_column($v, 'd')) < $velho) unset($s[$k]); }
    return count($s[$c] ?? []);
  });
  ir_sai(['ok' => true, 'n' => $n]);
}
ir_sai(['erro' => 'Pedido inválido'], 400);
