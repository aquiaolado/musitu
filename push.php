<?php
// Notificações no aparelho (ver notificar.php).
//   GET  ?chave                                  → {k}: chave pública do servidor
//   POST {acao:"ligar", sub, a[], z}             → liga (ou atualiza) este aparelho e manda uma notificação de boas-vindas
//   POST {acao:"seguir", e, a, on}               → este aparelho passou a seguir (ou deixou) um músico
//   POST {acao:"zona", e, z}                     → muda a zona
//   POST {acao:"desligar", e}                    → apaga este aparelho
//   POST {acao:"ver", e}                         → (service worker) notificações por mostrar
//   POST {acao:"trocar", e, sub}                 → (service worker) o navegador renovou o endereço (e = o antigo)
//   POST {acao:"lembrar", e, c, d, t, h, s, on}  → lembrete na manhã do concerto (ir_dia.php); c = id do concerto
require __DIR__ . '/comum.php';
require_once __DIR__ . '/notificar.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
function sai($d, $cod = 200) { http_response_code($cod); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); }
if (isset($_GET['chave'])) { $k = pu_publica(); sai($k ? ['k' => $k] : ['erro' => 'Sem chave'], $k ? 200 : 500); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') sai(['erro' => 'Pedido inválido'], 400);

$d = json_decode(file_get_contents('php://input'), true) ?: [];
$acao = (string)($d['acao'] ?? '');
$p = pasta_privada();
// limite por endereço IP (como em seguir.php), menos para o service worker
if ($acao !== 'ver') {
  $ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . 'push'); $lim = ler_json("$p/limites_push.json", []); $t = time();
  foreach ($lim as $k => $v) { $lim[$k] = array_values(array_filter($v, fn($x) => $x > $t - 3600)); if (!$lim[$k]) unset($lim[$k]); }
  if (count($lim[$ip] ?? []) >= 120) sai(['erro' => 'Demasiados pedidos'], 429);
  $lim[$ip][] = $t; gravar_json("$p/limites_push.json", $lim);
}
$art = ler_json(__DIR__ . '/data/artistas.json', ['artistas' => []])['artistas'] ?? [];
$slug = fn($x) => preg_replace('~[^a-z0-9-]~', '', (string)$x);
$zona = function ($z) { $z = limpa($z, 40); return in_array($z, av_distritos(), true) ? $z : ''; };
$sub = function ($s) { $e = (string)($s['endpoint'] ?? ''); return pu_endereco_ok($e) && strlen($e) < 1000 ? $e : ''; };
$id = fn($e) => substr(hash('sha256', $e), 0, 24);

$f = pu_ficheiro(); $fp = fopen("$f.lock", 'c'); flock($fp, LOCK_EX);
$todos = ler_json($f, []);
$e = $acao === 'ligar' ? $sub($d['sub'] ?? []) : (string)($d['e'] ?? '');
$i = $e !== '' ? $id($e) : '';
$res = ['ok' => true];

if ($acao === 'ligar') {
  if (!$e) sai(['erro' => 'Este navegador não deu um endereço válido.'], 400);
  if (!isset($todos[$i]) && count($todos) >= 50000) sai(['erro' => 'Não foi possível.'], 503);
  $a = array_values(array_unique(array_filter(array_map($slug, (array)($d['a'] ?? [])), fn($x) => isset($art[$x]))));
  $todos[$i] = ['e' => $e, 'a' => array_slice($a, 0, 500), 'z' => $zona($d['z'] ?? ''), 'p' => [], 'l' => $todos[$i]['l'] ?? [], 'desde' => $todos[$i]['desde'] ?? date('Y-m-d')];
  $nome = count($a) === 1 ? $art[$a[0]]['n'] : (count($a) ? 'um dos ' . count($a) . ' músicos que segues' : 'os músicos que seguires');
  $cod = pu_entregar($todos, $i, [['t' => 'Notificações ligadas', 'b' => "Avisamos-te aqui quando $nome anunciar um concerto novo.", 'u' => '/#seguidos']]);
  $res['envio'] = $cod;
  if (!in_array($cod, [200, 201, 202], true)) { unset($todos[$i]); $res = ['erro' => "O serviço de notificações recusou ($cod). Tenta outra vez mais tarde."]; }
} elseif (!$i || !isset($todos[$i])) {
  $res = ['ok' => false, 'fim' => true];
} elseif ($acao === 'seguir') {
  $a = $slug($d['a'] ?? '');
  if (isset($art[$a])) $todos[$i]['a'] = !empty($d['on']) ? array_values(array_unique([...$todos[$i]['a'], $a])) : array_values(array_diff($todos[$i]['a'], [$a]));
} elseif ($acao === 'zona') {
  $todos[$i]['z'] = $zona($d['z'] ?? '');
} elseif ($acao === 'desligar') {
  unset($todos[$i]);
} elseif ($acao === 'ver') {
  $res = ['p' => $todos[$i]['p'] ?? []]; $todos[$i]['p'] = [];
} elseif ($acao === 'trocar') {
  $novo = $sub($d['sub'] ?? []);
  if ($novo) { $x = $todos[$i]; unset($todos[$i]); $x['e'] = $novo; $todos[$id($novo)] = $x; }
} elseif ($acao === 'lembrar') {
  $c = substr(preg_replace('~[^a-zA-Z0-9-]~', '', (string)($d['c'] ?? '')), 0, 80); $dia = (string)($d['d'] ?? '');
  if (!$c || !preg_match('~^\d{4}-\d\d-\d\d$~', $dia)) $res = ['erro' => 'Pedido inválido'];
  elseif (empty($d['on'])) unset($todos[$i]['l'][$c]);
  else { $todos[$i]['l'][$c] = ['d' => $dia, 't' => limpa($d['t'] ?? '', 90), 'h' => limpa($d['h'] ?? '', 12), 's' => limpa($d['s'] ?? '', 80)];
         $todos[$i]['l'] = array_slice($todos[$i]['l'], -60, null, true); }
} else $res = ['erro' => 'Pedido inválido'];

gravar_json($f, $todos);
flock($fp, LOCK_UN);
sai($res);
