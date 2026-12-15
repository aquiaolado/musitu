<?php
// Página de gestão: aprovar ou rejeitar as propostas dos músicos. Só com a palavra-passe.
require __DIR__ . '/comum.php';
session_start();
const HASH = '$2y$12$9RPf8nGxu.8he2xttnKxped2ZPHw0fD/1Z.rTscZRk1QXKNxuZeKi'; // só o hash (bcrypt); a palavra-passe não está no código
if (isset($_POST['chave']) && password_verify($_POST['chave'], HASH)) { $_SESSION['ok'] = 1; header('Location: gestao.php'); exit; }
if (isset($_GET['sair'])) { session_destroy(); header('Location: gestao.php'); exit; }
$p = pasta_privada();
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
// email para os avisos de pedidos novos (fica na pasta privada)
$cfg = ler_json("$p/config.json", []); $msg = '';
if (!empty($_SESSION['ok']) && isset($_POST['email_gestao'])) {
  $cfg['email_gestao'] = strtolower(filter_var(trim($_POST['email_gestao']), FILTER_VALIDATE_EMAIL) ?: ''); gravar_json("$p/config.json", $cfg);
  if ($cfg['email_gestao'] && isset($_POST['teste'])) $msg = enviar_email($cfg['email_gestao'], 'Musitu: teste dos avisos de pedidos', "Este é um email de teste.\n\nA partir de agora recebes aqui um aviso sempre que um músico pedir uma correção ou acrescentar um concerto.\n\n" . site_base() . "/gestao.php\n\nMusitu") ? 'Email de teste enviado. Vê na caixa de entrada (e no spam).' : 'O servidor não conseguiu enviar o email.';
  file_put_contents("$p/avisos.log", date('Y-m-d H:i') . ": teste do aviso de pedidos: " . ($msg ?: 'guardado') . "\n", FILE_APPEND);
}
// newsletter: enviar a desta semana só para o email de gestão, para ver como fica
if (!empty($_SESSION['ok']) && isset($_POST['teste_newsletter'])) {
  require_once __DIR__ . '/semanal.php';
  $em = $cfg['email_gestao'] ?? '';
  if ($em) { $c = nl_conteudo(''); [$t, $hh] = nl_email($c, '', '', site_base() . '/newsletter.php?ver'); $msg = nl_enviar($em, '[teste] ' . nl_assunto($c, ''), $t, $hh) ? "Newsletter de teste enviada para $em." : 'O servidor não conseguiu enviar o email.'; }
  else $msg = 'Primeiro escreve o email de gestão em «Avisos de pedidos novos».';
}
// retirar o selo «verificado» (e quem gere a página deixa de poder alterar sem aprovação)
if (!empty($_SESSION['ok']) && isset($_POST['retirar_selo'])) {
  $a = preg_replace('~[^a-z0-9-]~', '', $_POST['retirar_selo']);
  $ap = ler_json("$p/aprovadas.json", []); if (isset($ap[$a])) { unset($ap[$a]['verificado']); gravar_json("$p/aprovadas.json", $ap); }
  $cf = ler_json("$p/confiaveis.json", []); unset($cf[$a]); gravar_json("$p/confiaveis.json", $cf);
  $hist = ler_json("$p/historico.json", []); $hist[] = ['quando' => date('c'), 'artista' => $a, 'decisao' => 'selo retirado']; gravar_json("$p/historico.json", $hist);
  header('Location: gestao.php'); exit;
}
if (!empty($_SESSION['ok']) && isset($_POST['acao'], $_POST['id'])) {
  $id = preg_replace('~[^a-f0-9]~', '', $_POST['id']); $f = "$p/pendentes/$id.json";
  if (is_file($f)) {
    $pr = ler_json($f, []);
    if ($_POST['acao'] === 'aprovar') {
      aplicar_proposta($pr);
      // quem pediu a página recebe logo o link para entrar e gerir (um só email, para essa pessoa)
      if (!empty($pr['reivindicar']) && !empty($pr['email'])) enviar_link_entrar($pr['email'], $pr['artista'], 'A página de ' . (($pr['nome'] ?? '') ?: $pr['artista']) . ' no Musitu está agora verificada e é gerida por ti. Para entrares e a atualizares quando quiseres, abre esta ligação');
      $hist = ler_json("$p/historico.json", []); $hist[] = $pr + ['decisao' => 'aprovada']; gravar_json("$p/historico.json", $hist);
    } else { $hist = ler_json("$p/historico.json", []); $hist[] = $pr + ['decisao' => 'rejeitada']; gravar_json("$p/historico.json", $hist);
      if (!empty($pr['foto']['f'])) @unlink("$p/fotos/" . basename($pr['foto']['f'])); }
    unlink($f);
  }
  header('Location: gestao.php'); exit;
}
?><!doctype html><html lang="pt-PT"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Musitu · gestão</title>
<link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300..900&display=swap" rel="stylesheet"><style>body{font:16px/1.55 Outfit,system-ui,sans-serif;max-width:780px;margin:0 auto;padding:48px 20px;background:#fff;color:#121212}h1{font-size:28px;margin:0 0 8px}h2{font-size:18px;margin:56px 0 8px}a{color:inherit}.p{border-top:1px solid #e6e4e0;padding:24px 0;margin:0}.p:first-of-type{border-top:0}button,input{font:inherit;min-height:44px;padding:0 20px;border-radius:999px;border:1px solid #e6e4e0;background:#fff;cursor:pointer}.sim{background:#121212;color:#fff;border-color:#121212}.m{color:#62626a;font-size:14px}.r{color:#ff3b30;font-weight:600}ul{padding-left:18px}.t{font-size:13px;text-transform:uppercase;letter-spacing:.06em;color:#62626a;margin:16px 0 4px}</style></head><body>
<h1>Musitu · pedidos dos músicos</h1>
<?php if (empty($_SESSION['ok'])): ?>
<form method="post"><p>Palavra-passe de gestão:</p><input type="password" name="chave" autofocus> <button class="sim">Entrar</button></form>
<?php else:
$fs = glob("$p/pendentes/*.json"); usort($fs, fn($a, $b) => filemtime($a) <=> filemtime($b));
echo '<p class="m">' . (count($fs) ? '<span class="r">' . count($fs) . ' à espera</span>' : 'Nada à espera') . ' · ' . count(ler_json("$p/alertas.json", [])) . ' pessoas com avisos por email · <a href="?sair">Sair</a></p>';
$NL = ler_json("$p/newsletter.json", []); $nlok = count(array_filter($NL, fn($x) => !empty($x['ok'])));
echo '<p class="m">Newsletter «Esta semana»: ' . $nlok . ' confirmados' . (count($NL) > $nlok ? ' (+' . (count($NL) - $nlok) . ' por confirmar)' : '') . ' · '
  . (remetente() === 'noreply@musitu.pt' ? 'envia às quintas depois das 11h' : '<span class="r">parada até existir a caixa noreply@musitu.pt</span> (formulário escondido)')
  . ' · <a href="/newsletter.php?ver" target="_blank">ver a desta semana</a> · <form method="post" style="display:inline"><button name="teste_newsletter" value="1" style="min-height:32px;padding:0 12px">Enviar-me um teste</button></form></p>';
if (is_file("$p/newsletter.log")) echo '<p class="m">Última newsletter: ' . h(implode(' | ', array_slice(file("$p/newsletter.log", FILE_IGNORE_NEW_LINES), -1))) . '</p>';
if (is_file("$p/avisos.log")) echo '<p class="m">Últimos avisos: ' . h(implode(' | ', array_slice(file("$p/avisos.log", FILE_IGNORE_NEW_LINES), -3))) . '</p>';
$ARTS = ler_json(__DIR__ . '/data/artistas.json', [])['artistas'] ?? []; $GEN = ler_json(__DIR__ . '/data/generos.json', [])['f'] ?? [];
$dominio = fn($u) => preg_replace('~^www\.~', '', strtolower(parse_url(preg_match('~^https?://~', (string)$u) ? $u : "https://$u", PHP_URL_HOST) ?: ''));
foreach ($fs as $f): $pr = ler_json($f, []); $rv = $pr['reivindicar'] ?? null; ?>
<div class="p"><b><?= h($pr['nome'] ?: $pr['artista']) ?></b> <span class="m">· <a href="/<?= h($pr['artista']) ?>" target="_blank">ver página</a> · <?= h(str_replace('T', ' ', substr($pr['quando'], 0, 16))) ?></span><?php if ($rv):
  // ajuda a confirmar: o domínio do email é o mesmo do site oficial?
  $de = substr(strrchr($pr['email'], '@'), 1); $web = $ARTS[$pr['artista']]['web'] ?? ''; $bate = $web && $de && $dominio($web) === strtolower($de); ?>
<p class="t r">Diz que a página é sua · pede o selo «verificado»</p>
<p><?= h($rv['papel']) ?><?= $rv['prova'] ? ' · Onde confirmar: ' . (preg_match('~^https?://~', $rv['prova']) ? '<a href="' . h($rv['prova']) . '" target="_blank" rel="noopener">' . h($rv['prova']) . '</a>' : h($rv['prova'])) : '' ?></p>
<p class="m"><?= $bate ? '<b>✓ O email é do mesmo domínio do site oficial</b> (' . h($de) . ').' : 'Confirma que o email aparece no site, no Instagram ou no Facebook oficial, ou responde a esse email a perguntar.' ?><?= $web ? ' Site oficial: <a href="' . h(preg_match('~^https?://~', $web) ? $web : "https://$web") . '" target="_blank" rel="noopener">' . h($dominio($web)) . '</a>' : '' ?></p>
<?php endif; ?>
<p class="m">De: <?= h($pr['quem']) ?> &lt;<?= h($pr['email']) ?>&gt;</p>
<?php if ($pr['bio']): ?><p><?= nl2br(h($pr['bio'])) ?></p><?php endif; ?>
<?php if ($pr['lig']): ?><ul><?php foreach ($pr['lig'] as $k => $v): ?><li><?= h($k) ?>: <a href="<?= h($v) ?>" target="_blank" rel="noopener"><?= h($v) ?></a></li><?php endforeach; ?></ul><?php endif; ?>
<?php if (!empty($pr['esconder']) || !empty($pr['terra']) || !empty($pr['sem_foto'])): ?><p class="t r">Correções</p><ul>
<?php foreach ($pr['esconder'] ?? [] as $c): ?><li><?= h(($c['m'] === 'cancelado' ? 'Cancelado: ' : 'Não é deles: ') . $c['d'] . ' · ' . $c['n'] . ($c['sala'] ? ' · ' . $c['sala'] : '')) ?></li><?php endforeach; ?>
<?php if (!empty($pr['terra'])): ?><li>Terra: <?= h($pr['terra']) ?></li><?php endif; ?>
<?php if (!empty($pr['sem_foto'])): ?><li>A fotografia está errada: retirar</li><?php endif; ?></ul><?php endif; ?>
<?php if ($pr['concertos']): ?><p class="t">Concertos novos</p><ul><?php foreach ($pr['concertos'] as $c): ?><li><?= h($c['d'] . ' ' . $c['h'] . ' — ' . $c['sala'] . ', ' . $c['cidade'] . ($c['g'] ? ' · entrada livre' : ($c['p'] ? ' · ' . $c['p'] : ''))) ?></li><?php endforeach; ?></ul><?php endif; ?>
<?php if (!empty($pr['foto']['f'])): ?><p class="t">Fotografia nova</p><p><a href="foto.php?p=<?= h($pr['foto']['f']) ?>" target="_blank"><img src="foto.php?p=<?= h($pr['foto']['f']) ?>" alt="" style="max-width:320px;max-height:320px;border-radius:12px;display:block"></a></p><p class="m">Crédito: <?= h($pr['foto']['autor'] ?: 'sem nome') ?> · <?= (int)$pr['foto']['w'] ?>×<?= (int)$pr['foto']['h'] ?> píxeis (original)</p><?php endif; ?>
<?php if (!empty($pr['genero'])): ?><p>Género principal: <?= h($GEN[$pr['genero']] ?? $pr['genero']) ?></p><?php endif; ?>
<?php if (!empty($pr['contrato'])): ?><p><b>Para contratar:</b> <?= h(implode(' · ', $pr['contrato'])) ?></p><?php endif; ?>
<?php if ($pr['nota']): ?><p class="m">Nota: <?= h($pr['nota']) ?></p><?php endif; ?>
<form method="post" style="display:inline"><input type="hidden" name="id" value="<?= h($pr['id']) ?>"><button class="sim" name="acao" value="aprovar"><?= $rv ? 'Aprovar e dar o selo' : 'Aprovar' ?></button> <button class="nao" name="acao" value="rejeitar">Rejeitar</button></form></div>
<?php endforeach; ?>
<?php $ver = array_filter(ler_json("$p/aprovadas.json", []), fn($x) => !empty($x['verificado'])); $cfv = ler_json("$p/confiaveis.json", []);
if ($ver): ?><h2>Páginas verificadas (<?= count($ver) ?>)</h2><?php foreach ($ver as $a => $x): ?>
<form method="post" class="m" style="margin:6px 0"><a href="/<?= h($a) ?>" target="_blank"><?= h($ARTS[$a]['n'] ?? $a) ?></a> · desde <?= h($x['verificado']) ?> · <?= h(implode(', ', $cfv[$a] ?? [])) ?> <button name="retirar_selo" value="<?= h($a) ?>" style="min-height:32px;padding:0 14px" onclick="return confirm('Retirar o selo e o acesso de quem gere esta página?')">Retirar selo</button></form>
<?php endforeach; endif; ?>
<h2>Avisos de pedidos novos</h2><p class="m">Recebes um email sempre que chega um pedido. <?= h($msg) ?></p>
<form method="post"><input type="email" name="email_gestao" value="<?= h($cfg['email_gestao'] ?? '') ?>" placeholder="o teu email" style="min-width:260px"> <button>Guardar</button> <button class="sim" name="teste" value="1">Guardar e enviar teste</button></form>
<?php
$hist = array_slice(array_reverse(ler_json("$p/historico.json", [])), 0, 15);
if ($hist): ?><h2>Últimas decisões</h2><?php foreach ($hist as $x): ?>
<p class="m"><?= h(substr($x['quando'] ?? '', 0, 10)) ?> · <a href="/<?= h($x['artista']) ?>" target="_blank"><?= h(($x['nome'] ?? '') ?: $x['artista']) ?></a> · <?= h($x['decisao'] ?? '') ?> · <?= h($x['email'] ?? '') ?></p>
<?php endforeach; endif; endif; ?></body></html>
