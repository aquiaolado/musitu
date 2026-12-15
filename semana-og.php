<?php
// Imagem de partilha da página «Esta semana em Portugal» (/semana.png): datas e número de concertos da semana.
// Preto, branco e um só vermelho, como o resto do site. Feita uma vez por dia; sem GD/FreeType usa a imagem geral.
require __DIR__ . '/comum.php';
require __DIR__ . '/seo.php';
if (!function_exists('imagettftext')) { header('Location: /og.png', true, 302); exit; }
$f = pasta_privada() . '/semana-' . date('Y-m-d') . '.png';
if (!is_file($f)) {
  foreach (glob(pasta_privada() . '/semana-*.png') ?: [] as $v) @unlink($v);
  [$ini, $fim, $dias] = seo_semana();
  $n = array_sum(array_map('count', $dias));
  $F4 = __DIR__ . '/assets/fontes/outfit-400.ttf'; $F8 = __DIR__ . '/assets/fontes/outfit-800.ttf';
  $im = imagecreatetruecolor(1200, 630);
  $branco = imagecolorallocate($im, 255, 255, 255); $preto = imagecolorallocate($im, 17, 17, 17);
  $verm = imagecolorallocate($im, 255, 59, 48); $cinza = imagecolorallocate($im, 110, 110, 118);
  imagefilledrectangle($im, 0, 0, 1199, 629, $branco);
  // marca: «musi» a preto e «tu» a vermelho
  $b = imagettfbbox(40, 0, $F8, 'musi');
  imagettftext($im, 40, 0, 80, 120, $preto, $F8, 'musi');
  imagettftext($im, 40, 0, 80 + $b[2] - $b[0] + 1, 120, $verm, $F8, 'tu');
  imagettftext($im, 104, 0, 74, 300, $preto, $F8, 'Esta semana');
  imagettftext($im, 104, 0, 74, 425, $preto, $F8, 'em Portugal');
  imagettftext($im, 36, 0, 80, 540, $cinza, $F4, seo_intervalo($ini, $fim) . '  ·  ' . $n . ' concertos');
  imagepng($im, $f); imagedestroy($im);
}
header('Content-Type: image/png');
header('Cache-Control: public, max-age=3600');
readfile($f);
