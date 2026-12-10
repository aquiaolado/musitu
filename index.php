<?php
require __DIR__ . '/comum.php';
require __DIR__ . '/casca.php';
require __DIR__ . '/seo.php';
[$conteudo, $ld] = seo_inicio();
casca('Musitu · os músicos portugueses', 'Todos os músicos portugueses, por género: fado, rock, hip-hop, clássica, jazz e muito mais. E os concertos de cada um, perto de ti.', '/', $conteudo, $ld);
