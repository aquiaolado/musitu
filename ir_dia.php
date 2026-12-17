<?php
// Uma vez por dia, depois das 9h (chamado por edicoes.php, como os avisos): notificações no aparelho de
//  - lembretes «hoje há concerto» que as pessoas pediram (push.php, acao lembrar; assets/ir.js);
//  - últimos bilhetes: um concerto de um músico seguido passou a «últimos bilhetes» na bilheteira (campo b).
// Só por notificação no aparelho, nunca por email. Guarda em musitu_privado/ultimos_avisados.json os já avisados.
if (!defined('MUSITU_IR_DIA')) {
define('MUSITU_IR_DIA', 1);
require_once __DIR__ . '/notificar.php';
require_once __DIR__ . '/avisos.php';

function ir_do_dia($forcar = false) {
  if (!$forcar && (int)date('G') < 9) return;
  $p = pasta_privada(); $marca = "$p/ir_dia.txt"; $hoje = date('Y-m-d');
  if (!$forcar && is_file($marca) && trim(file_get_contents($marca)) === $hoje) return;
  $fm = fopen("$marca.lock", 'c'); if (!flock($fm, LOCK_EX | LOCK_NB)) return;
  if (!$forcar && is_file($marca) && trim(file_get_contents($marca)) === $hoje) return;
  file_put_contents($marca, $hoje);
  @set_time_limit(120);
  $art = ler_json(__DIR__ . '/data/artistas.json', ['artistas' => []])['artistas'] ?? [];

  // últimos bilhetes dos músicos seguidos por quem tem notificações (uma vez por concerto)
  $fu = "$p/ultimos_avisados.json"; $ja = ler_json($fu, []); $ult = [];
  foreach (array_keys(pu_seguidos()) as $a) {
    if (!isset($art[$a])) continue;
    foreach (concertos_do_musico($a, $art[$a]) as $c) {
      if (($c['b'] ?? '') !== 'ultimos' || !empty($c['x'])) continue;
      $k = $a . '|' . av_chave_aviso($c); if (isset($ja[$k])) continue;
      $ja[$k] = $c['d'];
      if (($c['dist'] ?? '') === '') $c['dist'] = av_distrito_da_terra($c['cidade'] ?? '');
      $ult[$a][] = $c;
    }
  }
  foreach ($ja as $k => $d) if ($d < $hoje) unset($ja[$k]);
  gravar_json($fu, $ja);

  $f = pu_ficheiro(); $fp = fopen("$f.lock", 'c'); flock($fp, LOCK_EX);
  $todos = ler_json($f, []); $nl = 0; $nu = 0;
  foreach (array_keys($todos) as $id) {
    $x = $todos[$id]; $itens = [];
    foreach ($x['l'] ?? [] as $c => $l) {
      if ($l['d'] === $hoje) { $itens[] = ['t' => 'Hoje: ' . $l['t'], 'b' => trim(($l['h'] ? $l['h'] . ' · ' : '') . $l['s'] . '. Vê as músicas que costumam tocar.', ' ·'), 'u' => "/concerto/$c"]; $nl++; }
      if ($l['d'] <= $hoje) unset($todos[$id]['l'][$c]);
    }
    $z = $x['z'] ?? '';
    foreach ($x['a'] ?? [] as $a) foreach ($ult[$a] ?? [] as $c) {
      if ($z !== '' && ($c['dist'] ?? '') !== '' && $c['dist'] !== $z) continue;
      $onde = $c['sala'] && av_sem_acentos($c['sala']) !== av_sem_acentos($c['cidade']) ? trim($c['sala'] . ', ' . $c['cidade'], ', ') : ($c['cidade'] ?: $c['n']);
      $itens[] = ['t' => 'Últimos bilhetes: ' . $art[$a]['n'], 'b' => date('d/m', strtotime($c['d'])) . " · $onde", 'u' => "/$a"]; $nu++;
      break;
    }
    if ($itens) pu_entregar($todos, $id, $itens);
  }
  gravar_json($f, $todos);
  flock($fp, LOCK_UN);
  file_put_contents("$p/avisos.log", "$hoje ir: $nl lembretes, $nu avisos de últimos bilhetes\n", FILE_APPEND);
}
}
