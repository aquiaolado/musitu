<?php
// «Vou» nos concertos: conta quantas pessoas dizem que vão (sem guardar quem são).
//   POST {c, id, on}   → regista ou retira (c = id do concerto, como em app.js)
//   GET ?c=id1,id2     → {id1: n, id2: n}
require __DIR__ . '/comum.php';
header('Content-Type: application/json; charset=utf-8');
$p = pasta_privada(); $f = "$p/vou.json";
$cid = fn($x) => substr(preg_replace('~[^a-zA-Z0-9-]~', '', (string)$x), 0, 80);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $d = json_decode(file_get_contents('php://input'), true) ?: [];
  $c = $cid($d['c'] ?? ''); $raw = preg_replace('~[^a-z0-9]~', '', (string)($d['id'] ?? ''));
  if (!$c || strlen($raw) < 10) { http_response_code(400); exit('{"ok":false}'); }
  $id = substr(hash('sha256', $raw . 'musitu-vou'), 0, 16);
  $ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . 'vou');
  $lim = ler_json("$p/limites_vou.json", []); $t = time();
  foreach ($lim as $k => $v) { $lim[$k] = array_values(array_filter($v, fn($x) => $x > $t - 3600)); if (!$lim[$k]) unset($lim[$k]); }
  if (count($lim[$ip] ?? []) >= 120) { http_response_code(429); exit('{"ok":false}'); }
  $lim[$ip][] = $t; gravar_json("$p/limites_vou.json", $lim);
  $fp = fopen("$f.lock", 'c'); flock($fp, LOCK_EX);
  $s = ler_json($f, []);
  if (!empty($d['on'])) $s[$c][$id] = date('Y-m-d'); else unset($s[$c][$id]);
  if (empty($s[$c])) unset($s[$c]);
  // limpa concertos com mais de um ano sem mexer
  if (mt_rand(1, 50) === 1) { $velho = date('Y-m-d', strtotime('-400 days')); foreach ($s as $k => $v) if (max($v) < $velho) unset($s[$k]); }
  gravar_json($f, $s);
  flock($fp, LOCK_UN);
  exit(json_encode(['ok' => true, 'n' => count($s[$c] ?? [])]));
}
header('Cache-Control: max-age=60');
$s = ler_json($f, []); $r = [];
foreach (array_slice(explode(',', (string)($_GET['c'] ?? '')), 0, 200) as $c) { $c = $cid($c); if ($c && isset($s[$c])) $r[$c] = count($s[$c]); }
echo json_encode((object)$r);
