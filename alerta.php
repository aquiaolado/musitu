<?php
// Avisos por email quando os músicos que a pessoa segue anunciam concertos (só a quem pede e confirma).
//   POST {email, artistas[], z, website}  → pede confirmação por email; devolve {k} para este navegador
//   POST {k, a, on}                        → este navegador passou a seguir (ou deixou) um músico
//   POST {k, z}                            → muda a zona
//   GET ?confirmar=TOKEN                   → ativa
//   GET ?gerir=TOKEN                       → escolher músicos e zona (ligação em cada email)
//   GET ?sair=TOKEN                        → apaga tudo desta pessoa
require __DIR__ . '/comum.php';
$p = pasta_privada();
$f = "$p/alertas.json";
if (!defined('SITE')) define('SITE', site_base());
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES); }
function pagina($titulo, $html) {
  header('Content-Type: text/html; charset=utf-8');
  echo '<!doctype html><html lang="pt-PT"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Avisos · Musitu</title>'
    . '<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300..900&display=swap" rel="stylesheet"><style>body{font:17px/1.5 Outfit,system-ui,sans-serif;max-width:560px;margin:10vh auto;padding:0 20px;color:#121212;background:#fff}h1{font-size:30px;margin:0 0 16px}a{color:#d92b20}'
    . 'label{display:flex;gap:10px;align-items:center;padding:8px 0;border-bottom:1px solid #eee}select{font:inherit;min-height:44px;padding:0 12px;border:1px solid #ccc;border-radius:10px;background:#fff;width:100%}'
    . 'button{font:inherit;font-weight:600;min-height:44px;padding:0 20px;border-radius:999px;border:1px solid #121212;background:#121212;color:#fff;cursor:pointer;margin:20px 8px 0 0}button.sec{background:#fff;color:#121212}.meta{color:#666;font-size:15px}</style></head><body><h1>'
    . h($titulo) . '</h1>' . $html . '<p style="margin-top:40px"><a href="' . SITE . '">Voltar ao Musitu</a></p></body></html>';
  exit;
}
function bloquear($f) { $fp = fopen("$f.lock", 'c'); flock($fp, LOCK_EX); return $fp; }
function por_token($al, $t) { foreach ($al as $em => $x) if (hash_equals($x['t'], $t)) return $em; return null; }
function por_chave($al, $k) { foreach ($al as $em => $x) foreach ($x['k'] ?? [] as $y) if (hash_equals($y, $k)) return $em; return null; }
function slug($x) { return preg_replace('~[^a-z0-9-]~', '', (string)$x); }
function zona_ok($z) { $z = limpa($z, 40); return in_array($z, av_distritos(), true) ? $z : ''; }

// ---- páginas abertas a partir do email ----
$tok = $_GET['confirmar'] ?? $_GET['sair'] ?? $_GET['gerir'] ?? $_POST['gerir'] ?? null;
if ($tok !== null) {
  $t = preg_replace('~[^a-f0-9]~', '', (string)$tok);
  if (strlen($t) !== 32) pagina('Ligação inválida', '<p>Esta ligação já não é válida.</p>');
  $lk = bloquear($f);
  $al = ler_json($f, []); $em = por_token($al, $t);
  if ($em === null) pagina('Ligação inválida', '<p>Esta ligação já não é válida. Se já tinhas saído, os teus dados foram apagados.</p>');
  if (isset($_GET['sair']) || isset($_POST['apagar'])) {
    unset($al[$em]); gravar_json($f, $al);
    pagina('Pronto', '<p>Não voltas a receber avisos do Musitu. O teu email foi apagado.</p>');
  }
  $gerir = SITE . "/alerta.php?gerir=$t";
  if (isset($_GET['confirmar'])) {
    $al[$em]['ok'] = 1; gravar_json($f, $al);
    pagina('Avisos ligados', '<p>A partir de agora recebes um email quando os teus músicos anunciarem concertos novos'
      . (($al[$em]['z'] ?? '') ? ' no distrito de ' . h($al[$em]['z']) : '') . '.</p><p class="meta">Quando seguires mais músicos no Musitu, neste navegador, entram logo nos avisos. '
      . 'Podes mudar a lista ou a zona em <a href="' . h($gerir) . '">gerir avisos</a>; essa ligação vem também em cada email.</p>');
  }
  $art = ler_json(__DIR__ . '/data/artistas.json', ['artistas' => []])['artistas'] ?? [];
  $msg = '';
  if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fic = array_map('slug', (array)($_POST['a'] ?? []));
    $al[$em]['a'] = array_values(array_intersect($al[$em]['a'], $fic));
    $al[$em]['z'] = zona_ok($_POST['z'] ?? '');
    $al[$em]['ok'] = 1; gravar_json($f, $al);
    $msg = '<p><b>Guardado.</b></p>';
  }
  $x = $al[$em];
  $lista = '';
  foreach ($x['a'] as $a) if (isset($art[$a])) $lista .= '<label><input type="checkbox" name="a[]" value="' . h($a) . '" checked> <a href="' . SITE . '/' . h($a) . '">' . h($art[$a]['n']) . '</a></label>';
  $opc = '<option value="">Todo o país</option>';
  foreach (av_distritos() as $d) $opc .= '<option' . ($d === ($x['z'] ?? '') ? ' selected' : '') . '>' . h($d) . '</option>';
  pagina('Os teus avisos', $msg . '<p class="meta">Para ' . h($em) . '. Recebes um email quando um destes músicos anunciar um concerto novo. Tira o visto para deixar de receber avisos de alguém.</p>'
    . '<form method="post"><input type="hidden" name="gerir" value="' . $t . '">' . ($lista ?: '<p>Ainda não tens músicos nos avisos. Segue músicos no Musitu.</p>')
    . '<p style="margin-top:24px"><b>Só concertos em</b></p><select name="z" aria-label="Zona">' . $opc . '</select>'
    . '<button>Guardar</button><button class="sec" name="apagar" value="1">Apagar o meu email</button></form>');
}

// ---- pedidos do site ----
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('{"ok":false}'); }
$d = json_decode(file_get_contents('php://input'), true) ?: [];
if (!empty($d['website'])) exit('{"ok":true}');

// este navegador já tem avisos: acompanha o «Seguir» e a zona, sem enviar emails
if (isset($d['k'])) {
  $k = preg_replace('~[^a-f0-9]~', '', (string)$d['k']);
  if (strlen($k) !== 32) { http_response_code(400); exit('{"ok":false}'); }
  $lk = bloquear($f); $al = ler_json($f, []); $em = por_chave($al, $k);
  if ($em === null) exit('{"ok":false,"fim":true}'); // a pessoa saiu: o navegador esquece a chave
  if (isset($d['a'])) {
    $a = slug($d['a']);
    $al[$em]['a'] = !empty($d['on']) ? array_values(array_unique(array_merge($al[$em]['a'], [$a]))) : array_values(array_diff($al[$em]['a'], [$a]));
    $al[$em]['a'] = array_slice($al[$em]['a'], 0, 300);
  }
  if (array_key_exists('z', $d)) $al[$em]['z'] = zona_ok($d['z']);
  gravar_json($f, $al);
  exit(json_encode(['ok' => true, 'z' => $al[$em]['z'] ?? '', 'n' => count($al[$em]['a']), 'ativo' => (bool)$al[$em]['ok']], JSON_UNESCAPED_UNICODE));
}

$email = filter_var(trim($d['email'] ?? ''), FILTER_VALIDATE_EMAIL);
$arts = array_values(array_unique(array_filter(array_map('slug', array_slice($d['artistas'] ?? [], 0, 300)))));
if (!$email || !$arts) { http_response_code(400); exit('{"ok":false,"erro":"Escreve um email válido."}'); }
$ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . 'alerta');
$lim = ler_json("$p/limites_alerta.json", []); $agora = time();
$lim[$ip] = array_values(array_filter($lim[$ip] ?? [], fn($x) => $x > $agora - 3600));
if (count($lim[$ip]) >= 6) { http_response_code(429); exit('{"ok":false,"erro":"Demasiados pedidos. Tenta mais tarde."}'); }
$lim[$ip][] = $agora; gravar_json("$p/limites_alerta.json", $lim);
$em = strtolower($email);
$lk = bloquear($f);
$al = ler_json($f, []);
$x = $al[$em] ?? ['t' => bin2hex(random_bytes(16)), 'ok' => 0, 'a' => [], 'desde' => date('Y-m-d'), 'ult' => ''];
$x['a'] = array_slice(array_values(array_unique(array_merge($x['a'], $arts))), 0, 300);
if (!$x['ok'] && array_key_exists('z', $d)) $x['z'] = zona_ok($d['z']);
// A chave deixa este navegador acompanhar o «Seguir». Só se dá antes da confirmação e fica só a do último pedido,
// para ninguém conseguir mexer nos avisos de outra pessoa sabendo apenas o email dela.
$k = $x['ok'] ? '' : bin2hex(random_bytes(16));
if ($k) $x['k'] = [$k];
$al[$em] = $x; gravar_json($f, $al);
flock($lk, LOCK_UN);
if ($x['ok']) exit('{"ok":true,"ja":true}');
enviar_email($email, 'Confirma os avisos do Musitu',
  "Olá,\n\nPediste para receber um email quando os teus músicos anunciarem concertos novos"
  . (($x['z'] ?? '') ? " no distrito de {$x['z']}" : '') . ".\n\nPara confirmar, abre esta ligação:\n" . SITE . "/alerta.php?confirmar={$x['t']}\n\nSe não foste tu, ignora esta mensagem: sem confirmação não enviamos mais nada.\n\nMusitu · tu e os teus músicos");
echo json_encode(['ok' => true, 'k' => $k]);
