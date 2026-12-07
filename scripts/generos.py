#!/usr/bin/env python3
"""Géneros musicais de cada músico do Musitu (para a página inicial em círculos).

Lê data/artistas.json e pergunta:
  1. à Wikidata o género (P136) e a ocupação (P106) de cada músico com Q-id;
  2. à MusicBrainz as etiquetas e géneros de cada músico com identificador MusicBrainz.
Junta tudo em famílias largas (fado, rock, hip-hop, clássica…) e grava data/generos.json:
  {"gerado": "AAAA-MM-DD", "f": {"fado": "Fado", ...}, "a": {"slug-do-musico": "fado", ...}}
Os músicos novos entram sozinhos na recolha seguinte. As respostas ficam em data/_cache_generos.json,
para que uma falha de rede não apague o que já se sabia.
"""
import json, os, re, sys, time, unicodedata, urllib.parse, urllib.request
from collections import Counter
from datetime import date

RAIZ = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DADOS = os.path.join(RAIZ, "data")
UA = "Musitu/1.0 (https://musitu.pt; generos) python-urllib"
WD = "https://query.wikidata.org/sparql"
MB = "https://musicbrainz.org/ws/2"

# famílias, por ordem de prioridade nos empates; cada uma com as palavras que a reconhecem
FAMILIAS = [
    ("fado", "Fado", r"fado|fadista|guitarra portuguesa"),
    ("metal", "Metal", r"metal|grindcore|deathcore|metalcore|djent|doom"),
    ("punk", "Punk e hardcore", r"punk|hardcore|\boi\b|crust|ska"),
    ("hiphop", "Hip-hop", r"hip ?hop|\brap|rapper|rapeiro|\btrap\b|drill|turntabl|beatbox|boom bap|grime"),
    ("africana", "Kizomba, afro e lusófona", r"kizomba|kuduro|semba|afro|morna|funana|zouk|batida|tarraxinha|coladeira|kompa|ghetto|amapiano|lusofon|cabo.verd|angol|mozambi|mocambi"),
    ("popular", "Música popular e pimba", r"pimba|schlager|musica popular$|popular music$|baile|musica ligeira|^popular$|^variet|pop folk|folk pop portug|romaria|cancao ligeira"),
    ("jazz", "Jazz", r"jazz|swing|bebop|big band|bossa nova"),
    ("classica", "Clássica e ópera", r"classic|classica|opera|barroc|baroque|orchestr|orquestr|choir|coro|coral|chamber|camara|erudit|sinfon|symphon|maestr|conductor|soprano|tenor|baritono|baritone|mezzo|contralto|cravista|harpsichord|organist|organista|polyphon|polifon|renaissance|renascen|medieval|liturg|sacred|sacra|filarmon|wind band|banda de musica"),
    ("experimental", "Experimental", r"experimental|noise|improvis|avant|drone|musique concrete|free music|sound art|arte sonora|electroacoust|eletroacust"),
    ("eletronica", "Eletrónica", r"electr|eletr|techno|house|trance|\bedm\b|ambient|drum and bass|drum n bass|dubstep|synth|\bidm\b|\bdj\b|disc jockey|downtempo|chillout|breakbeat|club|dance$|electronica"),
    ("folk", "Tradicional e folk", r"folk|tradicion|traditional|celtic|celta|cante|world|etnic|ethnic|gaita|bagpipe|cavaquinho|adufe|musica do mundo|regional|rancho"),
    ("autor", "Cantautores e canção", r"singer.songwriter|cantautor|cancao|canto de intervenc|intervenc|protest|chanson|mpb|musica popular portuguesa|musica popular brasileira|ballad|balada|nova cancao"),
    ("soul", "Soul, funk e R&B", r"soul|funk|r&b|r'n'b|rhythm and blues|gospel|disco|motown|neo soul"),
    ("reggae", "Reggae", r"reggae|dub\b|dancehall|roots"),
    ("blues", "Blues", r"blues"),
    ("indie", "Indie e alternativa", r"indie|alternativ|lo-?fi|dream pop|shoegaze|post-?punk|new wave|emo|math rock|slowcore"),
    ("rock", "Rock", r"rock|grunge|garage|psychedel|psicadel|psicodel|stoner|surf"),
    ("pop", "Pop", r"\bpop|teen|boy band|girl group|eurovis|festival da cancao|k-pop|musica pop"),
]
PADROES = [(k, re.compile(p)) for k, _, p in FAMILIAS]
ORDEM = {k: i for i, (k, _, _) in enumerate(FAMILIAS)}
# ocupações demasiado genéricas para dizer o género
GENERICAS = re.compile(r"^(cantor|cantora|singer|musico|musica|musician|compositor|compositora|composer|guitarrista|guitarist|pianista|pianist|baterista|drummer|baixista|bassist|letrista|lyricist|produtor|record producer|ator|atriz|actor|apresentador|vocalist|vocalista|instrumentista|instrumentalist|banda|band|musical group|artista|artist)$")


def diz(msg):
    print(time.strftime("%H:%M:%S"), msg, flush=True)


def norm(t):
    t = unicodedata.normalize("NFKD", t or "").encode("ascii", "ignore").decode().lower()
    return re.sub(r"\s+", " ", t.replace("-", " ")).strip()


def obter(url, tentativas=3, timeout=90, dados=None):
    for i in range(tentativas):
        try:
            req = urllib.request.Request(url, data=dados, headers={"User-Agent": UA, "Accept": "application/json",
                                                                   **({"Content-Type": "application/x-www-form-urlencoded"} if dados else {})})
            with urllib.request.urlopen(req, timeout=timeout) as r:
                return json.loads(r.read().decode("utf-8"))
        except Exception as e:
            diz(f"  falhou ({e}); nova tentativa em {10 * (i + 1)} s")
            time.sleep(10 * (i + 1))
    raise RuntimeError("sem resposta")


def ler(nome, vazio):
    try:
        with open(os.path.join(DADOS, nome), encoding="utf-8") as f:
            return json.load(f)
    except Exception:
        return vazio


def gravar(nome, obj):
    caminho = os.path.join(DADOS, nome)
    with open(caminho + ".tmp", "w", encoding="utf-8") as f:
        json.dump(obj, f, ensure_ascii=False, separators=(",", ":"), sort_keys=True)
    os.replace(caminho + ".tmp", caminho)
    diz(f"  gravado data/{nome} ({os.path.getsize(caminho) // 1024} KB)")


def wikidata(qids, cache):
    """Géneros (g) e ocupações (o) de cada Q-id, com nome em português ou inglês."""
    qids = sorted(qids)
    novo = {}
    for i in range(0, len(qids), 300):
        bloco = qids[i:i + 300]
        q = ("SELECT ?a ?p ?l WHERE { VALUES ?a {" + " ".join("wd:" + x for x in bloco) + "} "
             "{ ?a wdt:P136 ?v . BIND('g' AS ?p) } UNION { ?a wdt:P106 ?v . BIND('o' AS ?p) } "
             "?v rdfs:label ?l . FILTER(LANG(?l) IN ('pt','en')) }")
        try:
            r = obter(WD, dados=urllib.parse.urlencode({"query": q, "format": "json"}).encode())["results"]["bindings"]
        except Exception as e:
            diz(f"  Wikidata falhou no bloco {i} ({e}); fica o que havia")
            continue
        for x in bloco:
            novo[x] = {"g": [], "o": []}
        for b in r:
            a = b["a"]["value"].rsplit("/", 1)[1]
            l = norm(b["l"]["value"])
            lst = novo[a][b["p"]["value"]]
            if l not in lst:
                lst.append(l)
        time.sleep(2)
        if i % 1500 == 0:
            diz(f"  Wikidata: {min(i + 300, len(qids))}/{len(qids)}")
    cache.update(novo)
    return cache


def musicbrainz(mbids, cache, limite_s):
    """Etiquetas da MusicBrainz (com o número de votos), 40 músicos por pedido."""
    inicio = time.time()
    falta = sorted(m for m in mbids if m not in cache) + sorted(m for m in mbids if m in cache)  # primeiro os que nunca foram vistos
    for i in range(0, len(falta), 40):
        if time.time() - inicio > limite_s:
            diz(f"  MusicBrainz: tempo esgotado; ficam {len(falta) - i} para a próxima")
            break
        bloco = falta[i:i + 40]
        q = "arid:(" + " OR ".join(bloco) + ")"
        time.sleep(1.2)
        try:
            d = obter(f"{MB}/artist?fmt=json&limit=100&query=" + urllib.parse.quote(q), tentativas=2, timeout=60)
        except Exception as e:
            diz(f"  MusicBrainz falhou ({e})")
            continue
        for m in bloco:
            cache.setdefault(m, {})
        for a in d.get("artists", []):
            if a.get("id") in cache:
                cache[a["id"]] = {norm(t["name"]): t.get("count", 1) for t in a.get("tags", [])}
        if i % 800 == 0:
            diz(f"  MusicBrainz: {min(i + 40, len(falta))}/{len(falta)}")
    return cache


def familia(rotulos):
    """rotulos: lista de (texto, peso). Devolve a família com mais peso, ou None."""
    votos = Counter()
    for t, p in rotulos:
        for k, rx in PADROES:
            if rx.search(t):
                votos[k] += p
                break  # cada rótulo conta para uma só família (a mais específica)
    if not votos:
        return None
    return max(votos, key=lambda k: (votos[k], -ORDEM[k]))


def main():
    limite = float(os.environ.get("GENEROS_MB_MIN", "20")) * 60
    art = ler("artistas.json", {}).get("artistas", {})
    if not art:
        diz("Sem artistas; nada a fazer.")
        return
    cache = ler("_cache_generos.json", {"wd": {}, "mb": {}})
    qids = {v["q"] for v in art.values() if v.get("q")}
    mbids = {v["mb"] for v in art.values() if v.get("mb")}
    diz(f"Wikidata: {len(qids)} músicos…")
    cache["wd"] = wikidata(qids, cache.get("wd", {}))
    diz(f"MusicBrainz: {len(mbids)} músicos…")
    cache["mb"] = musicbrainz(mbids, cache.get("mb", {}), limite)
    gravar("_cache_generos.json", cache)

    res, sem = {}, 0
    for s, v in art.items():
        w = cache["wd"].get(v.get("q"), {})
        rot = [(g, 3) for g in w.get("g", [])]
        rot += [(o, 2) for o in w.get("o", []) if not GENERICAS.match(o)]
        rot += [(t, 1 + min(c, 5)) for t, c in cache["mb"].get(v.get("mb"), {}).items()]
        f = familia(rot)
        if f:
            res[s] = f
        else:
            sem += 1
    cont = Counter(res.values())
    gravar("generos.json", {"gerado": date.today().isoformat(), "f": {k: n for k, n, _ in FAMILIAS}, "a": res})
    diz(f"Pronto: {len(res)} músicos com género, {sem} sem. " + ", ".join(f"{k} {n}" for k, n in cont.most_common()))


if __name__ == "__main__":
    main()
