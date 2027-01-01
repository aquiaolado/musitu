<?php
// Mapa do site para os motores de busca: músicos, concelhos, géneros, salas, a semana e cada concerto futuro (só no musitu.pt).
require __DIR__ . '/comum.php';
require __DIR__ . '/seo.php';
if (!e_publico()) { http_response_code(404); exit; }
header('Content-Type: application/xml; charset=utf-8');
$b = site_base(); $dados = __DIR__ . '/data';
$art = ler_json("$dados/artistas.json", ['artistas' => []]);
$dia = $art['gerado'] ?? date('Y-m-d');
$L = seo_dados()['c'];
// lastmod só com mudanças a sério (registo em seo_registar): datas iguais em tudo fazem o Google ignorá-las
$R = seo_registo(); $mA = $mT = $mS = [];
foreach ($L as $id => $x) { $m = $R[$id]['m'] ?? ''; foreach ($x['ar'] as $a) $mA[$a] = max($mA[$a] ?? '', $m); $mT[$x['t']] = max($mT[$x['t']] ?? '', $m); if ($x['ss']) $mS[$x['ss']] = max($mS[$x['ss']] ?? '', $m); }
$lm = fn($m) => $m ? "<lastmod>$m</lastmod>" : '';
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n<url><loc>$b/</loc><lastmod>$dia</lastmod><changefreq>daily</changefreq><priority>1.0</priority></url>\n";
foreach (array_keys(ler_json("$dados/generos.json", [])['f'] ?? []) as $g) echo "<url><loc>$b/genero/$g</loc><lastmod>$dia</lastmod><changefreq>daily</changefreq><priority>0.8</priority></url>\n";
$terras = array_keys(ler_json("$dados/terras.json", []));
foreach ($L as $x) $terras[] = $x['t'];
foreach (array_unique($terras) as $t) echo "<url><loc>$b/terra/$t</loc>" . $lm($mT[$t] ?? '') . "<changefreq>daily</changefreq></url>\n";
foreach (seo_terra_meses() as $tm) echo "<url><loc>$b/terra/$tm</loc>" . $lm($mT[strtok($tm, '/')] ?? '') . "<changefreq>daily</changefreq></url>\n";
echo "<url><loc>$b/semana</loc><lastmod>" . date('Y-m-d') . "</lastmod><changefreq>daily</changefreq><priority>0.9</priority></url>\n";
echo "<url><loc>$b/lancamentos</loc><lastmod>" . date('Y-m-d') . "</lastmod><changefreq>daily</changefreq><priority>0.8</priority></url>\n";
echo "<url><loc>$b/ir</loc><changefreq>weekly</changefreq><priority>0.6</priority></url>\n";
echo "<url><loc>$b/programadores</loc><lastmod>" . date('Y-m-d') . "</lastmod><changefreq>daily</changefreq><priority>0.8</priority></url>\n";
echo "<url><loc>$b/festivais</loc><lastmod>$dia</lastmod><changefreq>daily</changefreq><priority>0.9</priority></url>\n";
foreach (seo_fest_lista() as $s => $f) if (($f['ed'] ?? []) || !empty($f['site'])) echo "<url><loc>$b/festival/$s</loc><lastmod>$dia</lastmod><changefreq>weekly</changefreq><priority>0.8</priority></url>\n";
foreach (array_unique(array_filter(array_column($L, 'ss'))) as $s) echo "<url><loc>$b/sala/$s</loc>" . $lm($mS[$s] ?? '') . "<changefreq>daily</changefreq></url>\n";
foreach ($L as $id => $x) echo "<url><loc>$b/concerto/" . htmlspecialchars($id, ENT_XML1) . "</loc>" . $lm($R[$id]['m'] ?? '') . "<changefreq>weekly</changefreq></url>\n";
// versão em inglês para visitantes (en.php)
echo "<url><loc>$b/en</loc><lastmod>" . date('Y-m-d') . "</lastmod><changefreq>daily</changefreq><priority>0.9</priority></url>\n";
echo "<url><loc>$b/en/fado</loc><lastmod>" . date('Y-m-d') . "</lastmod><changefreq>daily</changefreq><priority>0.9</priority></url>\n";
foreach (EN_CIDADES as $k => $v) {
  $aqui = array_filter($L, fn($x) => seo_norm($x['conc'] ?: $x['cid']) === seo_norm($v[2]));
  if ($aqui) echo "<url><loc>$b/en/$k</loc><lastmod>" . date('Y-m-d') . "</lastmod><changefreq>daily</changefreq><priority>0.8</priority></url>\n";
  if (array_filter($aqui, 'en_e_fado')) echo "<url><loc>$b/en/fado/$k</loc><lastmod>" . date('Y-m-d') . "</lastmod><changefreq>daily</changefreq></url>\n";
}
foreach ($L as $id => $x) echo "<url><loc>$b/en/concert/" . htmlspecialchars($id, ENT_XML1) . "</loc>" . $lm($R[$id]['m'] ?? '') . "<changefreq>weekly</changefreq></url>\n";
// músicos de que só se sabe o nome ficam fora do mapa (a página continua a existir)
$ouv = ler_json("$dados/ouvir.json", []); $arq = ler_json("$dados/arquivo.json", []); $G = ler_generos();
foreach (($art['artistas'] ?? []) as $k => $v) {
  if (!isset($mA[$k]) && !isset($ouv[$k]) && !isset($arq[$k]) && !isset($G['a'][$k]) && !array_filter(array_intersect_key($v, array_flip(['dg', 'wp', 'web', 'ig', 'fb', 'sp', 'yt', 'bc', 'terra', 'img'])))) continue;
  echo "<url><loc>$b/$k</loc>" . $lm($mA[$k] ?? '') . '<changefreq>' . (isset($mA[$k]) ? 'daily' : 'monthly') . "</changefreq></url>\n";
}
echo '</urlset>';
