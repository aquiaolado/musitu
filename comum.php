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
// Remetente: noreply@musitu.pt assim que o DNS do musitu.pt autorizar os servidores de email do Hostinger
// (criar a caixa noreply@musitu.pt no hPanel trata disso). Até lá, o endereço antigo, para os emails não falharem.
// Verifica o DNS uma vez por dia.
function remetente() {
  static $r = null; if ($r) return $r;
  $f = pasta_privada() . '/remetente.json'; $c = ler_json($f, []);
  if (($c['dia'] ?? '') !== date('Y-m-d')) {
    $spf = '';
    foreach (@dns_get_record('musitu.pt', DNS_TXT) ?: [] as $t) if (stripos($t['txt'] ?? '', 'v=spf1') === 0) $spf = $t['txt'];
    $c = ['dia' => date('Y-m-d'), 'spf' => $spf, 'ok' => (bool)preg_match('~include:\S*hostinger~i', $spf)];
    gravar_json($f, $c);
  }
  return $r = !empty($c['ok']) ? 'noreply@musitu.pt' : 'noreply@lagenda.pt';
}
function enviar_email($para, $assunto, $texto, $extra = '', $responder = '') {
  $de = remetente();
  $responder = filter_var($responder, FILTER_VALIDATE_EMAIL) ?: $de;  // pedidos de programadores: a resposta vai para quem perguntou
  $cab = "From: Musitu <$de>\r\nReply-To: $responder\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: 8bit" . $extra;
  return @mail($para, '=?UTF-8?B?' . base64_encode($assunto) . '?=', $texto, $cab, $de === 'noreply@musitu.pt' ? "-f$de" : '');
}
// Avisos diários a quem subscreveu (ver avisos.php).
require_once __DIR__ . '/avisos.php';

// O endereço público é musitu.pt; o subdomínio do Lagenda continua escondido dos motores de busca.
function e_publico() { return (bool)preg_match('~(^|\.)musitu\.pt$~', strtolower($_SERVER['HTTP_HOST'] ?? '')); }
function site_base() { $h = strtolower($_SERVER['HTTP_HOST'] ?? ''); return preg_match('~(^|\.)(musitu\.pt|lagenda\.pt)$~', $h) ? "https://$h" : 'https://musitu.pt'; }

// Sem acentos e em minúsculas, para comparar nomes como a aplicação («PLUTONIO» é o Plutónio).
function sem_acentos($s) {
  $s = (string)$s;
  if (class_exists('Normalizer')) $s = preg_replace('~\p{Mn}+~u', '', Normalizer::normalize($s, Normalizer::FORM_D) ?: $s);
  return mb_strtolower($s);
}

// Próximos concertos de um músico, juntando todas as fontes e os acrescentados por ele.
function concertos_do_musico($a, $art) {
  $dados = __DIR__ . '/data';
  $hoje = date('Y-m-d');
  $nome = $art['n'];
  $varias = strpos(trim($nome), ' ') !== false && mb_strlen($nome) >= 6; // uma só palavra: só se o título começar pelo nome
  $re = mb_strlen(trim($nome)) >= 5 ? '~' . ($varias ? '(?<![\p{L}\d])' : '^') . preg_quote(sem_acentos(trim($nome)), '~') . ($varias ? '(?![\p{L}\d])~u' : '\s*([-–—:|,(/+&]|e\s|$)~u') : null;
  $lista = [];
  static $cache = [];
  foreach (['concertos.json', 'concertos_musicos.json', 'concertos_fontes.json'] as $fx) {
    $d = $cache[$fx] ??= ler_json("$dados/$fx", []);
    $salas = $d['salas'] ?? [];
    foreach ($d['concertos'] ?? [] as $c) {
      $meu = in_array($a, $c['a'] ?? [], true) || ($re && preg_match($re, sem_acentos($c["n"])));
      if (!$meu) continue;
      $s = $salas[$c['l']] ?? [];
      foreach ($c['d'] as $dia) {
        if ($dia < $hoje) continue;
        $k = $dia . '|' . mb_strtolower(mb_substr(($s['n'] ?? '') ?: $c['n'], 0, 20));
        $lista[$k] = ['d' => $dia, 'h' => $c['h'] ?? '', 'n' => $c['n'], 'sala' => $s['n'] ?? '', 'cidade' => $s['c'] ?? '', 'dist' => $s['dist'] ?? '',
                      'g' => !empty($c['g']), 'p' => $c['p'] ?? '', 'b' => $c['b'] ?? '', 'f' => ($c['f'] ?? '') ?: 'Lagenda', 'u' => $c['u'] ?? (($c['pg'] ?? '') ? "https://lagenda.pt/e/{$c['pg']}.html" : ''), 'x' => $c['x'] ?? ''];
      }
    }
  }
  $ap = ($cache['aprovadas'] ??= ler_json(pasta_privada() . '/aprovadas.json', []))[$a] ?? [];
  foreach ($ap['concertos'] ?? [] as $c) {
    if ($c['d'] < $hoje) continue;
    $lista[$c['d'] . '|' . mb_strtolower(mb_substr($c['sala'], 0, 20))] = ['d' => $c['d'], 'h' => $c['h'], 'n' => $nome, 'sala' => $c['sala'], 'cidade' => $c['cidade'], 'g' => !empty($c['g']), 'p' => $c['p'], 'u' => $c['u'], 'f' => 'o próprio músico'];
  }
  // concertos que o próprio músico disse que não são dele ou foram cancelados
  $fora = array_map(fn($c) => chave_esconder($c['d'], $c['sala']), $ap['esconder'] ?? []);
  // «cancelado» fica na lista, marcado (como no site); «não é nosso» sai
  foreach ($ap['esconder'] ?? [] as $c) if ($c['m'] === 'cancelado') foreach ($lista as &$x) if (chave_esconder($x['d'], $x['sala']) === chave_esconder($c['d'], $c['sala'])) $x['x'] = 'cancelado';
  unset($x);
  $fora = array_map(fn($c) => chave_esconder($c['d'], $c['sala']), array_filter($ap['esconder'] ?? [], fn($c) => $c['m'] !== 'cancelado'));
  if ($fora) $lista = array_filter($lista, fn($x) => !in_array(chave_esconder($x['d'], $x['sala']), $fora, true));
  ksort($lista);
  $lista = array_values($lista);
  return $lista;
}

// Preço mais barato de um texto de preço, igual a preco() em assets/app.js: «15 a 30 €» → «desde 15 €».
function preco_numeros($p) {
  $p = trim((string)$p);
  if ($p === '' || mb_strlen($p) > 40 || !preg_match('~€|eur~iu', $p)) return [];
  $p = preg_replace('~\d{1,2}/\d{1,2}(/\d{2,4})?|\d{1,2}\.\d{1,2}\.\d{2,4}~', ' ', $p);
  preg_match_all('~\d+(?:[.,]\d{1,2})?~', $p, $m);
  return array_values(array_filter(array_map(fn($n) => (float)str_replace(',', '.', $n), $m[0]), fn($n) => $n > 0 && $n < 9999));
}
function preco_minimo($p) { $ns = preco_numeros($p); return $ns ? (string)min($ns) : null; }
function preco_curto($p) {
  $p = trim((string)$p); if ($p === '' || stripos($p, 'desde ') === 0) return $p;
  $ns = preco_numeros($p); if (!$ns) return $p;
  $lo = min($ns); $t = ($lo == (int)$lo ? (string)(int)$lo : str_replace('.', ',', sprintf('%.2f', $lo))) . ' €';
  return max($ns) > $lo ? "desde $t" : $t;
}
// Estado dos bilhetes, só quando a bilheteira o diz: «esgotado» ou «ultimos».
function estado_bilhetes($b) { return $b === 'esgotado' ? 'Esgotado' : ($b === 'ultimos' ? 'Últimos bilhetes' : ''); }

function chave_esconder($d, $sala) { return $d . '|' . mb_strtolower(trim((string)$sala)); }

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
    foreach (array_merge($a['esconder'] ?? [], $pr['esconder']) as $c) if ($c['d'] >= date('Y-m-d')) $e[chave_esconder($c['d'], $c['sala'])] = $c;
    $a['esconder'] = array_values($e);
  }
  if (($pr['terra'] ?? '') !== '') $a['terra'] = $pr['terra'];
  if (!empty($pr['sem_foto'])) $a['sem_foto'] = 1;
  // fotografia enviada pelo projeto: passa de pendente a aprovada (fica na pasta privada e o site mostra-a por foto.php)
  if (!empty($pr['foto']['f']) && is_file("$p/fotos/" . basename($pr['foto']['f']))) {
    $novo = $pr['artista'] . '-' . time() . '.jpg';
    rename("$p/fotos/" . basename($pr['foto']['f']), "$p/fotos/$novo");
    if (!empty($a['foto']['f']) && is_file("$p/fotos/" . basename($a['foto']['f']))) @unlink("$p/fotos/" . basename($a['foto']['f']));
    $a['foto'] = ['f' => $novo, 'autor' => $pr['foto']['autor'] ?? '', 'quando' => date('Y-m-d')];
    unset($a['sem_foto']);
  }
  if (($pr['genero'] ?? '') !== '' && isset(ler_json(__DIR__ . '/data/generos.json', [])['f'][$pr['genero']])) $a['genero'] = $pr['genero'];
  // «Esta página é minha» aprovado: a página ganha o selo «verificado»
  if (!empty($pr['reivindicar'])) $a['verificado'] = date('Y-m-d');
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
// Avisa o Paulo por email quando chega um pedido de um músico. O email fica na pasta privada
// (config.json, definido na página de gestão), não no código, porque o repositório é público.
function avisar_gestao($pr, $aplicado = false) {
  $em = ler_json(pasta_privada() . '/config.json', [])['email_gestao'] ?? '';
  if (!$em) return false;
  $nome = ($pr['nome'] ?? '') ?: $pr['artista'];
  $l = [];
  if (!empty($pr['bio'])) $l[] = 'Descrição nova';
  if (!empty($pr['lig'])) $l[] = 'Ligações: ' . implode(', ', array_keys($pr['lig']));
  if (!empty($pr['contrato'])) $l[] = 'Contacto para contratar';
  foreach ($pr['concertos'] ?? [] as $c) $l[] = "Concerto novo: {$c['d']} · {$c['sala']}, {$c['cidade']}";
  foreach ($pr['esconder'] ?? [] as $c) $l[] = ($c['m'] === 'cancelado' ? 'Cancelado: ' : 'Não é deles: ') . "{$c['d']} · {$c['n']}";
  if (!empty($pr['terra'])) $l[] = "Terra: {$pr['terra']}";
  if (!empty($pr['sem_foto'])) $l[] = 'Retirar a fotografia';
  if (!empty($pr['genero'])) $l[] = "Género: {$pr['genero']}";
  if (!empty($pr['reivindicar'])) array_unshift($l, 'Pede para gerir a página (selo «verificado»): ' . ($pr['reivindicar']['papel'] ?? '') . (($pr['reivindicar']['prova'] ?? '') ? ' · prova: ' . $pr['reivindicar']['prova'] : ''));
  if (!empty($pr['nota'])) $l[] = "Nota: {$pr['nota']}";
  $txt = ($aplicado ? "$nome atualizou a página (já está no site, porque o email já foi aprovado antes).\n\n" : "Há um pedido novo de $nome à espera de aprovação.\n\n")
    . 'De: ' . trim(($pr['quem'] ?? '') . ' <' . ($pr['email'] ?? '') . '>') . "\n\n- " . implode("\n- ", $l ?: ['(sem alterações)'])
    . "\n\n" . ($aplicado ? 'Ver a página: ' . site_base() . '/' . $pr['artista'] : 'Aprovar ou rejeitar: ' . site_base() . '/gestao.php') . "\n\nMusitu";
  return enviar_email($em, ($aplicado ? 'Musitu: página atualizada · ' : 'Musitu: pedido novo · ') . $nome, $txt);
}
function confia($artista, $email) { return $email && in_array(strtolower($email), ler_json(pasta_privada() . '/confiaveis.json', [])[$artista] ?? [], true); }

// Envia a quem gere a página um link para entrar sem palavra-passe (vale 60 dias nesse navegador).
function enviar_link_entrar($em, $a, $intro = '') {
  $f = pasta_privada() . '/sessoes.json'; $t = bin2hex(random_bytes(24));
  $fp = fopen("$f.lock", 'c'); flock($fp, LOCK_EX);
  $s = array_filter(ler_json($f, []), fn($x) => $x['exp'] > time());
  $s[$t] = ['email' => strtolower($em), 'exp' => time() + 60 * 86400]; gravar_json($f, $s); flock($fp, LOCK_UN);
  return enviar_email($em, 'Entrar no Musitu', "Olá,\n\n" . ($intro ?: 'Para entrares no teu painel do Musitu (seguidores, visitas, pôr concertos e atualizar a página), abre esta ligação') . " (vale 60 dias neste navegador):\n" . site_base() . "/entrar.php?t=$t&a=$a\n\nSe não foste tu, ignora esta mensagem.\n\nMusitu · tu e os teus músicos");
}
// Géneros (data/generos.json) com o género principal escolhido pelos próprios músicos nas páginas verificadas ou aprovadas.
function ler_generos() {
  static $G = null; if ($G !== null) return $G;
  $G = ler_json(__DIR__ . '/data/generos.json', []);
  foreach (ler_json(pasta_privada() . '/aprovadas.json', []) as $a => $x) {
    $g = $x['genero'] ?? ''; if (!$g || !isset($G['f'][$g]) || ($G['a'][$a] ?? '') === $g) continue;
    $velho = $G['a'][$a] ?? '';
    $G['m'][$a] = array_values(array_unique(array_filter(array_merge([$velho], $G['m'][$a] ?? []), fn($k) => $k && $k !== $g)));
    if (!$G['m'][$a]) unset($G['m'][$a]);
    $G['a'][$a] = $g;
  }
  return $G;
}
