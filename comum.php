<?php
// Funções comuns do Musitu. Os dados das edições ficam fora da pasta pública do site.
function pasta_privada() {
  $p = dirname(__DIR__, 2) . '/musitu_privado';
  if (!is_dir($p)) { @mkdir($p, 0700, true); @mkdir("$p/pendentes", 0700, true); }
  if (!is_dir("$p/pendentes")) @mkdir("$p/pendentes", 0700, true);
  return $p;
}
function ler_json($f, $vazio) { return is_file($f) ? (json_decode(file_get_contents($f), true) ?: $vazio) : $vazio; }
function gravar_json($f, $d) { file_put_contents("$f.tmp", json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); rename("$f.tmp", $f); }
function limpa($s, $max = 300) { return mb_substr(trim(strip_tags((string)$s)), 0, $max); }
function url_ok($u) { $u = limpa($u, 300); return ($u === '' || preg_match('~^https?://~i', $u)) ? $u : ''; }
function enviar_email($para, $assunto, $texto, $extra = '') {
  $cab = "From: Musitu <noreply@lagenda.pt>\r\nReply-To: noreply@lagenda.pt\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit" . $extra;
  return @mail($para, '=?UTF-8?B?' . base64_encode($assunto) . '?=', $texto, $cab);
}
// Uma vez por dia, depois das 11h (a recolha acaba por volta das 10h30), a primeira visita ao site
// envia os avisos dos concertos novos. Não precisa de tarefa agendada no servidor.
function avisos_do_dia() {
  if ((int)date('G') < 11) return;
  $p = pasta_privada(); $marca = "$p/avisos_enviados.txt"; $hoje = date('Y-m-d');
  if (is_file($marca) && trim(file_get_contents($marca)) === $hoje) return;
  $fp = fopen("$marca.lock", 'c'); if (!flock($fp, LOCK_EX | LOCK_NB)) return;
  if (is_file($marca) && trim(file_get_contents($marca)) === $hoje) return;
  file_put_contents($marca, $hoje);
  $dados = __DIR__ . '/data';
  $d = ler_json("$dados/concertos.json", []);
  if (($d['gerado'] ?? '') !== $hoje) { file_put_contents($marca, ''); return; } // a recolha de hoje ainda não chegou
  $art = ler_json("$dados/artistas.json", ['artistas' => []])['artistas'] ?? [];
  $novos = [];
  foreach ($d['concertos'] ?? [] as $c) {
    if (($c['nv'] ?? '') !== $hoje) continue;
    $s = $d['salas'][$c['l']] ?? [];
    foreach ($c['a'] ?? [] as $a) if (isset($art[$a]))
      $novos[$a][] = date('d/m', strtotime($c['d'][0])) . ($c['h'] ? " {$c['h']}" : '') . " · {$c['n']} · " . trim(($s['n'] ?? '') . ', ' . ($s['c'] ?? ''), ', ');
  }
  $log = "$hoje: concertos novos de " . count($novos) . " músicos";
  if ($novos) {
    $f = "$p/alertas.json"; $fl = fopen("$f.lock", 'c'); flock($fl, LOCK_EX);
    $al = ler_json($f, []); $n = 0;
    foreach ($al as $em => &$x) {
      if (empty($x['ok']) || ($x['ult'] ?? '') === $hoje) continue;
      $txt = '';
      foreach ($x['a'] as $a) if (isset($novos[$a])) $txt .= "\n" . $art[$a]['n'] . "\n  " . implode("\n  ", array_slice($novos[$a], 0, 10)) . "\n  https://musitu.lagenda.pt/$a\n";
      if (!$txt) continue;
      $sair = "https://musitu.lagenda.pt/alerta.php?sair={$x['t']}";
      if (enviar_email($em, 'Concertos novos dos teus músicos', "Olá,\n\nHá concertos novos dos músicos que segues:\n$txt\nConfirma sempre a hora e os bilhetes na página da sala.\n\nPara deixares de receber estes avisos: $sair\n\nMusitu · tu e os teus músicos", "\r\nList-Unsubscribe: <$sair>")) { $x['ult'] = $hoje; $n++; }
    }
    unset($x); gravar_json($f, $al); flock($fl, LOCK_UN);
    $log .= "; $n emails enviados";
  }
  file_put_contents("$p/avisos.log", $log . "\n", FILE_APPEND);
}
