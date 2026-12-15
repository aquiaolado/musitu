<?php
// Parte do painel (painel.php): mapa de fãs. Onde estão as pessoas que seguem o projeto (por distrito e, quando se sabe, concelho),
// onde há procura sem concertos marcados e salas onde músicos do mesmo género tocam lá (sugestões de onde tocar).
// Só números agregados: nunca quem são as pessoas. Usa $a, $v, $ART, $seg, $lista, $p, $h e $c do painel.
if (!isset($seg)) exit;
$Z = array_fill_keys(array_keys(PRO_DIST), ['s' => 0, 'e' => 0, 'n' => 0, 'f' => 0, 'pa' => 0]);
foreach ($seg as $z) if (isset($Z[$z])) $Z[$z]['s']++;
foreach (ler_json("$p/alertas.json", []) as $x) if (!empty($x['ok']) && in_array($a, $x['a'] ?? [], true) && isset($Z[$x['z'] ?? ''])) $Z[$x['z']]['e']++;
foreach (ler_json("$p/push.json", []) as $x) if (in_array($a, $x['a'] ?? [], true) && isset($Z[$x['z'] ?? ''])) $Z[$x['z']]['n']++;
foreach ($lista as $x) { if (!empty($x['x'])) continue; $d = ($x['dist'] ?? '') ?: (pro_terra($x['cidade'])[3] ?? ''); if (isset($Z[$d])) $Z[$d]['f']++; }
[$pas] = pro_passados($a);
$desde = date('Y-m-d', strtotime('-24 months'));
foreach ($pas as [$dd, $sala, $terra]) { if ($dd < $desde) break; $d = pro_terra($terra)[3] ?? ''; if (isset($Z[$d])) $Z[$d]['pa']++; }
// quanto interesse há em cada distrito: quem segue, mais avisos por email e notificações (a mesma pessoa pode contar em mais de um)
foreach ($Z as $d => &$z) $z['i'] = $z['s'] + $z['e'] + $z['n'];
unset($z);
$total = array_sum(array_column($Z, 'i'));
$conc = array_count_values(array_filter(array_values(ler_json("$p/seguidores_conc.json", [])[$a] ?? [])));
arsort($conc);

// procura sem concertos: interesse e nenhum concerto marcado; sem fãs ainda, onde o género do projeto tem mais concertos
$G = ler_generos(); $gen = $G['a'][$a] ?? '';
$porDist = [];  // distrito → sala → [nome, slug, concertos do género, músicos parecidos]
$FUT = pro_futuros();
if ($gen) foreach ($FUT as $o => $cs) {
  if ($o === $a || ($G['a'][$o] ?? '') !== $gen) continue;
  foreach ($cs as $x) {
    if (!$x['dist'] || !isset($Z[$x['dist']]) || !$x['sala']) continue;
    $s = &$porDist[$x['dist']][$x['ss'] ?: $x['l']];
    $s ??= ['n' => $x['sala'], 'c' => $x['cid'], 'ss' => $x['ss'], 'k' => 0, 'm' => []];
    $s['k']++; $s['m'][$o] = 1;
    unset($s);
  }
}
$sem = array_filter($Z, fn($z) => $z['i'] > 0 && !$z['f']);
uasort($sem, fn($x, $y) => $y['i'] <=> $x['i']);
$sem = array_keys($sem);
if (!$sem) {
  $tot = []; foreach ($porDist as $d => $ss) if (!$Z[$d]['f']) $tot[$d] = array_sum(array_column($ss, 'k'));
  arsort($tot); $sem = array_keys($tot);
}

$c .= '<h2 id="fas">Onde estão os teus fãs</h2>';
if ($total) $c .= '<p class="m">Distritos de quem te segue no Musitu, recebe avisos por email ou notificações no telemóvel. A preto, onde há fãs; a vermelho, onde há fãs e não tens concertos marcados. Os Açores e a Madeira estão na lista por baixo do mapa.'
  . ($total < 10 ? ' Ainda são poucos: os números ganham sentido a partir de umas dezenas.' : '') . '</p>';
else $c .= '<p class="m">Ainda ninguém te segue no Musitu. Partilha a tua página (musitu.pt/' . $h($a) . ') ou o selo «Segue-nos no Musitu» e o mapa começa a encher. Para já, mostramos onde o teu género tem mais concertos.</p>';
$pontos = [];
foreach ($Z as $d => $z) if ($z['i'] || $z['f']) $pontos[] = [$d, PRO_DIST[$d][0], PRO_DIST[$d][1], $z['i'], $z['f'], $z['s'], $z['e'], $z['n']];
$c .= '<div id="mapa-fas" style="height:440px;border-radius:16px;background:#f3f2f0;margin:20px 0 0"></div>'
  . '<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css"><script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>'
  . '<script>(function(){var P=' . json_encode($pontos, JSON_UNESCAPED_UNICODE) . ';if(!window.L)return;var m=L.map("mapa-fas",{scrollWheelZoom:false,attributionControl:true}).setView([39.6,-8.1],6);'
  . 'L.tileLayer("https://{s}.basemaps.cartocdn.com/light_all/{z}/{x}/{y}{r}.png",{maxZoom:12,attribution:"© OpenStreetMap © CARTO"}).addTo(m);'
  . 'P.forEach(function(x){var r=x[3]?Math.min(34,5+4*Math.sqrt(x[3])):4,sem=x[3]&&!x[4];'
  . 'L.circleMarker([x[1],x[2]],{radius:r,color:sem?"#d92b20":"#121212",weight:sem?3:1,fillColor:x[3]?"#121212":"#fff",fillOpacity:x[3]?.75:1}).addTo(m)'
  . '.bindTooltip("<b>"+x[0]+"</b><br>"+x[5]+" seguem · "+x[6]+" avisos por email · "+x[7]+" notificações<br>"+x[4]+" concertos marcados",{direction:"top"});});'
  . 'm.fitBounds([[36.95,-9.5],[42.15,-6.2]]);})();</script>';
// tabela
$lin = array_filter($Z, fn($z) => $z['i'] || $z['f'] || $z['pa']);
uasort($lin, fn($x, $y) => [$y['i'], $y['f']] <=> [$x['i'], $x['f']]);
if ($lin) {
  $c .= '<ul style="margin-top:16px">';
  foreach ($lin as $d => $z)
    $c .= '<li><span><b>' . $h($d) . '</b><br><small>' . implode(' · ', array_filter([$z['s'] ? $z['s'] . ' ' . ($z['s'] === 1 ? 'segue' : 'seguem') : '', $z['e'] ? $z['e'] . ' com avisos por email' : '', $z['n'] ? $z['n'] . ' com notificações' : '',
         $z['pa'] ? $z['pa'] . ' ' . ($z['pa'] === 1 ? 'concerto' : 'concertos') . ' nos últimos 2 anos' : ''])) . '</small></span>'
       . '<span>' . ($z['f'] ? $z['f'] . ' ' . ($z['f'] === 1 ? 'concerto marcado' : 'concertos marcados') : ($z['i'] ? '<b class="r">Sem concertos marcados</b>' : '')) . '</span></li>';
  $c .= '</ul>';
}
if ($conc) $c .= '<p class="zs">Concelhos (de quem escolheu a terra no Musitu): ' . implode(' · ', array_map(fn($k, $n) => $h($k) . ' ' . $n, array_keys(array_slice($conc, 0, 10, true)), array_slice($conc, 0, 10, true))) . '</p>';

// sugestões de onde tocar
$sug = '';
foreach (array_slice($sem, 0, 3) as $d) {
  $ss = $porDist[$d] ?? []; uasort($ss, fn($x, $y) => $y['k'] <=> $x['k']);
  $ss = array_slice($ss, 0, 4, true);
  $z = $Z[$d];
  $sug .= '<li><span><b>' . $h($d) . '</b> · ' . ($z['i'] ? $z['i'] . ' ' . ($z['i'] === 1 ? 'pessoa interessada' : 'pessoas interessadas') . ' e nenhum concerto teu marcado' : 'muitos concertos de ' . $h(mb_strtolower($G['f'][$gen] ?? 'música')) . ' e nenhum teu')
     . ($ss ? '<br><small>Salas onde músicos do teu género vão tocar: ' . implode(' · ', array_map(fn($s) => ($s['ss'] ? '<a href="/sala/' . $h($s['ss']) . '" target="_blank">' . $h($s['n']) . '</a>' : $h($s['n'])) . ($s['c'] && mb_stripos($s['n'], $s['c']) === false ? ', ' . $h($s['c']) : '') . ' (' . $s['k'] . ')', $ss)) . '</small>' : '')
     . (($par = array_slice(array_unique(array_merge(...array_map(fn($s) => array_keys($s['m']), array_values($ss) ?: [['m' => []]]))), 0, 4))
        ? '<br><small>Para partilhar cartaz: ' . implode(', ', array_map(fn($o) => '<a href="/' . $h($o) . '" target="_blank">' . $h($ART[$o]['n'] ?? $o) . '</a>', $par)) . '</small>' : '')
     . '</span></li>';
}
if ($sug) $c .= '<h3 style="margin:36px 0 6px">Onde tocar a seguir</h3><ul>' . $sug . '</ul>'
  . '<p class="zs">Com os teus fãs desses distritos ao lado: quando marcares lá um concerto, quem te segue recebe aviso. Usa o «Recado» aqui em baixo para perguntar onde querem que toques.</p>';
