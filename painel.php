<?php
// Painel de quem gere uma página (páginas verificadas e emails já aprovados): entra-se pelo link enviado por email (entrar.php).
// Mostra quantas pessoas seguem o projeto e de onde, quantas recebem avisos por email e quantas visitas teve a página;
// deixa pôr concertos à mão e tirar os que não são do projeto ou foram cancelados. As alterações entram logo
// (como em editar.php para emails de confiança) e o Paulo recebe o aviso habitual.
require __DIR__ . '/pro_comum.php';
header('Cache-Control: no-store');
$p = pasta_privada();
$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
$em = sessao_musico();
$meus = [];
if ($em) foreach (ler_json("$p/confiaveis.json", []) as $a => $l) if (in_array($em, $l, true)) $meus[] = $a;
$ART = ler_json(__DIR__ . '/data/artistas.json', ['artistas' => []])['artistas'] ?? [];
$meus = array_values(array_filter($meus, fn($a) => isset($ART[$a])));

function casca_painel($titulo, $corpo) {
  echo '<!doctype html><html lang="pt-PT"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>' . htmlspecialchars($titulo) . ' · Musitu</title>'
    . '<link rel="icon" href="/favicon.svg" type="image/svg+xml"><link rel="preconnect" href="https://fonts.googleapis.com"><link href="https://fonts.googleapis.com/css2?family=Outfit:wght@300..900&display=swap" rel="stylesheet"><style>'
    . 'body{font:16px/1.55 Outfit,system-ui,sans-serif;max-width:860px;margin:0 auto;padding:40px 20px 80px;background:#fff;color:#121212}a{color:inherit}h1{font-size:clamp(34px,6vw,56px);line-height:1.05;margin:8px 0 6px}'
    . 'h2{font-size:22px;margin:64px 0 12px}.m{color:#62626a;font-size:15px}.topo{display:flex;justify-content:space-between;gap:12px;align-items:center;font-size:15px}.topo b{font-size:18px}.topo b i{font-style:normal;color:#d92b20}'
    . '.n{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:12px;margin:28px 0 0}.n div{border:1px solid #e6e4e0;border-radius:16px;padding:16px 18px}.n b{display:block;font-size:40px;line-height:1.1}.n span{color:#62626a;font-size:14px}'
    . 'ul{list-style:none;padding:0;margin:0}li{display:flex;gap:12px;justify-content:space-between;align-items:center;padding:12px 0;border-bottom:1px solid #e6e4e0;flex-wrap:wrap}li small{color:#62626a}'
    . 'button,input,select{font:inherit}button{min-height:38px;padding:0 14px;border-radius:999px;border:1px solid #e6e4e0;background:#fff;cursor:pointer;font-weight:600;font-size:14px}button.sim{background:#121212;color:#fff;border-color:#121212;min-height:46px;padding:0 22px;font-size:16px}'
    . 'form.novo{display:grid;grid-template-columns:repeat(auto-fit,minmax(180px,1fr));gap:10px}form.novo input{min-height:44px;border:1px solid #e6e4e0;border-radius:10px;padding:0 12px}form.novo label.c{display:flex;gap:8px;align-items:center}'
    . '.ok{color:#0b7d4b;font-weight:600}.r{color:#d92b20}.selo{color:#d92b20;font-size:15px;font-weight:600}.zs{margin:8px 0 0;color:#62626a;font-size:14px}code{display:block;background:#f6f5f3;border-radius:10px;padding:12px;font-size:13px;word-break:break-all}'
    . '</style></head><body>' . $corpo . '</body></html>';
  exit;
}
$topo = fn($extra = '') => '<div class="topo"><a href="/" style="text-decoration:none"><b>musi<i>tu</i></b></a><span class="m">' . $extra . '</span></div>';

if (!$em || !$meus) {
  casca_painel('Painel', $topo() . '<h1>Painel</h1><p>Este painel é para quem gere a página de um músico ou banda no Musitu.</p>'
    . '<p class="m">' . ($em ? 'O email ' . $h($em) . ' ainda não gere nenhuma página.' : 'Para entrar, abre a página do teu projeto e carrega em «Entra com o teu email»: enviamos-te um link, sem palavra-passe.')
    . ' Se a página ainda não é tua, usa «Esta página é minha» na página do projeto.</p><p><a href="/">Voltar ao Musitu</a></p>');
}
$a = preg_replace('~[^a-z0-9-]~', '', (string)($_GET['a'] ?? $_POST['a'] ?? ''));
if (!in_array($a, $meus, true)) $a = $meus[0];
$v = $ART[$a];
$csrf = substr(hash('sha256', ($_COOKIE['musitu_m'] ?? '') . 'painel'), 0, 24);
$msg = '';

// ---- ações ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && hash_equals($csrf, (string)($_POST['k'] ?? ''))) {
  $prop = ['id' => bin2hex(random_bytes(6)), 'quando' => date('c'), 'artista' => $a, 'nome' => $v['n'], 'email' => $em, 'quem' => '', 'bio' => '', 'lig' => [], 'contrato' => [],
           'concertos' => [], 'esconder' => [], 'terra' => '', 'sem_foto' => 0, 'nota' => 'Pelo painel', 'genero' => ''];
  $acao = $_POST['acao'] ?? '';
  if ($acao === 'novo') {
    $d = preg_match('~^\d{4}-\d{2}-\d{2}$~', $_POST['d'] ?? '') ? $_POST['d'] : '';
    $sala = limpa($_POST['sala'] ?? '', 120);
    if (!$d || $d < date('Y-m-d') || !$sala) $msg = '<p class="r">Falta a data (de hoje em diante) ou a sala.</p>';
    else $prop['concertos'][] = ['d' => $d, 'h' => limpa($_POST['h'] ?? '', 10), 'sala' => $sala, 'cidade' => limpa($_POST['cidade'] ?? '', 60),
                                 'p' => limpa($_POST['p'] ?? '', 40), 'g' => !empty($_POST['g']) ? 1 : 0, 'u' => url_ok($_POST['u'] ?? '')];
  } elseif ($acao === 'outro' || $acao === 'cancelado') {
    $d = preg_match('~^\d{4}-\d{2}-\d{2}$~', $_POST['d'] ?? '') ? $_POST['d'] : '';
    if ($d) $prop['esconder'][] = ['d' => $d, 'sala' => limpa($_POST['sala'] ?? '', 120), 'n' => limpa($_POST['n'] ?? '', 160), 'm' => $acao];
  } elseif ($acao === 'contrato') {
    // contacto para programadores (dossiê): entra logo, substitui o anterior (campos vazios apagam)
    $k = ['email' => filter_var(trim($_POST['email'] ?? ''), FILTER_VALIDATE_EMAIL) ?: '', 'tel' => preg_replace('~[^0-9+ ]~', '', limpa($_POST['tel'] ?? '', 20)),
          'agencia' => limpa($_POST['agencia'] ?? '', 120), 'zona' => limpa($_POST['zona'] ?? '', 60), 'formacao' => limpa($_POST['formacao'] ?? '', 120),
          'duracao' => limpa($_POST['duracao'] ?? '', 60), 'disponivel' => limpa($_POST['disponivel'] ?? '', 160), 'cache' => limpa($_POST['cache'] ?? '', 120),
          'rider' => url_ok($_POST['rider'] ?? '')];
    $k = array_filter($k) + ['publico' => !empty($_POST['publico']) ? 1 : 0];
    $fp = fopen("$p/aprovadas.json.lock", 'c'); flock($fp, LOCK_EX);
    $apx = ler_json("$p/aprovadas.json", []);
    $apx[$a]['contrato'] = $k; $apx[$a]['editado'] = date('Y-m-d');
    gravar_json("$p/aprovadas.json", $apx); flock($fp, LOCK_UN);
    $hist = ler_json("$p/historico.json", []); $hist[] = $prop + ['contrato' => $k, 'decisao' => 'automática']; gravar_json("$p/historico.json", $hist);
    header('Location: painel.php?a=' . $a . '&feito=contrato#programadores');
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    avisar_gestao(['contrato' => $k] + $prop, true); exit;
  } elseif ($acao === 'retirar') {
    // concerto posto à mão: sai da lista
    $fp = fopen("$p/aprovadas.json.lock", 'c'); flock($fp, LOCK_EX);
    $ap = ler_json("$p/aprovadas.json", []);
    $antes = count($ap[$a]['concertos'] ?? []);
    $ap[$a]['concertos'] = array_values(array_filter($ap[$a]['concertos'] ?? [], fn($c) => !($c['d'] === ($_POST['d'] ?? '') && chave_esconder($c['d'], $c['sala']) === chave_esconder($c['d'], $_POST['sala'] ?? ''))));
    if (count($ap[$a]['concertos']) < $antes) { $ap[$a]['editado'] = date('Y-m-d'); gravar_json("$p/aprovadas.json", $ap); $msg = '<p class="ok">Concerto retirado.</p>'; }
    flock($fp, LOCK_UN);
  }
  if ($prop['concertos'] || $prop['esconder']) {
    aplicar_proposta($prop);
    $hist = ler_json("$p/historico.json", []); $hist[] = $prop + ['decisao' => 'automática']; gravar_json("$p/historico.json", $hist);
    header('Location: painel.php?a=' . $a . '&feito=' . ($prop['concertos'] ? 'novo' : 'tirado'));
    if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
    avisar_gestao($prop, true); exit;
  }
}
if (($_GET['feito'] ?? '') === 'novo') $msg = '<p class="ok">Concerto acrescentado. Já está na página e na agenda.</p>';
if (($_GET['feito'] ?? '') === 'contrato') $msg = '<p class="ok">Contacto para programadores guardado. Já está no teu dossiê.</p>';
if (($_GET['feito'] ?? '') === 'tirado') $msg = '<p class="ok">Feito: esse concerto já não aparece na página.</p>';

// ---- números ----
$seg = ler_json("$p/seguidores.json", [])[$a] ?? [];
$zonas = array_count_values(array_filter(array_values($seg))); arsort($zonas);
$avisos = 0; foreach (ler_json("$p/alertas.json", []) as $x) if (!empty($x['ok']) && in_array($a, $x['a'] ?? [], true)) $avisos++;
$vis = ler_json("$p/vistas.json", [])[$a] ?? [];
$lista = concertos_do_musico($a, $v);
$ap = ler_json("$p/aprovadas.json", [])[$a] ?? [];
$M = ['', 'jan', 'fev', 'mar', 'abr', 'mai', 'jun', 'jul', 'ago', 'set', 'out', 'nov', 'dez'];
$data = fn($d) => (int)substr($d, 8) . ' ' . $M[(int)substr($d, 5, 2)] . ' ' . substr($d, 0, 4);
$meses = array_filter($vis, fn($k) => $k !== 't', ARRAY_FILTER_USE_KEY); krsort($meses);

$c = $topo($h($em) . ' · <a href="entrar.php?sair">Sair</a>');
if (count($meus) > 1) $c .= '<p class="m" style="margin-top:24px">Páginas que geres: ' . implode(' · ', array_map(fn($x) => $x === $a ? '<b>' . $h($ART[$x]['n']) . '</b>' : '<a href="?a=' . $h($x) . '">' . $h($ART[$x]['n']) . '</a>', $meus)) . '</p>';
$c .= '<p class="m" style="margin:40px 0 0">O teu painel</p><h1>' . $h($v['n']) . '</h1>'
   . (!empty($ap['verificado']) ? '<p class="selo">✓ Página verificada</p>' : '')
   . '<p class="m"><a href="/' . $h($a) . '">Ver a página</a> · <a href="/#a-' . $h($a) . '">Editar a página</a> (descrição, ligações, fotografia, contacto)</p>' . $msg;
$c .= '<div class="n"><div><b>' . count($seg) . '</b><span>' . (count($seg) === 1 ? 'pessoa segue' : 'pessoas seguem') . ' no Musitu</span></div>'
   . '<div><b>' . $avisos . '</b><span>' . ($avisos === 1 ? 'recebe' : 'recebem') . ' email quando anuncias concertos</span></div>'
   . '<div><b>' . (int)($vis[date('Y-m')] ?? 0) . '</b><span>visitas à página este mês</span></div>'
   . '<div><b>' . count($lista) . '</b><span>' . (count($lista) === 1 ? 'concerto marcado' : 'concertos marcados') . '</span></div></div>';
if (count($meses) > 1) $c .= '<p class="zs">Visitas por mês: ' . implode(' · ', array_map(fn($k, $n) => $M[(int)substr($k, 5)] . ' ' . $n, array_keys(array_slice($meses, 0, 6, true)), array_slice($meses, 0, 6, true))) . ' · desde o início ' . (int)($vis['t'] ?? 0) . '</p>';

$f = fn($acao, $x, $txt) => '<form method="post" style="display:inline"><input type="hidden" name="k" value="' . $csrf . '"><input type="hidden" name="a" value="' . $h($a) . '"><input type="hidden" name="acao" value="' . $acao . '">'
  . '<input type="hidden" name="d" value="' . $h($x['d']) . '"><input type="hidden" name="sala" value="' . $h($x['sala']) . '"><input type="hidden" name="n" value="' . $h($x['n']) . '"><button>' . $txt . '</button></form>';
require __DIR__ . '/painel_fas.php';
$c .= '<h2>Próximos concertos</h2>';
if ($lista) {
  $c .= '<ul>';
  foreach ($lista as $x) {
    $mao = ($x['f'] ?? '') === 'o próprio músico';
    $c .= '<li><span><b>' . $data($x['d']) . ($x['h'] ? ' · ' . $h($x['h']) : '') . '</b> · ' . $h(trim($x['sala'] . ', ' . $x['cidade'], ', ')) . '<br><small>'
       . $h($x['n']) . ' · ' . ($x['g'] ? 'entrada livre' : $h(preco_curto($x['p']) ?: 'sem preço')) . (($x['b'] ?? '') ? ' · ' . estado_bilhetes($x['b']) : '') . ' · ' . ($mao ? 'posto por ti' : 'via ' . $h($x['f'] ?? '')) . '</small></span>'
       . '<span>' . (!empty($x['x']) ? '<b>' . ($x['x'] === 'adiado' ? 'Adiado' : 'Cancelado') . '</b> ' : '') . ($mao ? $f('retirar', $x, 'Retirar') : $f('outro', $x, 'Não é nosso') . (empty($x['x']) ? ' ' . $f('cancelado', $x, 'Cancelado') : '')) . '</span></li>';
  }
  $c .= '</ul>';
} else $c .= '<p class="m">Ainda não há concertos marcados. Põe o primeiro aqui em baixo.</p>';
$c .= '<p class="m">Os concertos chegam sozinhos das bilheteiras, salas, câmaras e do teu site, todos os dias. Se faltar algum, põe-no aqui.</p>';

// ---- recado aos seguidores (recado.php; aparece na página, em «Os teus músicos» e como notificação) ----
$rec = array_reverse(ler_json(pasta_privada() . '/recados.json', [])[$a] ?? []);
$c .= '<h2>Recado a quem te segue</h2><p class="m">Aparece na tua página, em «Os teus músicos» de quem te segue e como notificação no telemóvel de quem ligou os avisos. Até dois por dia.</p>'
   . '<form class="novo" id="frec" style="grid-template-columns:1fr"><textarea name="t" maxlength="400" rows="3" required placeholder="Ex.: Disco novo em março, ou Faltam 30 bilhetes para Braga" style="font:inherit;border:1px solid #e6e4e0;border-radius:10px;padding:10px 12px"></textarea>'
   . '<select name="z" style="min-height:44px;border:1px solid #e6e4e0;border-radius:10px;padding:0 12px"><option value="">Toda a gente que te segue</option>'
   . implode('', array_map(fn($d) => '<option>' . $h($d) . '</option>', av_distritos())) . '</select><div><button class="sim">Enviar recado</button> <span class="m" id="mrec"></span></div></form>'
   . ($rec ? '<ul>' . implode('', array_map(fn($r) => '<li><span><small>' . $h(substr($r['d'], 0, 10)) . ($r['z'] ? ' · ' . $h($r['z']) : '') . '</small><br>' . $h($r['t']) . '</span></li>', array_slice($rec, 0, 5))) . '</ul>' : '')
   . '<script>document.getElementById("frec").onsubmit=function(e){e.preventDefault();var f=new FormData(this),m=document.getElementById("mrec");m.textContent="A enviar…";'
   . 'fetch("/recado.php",{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({a:' . json_encode($a) . ',t:f.get("t"),z:f.get("z")})}).then(function(r){return r.json()})'
   . '.then(function(r){if(r.erro){m.textContent=r.erro;return}location.reload()}).catch(function(){m.textContent="Não foi possível. Tenta outra vez."})};</script>';

$c .= '<h2>Pôr um concerto</h2><form method="post" class="novo"><input type="hidden" name="k" value="' . $csrf . '"><input type="hidden" name="a" value="' . $h($a) . '"><input type="hidden" name="acao" value="novo">'
   . '<input type="date" name="d" min="' . date('Y-m-d') . '" required aria-label="Data"><input name="h" placeholder="Hora (ex.: 21h30)" aria-label="Hora"><input name="sala" placeholder="Sala ou local" required aria-label="Sala">'
   . '<input name="cidade" placeholder="Terra" aria-label="Terra"><input name="p" placeholder="Preço (ex.: 10 €)" aria-label="Preço"><label class="c"><input type="checkbox" name="g" value="1"> Entrada livre</label>'
   . '<input name="u" type="url" placeholder="Ligação para bilhetes" aria-label="Ligação para bilhetes" style="grid-column:1/-1"><div><button class="sim">Pôr na agenda</button></div></form>';

require __DIR__ . '/painel_prog.php';
$base = site_base();
$c .= '<h2>Levar a agenda contigo</h2><p class="m">Caixa com os teus concertos para pôr no site da banda (atualiza-se sozinha):</p>'
   . '<code>' . $h('<iframe src="' . $base . '/agenda.php?a=' . $a . '&f=html" style="width:100%;height:420px;border:0" title="Concertos de ' . $v['n'] . '"></iframe>') . '</code>'
   . '<p class="m">Calendário para os fãs subscreverem: <a href="webcal://' . preg_replace('~^https?://~', '', $base) . '/agenda.php?a=' . $h($a) . '&f=ics">webcal</a> · endereço curto: <a href="/' . $h($a) . '">' . $h(preg_replace('~^https?://~', '', $base) . '/' . $a) . '</a></p>';
casca_painel('Painel · ' . $v['n'], $c);
