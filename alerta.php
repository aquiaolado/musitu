<?php
// Avisos por email quando os músicos que a pessoa segue anunciam concertos.
//   POST {email, artistas[], website}  → pede confirmação por email
//   GET ?confirmar=TOKEN                → ativa
//   GET ?sair=TOKEN                     → apaga tudo desta pessoa
require __DIR__ . '/comum.php';
$p = pasta_privada();
$f = "$p/alertas.json";
const SITE = 'https://musitu.lagenda.pt';
function pagina($titulo, $texto) {
  header('Content-Type: text/html; charset=utf-8');
  echo '<!doctype html><html lang="pt-PT"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Musitu</title>'
    . '<style>body{font:17px/1.5 system-ui,sans-serif;max-width:560px;margin:12vh auto;padding:0 20px;color:#121212}h1{font-size:30px}a{color:#d92b20}</style></head><body><h1>'
    . htmlspecialchars($titulo) . '</h1><p>' . $texto . '</p><p><a href="' . SITE . '">Voltar ao Musitu</a></p></body></html>';
  exit;
}
if (isset($_GET['confirmar']) || isset($_GET['sair'])) {
  $t = preg_replace('~[^a-f0-9]~', '', $_GET['confirmar'] ?? $_GET['sair']);
  if (strlen($t) !== 32) pagina('Ligação inválida', 'Esta ligação já não é válida.');
  $fp = fopen("$f.lock", 'c'); flock($fp, LOCK_EX);
  $al = ler_json($f, []);
  foreach ($al as $em => $x) {
    if (!hash_equals($x['t'], $t)) continue;
    if (isset($_GET['sair'])) { unset($al[$em]); gravar_json($f, $al); pagina('Pronto', 'Não voltas a receber avisos do Musitu. Os teus dados foram apagados.'); }
    $al[$em]['ok'] = 1; gravar_json($f, $al);
    pagina('Avisos ligados', 'A partir de agora recebes um email quando os teus músicos anunciarem concertos novos.');
  }
  pagina('Ligação inválida', 'Esta ligação já não é válida.');
}
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('{"ok":false}'); }
$d = json_decode(file_get_contents('php://input'), true) ?: [];
if (!empty($d['website'])) exit('{"ok":true}');
$email = filter_var(trim($d['email'] ?? ''), FILTER_VALIDATE_EMAIL);
$arts = array_values(array_unique(array_filter(array_map(fn($x) => preg_replace('~[^a-z0-9-]~', '', (string)$x), array_slice($d['artistas'] ?? [], 0, 300)))));
if (!$email || !$arts) { http_response_code(400); exit('{"ok":false,"erro":"Escreve um email válido."}'); }
$ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . 'alerta');
$lim = ler_json("$p/limites_alerta.json", []); $agora = time();
$lim[$ip] = array_values(array_filter($lim[$ip] ?? [], fn($x) => $x > $agora - 3600));
if (count($lim[$ip]) >= 6) { http_response_code(429); exit('{"ok":false,"erro":"Demasiados pedidos. Tenta mais tarde."}'); }
$lim[$ip][] = $agora; gravar_json("$p/limites_alerta.json", $lim);
$em = strtolower($email);
$fp = fopen("$f.lock", 'c'); flock($fp, LOCK_EX);
$al = ler_json($f, []);
$x = $al[$em] ?? ['t' => bin2hex(random_bytes(16)), 'ok' => 0, 'a' => [], 'desde' => date('Y-m-d'), 'ult' => ''];
$x['a'] = array_values(array_unique(array_merge($x['a'], $arts)));
$al[$em] = $x; gravar_json($f, $al);
flock($fp, LOCK_UN);
if ($x['ok']) exit('{"ok":true,"ja":true}');
enviar_email($email, 'Confirma os avisos do Musitu',
  "Olá,\n\nPediste para receber um email quando os teus músicos anunciarem concertos novos.\n\nPara confirmar, abre esta ligação:\n" . SITE . "/alerta.php?confirmar={$x['t']}\n\nSe não foste tu, ignora esta mensagem.\n\nMusitu · tu e os teus músicos");
echo '{"ok":true}';
