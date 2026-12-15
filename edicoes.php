<?php
// Devolve as edições já aprovadas (só os campos públicos), para o site as mostrar.
require __DIR__ . '/comum.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache');
echo json_encode(ler_json(pasta_privada() . '/aprovadas.json', new stdClass()), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
avisos_do_dia();
require __DIR__ . '/semanal.php';
newsletter_semanal();
