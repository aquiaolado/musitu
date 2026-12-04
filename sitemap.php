<?php
// Mapa do site para os motores de busca: todas as páginas de músicos e de concelhos (só no musitu.pt).
require __DIR__ . '/comum.php';
if (!e_publico()) { http_response_code(404); exit; }
header('Content-Type: application/xml; charset=utf-8');
$b = site_base(); $dados = __DIR__ . '/data';
$art = ler_json("$dados/artistas.json", ['artistas' => []]);
$dia = $art['gerado'] ?? date('Y-m-d');
echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n<url><loc>$b/</loc><changefreq>daily</changefreq><priority>1.0</priority></url>\n";
foreach (array_keys(ler_json("$dados/terras.json", [])) as $t) echo "<url><loc>$b/terra/$t</loc><lastmod>$dia</lastmod><changefreq>weekly</changefreq></url>\n";
foreach (($art['artistas'] ?? []) as $k => $v) echo "<url><loc>$b/$k</loc><lastmod>$dia</lastmod><changefreq>" . (empty($v['fim']) ? 'daily' : 'monthly') . "</changefreq></url>\n";
echo '</urlset>';
