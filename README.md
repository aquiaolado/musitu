# Musitu — tu e os teus músicos

Portal da agenda dos músicos portugueses, publicado em https://musitu.lagenda.pt (escondido dos motores de busca).

- `index.html`, `assets/` — o site (agenda com filtros, mapa por dia, fichas dos músicos, seguir).
- `data/` — concertos, salas e músicos, gerados pela recolha.
- `scripts/recolher.py` — a recolha: copia a música do Lagenda e junta as ligações dos músicos (Wikidata).
- `.github/workflows/recolher.yml` — corre a recolha todas as manhãs; cada gravação é publicada sozinha no Hostinger.

## Descoberta de músicos (uma vez por semana)

`scripts/descobrir.py` (workflow `descobrir.yml`, aos domingos) procura músicos portugueses que ainda não estão no Musitu
e grava-os em `data/_descobertos.json`; a recolha diária junta-os ao repositório, sem repetidos.

- Só com portugueses: Bandcamp (localização Portugal e editoras portuguesas), Wikipédia em português (categorias),
  MusicBrainz (país Portugal), Discogs e Spotify (estes dois só com chave, ver abaixo).
- Mistas (só entra quem a MusicBrainz ou a Wikidata dizem português): playlists da Antena 3, tops da AFP, cartazes de festivais.
- Para correr à mão: separador Actions → «Descobrir músicos portugueses» → Run workflow (pode escolher só algumas fontes).

### Chaves opcionais (GitHub → Settings → Secrets and variables → Actions → New repository secret)
- `DISCOGS_TOKEN`: em discogs.com, entrar → Settings → Developers → «Generate new token».
- `SPOTIFY_ID` e `SPOTIFY_SECRET`: em developer.spotify.com/dashboard → Create app (Web API) → Settings.
  O Spotify exige conta Premium ao dono da app.

## Festivais

`data/festivais_lista.json` é a lista feita à mão (nome, terra, site e, por edição, datas, cartaz e a fonte de onde vieram).
`scripts/festivais.py` (workflow `festivais.yml`, todos os dias) junta-lhe a Wikidata e o que os sites oficiais mostram
da próxima edição, liga os nomes às páginas dos músicos portugueses e grava `data/festivais.json`.
Páginas: `/festivais` e `/festival/<nome>` (seo.php) e `#festivais`, `#f-<nome>` (app.js).
Para acrescentar um festival ou um cartaz novo: editar `festivais_lista.json` (com a fonte) e correr o workflow.
Homónimos estrangeiros de músicos portugueses: pôr o nome em `nao_ligar` da edição.
