<?php
// Quantas vezes se abriu a página de cada músico este mês (sem guardar quem foi).
//   POST {a}   → conta uma visita (no máximo uma por pessoa e por dia)
//   GET ?a=    → {mes, total}
require __DIR__ . '/comum.php';
header('Content-Type: application/json; charset=utf-8');
$p = pasta_privada(); $f = "$p/vistas.json"; $mes = date('Y-m');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $d = json_decode(file_get_contents('php://input'), true) ?: [];
  $a = preg_replace('~[^a-z0-9-]~', '', (string)($d['a'] ?? ''));
  if (!$a || preg_match('~bot|crawl|spider|slurp~i', $_SERVER['HTTP_USER_AGENT'] ?? '')) exit('{"ok":false}');
  $quem = substr(hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . date('Y-m-d') . $a), 0, 12);
  $fp = fopen("$f.lock", 'c'); flock($fp, LOCK_EX);
  $v = ler_json($f, []);
  if (($v['_dia'] ?? '') !== date('Y-m-d')) { $v['_dia'] = date('Y-m-d'); $v['_hoje'] = []; }
  if (empty($v['_hoje'][$quem])) {
    $v['_hoje'][$quem] = 1;
    $v[$a][$mes] = ($v[$a][$mes] ?? 0) + 1;
    $v[$a]['t'] = ($v[$a]['t'] ?? 0) + 1;
    foreach (array_keys($v[$a]) as $k) if ($k !== 't' && $k < date('Y-m', strtotime('-12 months'))) unset($v[$a][$k]);
    gravar_json($f, $v);
  }
  flock($fp, LOCK_UN);
  exit('{"ok":true}');
}
$a = preg_replace('~[^a-z0-9-]~', '', (string)($_GET['a'] ?? ''));
$v = ler_json($f, [])[$a] ?? [];
echo json_encode(['mes' => $v[$mes] ?? 0, 'total' => $v['t'] ?? 0]);
