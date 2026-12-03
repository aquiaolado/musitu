<?php
// Funções comuns do Musitu. Os dados das edições ficam fora da pasta pública do site.
function pasta_privada() {
  $p = dirname(__DIR__, 2) . '/musitu_privado';
  if (!is_dir($p)) { @mkdir($p, 0700, true); @mkdir("$p/pendentes", 0700, true); }
  if (!is_dir("$p/pendentes")) @mkdir("$p/pendentes", 0700, true);
  return $p;
}
function ler_json($f, $vazio) { return is_file($f) ? (json_decode(file_get_contents($f), true) ?: $vazio) : $vazio; }
function gravar_json($f, $d) { file_put_contents("$f.tmp", json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)); rename("$f.tmp", $f); }
function limpa($s, $max = 300) { return mb_substr(trim(strip_tags((string)$s)), 0, $max); }
function url_ok($u) { $u = limpa($u, 300); return ($u === '' || preg_match('~^https?://~i', $u)) ? $u : ''; }
