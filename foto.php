<?php
// Fotografias enviadas pelos próprios músicos (aprovadas na gestão). Ficam na pasta privada, fora do repositório.
// foto.php?a=slug → a fotografia aprovada; foto.php?p=pend-….jpg → pendente, só na gestão (com sessão).
require __DIR__ . '/comum.php';
$p = pasta_privada();
if (isset($_GET['p'])) {
  session_start();
  $f = basename((string)$_GET['p']);
  if (empty($_SESSION['ok']) || !preg_match('~^pend-[a-f0-9]+\.jpg$~', $f) || !is_file("$p/fotos/$f")) { http_response_code(404); exit; }
  header('Cache-Control: private, no-store');
} else {
  $a = preg_replace('~[^a-z0-9-]~', '', (string)($_GET['a'] ?? ''));
  $x = ler_json("$p/aprovadas.json", [])[$a]['foto'] ?? null;
  $f = $x ? basename($x['f']) : '';
  if (!$f || !is_file("$p/fotos/$f")) { http_response_code(404); exit; }
  header('Cache-Control: public, max-age=86400');
}
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize("$p/fotos/$f"));
header('X-Content-Type-Options: nosniff');
readfile("$p/fotos/$f");
