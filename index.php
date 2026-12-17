<?php
require __DIR__ . '/comum.php';
require __DIR__ . '/casca.php';
require __DIR__ . '/seo.php';
[$conteudo, $ld] = seo_inicio();
if (preg_match('~^/este/?(\?|$)~', $_SERVER['REQUEST_URI'] ?? '')) { casca('Este ou este? · Musitu', 'Dois músicos portugueses lado a lado: escolhe um. Em dez escolhas ficas com os teus músicos e os concertos deles perto de ti.', '/este'); exit; }
if (preg_match('~^/ir/?(\?|$)~', $_SERVER['REQUEST_URI'] ?? '')) { casca('Ir a concertos · Musitu', 'O que fazer este fim de semana, escapadinhas com vários concertos, combinar com amigos, oferecer um concerto e não perder os teus músicos ao vivo.', '/ir'); exit; }
if (preg_match('~^/combinar/[a-z0-9]{10}/?(\?|$)~', $_SERVER['REQUEST_URI'] ?? '')) { casca('Vamos a um concerto? · Musitu', 'Diz de que músicos gostas e o Musitu mostra os concertos que agradam a todos no grupo.', '/ir'); exit; }
casca('Musitu · os músicos portugueses', 'Todos os músicos portugueses, por género: fado, rock, hip-hop, clássica, jazz e muito mais. E os concertos de cada um, perto de ti.', '/', $conteudo, $ld);
