<?php
require __DIR__ . '/comum.php';
require __DIR__ . '/casca.php';
require __DIR__ . '/seo.php';
[$conteudo, $ld] = seo_inicio();
if (preg_match('~^/este/?(\?|$)~', $_SERVER['REQUEST_URI'] ?? '')) { casca('Este ou este? · Musitu', 'Dois músicos portugueses lado a lado: escolhe um. Em dez escolhas ficas com os teus músicos e os concertos deles perto de ti.', '/este'); exit; }
casca('Musitu · os músicos portugueses', 'Todos os músicos portugueses, por género: fado, rock, hip-hop, clássica, jazz e muito mais. E os concertos de cada um, perto de ti.', '/', $conteudo, $ld);
