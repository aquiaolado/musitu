<?php
// Recebe as propostas de edição feitas pelos músicos e guarda-as à espera de aprovação.
require __DIR__ . '/comum.php';
header('Content-Type: application/json; charset=utf-8');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { http_response_code(405); echo '{"ok":false}'; exit; }
$d = json_decode(file_get_contents('php://input'), true) ?: [];
if (!empty($d['website'])) { echo '{"ok":true}'; exit; } // armadilha para robôs
$artista = preg_replace('~[^a-z0-9-]~', '', (string)($d['artista'] ?? ''));
$email = filter_var(trim($d['email'] ?? ''), FILTER_VALIDATE_EMAIL);
if (!$artista || !$email) { http_response_code(400); echo '{"ok":false,"erro":"Falta o músico ou um email válido."}'; exit; }
$p = pasta_privada();
// no máximo 10 propostas por hora a partir do mesmo endereço
$ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . 'musitu');
$lim = ler_json("$p/limites.json", []);
$agora = time(); $lim[$ip] = array_values(array_filter($lim[$ip] ?? [], fn($t) => $t > $agora - 3600));
if (count($lim[$ip]) >= 10) { http_response_code(429); echo '{"ok":false,"erro":"Demasiadas propostas. Tenta mais tarde."}'; exit; }
$lim[$ip][] = $agora; gravar_json("$p/limites.json", $lim);
$lig = [];
foreach (['web','ig','fb','yt','sp','bc','loja','pat'] as $k) { $v = url_ok($d['lig'][$k] ?? ''); if ($v !== '') $lig[$k] = $v; }
$conc = [];
foreach (array_slice($d['concertos'] ?? [], 0, 10) as $c) {
  $data = preg_match('~^\d{4}-\d{2}-\d{2}$~', $c['d'] ?? '') ? $c['d'] : '';
  if (!$data || !limpa($c['sala'] ?? '')) continue;
  $conc[] = ['d' => $data, 'h' => limpa($c['h'] ?? '', 10), 'sala' => limpa($c['sala'], 120), 'cidade' => limpa($c['cidade'] ?? '', 60),
             'p' => limpa($c['p'] ?? '', 40), 'g' => !empty($c['g']) ? 1 : 0, 'u' => url_ok($c['u'] ?? '')];
}
// correções: concertos que não são deste músico ou foram cancelados, terra, fotografia errada
$esconder = [];
foreach (array_slice($d['esconder'] ?? [], 0, 30) as $c) {
  $data = preg_match('~^\d{4}-\d{2}-\d{2}$~', $c['d'] ?? '') ? $c['d'] : '';
  if ($data) $esconder[] = ['d' => $data, 'sala' => limpa($c['sala'] ?? '', 120), 'n' => limpa($c['n'] ?? '', 160), 'm' => ($c['m'] ?? '') === 'cancelado' ? 'cancelado' : 'outro'];
}
$k = $d['contrato'] ?? [];
$contrato = array_filter(['email' => filter_var(trim($k['email'] ?? ''), FILTER_VALIDATE_EMAIL) ?: '', 'tel' => preg_replace('~[^0-9+ ]~', '', limpa($k['tel'] ?? '', 20)),
  'zona' => limpa($k['zona'] ?? '', 60), 'formacao' => limpa($k['formacao'] ?? '', 120), 'nota' => limpa($k['nota'] ?? '', 300)]);
// «Esta página é minha»: quem é e onde se pode confirmar (o Paulo vê e aprova na gestão)
$rv = $d['reivindicar'] ?? null;
$reiv = is_array($rv) ? ['papel' => limpa($rv['papel'] ?? '', 60) ?: 'Do projeto', 'prova' => limpa($rv['prova'] ?? '', 300)] : null;
$gen = preg_replace('~[^a-z0-9-]~', '', (string)($d['genero'] ?? ''));
if ($gen && !isset(ler_json(__DIR__ . '/data/generos.json', [])['f'][$gen])) $gen = '';
// fotografia enviada pelo próprio projeto (o navegador já a reduz para 1600 px); refeita com GD, sem dados escondidos (EXIF)
$foto = null;
if (!empty($d['foto']) && preg_match('~^data:image/(jpeg|png|webp);base64,(.+)$~s', (string)$d['foto'], $m)) {
  $bin = base64_decode($m[2], true);
  $info = $bin && strlen($bin) <= 4 * 1024 * 1024 ? @getimagesizefromstring($bin) : false;
  if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || min($info[0], $info[1]) < 300) {
    http_response_code(400); echo '{"ok":false,"erro":"A fotografia tem de ser JPG, PNG ou WebP, com pelo menos 300 píxeis de lado."}'; exit;
  }
  if (empty($d['foto_ok'])) { http_response_code(400); echo '{"ok":false,"erro":"Confirma que podem usar esta fotografia."}'; exit; }
  @mkdir("$p/fotos", 0755, true);
  $nome = 'pend-' . bin2hex(random_bytes(6)) . '.jpg';
  $im = function_exists('imagecreatefromstring') ? @imagecreatefromstring($bin) : false;
  if ($im) { imagejpeg($im, "$p/fotos/$nome", 86); imagedestroy($im); } else file_put_contents("$p/fotos/$nome", $bin);
  $foto = ['f' => $nome, 'autor' => limpa($d['foto_autor'] ?? '', 80), 'w' => $info[0], 'h' => $info[1]];
}
$prop = ['id' => bin2hex(random_bytes(6)), 'quando' => date('c'), 'artista' => $artista, 'nome' => limpa($d['nome'] ?? '', 120), 'contrato' => $contrato,
         'email' => $email, 'quem' => limpa($d['quem'] ?? '', 120), 'bio' => limpa($d['bio'] ?? '', 1200), 'lig' => $lig,
         'concertos' => $conc, 'esconder' => $esconder, 'terra' => limpa($d['terra'] ?? '', 60), 'sem_foto' => !empty($d['sem_foto']) ? 1 : 0, 'nota' => limpa($d['nota'] ?? '', 600), 'genero' => $gen] + ($reiv ? ['reivindicar' => $reiv] : []) + ($foto ? ['foto' => $foto] : []);
// quem já teve uma alteração aprovada para este músico e entrou pelo link do email: entra logo
$quem = sessao_musico();
if ($quem && confia($artista, $quem) && !$reiv) {
  $prop['email'] = $quem;
  aplicar_proposta($prop);
  $hist = ler_json("$p/historico.json", []); $hist[] = $prop + ['decisao' => 'automática']; gravar_json("$p/historico.json", $hist);
  echo '{"ok":true,"aplicado":true}';
  if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
  avisar_gestao($prop, true); exit;
}
gravar_json("$p/pendentes/{$prop['id']}.json", $prop);
echo '{"ok":true}';
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
avisar_gestao($prop);
