<?php
// Notificações no telemóvel ou no computador (Web Push), sem email, para quem as liga no site.
//
// Como funciona, sem bibliotecas externas:
//  - As chaves VAPID do servidor são criadas aqui na primeira vez e ficam em musitu_privado/vapid.pem
//    (fora do site e do repositório, que é público). Se se perderem, criam-se outras e quem tinha
//    avisos ligados tem de os ligar outra vez.
//  - A mensagem enviada ao serviço de notificações (Google, Mozilla, Apple, Microsoft) vai vazia:
//    não é preciso cifrar nada. O service worker (sw.js) acorda e pede o texto a push.php.
//  - Cada aparelho fica em musitu_privado/push.json: endereço do serviço, músicos seguidos, zona
//    e as notificações por entregar ('p').
if (!defined('MUSITU_PUSH')) {
define('MUSITU_PUSH', 1);

function pu_b64($s) { return rtrim(strtr(base64_encode($s), '+/', '-_'), '='); }
function pu_ficheiro() { return pasta_privada() . '/push.json'; }

// Chave privada do servidor (criada na primeira vez).
function pu_chave() {
  static $k = null; if ($k) return $k;
  $f = pasta_privada() . '/vapid.pem';
  if (is_file($f)) $k = openssl_pkey_get_private(file_get_contents($f));
  if (!$k) {
    $k = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    if (!$k) return null;
    openssl_pkey_export($k, $pem);
    file_put_contents($f, $pem); @chmod($f, 0600);
  }
  return $k;
}
// Chave pública em bruto (65 bytes, 0x04 || x || y), em base64url, para o navegador.
function pu_publica() {
  $k = pu_chave(); if (!$k) return '';
  $e = openssl_pkey_get_details($k)['ec'];
  return pu_b64("\x04" . str_pad($e['x'], 32, "\0", STR_PAD_LEFT) . str_pad($e['y'], 32, "\0", STR_PAD_LEFT));
}
// Assinatura ES256: o OpenSSL dá-a em DER, o JWT quer r || s com 32 bytes cada.
function pu_der_para_raw($der) {
  $p = 2; if (ord($der[1]) & 0x80) $p += ord($der[1]) & 0x7f;
  $ler = function () use ($der, &$p) { $p++; $n = ord($der[$p++]); $v = substr($der, $p, $n); $p += $n; return str_pad(ltrim($v, "\0"), 32, "\0", STR_PAD_LEFT); };
  return $ler() . $ler();
}
function pu_jwt($aud) {
  $h = pu_b64(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
  $c = pu_b64(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => 'https://musitu.pt']));
  if (!openssl_sign("$h.$c", $sig, pu_chave(), OPENSSL_ALGO_SHA256)) return '';
  return "$h.$c." . pu_b64(pu_der_para_raw($sig));
}
// Só serviços de notificações conhecidos (o endereço vem do navegador).
function pu_endereco_ok($u) {
  $p = parse_url((string)$u);
  if (($p['scheme'] ?? '') !== 'https' || empty($p['host'])) return false;
  return (bool)preg_match('~(^|\.)(fcm\.googleapis\.com|android\.googleapis\.com|push\.services\.mozilla\.com|push\.apple\.com|notify\.windows\.com)$~i', $p['host']);
}
// Acorda um aparelho. Devolve o código HTTP (201 = entregue; 404/410 = já não existe).
function pu_tocar($endpoint) {
  if (!pu_endereco_ok($endpoint) || !function_exists('curl_init')) return 0;
  $u = parse_url($endpoint); $aud = "https://{$u['host']}";
  $ch = curl_init($endpoint);
  curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => '', CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10,
    CURLOPT_HTTPHEADER => ['TTL: 86400', 'Urgency: normal', 'Content-Length: 0', 'Authorization: vapid t=' . pu_jwt($aud) . ', k=' . pu_publica()]]);
  curl_exec($ch); $cod = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  return $cod;
}
// Junta notificações à fila de um aparelho e acorda-o. Apaga aparelhos que já não existem.
function pu_entregar(&$todos, $id, $itens) {
  $todos[$id]['p'] = array_slice(array_merge($todos[$id]['p'] ?? [], $itens), -20);
  $cod = pu_tocar($todos[$id]['e']);
  if ($cod === 404 || $cod === 410) unset($todos[$id]);
  return $cod;
}
// Músicos seguidos por quem tem notificações ligadas (para avisos_do_dia saber quem ver).
function pu_seguidos() {
  $s = [];
  foreach (ler_json(pu_ficheiro(), []) as $x) foreach ($x['a'] ?? [] as $a) $s[$a] = 1;
  return $s;
}
// Chamado por avisos_do_dia() com os concertos novos de cada músico: uma notificação por músico.
function pu_avisos_novos($novos, $art) {
  if (!$novos) return 0;
  $f = pu_ficheiro(); $fp = fopen("$f.lock", 'c'); flock($fp, LOCK_EX);
  $todos = ler_json($f, []); $n = 0; $hoje = date('Y-m-d');
  foreach (array_keys($todos) as $id) {
    $x = $todos[$id]; if (($x['ult'] ?? '') === $hoje) continue;
    $z = $x['z'] ?? ''; $itens = [];
    foreach ($x['a'] ?? [] as $a) {
      $l = array_values(array_filter($novos[$a] ?? [], fn($c) => $z === '' || ($c['dist'] ?? '') === '' || $c['dist'] === $z));
      if (!$l) continue;
      $c = $l[0]; $onde = ($c['sala'] ?: $c['n']) && av_sem_acentos($c['sala'] ?: $c['n']) !== av_sem_acentos($c['cidade']) ? trim(($c['sala'] ?: $c['n']) . ', ' . $c['cidade'], ', ') : $c['cidade'];
      $itens[] = ['t' => $art[$a]['n'], 'b' => count($l) === 1 ? 'Concerto novo: ' . date('d/m', strtotime($c['d'])) . " · $onde" : count($l) . ' concertos novos, o primeiro a ' . date('d/m', strtotime($c['d'])) . " · $onde", 'u' => "/$a"];
    }
    if (!$itens) continue;
    $todos[$id]['ult'] = $hoje;
    if (in_array(pu_entregar($todos, $id, $itens), [200, 201, 202], true)) $n++;
  }
  gravar_json($f, $todos);
  flock($fp, LOCK_UN);
  return $n;
}
}
