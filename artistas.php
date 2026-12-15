<?php
// Os músicos para a aplicação, em duas partes, para o site abrir depressa:
//   data/artistas_app.json → artistas.php?p=app: o que o arranque precisa (nome, terra, foto, «já acabou»)
//   data/artistas_lig.json → artistas.php?p=lig: ligações (site, redes, MusicBrainz, Wikidata…), carregadas depois
// Gera-se de novo quando data/artistas.json muda; fica guardado já comprimido, e quem já tem a versão recebe 304.
require __DIR__ . '/comum.php';
const ART_APP = ['n', 'fim', 'terra', 'img'];
const ART_LIG = ['web', 'ig', 'fb', 'yt', 'sp', 'bc', 'wp', 'mb', 'dg', 'q'];
$p = ($_GET['p'] ?? '') === 'lig' ? 'lig' : 'app';
$src = __DIR__ . '/data/artistas.json';
if (!is_file($src)) { http_response_code(404); exit; }
clearstatcache();
$mt = filemtime($src); $etag = '"art-' . $p . '-' . $mt . '-' . filesize($src) . '-v1"';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache');
header('Vary: Accept-Encoding');
header('ETag: ' . $etag);
if (in_array($etag, array_map(fn($x) => trim(str_replace('-gzip', '', $x)), explode(',', $_SERVER['HTTP_IF_NONE_MATCH'] ?? '')), true)) { http_response_code(304); exit; }
$pasta = pasta_privada();
$gz = "$pasta/artistas_$p.json.gz";
if (!is_file($gz) || filemtime($gz) < $mt || filesize($gz) < 20) {
  $d = ler_json($src, ['artistas' => []]);
  $app = []; $lig = [];
  foreach ($d['artistas'] ?? [] as $k => $v) {
    foreach (ART_APP as $c) if (isset($v[$c]) && $v[$c] !== '' && $v[$c] !== []) $app[$k][$c] = $v[$c];
    if (!isset($app[$k])) $app[$k] = ['n' => $v['n'] ?? $k];
    foreach (ART_LIG as $c) if (isset($v[$c]) && $v[$c] !== '' && $v[$c] !== []) $lig[$k][$c] = $v[$c];
  }
  $f = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
  foreach (['app' => ['gerado' => $d['gerado'] ?? '', 'artistas' => $app, 'alias' => (object)($d['alias'] ?? [])], 'lig' => (object)$lig] as $q => $o) {
    $t = "$pasta/artistas_$q.json.gz.tmp" . getmypid();
    file_put_contents($t, gzencode(json_encode($o, $f), 6));
    rename($t, "$pasta/artistas_$q.json.gz");
  }
}
$corpo = file_get_contents($gz);
if (str_contains($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip') && !ini_get('zlib.output_compression')) {
  header('Content-Encoding: gzip');
  header('Content-Length: ' . strlen($corpo));
  echo $corpo;
} else echo gzdecode($corpo);
