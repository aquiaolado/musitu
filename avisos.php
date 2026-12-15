<?php
// Avisos por email a quem subscreveu (alerta.php). Só vai a quem pediu e confirmou; cada email traz
// ligação para gerir os músicos e a zona e ligação para sair.
//
// Uma vez por dia, depois das 11h (a recolha acaba por volta das 10h30), a primeira visita ao site
// (edicoes.php) envia os avisos. Não precisa de tarefa agendada no servidor.
//
// Junta todas as fontes (Lagenda, câmaras, salas, sites dos músicos e concertos que os músicos acrescentam):
// guarda em avisados.json os concertos de cada músico seguido que já foram vistos; só os que aparecem
// depois disso contam como novos. Um músico seguido pela primeira vez fica registado sem enviar nada,
// para ninguém receber de uma vez todos os concertos que já existiam.
if (!defined('MUSITU_AVISOS')) {
define('MUSITU_AVISOS', 1);
if (!defined('SITE')) define('SITE', site_base());

// Distritos que aparecem nas salas (para a escolha da zona).
function av_distritos() {
  $s = ler_json(__DIR__ . '/data/concertos.json', [])['salas'] ?? [];
  $d = array_values(array_unique(array_filter(array_map(fn($x) => $x['dist'] ?? '', $s))));
  $c = class_exists('Collator') ? new Collator('pt_PT') : null;
  $c ? $c->sort($d) : sort($d);
  return $d;
}
// Distrito de uma terra, pelo nome (para concertos acrescentados à mão, que não têm sala conhecida).
function av_distrito_da_terra($terra) {
  static $m = null;
  if ($m === null) {
    $m = [];
    foreach (['concertos.json', 'concertos_fontes.json'] as $fx)
      foreach (ler_json(__DIR__ . "/data/$fx", [])['salas'] ?? [] as $s)
        if (!empty($s['dist'])) { $m[mb_strtolower(trim($s['c'] ?? ''))] ??= $s['dist']; $m[mb_strtolower(trim($s['n'] ?? ''))] ??= $s['dist']; }
    unset($m['']);
  }
  return $m[mb_strtolower(trim((string)$terra))] ?? '';
}
// O mesmo músico raramente toca duas vezes no mesmo dia na mesma terra: dia + terra identifica o concerto,
// mesmo quando duas fontes escrevem a sala de maneira diferente.
function av_sem_acentos($s) { $s = mb_strtolower(trim((string)$s)); $t = function_exists('transliterator_transliterate') ? transliterator_transliterate('Any-Latin; Latin-ASCII', $s) : @iconv('UTF-8', 'ASCII//TRANSLIT', $s); return preg_replace('~[^a-z0-9]+~', ' ', $t ?: $s); }
function av_chave_aviso($c) { return $c['d'] . '|' . trim(av_sem_acentos(($c['cidade'] ?? '') ?: mb_substr(($c['sala'] ?? '') ?: ($c['n'] ?? ''), 0, 20))); }

function avisos_do_dia($forcar = false) {
  if (!$forcar && (int)date('G') < 11) return;
  $p = pasta_privada(); $marca = "$p/avisos_enviados.txt"; $hoje = date('Y-m-d');
  if (is_file($marca) && trim(file_get_contents($marca)) === $hoje) return;
  $fp = fopen("$marca.lock", 'c'); if (!flock($fp, LOCK_EX | LOCK_NB)) return;
  if (is_file($marca) && trim(file_get_contents($marca)) === $hoje) return;
  $dados = __DIR__ . '/data';
  if ((ler_json("$dados/concertos.json", [])['gerado'] ?? '') !== $hoje) return; // a recolha de hoje ainda não chegou
  file_put_contents($marca, $hoje);
  @set_time_limit(300);
  $art = ler_json("$dados/artistas.json", ['artistas' => []])['artistas'] ?? [];

  $f = "$p/alertas.json"; $fl = fopen("$f.lock", 'c'); flock($fl, LOCK_EX);
  $al = ler_json($f, []);
  $seguidos = [];
  foreach ($al as $x) if (!empty($x['ok'])) foreach ($x['a'] as $a) if (isset($art[$a])) $seguidos[$a] = 1;
  require_once __DIR__ . '/notificar.php'; // e quem tem notificações ligadas no telemóvel ou computador
  foreach (pu_seguidos() as $a => $_) if (isset($art[$a])) $seguidos[$a] = 1;

  // concertos novos de cada músico seguido
  $fv = "$p/avisados.json"; $vistos = ler_json($fv, []); $novos = []; $estreias = 0;
  foreach (array_keys($seguidos) as $a) {
    $lista = concertos_do_musico($a, $art[$a]);
    $primeira = !isset($vistos[$a]); $antes = $vistos[$a] ?? []; $agora = []; $ja = [];
    foreach ($lista as $c) {
      if (!empty($c['x'])) continue;  // cancelado: não se avisa
      $k = av_chave_aviso($c);
      $agora[$k] = $antes[$k] ?? $hoje;
      if ($primeira || isset($antes[$k]) || isset($ja[$k])) continue;
      $ja[$k] = 1;
      if (($c['dist'] ?? '') === '') $c['dist'] = av_distrito_da_terra($c['cidade'] ?? '');
      $novos[$a][] = $c;
    }
    if ($primeira) $estreias++;
    $vistos[$a] = $agora ?: new stdClass(); // só guarda concertos futuros
  }
  foreach (array_keys($vistos) as $a) if (!isset($seguidos[$a])) unset($vistos[$a]);
  gravar_json($fv, $vistos);

  $log = "$hoje: " . count($seguidos) . " músicos seguidos ($estreias novos na lista), concertos novos de " . count($novos);
  $n = 0;
  if ($novos) {
    foreach ($al as $em => &$x) {
      if (empty($x['ok']) || ($x['ult'] ?? '') === $hoje) continue;
      $z = $x['z'] ?? ''; $txt = '';
      foreach ($x['a'] as $a) {
        $l = array_values(array_filter($novos[$a] ?? [], fn($c) => $z === '' || $c['dist'] === '' || $c['dist'] === $z));
        if (!$l) continue;
        $linhas = array_map(fn($c) => date('d/m', strtotime($c['d'])) . ($c['h'] && mb_strlen($c['h']) <= 14 && preg_match('~^\d~', $c['h']) ? " {$c['h']}" : '') . ' · ' . (($c['sala'] ?: $c['n']) && av_sem_acentos($c['sala'] ?: $c['n']) !== av_sem_acentos($c['cidade']) ? trim(($c['sala'] ?: $c['n']) . ', ' . $c['cidade'], ', ') : $c['cidade']), array_slice($l, 0, 10));
        $txt .= "\n" . $art[$a]['n'] . "\n  " . implode("\n  ", $linhas) . "\n  " . SITE . "/$a\n";
      }
      if (!$txt) continue;
      $sair = SITE . "/alerta.php?sair={$x['t']}"; $gerir = SITE . "/alerta.php?gerir={$x['t']}";
      $onde = $z ? " no distrito de $z" : '';
      if (enviar_email($em, 'Concertos novos dos teus músicos',
        "Olá,\n\nHá concertos novos dos músicos que segues$onde:\n$txt\nConfirma sempre a hora e os bilhetes na página da sala.\n\nEscolher músicos ou zona: $gerir\nDeixar de receber estes avisos: $sair\n\nMusitu · tu e os teus músicos",
        "\r\nList-Unsubscribe: <$sair>")) { $x['ult'] = $hoje; $n++; }
    }
    unset($x); gravar_json($f, $al);
    $log .= "; $n emails enviados";
    $log .= '; ' . pu_avisos_novos($novos, $art) . ' notificações';
  }
  flock($fl, LOCK_UN);
  file_put_contents("$p/avisos.log", $log . "\n", FILE_APPEND);
}
}
