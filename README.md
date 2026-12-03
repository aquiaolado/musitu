# Musitu — tu e os teus músicos

Portal da agenda dos músicos portugueses, publicado em https://musitu.lagenda.pt (escondido dos motores de busca).

- `index.html`, `assets/` — o site (agenda com filtros, mapa por dia, fichas dos músicos, seguir).
- `data/` — concertos, salas e músicos, gerados pela recolha.
- `scripts/recolher.py` — a recolha: copia a música do Lagenda e junta as ligações dos músicos (Wikidata).
- `.github/workflows/recolher.yml` — corre a recolha todas as manhãs; cada gravação é publicada sozinha no Hostinger.
