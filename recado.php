<?php
// Recados dos músicos verificados para quem os segue.
//   GET ?a=slug1,slug2           → {slug: [{t, d, z}], …} (os 3 mais recentes de cada um, últimos 120 dias)
//   POST {a, t, z}               → só quem entrou como dono da página (entrar.php + confiaveis.json).
//                                  Guarda o recado e manda notificação a quem segue com avisos no aparelho.
//   POST {a, apagar: d}          → apaga um recado seu
// Sem emails: o recado aparece na página do músico, em «Os teus músicos» e nas notificações do aparelho.
require __DIR__ . '/comum.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
$p = pasta_privada(); $f = "$p/recados.json";
$slug = fn($x) => preg_replace('~[^a-z0-9-]~', '', (string)$x);
function sai($d, $cod = 200) { http_response_code($cod); exit(json_encode($d, JSON_UNESCAPED_UNICODE)); }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
  $todos = ler_json($f, []); $lim = date('Y-m-d H:i', strtotime('-120 days')); $r = [];
  foreach (array_slice(explode(',', (string)($_GET['a'] ?? '')), 0, 300) as $a) {
    $a = $slug($a); $l = array_values(array_filter($todos[$a] ?? [], fn($x) => $x['d'] >= $lim));
    if ($l) $r[$a] = array_slice(array_reverse($l), 0, 3);
  }
  sai((object)$r);
}
$d = json_decode(file_get_contents('php://input'), true) ?: [];
$a = $slug($d['a'] ?? ''); $em = sessao_musico();
if (!$a || !confia($a, $em)) sai(['erro' => 'Só quem gere esta página pode deixar recados. Entra com o teu email.'], 403);
$fp = fopen("$f.lock", 'c'); flock($fp, LOCK_EX);
$todos = ler_json($f, []);
if (isset($d['apagar'])) {
  $todos[$a] = array_values(array_filter($todos[$a] ?? [], fn($x) => $x['d'] !== (string)$d['apagar']));
  if (!$todos[$a]) unset($todos[$a]);
  gravar_json($f, $todos); flock($fp, LOCK_UN); sai(['ok' => true]);
}
$t = trim(preg_replace('~\s+~u', ' ', limpa($d['t'] ?? '', 400)));
if (mb_strlen($t) < 3) sai(['erro' => 'Escreve o recado.'], 400);
$z = limpa($d['z'] ?? '', 40); if ($z !== '' && !in_array($z, av_distritos(), true)) $z = '';
$hoje = date('Y-m-d');
$deHoje = count(array_filter($todos[$a] ?? [], fn($x) => substr($x['d'], 0, 10) === $hoje));
if ($deHoje >= 2) sai(['erro' => 'Já deixaste dois recados hoje. Volta amanhã.'], 429);
$r = ['t' => $t, 'd' => date('Y-m-d H:i'), 'z' => $z];
$todos[$a][] = $r; $todos[$a] = array_slice($todos[$a], -30);
gravar_json($f, $todos); flock($fp, LOCK_UN);
@file_put_contents("$p/recados.log", date('c') . " $a $em " . json_encode($r, JSON_UNESCAPED_UNICODE) . "\n", FILE_APPEND);

// notificações a quem segue este músico com avisos ligados no aparelho
$n = 0;
require_once __DIR__ . '/notificar.php';
$art = ler_json(__DIR__ . '/data/artistas.json', ['artistas' => []])['artistas'] ?? [];
$nome = $art[$a]['n'] ?? $a;
@set_time_limit(240); ignore_user_abort(true);
$pf = pu_ficheiro(); $fl = fopen("$pf.lock", 'c'); flock($fl, LOCK_EX);
$aparelhos = ler_json($pf, []);
foreach (array_keys($aparelhos) as $id) {
  $x = $aparelhos[$id];
  if (!in_array($a, $x['a'] ?? [], true)) continue;
  if ($z !== '' && ($x['z'] ?? '') !== '' && $x['z'] !== $z) continue;
  if (in_array(pu_entregar($aparelhos, $id, [['t' => "Recado de $nome", 'b' => mb_strimwidth($t, 0, 160, '…'), 'u' => "/$a"]]), [200, 201, 202], true)) $n++;
  if ($n >= 3000) break;
}
gravar_json($pf, $aparelhos); flock($fl, LOCK_UN);
sai(['ok' => true, 'recado' => $r, 'notificados' => $n]);
