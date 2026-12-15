<?php
require __DIR__ . '/comum.php';
header('Content-Type: text/plain; charset=utf-8');
if (!e_publico()) exit("User-agent: *\nDisallow: /\n");
echo "User-agent: *\nDisallow: /gestao.php\nDisallow: /editar.php\nDisallow: /alerta.php\nDisallow: /agenda.php\nDisallow: /seguir.php\nDisallow: /calendario.php\n\nSitemap: " . site_base() . "/sitemap.xml\n";
