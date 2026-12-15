<?php
// Newsletter semanal «Esta semana em Portugal» (newsletter.php trata da subscrição).
// Só vai a quem pediu e confirmou pelo email (duplo opt-in); cada email traz «deixar de receber» num clique.
// Nunca vai para listas de músicos nem para quem só pediu avisos de concertos.
//
// Envio: às quintas-feiras (e até domingo, se ficar alguém por enviar), na primeira visita ao site depois das 11h
// (edicoes.php), como os avisos. Só começa quando o remetente for noreply@musitu.pt: enquanto a caixa não existir
// no hPanel, remetente() ainda dá o endereço antigo e a newsletter fica parada (e o formulário escondido).
// Funções com prefixo nl_ (avisos.php usa av_ e comum.php os nomes sem prefixo).
if (!defined('MUSITU_SEMANAL')) {
define('MUSITU_SEMANAL', 1);
require_once __DIR__ . '/seo.php';

function nl_pronta() { return remetente() === 'noreply@musitu.pt'; }
function nl_ficheiro() { return pasta_privada() . '/newsletter.json'; }
function nl_semana() { return date('o-\WW'); }  // ex.: 2026-W51
function nl_h($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

// Os concertos da semana (os mesmos de /semana), só de um distrito se $z vier preenchido.
// Em cada dia: primeiro os que têm músicos portugueses com página (já vêm assim de seo_semana()).
function nl_conteudo($z = '') {
  [$ini, $fim, $dias] = seo_semana();
  $out = []; $n = 0; $terras = [];
  foreach ($dias as $d => $l) {
    $l = array_filter($l, fn($x) => $z === '' || $x['dist'] === $z);
    if (!$l) continue;
    $out[$d] = $l; $n += count($l);
    foreach ($l as $x) $terras[$x['cid']] = 1;
  }
  return ['ini' => $ini, 'fim' => $fim, 'dias' => $out, 'n' => $n, 'terras' => count($terras)];
}

// Texto e HTML do email. $sair e $ver são ligações (vazias na pré-visualização).
function nl_email($c, $z, $sair = '', $ver = '') {
  $base = site_base(); $W = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado']; $MAX = 8;
  $A = ler_json(__DIR__ . '/data/artistas.json', ['artistas' => []])['artistas'] ?? [];
  $onde = $z ? "em $z" : 'em Portugal';
  $intro = $c['n'] . ' concertos ' . $onde . ' de ' . seo_intervalo($c['ini'], $c['fim']) . ($c['terras'] > 1 ? ', em ' . $c['terras'] . ' terras' : '') . '.';
  $t = "Esta semana $onde\n\n$intro\n";
  $h = '<!doctype html><html lang="pt-PT"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Esta semana ' . nl_h($onde) . '</title></head>'
     . '<body style="margin:0;background:#fff;color:#121212;font:16px/1.5 Outfit,Helvetica,Arial,sans-serif">'
     . '<div style="max-width:600px;margin:0 auto;padding:40px 20px">'
     . '<p style="margin:0 0 40px;font-size:15px"><a href="' . $base . '" style="color:#121212;text-decoration:none;font-weight:700">musi<span style="color:#d92b20">tu</span></a></p>'
     . '<h1 style="font-size:34px;line-height:1.1;margin:0 0 12px">Esta semana ' . nl_h($onde) . '</h1>'
     . '<p style="margin:0 0 8px;color:#55555c">' . nl_h($intro) . '</p>';
  foreach ($c['dias'] as $d => $l) {
    $dia = $W[(int)date('w', strtotime($d))] . ', ' . seo_data($d, false);
    $t .= "\n" . mb_strtoupper($dia) . "\n";
    $h .= '<h2 style="font-size:20px;margin:40px 0 4px;padding-bottom:6px;border-bottom:1px solid #e6e4e0">' . nl_h($dia) . '</h2>';
    foreach (array_slice($l, 0, $MAX, true) as $id => $x) {
      $url = "$base/concerto/$id";
      $mus = array_values(array_filter(array_map(fn($a) => $A[$a]['n'] ?? '', $x['ar'])));
      $extra = array_filter([mb_strlen($x['h']) <= 14 && preg_match('~^\d~', $x['h']) ? $x['h'] : '', $x['g'] ? 'Entrada livre' : preco_curto($x['p']), estado_bilhetes($x['b'] ?? '')]);
      $t .= '- ' . $x['n'] . ' · ' . seo_onde($x) . ($extra ? ' · ' . implode(' · ', $extra) : '') . "\n  $url\n";
      $h .= '<p style="margin:14px 0 0"><a href="' . nl_h($url) . '" style="color:#121212;font-weight:700;text-decoration:none">' . nl_h($x['n']) . '</a><br>'
          . '<span style="color:#55555c;font-size:15px">' . nl_h(seo_onde($x)) . ($extra ? ' · ' . nl_h(implode(' · ', $extra)) : '')
          . ($mus && mb_stripos($x['n'], $mus[0]) === false ? ' · com ' . nl_h(implode(', ', array_slice($mus, 0, 3))) : '') . '</span></p>';
    }
    if (count($l) > $MAX) {
      $t .= '  e mais ' . (count($l) - $MAX) . " neste dia: $base/semana\n";
      $h .= '<p style="margin:14px 0 0;font-size:15px"><a href="' . $base . '/semana" style="color:#d92b20">E mais ' . (count($l) - $MAX) . ' neste dia</a></p>';
    }
  }
  if (!$c['dias']) { $t .= "\nNada marcado esta semana $onde. Vê o resto do país: $base/semana\n"; $h .= '<p>Nada marcado esta semana ' . nl_h($onde) . '. <a href="' . $base . '/semana" style="color:#d92b20">Ver o resto do país</a>.</p>'; }
  $t .= "\nToda a semana, dia a dia: $base/semana\nConfirma sempre a hora e os bilhetes na página da sala.\n";
  $h .= '<p style="margin:48px 0 0"><a href="' . $base . '/semana" style="display:inline-block;background:#121212;color:#fff;text-decoration:none;font-weight:600;padding:12px 22px;border-radius:999px">Ver a semana toda</a></p>'
      . '<p style="margin:48px 0 0;color:#6e6e76;font-size:13px">Confirma sempre a hora e os bilhetes na página da sala.<br>Recebes este email porque pediste a newsletter do Musitu.';
  if ($ver) { $t .= "Ver no navegador: $ver\n"; $h .= ' <a href="' . nl_h($ver) . '" style="color:#6e6e76">Ver no navegador</a>.'; }
  if ($sair) { $t .= "Deixar de receber: $sair\n"; $h .= ' <a href="' . nl_h($sair) . '" style="color:#6e6e76">Deixar de receber</a>.'; }
  $t .= "\nMusitu · tu e os teus músicos\n";
  $h .= '<br>Musitu · tu e os teus músicos</p></div></body></html>';
  return [$t, $h];
}

// Email com texto e HTML (multipart), com «deixar de receber» num clique (RFC 8058).
function nl_enviar($para, $assunto, $texto, $html, $sair = '') {
  $de = remetente(); $fr = 'musitu-' . bin2hex(random_bytes(8));
  $cab = "From: Musitu <$de>\r\nReply-To: $de\r\nMIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"$fr\""
       . ($sair ? "\r\nList-Unsubscribe: <$sair>\r\nList-Unsubscribe-Post: List-Unsubscribe=One-Click" : '');
  $corpo = "--$fr\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($texto))
         . "--$fr\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . chunk_split(base64_encode($html)) . "--$fr--";
  return @mail($para, '=?UTF-8?B?' . base64_encode($assunto) . '?=', $corpo, $cab, $de === 'noreply@musitu.pt' ? "-f$de" : '');
}
function nl_assunto($c, $z) { return 'Esta semana ' . ($z ? "em $z" : 'em Portugal') . ': ' . $c['n'] . ' concertos, ' . seo_intervalo($c['ini'], $c['fim']); }

// O envio da semana. Às quintas (ou até domingo, se não acabou), depois das 11h e com a recolha do dia feita.
// Envia aos poucos (no máximo 150 por visita) e regista em newsletter.log.
function newsletter_semanal($forcar = false) {
  if (!nl_pronta()) return;
  if (!$forcar && ((int)date('N') < 4 || (int)date('G') < 11)) return;
  $p = pasta_privada(); $sem = nl_semana(); $marca = "$p/newsletter_enviada.txt";
  if (is_file($marca) && trim(file_get_contents($marca)) === $sem) return;
  $fl = fopen("$p/newsletter_envio.lock", 'c'); if (!flock($fl, LOCK_EX | LOCK_NB)) return;
  if ((ler_json(__DIR__ . '/data/concertos.json', [])['gerado'] ?? '') !== date('Y-m-d')) return; // espera pela recolha de hoje
  @set_time_limit(300);
  $f = nl_ficheiro(); $fp = fopen("$f.lock", 'c'); flock($fp, LOCK_EX);
  $L = ler_json($f, []); $cache = []; $n = 0; $falta = 0; $t0 = time();
  // pedidos nunca confirmados saem ao fim de 30 dias
  $L = array_filter($L, fn($x) => !empty($x['ok']) || ($x['pedido'] ?? $x['desde'] ?? '') >= date('Y-m-d', strtotime('-30 days')));
  foreach ($L as $em => &$x) {
    if (empty($x['ok']) || ($x['ult'] ?? '') === $sem) continue;
    if ($n >= 150 || time() - $t0 > 120) { $falta++; continue; }
    $z = $x['z'] ?? '';
    $c = $cache[$z] ??= nl_conteudo($z);
    if (!$c['n'] && $z) $c = $cache[''] ??= nl_conteudo('');  // nada no distrito: vai o país todo
    $sair = site_base() . "/newsletter.php?sair={$x['t']}";
    [$txt, $html] = nl_email($c, $c['n'] && $z ? $z : '', $sair, site_base() . '/newsletter.php?ver' . ($z ? '&z=' . rawurlencode($z) : ''));
    if (nl_enviar($em, nl_assunto($c, $c['n'] && $z ? $z : ''), $txt, $html, $sair)) { $x['ult'] = $sem; $n++; } else $falta++;
  }
  unset($x); gravar_json($f, $L); flock($fp, LOCK_UN);
  if (!$falta) file_put_contents($marca, $sem);
  file_put_contents("$p/newsletter.log", date('Y-m-d H:i') . ": newsletter $sem: $n enviadas" . ($falta ? ", $falta por enviar" : '') . "\n", FILE_APPEND);
}
}
