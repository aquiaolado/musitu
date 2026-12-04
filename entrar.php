<?php
// Entrada dos músicos sem palavra-passe: pedem um link por email e ficam com sessão durante 60 dias.
//   POST {email, artista}  → envia o link (só se o email já teve uma alteração aprovada para esse músico)
//   GET ?t=TOKEN&a=slug     → abre a sessão e volta à página do músico
//   GET ?quem               → {email, artistas[]} de quem tem sessão
//   GET ?sair               → fecha a sessão
require __DIR__ . '/comum.php';
$p = pasta_privada(); $f = "$p/sessoes.json";
if (isset($_GET['sair'])) { setcookie('musitu_m', '', time() - 3600, '/'); header('Location: /'); exit; }
if (isset($_GET['quem'])) {
  header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
  $em = sessao_musico(); $arts = [];
  if ($em) foreach (ler_json("$p/confiaveis.json", []) as $a => $l) if (in_array($em, $l, true)) $arts[] = $a;
  echo json_encode(['email' => $em, 'artistas' => $arts]); exit;
}
if (isset($_GET['t'])) {
  $t = preg_replace('~[^a-f0-9]~', '', $_GET['t']); $a = preg_replace('~[^a-z0-9-]~', '', $_GET['a'] ?? '');
  $s = ler_json($f, []);
  if (strlen($t) === 48 && isset($s[$t]) && $s[$t]['exp'] > time()) {
    setcookie('musitu_m', $t, ['expires' => $s[$t]['exp'], 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    header('Location: /#a-' . $a); exit;
  }
  header('Content-Type: text/html; charset=utf-8');
  exit('<!doctype html><meta charset="utf-8"><meta name="robots" content="noindex"><p style="font:18px system-ui;margin:15vh auto;max-width:520px">Este link já não é válido. Pede outro na página do teu projeto. <a href="/">Voltar ao Musitu</a></p>');
}
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('{"ok":false}'); }
$d = json_decode(file_get_contents('php://input'), true) ?: [];
if (!empty($d['website'])) exit('{"ok":true}');
$em = strtolower(filter_var(trim($d['email'] ?? ''), FILTER_VALIDATE_EMAIL) ?: '');
$a = preg_replace('~[^a-z0-9-]~', '', (string)($d['artista'] ?? ''));
$ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . 'entrar');
$lim = ler_json("$p/limites_entrar.json", []); $agora = time();
$lim[$ip] = array_values(array_filter($lim[$ip] ?? [], fn($x) => $x > $agora - 3600));
if (count($lim[$ip]) >= 5) { http_response_code(429); exit('{"ok":false,"erro":"Demasiados pedidos. Tenta mais tarde."}'); }
$lim[$ip][] = $agora; gravar_json("$p/limites_entrar.json", $lim);
// a resposta é sempre a mesma, para não revelar que emails estão associados a que músicos
if ($em && $a && confia($a, $em)) {
  $t = bin2hex(random_bytes(24));
  $fp = fopen("$f.lock", 'c'); flock($fp, LOCK_EX);
  $s = array_filter(ler_json($f, []), fn($x) => $x['exp'] > time());
  $s[$t] = ['email' => $em, 'exp' => time() + 60 * 86400]; gravar_json($f, $s); flock($fp, LOCK_UN);
  enviar_email($em, 'Entrar no Musitu', "Olá,\n\nPara entrares e atualizares a página no Musitu, abre esta ligação (vale 60 dias neste navegador):\n" . site_base() . "/entrar.php?t=$t&a=$a\n\nSe não foste tu, ignora esta mensagem.\n\nMusitu · tu e os teus músicos");
}
echo '{"ok":true}';
