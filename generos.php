<?php
// data/generos.json com o género principal escolhido pelos próprios músicos (ver ler_generos em comum.php).
// O .htaccess serve este ficheiro no lugar de data/generos.json, para o site inteiro usar a escolha deles.
require __DIR__ . '/comum.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache');
echo json_encode(ler_generos(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
