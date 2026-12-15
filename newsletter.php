<?php
// Newsletter semanal «Esta semana em Portugal» (o envio está em semanal.php). Só a quem pede e confirma.
//   GET  ?estado                 → {pronta}: o formulário só aparece quando o remetente já é noreply@musitu.pt
//   POST {email, z, website}     → guarda e envia o email de confirmação
//   GET  ?confirmar=TOKEN        → ativa
//   GET  ?sair=TOKEN             → apaga o email (num clique; também POST, para o botão «cancelar subscrição» do correio)
//   GET  ?ver[&z=distrito]       → a newsletter desta semana no navegador
require __DIR__ . '/comum.php';
require __DIR__ . '/semanal.php';
$f = nl_ficheiro();
function pagina_nl($titulo, $html) {
  header('Content-Type: text/html; charset=utf-8');
  echo '<!doctype html><html lang="pt-PT"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>Newsletter · Musitu</title>'
    . '<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300..900&display=swap" rel="stylesheet"><style>body{font:17px/1.5 Outfit,system-ui,sans-serif;max-width:560px;margin:10vh auto;padding:0 20px;color:#121212;background:#fff}h1{font-size:30px;margin:0 0 16px}a{color:#d92b20}</style></head><body><h1>'
    . nl_h($titulo) . '</h1>' . $html . '<p style="margin-top:40px"><a href="' . site_base() . '/semana">Esta semana em Portugal</a> · <a href="' . site_base() . '">Musitu</a></p></body></html>';
  exit;
}

if (isset($_GET['estado'])) {
  header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: max-age=600');
  exit(json_encode(['pronta' => nl_pronta()]));
}
if (isset($_GET['ver'])) {
  $z = limpa($_GET['z'] ?? '', 40); if (!in_array($z, av_distritos(), true)) $z = '';
  [, $html] = nl_email(nl_conteudo($z), $z);
  header('Content-Type: text/html; charset=utf-8'); header('X-Robots-Tag: noindex');
  exit($html);
}

$tok = $_GET['confirmar'] ?? $_GET['sair'] ?? null;
if ($tok !== null) {
  $t = preg_replace('~[^a-f0-9]~', '', (string)$tok);
  $fp = fopen("$f.lock", 'c'); flock($fp, LOCK_EX);
  $L = ler_json($f, []); $em = null;
  if (strlen($t) === 32) foreach ($L as $e => $x) if (hash_equals($x['t'], $t)) { $em = $e; break; }
  if (isset($_GET['sair'])) {
    if ($em !== null) { unset($L[$em]); gravar_json($f, $L); }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { http_response_code(200); exit('ok'); }
    pagina_nl('Pronto', '<p>Não voltas a receber a newsletter do Musitu. O teu email foi apagado.</p>');
  }
  if ($em === null) pagina_nl('Ligação inválida', '<p>Esta ligação já não é válida. Se já tinhas saído, o teu email foi apagado.</p>');
  $L[$em]['ok'] = 1; $L[$em]['conf'] = date('Y-m-d'); gravar_json($f, $L);
  $z = $L[$em]['z'] ?? '';
  pagina_nl('Subscrição confirmada', '<p>A partir de agora recebes às quintas-feiras os concertos da semana' . ($z ? ' no distrito de ' . nl_h($z) : ' em Portugal') . '.</p>'
    . '<p style="color:#666;font-size:15px">Cada email tem uma ligação para deixares de receber, num clique.</p>');
}

header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); exit('{"ok":false}'); }
$d = json_decode(file_get_contents('php://input'), true) ?: [];
if (!empty($d['website'])) exit('{"ok":true}');  // armadilha para robôs
if (!nl_pronta()) { http_response_code(503); exit('{"ok":false,"erro":"A newsletter ainda não está aberta."}'); }
$email = filter_var(trim($d['email'] ?? ''), FILTER_VALIDATE_EMAIL);
if (!$email) { http_response_code(400); exit('{"ok":false,"erro":"Escreve um email válido."}'); }
$z = limpa($d['z'] ?? '', 40); if (!in_array($z, av_distritos(), true)) $z = '';
$p = pasta_privada(); $ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . 'newsletter');
$lim = ler_json("$p/limites_newsletter.json", []); $agora = time();
$lim[$ip] = array_values(array_filter($lim[$ip] ?? [], fn($x) => $x > $agora - 3600));
if (count($lim[$ip]) >= 5) { http_response_code(429); exit('{"ok":false,"erro":"Demasiados pedidos. Tenta mais tarde."}'); }
$lim[$ip][] = $agora; gravar_json("$p/limites_newsletter.json", $lim);
$em = strtolower($email);
$fp = fopen("$f.lock", 'c'); flock($fp, LOCK_EX);
$L = ler_json($f, []);
$x = $L[$em] ?? ['t' => bin2hex(random_bytes(16)), 'ok' => 0, 'desde' => date('Y-m-d'), 'ult' => ''];
if ($x['ok']) { flock($fp, LOCK_UN); exit('{"ok":true,"ja":true}'); }  // já confirmado: não muda nada nem envia outro email
// no máximo um email de confirmação por dia para o mesmo endereço (ninguém o pode usar para encher a caixa de outra pessoa)
if (($x['pedido'] ?? '') === date('Y-m-d')) { flock($fp, LOCK_UN); exit('{"ok":true}'); }
$x['z'] = $z; $x['pedido'] = date('Y-m-d');
$L[$em] = $x; gravar_json($f, $L); flock($fp, LOCK_UN);
enviar_email($email, 'Confirma a newsletter do Musitu',
  "Olá,\n\nPediste para receber às quintas-feiras os concertos da semana" . ($z ? " no distrito de $z" : ' em Portugal') . ".\n\nPara confirmar, abre esta ligação:\n"
  . site_base() . "/newsletter.php?confirmar={$x['t']}\n\nSe não foste tu, ignora esta mensagem: sem confirmação não enviamos mais nada.\n\nMusitu · tu e os teus músicos");
echo '{"ok":true}';
