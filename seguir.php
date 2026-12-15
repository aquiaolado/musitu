<?php
// Conta quem segue cada músico e em que zona (sem guardar quem é a pessoa).
//   POST {a, id, on, dist, conc}  → regista ou retira (conc: concelho, se a pessoa o escolheu)
//   GET ?a=slug              → {n, zonas:[[distrito, n], …]}
require __DIR__ . '/comum.php';
header('Content-Type: application/json; charset=utf-8');
$p = pasta_privada();
$f = "$p/seguidores.json";
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  $d = json_decode(file_get_contents('php://input'), true) ?: [];
  $a = preg_replace('~[^a-z0-9-]~', '', (string)($d['a'] ?? ''));
  $id = substr(hash('sha256', preg_replace('~[^a-z0-9]~', '', (string)($d['id'] ?? '')) . 'musitu-seg'), 0, 16);
  if (!$a || strlen((string)($d['id'] ?? '')) < 10) { http_response_code(400); exit('{"ok":false}'); }
  $ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . 'seg');
  $lim = ler_json("$p/limites_seg.json", []); $t = time();
  $lim[$ip] = array_values(array_filter($lim[$ip] ?? [], fn($x) => $x > $t - 3600));
  if (count($lim[$ip]) >= 120) { http_response_code(429); exit('{"ok":false}'); }
  $lim[$ip][] = $t; gravar_json("$p/limites_seg.json", $lim);
  $fp = fopen("$f.lock", 'c'); flock($fp, LOCK_EX);
  $s = ler_json($f, []);
  if (!empty($d['on'])) $s[$a][$id] = limpa($d['dist'] ?? '', 40); else unset($s[$a][$id]);
  if (empty($s[$a])) unset($s[$a]);
  gravar_json($f, $s);
  // concelho, quando a pessoa o escolheu (mapa de fãs no painel do músico)
  $fc = "$p/seguidores_conc.json"; $sc = ler_json($fc, []); $cc = limpa($d['conc'] ?? '', 60);
  if (!empty($d['on']) && $cc !== '') $sc[$a][$id] = $cc; else unset($sc[$a][$id]);
  if (empty($sc[$a])) unset($sc[$a]);
  gravar_json($fc, $sc);
  flock($fp, LOCK_UN);
  exit('{"ok":true}');
}
$a = preg_replace('~[^a-z0-9-]~', '', (string)($_GET['a'] ?? ''));
header('Cache-Control: max-age=300');
$s = ler_json($f, [])[$a] ?? [];
$z = array_count_values(array_filter(array_values($s)));
arsort($z);
$zonas = []; foreach (array_slice($z, 0, 5, true) as $k => $v) $zonas[] = [$k, $v];
echo json_encode(['n' => count($s), 'zonas' => $zonas], JSON_UNESCAPED_UNICODE);
