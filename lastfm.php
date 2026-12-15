<?php
// Importar os artistas de uma conta do Last.fm (página pública da biblioteca, sem chave).
//   GET ?u=utilizador → {nomes: [...]} (até 300, os mais ouvidos primeiro)
require __DIR__ . '/comum.php';
header('Content-Type: application/json; charset=utf-8');
$u = preg_replace('~[^A-Za-z0-9_-]~', '', (string)($_GET['u'] ?? ''));
if (strlen($u) < 2 || strlen($u) > 15) { http_response_code(400); exit('{"erro":"Utilizador inválido."}'); }
$p = pasta_privada();
$ip = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . 'lastfm'); $lim = ler_json("$p/limites_lastfm.json", []); $t = time();
foreach ($lim as $k => $v) { $lim[$k] = array_values(array_filter($v, fn($x) => $x > $t - 3600)); if (!$lim[$k]) unset($lim[$k]); }
if (count($lim[$ip] ?? []) >= 10) { http_response_code(429); exit('{"erro":"Demasiados pedidos. Tenta daqui a uma hora."}'); }
$lim[$ip][] = $t; gravar_json("$p/limites_lastfm.json", $lim);
$nomes = [];
for ($pg = 1; $pg <= 6; $pg++) {
  $ch = curl_init("https://www.last.fm/user/$u/library/artists?date_preset=ALL&page=$pg");
  curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 12, CURLOPT_FOLLOWLOCATION => true, CURLOPT_USERAGENT => 'Mozilla/5.0 (Musitu)']);
  $h = curl_exec($ch); $cod = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
  if ($cod === 404 && $pg === 1) { http_response_code(404); exit('{"erro":"Não encontrámos esse utilizador do Last.fm."}'); }
  if ($cod !== 200 || !$h) break;
  preg_match_all('~class="chartlist-name"[^>]*>\s*<a[^>]*title="([^"]+)"~', $h, $m);
  if (!$m[1]) break;
  foreach ($m[1] as $n) $nomes[] = html_entity_decode($n, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}
if (!$nomes) { http_response_code(502); exit('{"erro":"O Last.fm não respondeu. A conta pode ser privada."}'); }
echo json_encode(['nomes' => array_values(array_unique($nomes))], JSON_UNESCAPED_UNICODE);
