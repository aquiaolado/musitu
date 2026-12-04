<?php
// Página de gestão: aprovar ou rejeitar as propostas dos músicos. Só com a palavra-passe.
require __DIR__ . '/comum.php';
session_start();
const HASH = '$2y$10$1OyFy1NZomh1jj.HxyeuCexKU.LKgtlBDxLDYEfptQ6a3t73dfO7y';
if (isset($_POST['chave']) && password_verify($_POST['chave'], HASH)) { $_SESSION['ok'] = 1; header('Location: gestao.php'); exit; }
if (isset($_GET['sair'])) { session_destroy(); header('Location: gestao.php'); exit; }
$p = pasta_privada();
function h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
if (!empty($_SESSION['ok']) && isset($_POST['acao'], $_POST['id'])) {
  $id = preg_replace('~[^a-f0-9]~', '', $_POST['id']); $f = "$p/pendentes/$id.json";
  if (is_file($f)) {
    $pr = ler_json($f, []);
    if ($_POST['acao'] === 'aprovar') {
      $ap = ler_json("$p/aprovadas.json", []); $a = $ap[$pr['artista']] ?? ['lig' => [], 'concertos' => []];
      if ($pr['bio'] !== '') $a['bio'] = $pr['bio'];
      $a['lig'] = array_merge($a['lig'] ?? [], $pr['lig']);
      if (!empty($pr['contrato'])) $a['contrato'] = array_merge($a['contrato'] ?? [], $pr['contrato']);
      $a['concertos'] = array_values(array_filter(array_merge($a['concertos'] ?? [], $pr['concertos']), fn($c) => $c['d'] >= date('Y-m-d')));
      $a['editado'] = date('Y-m-d'); $ap[$pr['artista']] = $a; gravar_json("$p/aprovadas.json", $ap);
      $hist = ler_json("$p/historico.json", []); $hist[] = $pr + ['decisao' => 'aprovada']; gravar_json("$p/historico.json", $hist);
    } else { $hist = ler_json("$p/historico.json", []); $hist[] = $pr + ['decisao' => 'rejeitada']; gravar_json("$p/historico.json", $hist); }
    unlink($f);
  }
  header('Location: gestao.php'); exit;
}
?><!doctype html><html lang="pt-PT"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Musitu · gestão</title>
<style>body{font:16px/1.5 system-ui,sans-serif;max-width:860px;margin:0 auto;padding:20px;background:#f4f5fb;color:#111426}h1{color:#1d3fbb}.p{background:#fff;border:1px solid #dfe2ef;border-radius:12px;padding:14px 18px;margin:14px 0}button,input{font:inherit;min-height:44px;padding:0 16px;border-radius:999px;border:1px solid #dfe2ef}.sim{background:#1f9d55;color:#fff;border:0}.nao{background:#fff}.m{color:#5b6080;font-size:14px}ul{padding-left:18px}</style></head><body>
<h1>Musitu · propostas dos músicos</h1>
<?php if (empty($_SESSION['ok'])): ?>
<form method="post"><p>Palavra-passe de gestão:</p><input type="password" name="chave" autofocus> <button class="sim">Entrar</button></form>
<?php else:
$fs = glob("$p/pendentes/*.json"); usort($fs, fn($a, $b) => filemtime($a) <=> filemtime($b));
echo '<p class="m">' . count($fs) . ' propostas à espera · ' . count(ler_json("$p/alertas.json", [])) . ' pessoas com avisos por email · <a href="?sair">Sair</a></p>';
if (is_file("$p/avisos.log")) echo '<p class="m">Últimos avisos: ' . h(implode(' | ', array_slice(file("$p/avisos.log", FILE_IGNORE_NEW_LINES), -3))) . '</p>';
foreach ($fs as $f): $pr = ler_json($f, []); ?>
<div class="p"><b><?= h($pr['nome'] ?: $pr['artista']) ?></b> <span class="m">· <a href="./#a-<?= h($pr['artista']) ?>" target="_blank">ver ficha</a> · <?= h(substr($pr['quando'], 0, 16)) ?></span>
<p class="m">De: <?= h($pr['quem']) ?> &lt;<?= h($pr['email']) ?>&gt;</p>
<?php if ($pr['bio']): ?><p><?= nl2br(h($pr['bio'])) ?></p><?php endif; ?>
<?php if ($pr['lig']): ?><ul><?php foreach ($pr['lig'] as $k => $v): ?><li><?= h($k) ?>: <a href="<?= h($v) ?>" target="_blank" rel="noopener"><?= h($v) ?></a></li><?php endforeach; ?></ul><?php endif; ?>
<?php if ($pr['concertos']): ?><ul><?php foreach ($pr['concertos'] as $c): ?><li><?= h($c['d'] . ' ' . $c['h'] . ' — ' . $c['sala'] . ', ' . $c['cidade'] . ($c['g'] ? ' · entrada livre' : ($c['p'] ? ' · ' . $c['p'] : ''))) ?></li><?php endforeach; ?></ul><?php endif; ?>
<?php if (!empty($pr['contrato'])): ?><p><b>Para contratar:</b> <?= h(implode(' · ', $pr['contrato'])) ?></p><?php endif; ?>
<?php if ($pr['nota']): ?><p class="m">Nota: <?= h($pr['nota']) ?></p><?php endif; ?>
<form method="post" style="display:inline"><input type="hidden" name="id" value="<?= h($pr['id']) ?>"><button class="sim" name="acao" value="aprovar">Aprovar</button> <button class="nao" name="acao" value="rejeitar">Rejeitar</button></form></div>
<?php endforeach; endif; ?></body></html>
