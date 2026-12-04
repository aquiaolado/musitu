<?php
// Agenda de um músico, para quem a quiser levar para outro sítio:
//   agenda.php?a=slug&f=ics   → calendário para subscrever no telemóvel (webcal://)
//   agenda.php?a=slug&f=html  → caixa para pôr no site do músico (iframe)
//   agenda.php?a=slug         → JSON
require __DIR__ . '/comum.php';
$a = preg_replace('~[^a-z0-9-]~', '', (string)($_GET['a'] ?? ''));
$f = $_GET['f'] ?? 'json';
$dados = __DIR__ . '/data';
$art = (ler_json("$dados/artistas.json", ['artistas' => []])['artistas'] ?? [])[$a] ?? null;
if (!$art) { http_response_code(404); exit('Músico não encontrado'); }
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
ksort($lista);
$lista = array_values($lista);
$ficha = "https://musitu.lagenda.pt/$a";
$M = ['', 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
$W = ['dom', 'seg', 'ter', 'qua', 'qui', 'sex', 'sáb'];

if ($f === 'ics') {
  header('Content-Type: text/calendar; charset=utf-8');
  header('Content-Disposition: inline; filename="' . $a . '.ics"');
  $e = fn($t) => str_replace(["\\", ",", ";", "\n"], ["\\\\", "\\,", "\;", " "], (string)$t);
  $o = ["BEGIN:VCALENDAR", "VERSION:2.0", "PRODID:-//Musitu//PT", "CALSCALE:GREGORIAN", "X-WR-CALNAME:" . $e("$nome · concertos"), "X-WR-TIMEZONE:Europe/Lisbon", "REFRESH-INTERVAL;VALUE=DURATION:PT12H"];
  foreach ($lista as $c) {
    $dt = str_replace('-', '', $c['d']);
    $o[] = "BEGIN:VEVENT";
    $o[] = "UID:" . md5($a . $c['d'] . $c['sala']) . "@musitu";
    $o[] = "DTSTAMP:" . gmdate('Ymd\THis\Z');
    if (preg_match('~^(\d{1,2})h(\d{2})?~', $c['h'], $m)) {
      $hi = sprintf('%02d%02d00', $m[1], $m[2] ?? 0); $hf = sprintf('%02d%02d00', min(23, $m[1] + 2), $m[2] ?? 0);
      $o[] = "DTSTART;TZID=Europe/Lisbon:{$dt}T$hi"; $o[] = "DTEND;TZID=Europe/Lisbon:{$dt}T$hf";
    } else { $o[] = "DTSTART;VALUE=DATE:$dt"; $o[] = "DTEND;VALUE=DATE:" . date('Ymd', strtotime($c['d'] . ' +1 day')); }
    $o[] = "SUMMARY:" . $e($c['n']);
    $o[] = "LOCATION:" . $e(trim($c['sala'] . ', ' . $c['cidade'], ', '));
    $o[] = "DESCRIPTION:" . $e(($c['g'] ? 'Entrada livre. ' : ($c['p'] ? $c['p'] . '. ' : '')) . ($c['u'] ?: $ficha));
    $o[] = "URL:" . ($c['u'] ?: $ficha);
    $o[] = "END:VEVENT";
  }
  $o[] = "END:VCALENDAR";
  echo implode("\r\n", $o);
  exit;
}
if ($f === 'html') {
  header('Content-Type: text/html; charset=utf-8');
  header('Cache-Control: max-age=1800');
  $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
  $escuro = ($_GET['tema'] ?? '') === 'escuro';
  echo '<!doctype html><html lang="pt-PT"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>' . $h($nome) . ' · concertos</title><style>
body{margin:0;font:15px/1.4 system-ui,-apple-system,"Segoe UI",sans-serif;background:' . ($escuro ? '#111' : '#fff') . ';color:' . ($escuro ? '#f2f2f0' : '#121212') . '}
ul{list-style:none;margin:0;padding:0}li{display:grid;grid-template-columns:58px 1fr auto;gap:12px;align-items:center;padding:12px 4px;border-bottom:1px solid ' . ($escuro ? '#2a2a2e' : '#e6e4e0') . '}
.d{text-align:center;line-height:1}.d b{display:block;font-size:24px}.d span{font-size:11px;text-transform:uppercase;opacity:.7}
.n{font-weight:700}.s{opacity:.7;font-size:14px}a.b{font-size:13px;font-weight:700;color:inherit;border:1px solid currentColor;border-radius:999px;padding:6px 12px;text-decoration:none;white-space:nowrap}
.pe{font-size:12px;opacity:.6;padding:10px 4px}.pe a{color:inherit}.v{padding:20px 4px;opacity:.7}</style></head><body><ul>';
  foreach (array_slice($lista, 0, (int)($_GET['n'] ?? 10) ?: 10) as $c) {
    $t = strtotime($c['d']);
    echo '<li><div class="d"><span>' . $W[date('w', $t)] . '</span><b>' . date('j', $t) . '</b><span>' . $M[date('n', $t)] . '</span></div><div><div class="n">' . $h($c['sala'] ?: $c['n']) . '</div><div class="s">' . $h(trim($c['cidade'] . ($c['h'] ? ' · ' . $c['h'] : '') . ($c['g'] ? ' · entrada livre' : ''), ' ·')) . '</div></div>'
      . ($c['u'] ? '<a class="b" href="' . $h($c['u']) . '" target="_blank" rel="noopener">' . ($c['g'] ? 'Info' : 'Bilhetes') . '</a>' : '<span></span>') . '</li>';
  }
  if (!$lista) echo '<li class="v" style="display:block">Sem concertos marcados de momento.</li>';
  echo '</ul><div class="pe">Agenda atualizada pelo <a href="' . $h($ficha) . '" target="_blank" rel="noopener">Musitu</a></div></body></html>';
  exit;
}
header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
echo json_encode(['musico' => $nome, 'pagina' => $ficha, 'concertos' => $lista], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
