<?php
// Pedidos de programadores (formulário do dossiê, /nome/dossie#contacto): um email para quem gere o projeto,
// com resposta direta para quem pediu. O email do músico nunca aparece. Fica também no painel do músico.
require __DIR__ . '/pro_comum.php';
$a = preg_replace('~[^a-z0-9-]~', '', (string)($_POST['a'] ?? ''));
$volta = function ($q) use ($a) { header('Location: /' . $a . '/dossie?' . $q . '#contacto', true, 303); exit; };
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !$a) { http_response_code(405); exit; }
if (!empty($_POST['website'])) $volta('enviado=1');  // armadilha para robôs
$v = ler_json(__DIR__ . '/data/artistas.json', ['artistas' => []])['artistas'][$a] ?? null;
$p = pasta_privada();
$ap = ler_json("$p/aprovadas.json", [])[$a] ?? [];
$dest = $v ? pro_destino($a, $ap) : [];
if (!$dest) $volta('erro=' . rawurlencode('Este projeto ainda não recebe pedidos pelo Musitu.'));
// formulário assinado por este site, aberto há pelo menos 4 segundos e há menos de um dia
$t = (int)($_POST['t'] ?? 0);
if (!hash_equals(hash_hmac('sha256', "$a|$t", pro_segredo()), (string)($_POST['s'] ?? '')) || time() - $t < 4 || time() - $t > 86400)
  $volta('erro=' . rawurlencode('O formulário expirou. Escreve outra vez, por favor.'));
$em = filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL);
$f = ['nome' => limpa($_POST['nome'] ?? '', 80), 'entidade' => limpa($_POST['entidade'] ?? '', 120), 'email' => $em ?: '', 'tel' => preg_replace('~[^0-9+ ]~', '', limpa($_POST['tel'] ?? '', 20)),
      'data' => limpa($_POST['data'] ?? '', 80), 'local' => limpa($_POST['local'] ?? '', 120), 'msg' => limpa($_POST['msg'] ?? '', 2000)];
if (!$f['nome'] || !$f['email'] || mb_strlen($f['msg']) < 10) $volta('erro=' . rawurlencode('Falta o nome, um email válido ou a mensagem.'));
// limites: 5 por hora do mesmo endereço; 20 por dia para o mesmo projeto
$ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . 'contacto'); $agora = time();
$fl = fopen("$p/contactos.json.lock", 'c'); flock($fl, LOCK_EX);
$lim = ler_json("$p/limites_contacto.json", []);
foreach ($lim as $kk => $x) { $lim[$kk] = array_values(array_filter($x, fn($y) => $y > $agora - 86400)); if (!$lim[$kk]) unset($lim[$kk]); }
if (count(array_filter($lim[$ip] ?? [], fn($y) => $y > $agora - 3600)) >= 5 || count($lim["a:$a"] ?? []) >= 20) { flock($fl, LOCK_UN); $volta('erro=' . rawurlencode('Demasiados pedidos. Tenta mais tarde.')); }
$lim[$ip][] = $agora; $lim["a:$a"][] = $agora; gravar_json("$p/limites_contacto.json", $lim);
$todos = ler_json("$p/contactos.json", []);
$todos[$a][] = $f + ['quando' => date('c')];
$todos[$a] = array_slice($todos[$a], -50);
gravar_json("$p/contactos.json", $todos);
flock($fl, LOCK_UN);
$txt = "Olá,\n\nChegou um pedido para {$v['n']} pela área para programadores do Musitu.\n\n"
  . "De: {$f['nome']}" . ($f['entidade'] ? " · {$f['entidade']}" : '') . "\nEmail: {$f['email']}" . ($f['tel'] ? "\nTelefone: {$f['tel']}" : '')
  . ($f['data'] ? "\nData: {$f['data']}" : '') . ($f['local'] ? "\nLocal: {$f['local']}" : '') . "\n\n{$f['msg']}\n\n"
  . "Para responder, basta responder a este email: a resposta vai para {$f['email']}.\n"
  . "Os pedidos ficam também no teu painel: " . site_base() . "/painel.php?a=$a\n\nMusitu · tu e os teus músicos";
foreach ($dest as $para) enviar_email($para, 'Pedido de concerto · ' . ($f['entidade'] ?: $f['nome']) . ' (via Musitu)', $txt, '', $f['email']);
$volta('enviado=1');
