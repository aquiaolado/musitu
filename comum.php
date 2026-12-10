<?php
// Funções comuns do Musitu. Os dados das edições ficam fora da pasta pública do site.
function pasta_privada() {
  // Dados privados (aprovações, seguidores, avisos) fora da pasta pública do site.
  // No musitu.pt: domains/musitu.pt/musitu_privado. Na primeira vez copia o que havia no subdomínio antigo do Lagenda.
  static $p = null; if ($p) return $p;
  if (basename(__DIR__) === 'public_html') {
    $p = dirname(__DIR__) . '/musitu_privado';
    $velha = dirname(__DIR__, 2) . '/lagenda.pt/musitu_privado';
    if (!is_dir($p) && is_dir($velha)) {
      @mkdir($p, 0700, true);
      $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($velha, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::SELF_FIRST);
      foreach ($it as $f) { $d = $p . substr($f->getPathname(), strlen($velha)); $f->isDir() ? @mkdir($d, 0700, true) : @copy($f->getPathname(), $d); }
    }
  } else $p = dirname(__DIR__, 2) . '/musitu_privado';
  if (!is_dir($p)) @mkdir($p, 0700, true);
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
      foreach ($x['a'] as $a) if (isset($novos[$a])) $txt .= "\n" . $art[$a]['n'] . "\n  " . implode("\n  ", array_slice($novos[$a], 0, 10)) . "\n  " . site_base() . "/$a\n";
      if (!$txt) continue;
      $sair = site_base() . "/alerta.php?sair={$x['t']}";
      if (enviar_email($em, 'Concertos novos dos teus músicos', "Olá,\n\nHá concertos novos dos músicos que segues:\n$txt\nConfirma sempre a hora e os bilhetes na página da sala.\n\nPara deixares de receber estes avisos: $sair\n\nMusitu · tu e os teus músicos", "\r\nList-Unsubscribe: <$sair>")) { $x['ult'] = $hoje; $n++; }
    }
    unset($x); gravar_json($f, $al); flock($fl, LOCK_UN);
    $log .= "; $n emails enviados";
  }
  file_put_contents("$p/avisos.log", $log . "\n", FILE_APPEND);
}

// O endereço público é musitu.pt; o subdomínio do Lagenda continua escondido dos motores de busca.
function e_publico() { return (bool)preg_match('~(^|\.)musitu\.pt$~', strtolower($_SERVER['HTTP_HOST'] ?? '')); }
function site_base() { $h = strtolower($_SERVER['HTTP_HOST'] ?? ''); return preg_match('~(^|\.)(musitu\.pt|lagenda\.pt)$~', $h) ? "https://$h" : 'https://musitu.pt'; }

// Próximos concertos de um músico, juntando todas as fontes e os acrescentados por ele.
function concertos_do_musico($a, $art) {
  $dados = __DIR__ . '/data';
  $hoje = date('Y-m-d');
  $nome = $art['n'];
  $varias = strpos(trim($nome), ' ') !== false && mb_strlen($nome) >= 6; // uma só palavra: só se o título começar pelo nome
  $re = mb_strlen(trim($nome)) >= 5 ? '~' . ($varias ? '(?<![\p{L}\d])' : '^') . preg_quote(mb_strtolower(trim($nome)), '~') . ($varias ? '(?![\p{L}\d])~u' : '\s*([-–—:|,(/+&]|e\s|$)~u') : null;
  $lista = [];
  foreach (['concertos.json', 'concertos_musicos.json', 'concertos_fontes.json'] as $fx) {
    $d = ler_json("$dados/$fx", []);
    $salas = $d['salas'] ?? [];
    foreach ($d['concertos'] ?? [] as $c) {
      $meu = in_array($a, $c['a'] ?? [], true) || ($re && preg_match($re, mb_strtolower($c['n'])));
      if (!$meu) continue;
      $s = $salas[$c['l']] ?? [];
      foreach ($c['d'] as $dia) {
        if ($dia < $hoje) continue;
        $k = $dia . '|' . mb_strtolower(mb_substr(($s['n'] ?? '') ?: $c['n'], 0, 20));
        $lista[$k] = ['d' => $dia, 'h' => $c['h'] ?? '', 'n' => $c['n'], 'sala' => $s['n'] ?? '', 'cidade' => $s['c'] ?? '',
                      'g' => !empty($c['g']), 'p' => $c['p'] ?? '', 'u' => $c['u'] ?? (($c['pg'] ?? '') ? "https://lagenda.pt/e/{$c['pg']}.html" : '')];
      }
    }
  }
  $ap = ler_json(pasta_privada() . '/aprovadas.json', [])[$a] ?? [];
  foreach ($ap['concertos'] ?? [] as $c) {
    if ($c['d'] < $hoje) continue;
    $lista[$c['d'] . '|' . mb_strtolower(mb_substr($c['sala'], 0, 20))] = ['d' => $c['d'], 'h' => $c['h'], 'n' => $nome, 'sala' => $c['sala'], 'cidade' => $c['cidade'], 'g' => !empty($c['g']), 'p' => $c['p'], 'u' => $c['u']];
  }
  // concertos que o próprio músico disse que não são dele ou foram cancelados
  $fora = array_map(fn($c) => chave_concerto($c['d'], $c['sala']), $ap['esconder'] ?? []);
  if ($fora) $lista = array_filter($lista, fn($x) => !in_array(chave_concerto($x['d'], $x['sala']), $fora, true));
  ksort($lista);
  $lista = array_values($lista);
  return $lista;
}

function chave_concerto($d, $sala) { return $d . '|' . mb_strtolower(trim((string)$sala)); }

// Junta uma proposta aprovada à página do músico e passa a confiar no email de quem a fez,
// para as alterações seguintes dessa pessoa entrarem logo (depois de entrar pelo link enviado por email).
function aplicar_proposta($pr) {
  $p = pasta_privada();
  $ap = ler_json("$p/aprovadas.json", []); $a = $ap[$pr['artista']] ?? ['lig' => [], 'concertos' => []];
  if (($pr['bio'] ?? '') !== '') $a['bio'] = $pr['bio'];
  $a['lig'] = array_merge($a['lig'] ?? [], $pr['lig'] ?? []);
  if (!empty($pr['contrato'])) $a['contrato'] = array_merge($a['contrato'] ?? [], $pr['contrato']);
  $a['concertos'] = array_values(array_filter(array_merge($a['concertos'] ?? [], $pr['concertos'] ?? []), fn($c) => $c['d'] >= date('Y-m-d')));
  if (!empty($pr['esconder'])) {
    $e = [];
    foreach (array_merge($a['esconder'] ?? [], $pr['esconder']) as $c) if ($c['d'] >= date('Y-m-d')) $e[chave_concerto($c['d'], $c['sala'])] = $c;
    $a['esconder'] = array_values($e);
  }
  if (($pr['terra'] ?? '') !== '') $a['terra'] = $pr['terra'];
  if (!empty($pr['sem_foto'])) $a['sem_foto'] = 1;
  $a['editado'] = date('Y-m-d'); $ap[$pr['artista']] = $a; gravar_json("$p/aprovadas.json", $ap);
  if (!empty($pr['email'])) {
    $cf = ler_json("$p/confiaveis.json", []);
    $cf[$pr['artista']] = array_values(array_unique(array_merge($cf[$pr['artista']] ?? [], [strtolower($pr['email'])])));
    gravar_json("$p/confiaveis.json", $cf);
  }
}
// Quem entrou pelo link do email: devolve o email, ou '' se não há sessão válida.
function sessao_musico() {
  $t = preg_replace('~[^a-f0-9]~', '', $_COOKIE['musitu_m'] ?? '');
  if (strlen($t) !== 48) return '';
  $s = ler_json(pasta_privada() . '/sessoes.json', [])[$t] ?? null;
  return ($s && $s['exp'] > time()) ? $s['email'] : '';
}
function confia($artista, $email) { return $email && in_array(strtolower($email), ler_json(pasta_privada() . '/confiaveis.json', [])[$artista] ?? [], true); }
