<?php
// Ficheiro .ics de um concerto, para o juntar ao calendário (Apple, Outlook, telemóvel). Os dados vêm no endereço:
// n (nome), d (AAAA-MM-DD), h (hora, como «21h30»), o (onde), u (bilhetes/informação).
$t = fn($k, $max = 200) => mb_substr(trim(strip_tags((string)($_GET[$k] ?? ''))), 0, $max);
$n = $t('n') ?: 'Concerto'; $d = $t('d', 10); $h = $t('h', 60); $o = $t('o'); $u = $t('u', 300);
if (!preg_match('~^\d{4}-\d{2}-\d{2}$~', $d)) { http_response_code(400); exit('Data inválida'); }
if ($u && !preg_match('~^https?://~i', $u)) $u = '';
$e = fn($s) => preg_replace('~[\r\n]+~', ' ', addcslashes($s, "\\,;"));
$dt = str_replace('-', '', $d);
if (preg_match('~(\d{1,2})h(\d{2})?~', $h, $m)) {
  $ini = sprintf('%sT%02d%02d00', $dt, $m[1], $m[2] ?? 0); $fim = sprintf('%sT%02d%02d00', $dt, min(23, $m[1] + 2), $m[2] ?? 0);
  $quando = ["DTSTART;TZID=Europe/Lisbon:$ini", "DTEND;TZID=Europe/Lisbon:$fim"];
} else $quando = ["DTSTART;VALUE=DATE:$dt", 'DTEND;VALUE=DATE:' . date('Ymd', strtotime("$d +1 day"))];
$linhas = array_merge(['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//Musitu//PT', 'CALSCALE:GREGORIAN', 'METHOD:PUBLISH',
  'BEGIN:VTIMEZONE', 'TZID:Europe/Lisbon', 'BEGIN:STANDARD', 'DTSTART:19701025T020000', 'RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU', 'TZOFFSETFROM:+0100', 'TZOFFSETTO:+0000', 'END:STANDARD',
  'BEGIN:DAYLIGHT', 'DTSTART:19700329T010000', 'RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU', 'TZOFFSETFROM:+0000', 'TZOFFSETTO:+0100', 'END:DAYLIGHT', 'END:VTIMEZONE',
  'BEGIN:VEVENT', 'UID:' . $dt . '-' . substr(md5($n . $o), 0, 12) . '@musitu.pt', 'DTSTAMP:' . gmdate('Ymd\THis\Z')], $quando,
  ['SUMMARY:' . $e($n), 'LOCATION:' . $e($o), 'DESCRIPTION:' . $e('Visto no Musitu' . ($u ? " · $u" : ''))], $u ? ['URL:' . $e($u)] : [], ['END:VEVENT', 'END:VCALENDAR']);
header('Content-Type: text/calendar; charset=utf-8');
header('Content-Disposition: inline; filename="concerto.ics"');
header('X-Robots-Tag: noindex');
echo implode("\r\n", $linhas) . "\r\n";
