<?php
// Devolve as edições já aprovadas (só os campos públicos), para o site as mostrar.
require __DIR__ . '/comum.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-cache');
$ap = ler_json(pasta_privada() . '/aprovadas.json', []);
// contacto para contratar: email e telefone só quando o músico os quer à vista (senão, só o formulário do dossiê)
foreach ($ap as $k => $x) if (isset($x['contrato']) && array_key_exists('publico', $x['contrato']) && empty($x['contrato']['publico'])) { unset($ap[$k]['contrato']['email'], $ap[$k]['contrato']['tel']); $ap[$k]['contrato']['form'] = 1; }
echo json_encode($ap ?: new stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
avisos_do_dia();
require __DIR__ . '/semanal.php';
newsletter_semanal();
require __DIR__ . '/ir_dia.php';
ir_do_dia();
