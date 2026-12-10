<?php
// Página de um músico (/nome) ou de um concelho (/terra/nome), já com o conteúdo escrito,
// para os motores de busca e para as pré-visualizações quando se partilha uma ligação.
require __DIR__ . '/comum.php';
require __DIR__ . '/casca.php';
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$dados = __DIR__ . '/data';
$artistas = ler_json("$dados/artistas.json", ['artistas' => []])['artistas'] ?? [];
$M = ['', 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho', 'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro'];
$foto = fn($v) => !empty($v['img']) ? 'https://commons.wikimedia.org/wiki/Special:FilePath/' . $v['img'] . '?width=800' : '';

if (isset($_GET['t'])) {
  $t = preg_replace('~[^a-z0-9-]~', '', (string)$_GET['t']);
  $terras = ler_json("$dados/terras.json", []);
  $x = $terras[$t] ?? null;
  if (!$x) { http_response_code(404); casca('Concelho não encontrado · Musitu', 'Concertos e músicos de Portugal.', "/terra/$t"); exit; }
  $mus = array_values(array_filter($x['m'] ?? [], fn($a) => isset($artistas[$a])));
  $c = '<h1>Música em ' . $h($x['n']) . '</h1><p>' . count($mus) . ' músicos e bandas de ' . $h($x['n']) . '.</p><ul>';
  foreach (array_slice($mus, 0, 300) as $a) $c .= '<li><a href="/' . $h($a) . '">' . $h($artistas[$a]['n']) . '</a></li>';
  $c .= '</ul>';
  casca('Música em ' . $x['n'] . ': músicos, bandas e concertos · Musitu', 'Músicos, bandas, filarmónicas e coros de ' . $x['n'] . ', e os próximos concertos no concelho.', "/terra/$t", $c);
  exit;
}

$a = preg_replace('~[^a-z0-9-]~', '', (string)($_GET['a'] ?? ''));
$v = $artistas[$a] ?? null;
if (!$v) { http_response_code(404); casca('Página não encontrada · Musitu', 'Os concertos de todos os músicos portugueses.', "/$a"); exit; }
$ap = ler_json(pasta_privada() . '/aprovadas.json', [])[$a] ?? [];
if (!empty($ap['sem_foto'])) unset($v['img']);
$lista = concertos_do_musico($a, $v);
$bio = $ap['bio'] ?? '';
$n = $v['n'];
$prox = $lista[0] ?? null;
$desc = $prox
  ? "Próximo concerto de $n: " . (int)substr($prox['d'], 8) . ' de ' . $M[(int)substr($prox['d'], 5, 2)] . ' em ' . trim($prox['sala'] . ', ' . $prox['cidade'], ', ') . '. ' . count($lista) . ' concertos marcados. Agenda sempre atualizada no Musitu.'
  : (!empty($v['fim']) ? "$n: discos, membros e história, no Musitu, o portal de todos os músicos portugueses." : "Agenda de concertos de $n, sempre atualizada. Segue para saberes quando toca perto de ti.");
$eventos = [];
$c = '<h1>' . $h($n) . '</h1>' . ($bio ? '<p>' . $h($bio) . '</p>' : '');
if ($lista) {
  $c .= '<h2>Próximos concertos</h2><ul>';
  foreach ($lista as $x) {
    $c .= '<li>' . (int)substr($x['d'], 8) . ' de ' . $M[(int)substr($x['d'], 5, 2)] . ' de ' . substr($x['d'], 0, 4) . ($x['h'] ? ', ' . $h($x['h']) : '') . ' · ' . $h($x['n']) . ' · ' . $h(trim($x['sala'] . ', ' . $x['cidade'], ', ')) . '</li>';
    $ini = $x['d'] . (preg_match('~^(\d{1,2})h(\d{2})?~', $x['h'], $m) ? sprintf('T%02d:%02d:00', $m[1], $m[2] ?? 0) : '');
    $eventos[] = ['@type' => 'MusicEvent', 'name' => $x['n'], 'startDate' => $ini, 'eventStatus' => 'https://schema.org/EventScheduled',
      'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
      'location' => ['@type' => 'Place', 'name' => $x['sala'] ?: $x['cidade'], 'address' => ['@type' => 'PostalAddress', 'addressLocality' => $x['cidade'], 'addressCountry' => 'PT']],
      'performer' => ['@type' => 'MusicGroup', 'name' => $n], 'url' => $x['u'] ?: site_base() . "/$a"]
      + ($x['g'] ? ['isAccessibleForFree' => true] : []);
  }
  $c .= '</ul>';
}
$mesmo = array_values(array_filter([$v['web'] ?? '', !empty($v['ig']) ? 'https://www.instagram.com/' . $v['ig'] : '', !empty($v['fb']) ? 'https://www.facebook.com/' . $v['fb'] : '',
  !empty($v['sp']) ? 'https://open.spotify.com/artist/' . $v['sp'] : '', !empty($v['q']) ? 'https://www.wikidata.org/wiki/' . $v['q'] : '', !empty($v['mb']) ? 'https://musicbrainz.org/artist/' . $v['mb'] : '']));
$ld = ['@context' => 'https://schema.org', '@type' => 'MusicGroup', 'name' => $n, 'url' => site_base() . "/$a", 'sameAs' => $mesmo] + ($foto($v) ? ['image' => $foto($v)] : []) + ($bio ? ['description' => $bio] : []) + ($eventos ? ['event' => array_slice($eventos, 0, 30)] : []);
casca("$n · concertos e agenda · Musitu", $desc, "/$a", $c, $ld, $foto($v));
