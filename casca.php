<?php
// Monta a página a partir de index.html, com título, descrição e conteúdo próprios para quem a lê sem JavaScript
// (motores de busca, pré-visualizações de partilha). No musitu.lagenda.pt fica sempre escondida dos motores de busca.
function casca($titulo, $descricao, $caminho, $conteudo = '', $jsonld = null, $imagem = '', $noindex = false) {
  $h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
  $base = site_base(); $url = $base . $caminho;
  $html = file_get_contents(__DIR__ . '/index.html');
  $meta = '<title>' . $h($titulo) . '</title>' . "\n"
    . '<meta name="robots" content="' . (e_publico() && !$noindex ? 'index, follow' : (e_publico() ? 'noindex, follow' : 'noindex, nofollow')) . '">' . "\n"
    . '<meta name="description" content="' . $h($descricao) . '">' . "\n"
    . (e_publico() ? '<link rel="canonical" href="' . $h($url) . '">' . "\n" : '')
    . (($en = function_exists('en_par') ? en_par($caminho) : '') ? '<link rel="alternate" hreflang="pt-PT" href="' . $h($url) . '"><link rel="alternate" hreflang="en" href="' . $h($base . $en) . '"><link rel="alternate" hreflang="x-default" href="' . $h($url) . '">' . "\n" : '')
    . '<meta property="og:title" content="' . $h($titulo) . '">' . "\n"
    . '<meta property="og:description" content="' . $h($descricao) . '">' . "\n"
    . '<meta property="og:url" content="' . $h($url) . '">' . "\n"
    . '<meta property="og:image" content="' . $h($imagem ?: "$base/og.png") . '">' . "\n"
    . ($jsonld ? '<script type="application/ld+json">' . json_encode($jsonld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . '</script>' . "\n" : '');
  $html = preg_replace('~<title>.*?</title>\s*~s', '', $html);
  $html = preg_replace('~<meta (name="robots"|name="description"|property="og:[a-z]+")[^>]*>\s*~', '', $html);
  $html = str_replace('<head>', "<head>\n<base href=\"/\">\n" . $meta, $html);
  $html = preg_replace('~(href|src)="(assets/|favicon|apple-touch|manifest)~', '$1="/$2', $html);
  if ($conteudo) $html = str_replace('<main', '<div id="pre" class="ficha" style="padding:20px max(3vw,14px)">' . $conteudo . '</div><main', $html);
  header('Content-Type: text/html; charset=utf-8');
  echo $html;
}
