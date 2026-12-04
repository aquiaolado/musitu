#!/usr/bin/env python3
"""Recolha diária do Musitu.

Copia do Lagenda (lagenda.pt) os concertos, as salas e os artistas de música,
junta as ligações de cada artista (site, Instagram, Facebook, YouTube, Spotify,
Bandcamp) a partir da Wikidata e acrescenta os músicos portugueses que a Wikidata
conhece, mesmo sem datas marcadas. Grava tudo em data/*.json, que o site lê.

Uso:
  python3 scripts/recolher.py                 # recolha normal (internet)
  python3 scripts/recolher.py --local PASTA   # usa uma cópia local do Lagenda
Cada passo escreve o progresso no ecrã. Se uma fonte falhar, mantém-se o que já havia.
"""
import json, os, re, sys, time, urllib.parse, urllib.request
from datetime import date

RAIZ = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DADOS = os.path.join(RAIZ, "data")
LAGENDA = "https://lagenda.pt"
WD = "https://query.wikidata.org/sparql"
UA = "Musitu/1.0 (https://musitu.lagenda.pt; recolha diaria) python-urllib"
CATS_MUSICA = {"musica", "classica", "coros", "jazz", "rock", "hiphop", "fado-mundo", "noite", "experimental", "opera"}


SUBCATS = {"classica", "coros", "jazz", "rock", "hiphop", "fado-mundo", "noite", "experimental", "opera"}
OUTRAS = {"cinema", "literatura", "exposicoes", "oficinas", "conversas", "ciencia", "academia", "visitas-guiadas", "masterclasses",
          "ilustracao", "pensamento", "patrimonio", "teatro", "circo", "marionetas", "humor", "magia", "roteiros", "natureza", "jogos", "moda", "feiras-culturais"}
NAO_MUSICA = re.compile(r"\b(conferencia|palestra|coloquio|seminario|exposicao|workshop|oficina|apresentacao do livro|lancamento do livro|visita guiada|regime juridico|tertulia literaria|feira|mercado|cinema|filme|teatro infantil|hora do conto|formacao|curso de|aulas?|escola de|leitura|banda desenhada|bienal|vestuario)\b")
MUSICA = re.compile(r"\b(concertos?|recital|orquestra|banda|coro|coral|fado|fadistas?|jazz|dj|tributo|quarteto|quinteto|trio|ensemble|filarmonica|tuna|cante|cantares|musica|musicas|em concerto|gospel|piano|guitarra)\b")


def norm(t):
    import unicodedata
    return unicodedata.normalize("NFKD", t or "").encode("ascii", "ignore").decode().lower()


def diz(msg):
    print(time.strftime("%H:%M:%S"), msg, flush=True)


def obter(url, tentativas=3, timeout=60):
    for i in range(tentativas):
        try:
            req = urllib.request.Request(url, headers={"User-Agent": UA, "Accept": "application/json, text/html"})
            with urllib.request.urlopen(req, timeout=timeout) as r:
                return r.read().decode("utf-8")
        except Exception as e:
            diz(f"  falhou ({e}); nova tentativa em {5 * (i + 1)} s")
            time.sleep(5 * (i + 1))
    raise RuntimeError(f"não consegui obter {url}")


def ler_lagenda(local, nome):
    if local:
        with open(os.path.join(local, nome), encoding="utf-8") as f:
            return json.load(f)
    return json.loads(obter(f"{LAGENDA}/{nome}"))


def ler_json(nome, vazio):
    try:
        with open(os.path.join(DADOS, nome), encoding="utf-8") as f:
            return json.load(f)
    except Exception:
        return vazio


def gravar(nome, obj):
    os.makedirs(DADOS, exist_ok=True)
    caminho = os.path.join(DADOS, nome)
    with open(caminho + ".tmp", "w", encoding="utf-8") as f:
        json.dump(obj, f, ensure_ascii=False, separators=(",", ":"))
    os.replace(caminho + ".tmp", caminho)
    diz(f"  gravado data/{nome} ({os.path.getsize(caminho) // 1024} KB)")


def sparql(q):
    url = WD + "?format=json&query=" + urllib.parse.quote(q)
    return json.loads(obter(url, timeout=90))["results"]["bindings"]


def slug(t):
    import unicodedata
    t = unicodedata.normalize("NFKD", t).encode("ascii", "ignore").decode().lower()
    return re.sub(r"[^a-z0-9]+", "-", t).strip("-")


# ---------------------------------------------------------------- 1. Lagenda
def recolher_lagenda(local):
    diz("1/5 A ler os dados do Lagenda…")
    d = ler_lagenda(local, "dados.json")
    fichas = ler_lagenda(local, "fichas.json")
    hoje = date.today().isoformat()
    conc, usadas = [], set()
    for e in d["ev"]:
        if not CATS_MUSICA.intersection(e["c"]):
            continue
        txt = norm(e["n"] + " " + e["s"])
        sub = SUBCATS.intersection(e["c"])
        if not sub:
            # só «música» genérica: tem de parecer mesmo um concerto e não ter categorias de outra coisa
            tem_artista = bool(e.get("ar"))
            if OUTRAS.intersection(e["c"]) or NAO_MUSICA.search(txt) or not (MUSICA.search(txt) or tem_artista):
                continue
        elif NAO_MUSICA.search(txt) and not MUSICA.search(txt):
            continue
        datas = [x for x in e["d"] if x >= hoje]
        if not datas or e["l"] not in d["lugares"]:
            continue
        conc.append({
            "n": e["n"], "s": e["s"], "c": [c for c in e["c"] if c in CATS_MUSICA and c != "musica"],
            "l": e["l"], "d": datas, "h": e["h"], "p": e["p"], "g": e["g"],
            "a": e.get("ar", []), "i": e["i"], "pg": e["pg"],
        })
        usadas.add(e["l"])
    salas = {}
    for k in usadas:
        v = d["lugares"][k]
        f = fichas.get(k, [])
        lat, lon = v[2], v[3]
        if lat is not None and lon is not None and 36 < lat < 43 and 6 < lon < 10:
            lon = -lon  # coordenada com o sinal trocado na fonte
        if lat is None or lon is None:
            lat = lon = None
        salas[k] = {"n": v[0], "c": v[1], "lat": lat, "lon": lon, "dist": v[5],
                    "web": f[5] if len(f) > 5 else "", "mor": f[2] if len(f) > 2 else ""}
    diz(f"  {len(conc)} concertos de música em {len(salas)} salas")
    cats = {c: n for c, n in d["cats"] if c in CATS_MUSICA}
    return conc, salas, d["artistas"], cats, d["dists"]


# ---------------------------------------------- 2. Ligações dos artistas com datas
def qids_lagenda(local, slugs, cache):
    """Lê o Wikidata ID (e o site) das páginas de artista do Lagenda; guarda em cache."""
    novos = [s for s in slugs if s not in cache]
    diz(f"2/5 Ligações dos artistas: {len(slugs)} com datas, {len(novos)} por consultar")
    for i, s in enumerate(novos, 1):
        try:
            if local:
                p = os.path.join(local, "artistas", s + ".html")
                html = open(p, encoding="utf-8").read() if os.path.exists(p) else ""
            else:
                html = obter(f"{LAGENDA}/artistas/{s}.html", tentativas=2, timeout=30)
                time.sleep(0.3)
        except Exception:
            html = ""
        m = re.search(r'"sameAs":\s*\[([^\]]*)\]', html)
        urls = re.findall(r'"([^"]+)"', m.group(1)) if m else []
        q = next((u.rsplit("/", 1)[1] for u in urls if "wikidata.org/wiki/Q" in u), "")
        web = next((u for u in urls if "wikidata.org" not in u), "")
        cache[s] = {"q": q, "web": web}
        if i % 25 == 0 or i == len(novos):
            diz(f"  {i}/{len(novos)} páginas lidas")
    return cache


LIG = {"web": "P856", "ig": "P2003", "fb": "P2013", "yt": "P2397", "sp": "P1902", "bc": "P3283"}
WDQ = dict(LIG, mb="P434", img="P18")  # o que se pede à Wikidata (inclui o código MusicBrainz)


def ligacoes_wikidata(qids):
    out = {}
    qids = sorted(set(q for q in qids if q))
    for i in range(0, len(qids), 150):
        lote = qids[i:i + 150]
        sel = " ".join(f"(SAMPLE(?{k}) AS ?{k}_)" for k in WDQ)
        opt = " ".join(f"OPTIONAL{{?a wdt:{p} ?{k}}}" for k, p in WDQ.items())
        # também: título na Wikipédia em português (para a biografia) e concelho de nascimento ou de formação (página da terra)
        sel += " (SAMPLE(?wp) AS ?wp_) (SAMPLE(?terra) AS ?terra_)"
        opt += (" OPTIONAL{?pw schema:about ?a; schema:isPartOf <https://pt.wikipedia.org/>; schema:name ?wp}"
                " OPTIONAL{?a wdt:P740|wdt:P19 ?lug . ?lug wdt:P131* ?mun . ?mun wdt:P31 wd:Q13217644; rdfs:label ?terra FILTER(LANG(?terra)='pt')}")
        q = f"SELECT ?a {sel} WHERE {{ VALUES ?a {{{' '.join('wd:' + x for x in lote)}}} {opt} }} GROUP BY ?a"
        try:
            for b in sparql(q):
                qid = b["a"]["value"].rsplit("/", 1)[1]
                out[qid] = {k: b[k + "_"]["value"] for k in (*WDQ, "wp", "terra") if k + "_" in b}
                if "img" in out[qid]:  # só o nome do ficheiro na Wikimedia Commons
                    out[qid]["img"] = out[qid]["img"].rsplit("/", 1)[1]
        except Exception as e:
            diz(f"  Wikidata falhou neste lote ({e}); fica para a próxima recolha")
        diz(f"  Wikidata: {min(i + 150, len(qids))}/{len(qids)} artistas")
        time.sleep(2)
    return out


# ------------------------------------------- 3. Músicos portugueses da Wikidata
def musicos_wikidata():
    diz("3/5 A procurar músicos portugueses na Wikidata…")
    occ = "wd:Q639669 wd:Q177220 wd:Q488205 wd:Q36834 wd:Q855091 wd:Q486748 wd:Q2252262 wd:Q130857 wd:Q386854 wd:Q584301 wd:Q158852 wd:Q183945 wd:Q753110"
    tipos = "wd:Q215380 wd:Q5741069 wd:Q2088357 wd:Q641066"
    res = {}
    for nome, sel in (("pessoas", f"VALUES ?o {{{occ}}} ?a wdt:P106 ?o; wdt:P27 wd:Q45 . BIND(EXISTS{{?a wdt:P570 []}} AS ?fim)"),
                      ("bandas", f"VALUES ?t {{{tipos}}} ?a wdt:P31 ?t; wdt:P495 wd:Q45 . BIND(EXISTS{{?a wdt:P576 []}} AS ?fim)")):
        q = f"SELECT DISTINCT ?a ?l ?fim WHERE {{ {sel} ?a rdfs:label ?l FILTER(LANG(?l)='pt') }}"
        try:
            for b in sparql(q):
                res[b["a"]["value"].rsplit("/", 1)[1]] = (b["l"]["value"], b.get("fim", {}).get("value") == "true")
            diz(f"  {nome}: {len(res)} no total até agora")
        except Exception as e:
            diz(f"  {nome}: Wikidata falhou ({e}); mantém-se a lista anterior")
            return None
        time.sleep(3)
    return res


# ------------------------------------------------ 4. Músicos portugueses da MusicBrainz
MB = "https://musicbrainz.org/ws/2"


def mb_get(caminho):
    time.sleep(1.1)  # regra da MusicBrainz: no máximo 1 pedido por segundo
    return json.loads(obter(f"{MB}/{caminho}", tentativas=1, timeout=60))


def mb_lista():
    """Todos os artistas ligados a Portugal na MusicBrainz, já com as ligações (100 por pedido)."""
    diz("MusicBrainz: a listar artistas portugueses com as ligações…")
    PT = "781b0c54-3d54-362d-a941-8a617def4992"
    res, off, total = {}, 0, None
    while total is None or off < total:
        d = None
        for espera in (0, 30, 60, 120):
            time.sleep(espera)
            try:
                d = mb_get(f"artist?area={PT}&inc=url-rels&fmt=json&limit=100&offset={off}")
                break
            except Exception as e:
                diz(f"  pedido {off} falhou ({e})")
        if d is None:
            diz("  MusicBrainz indisponível; fica o que já se tinha")
            return None if not res else res
        total = d.get("artist-count", 0)
        for a in d.get("artists", []):
            if a.get("type") not in ("Person", "Group", "Orchestra", "Choir"):
                continue
            l = ligacoes_mb(a.get("relations", []))
            if (a.get("life-span") or {}).get("ended"):
                l["fim"] = 1  # já faleceu ou a banda acabou: entra como histórico
            res[a["id"]] = (a["name"], l)
        off += 100
        if off % 500 == 0 or off >= total:
            diz(f"  {min(off, total)}/{total} lidos, {len(res)} guardados")
    return res


def ligacoes_mb(relacoes):
    out = {}
    for r in relacoes:
        u = (r.get("url") or {}).get("resource", "")
        t = r.get("type", "")
        if not u:
            continue
        m = re.search(r"instagram\.com/([^/?#]+)", u)
        if m: out.setdefault("ig", m.group(1)); continue
        m = re.search(r"facebook\.com/([^?#]+?)/?$", u)
        if m: out.setdefault("fb", m.group(1)); continue
        m = re.search(r"open\.spotify\.com/artist/([A-Za-z0-9]+)", u)
        if m: out.setdefault("sp", m.group(1)); continue
        m = re.search(r"youtube\.com/channel/([A-Za-z0-9_-]+)", u)
        if m: out.setdefault("yt", m.group(1)); continue
        if "youtube.com/" in u: out.setdefault("yt", u); continue
        m = re.search(r"https?://([a-z0-9-]+)\.bandcamp\.com", u)
        if m: out.setdefault("bc", m.group(1)); continue
        if t == "official homepage": out.setdefault("web", u)
    return out


def musicbrainz(cache):
    lista = mb_lista()
    if lista:
        cache = {"nomes": {m: v[0] for m, v in lista.items()}, "lig": {m: v[1] for m, v in lista.items()}}
    return cache


# ------------------------------------------------------------------- principal
LOCAL = re.compile(r"\b(filarmonica|banda (de musica|musical|sinfonica|filarmonica)|sociedade|tuna|rancho|coro|coral|orfeao|grupo|cantares|fado|fadistas?|escola|conservatorio|academia|orquestra|ensemble|camerata|associacao|juventude|municipal)\b")


def nacionalidade(qids):
    """Para cada QID: 'pt' se é português (nacionalidade, país de origem ou terra de formação), 'fora' se é de outro país, '' se não se sabe."""
    out = {}
    for i in range(0, len(qids), 150):
        lote = " ".join("wd:" + q for q in qids[i:i + 150])
        q = (f"SELECT ?a ?pt ?tem WHERE {{ VALUES ?a {{{lote}}} "
             "BIND(EXISTS{?a wdt:P27|wdt:P495 wd:Q45} || EXISTS{?a wdt:P740/wdt:P17 wd:Q45} || EXISTS{?a wdt:P19/wdt:P17 wd:Q45} AS ?pt) "
             "BIND(EXISTS{?a wdt:P27|wdt:P495 []} AS ?tem) }")
        try:
            for b in sparql(q):
                qid = b["a"]["value"].rsplit("/", 1)[1]
                out[qid] = "pt" if b["pt"]["value"] == "true" else "fora" if b["tem"]["value"] == "true" else ""
        except Exception as e:
            diz(f"  Wikidata (nacionalidades) falhou neste lote ({e})")
        time.sleep(2)
    return out


def so_portugueses(artistas, wd_mus, cache, antigos, sem_wd):
    """O repositório só guarda músicos portugueses. Os estrangeiros continuam nos concertos, mas sem ficha."""
    por_saber = sorted({v["q"] for s, v in artistas.items() if not v.get("so_wd") and v.get("q") and v["q"] not in wd_mus
                        and "pt" not in cache.get(s, {})})
    nac = {} if sem_wd or not por_saber else nacionalidade(por_saber)
    fora = []
    for s, v in list(artistas.items()):
        if v.get("so_wd"):
            continue  # veio da Wikidata (portugueses) ou da MusicBrainz (área Portugal)
        c = cache.setdefault(s, {})
        if v.get("q") and v["q"] in nac:
            c["pt"] = nac[v["q"]]
        estado = "pt" if v.get("q") in wd_mus else c.get("pt", "")
        if estado == "pt" or (estado == "" and (v.get("mb") or LOCAL.search(norm(v["n"])))):
            continue
        if estado == "" and not nac and s in antigos and sem_wd:
            continue  # sem Wikidata hoje: mantém a decisão anterior
        fora.append(v["n"])
        del artistas[s]
    diz(f"  Ficaram fora do repositório {len(fora)} músicos estrangeiros ou sem origem conhecida (ex.: {', '.join(fora[:8])})")


def main():
    local = sys.argv[sys.argv.index("--local") + 1] if "--local" in sys.argv else None
    sem_wd = "--sem-wikidata" in sys.argv
    conc, salas, art_lag, cats, dists = recolher_lagenda(local)

    com_datas = sorted({a for c in conc for a in c["a"] if a in art_lag})
    cache = qids_lagenda(local, com_datas, ler_json("_cache_lagenda.json", {}))
    gravar("_cache_lagenda.json", cache)

    antigos = ler_json("artistas.json", {"artistas": {}})["artistas"]
    wd_mus = None if sem_wd else musicos_wikidata()
    if wd_mus is None:  # mantém os músicos sem datas que já tínhamos
        wd_mus = {v["q"]: (v["n"], bool(v.get("fim"))) for v in antigos.values() if v.get("q") and v.get("so_wd")}

    artistas = {}
    for s in com_datas:
        artistas[s] = {"n": art_lag[s][0], "q": cache.get(s, {}).get("q", ""), "web": cache.get(s, {}).get("web", "")}
    qids_ja = {v["q"] for v in artistas.values() if v["q"]}
    for q, (n, fim) in wd_mus.items():
        if q in qids_ja:
            continue
        s = slug(n) or q.lower()
        if s in artistas:
            s = f"{s}-{q.lower()}"
        artistas[s] = {"n": n, "q": q, "web": "", "so_wd": 1}
        if fim:
            artistas[s]["fim"] = 1

    diz("4/5 A juntar as ligações (site, redes sociais, Spotify)…")
    lig = {} if sem_wd else ligacoes_wikidata([v["q"] for v in artistas.values()])
    if not lig:  # sem Wikidata: aproveita as ligações da recolha anterior
        for s, v in antigos.items():
            if s in artistas:
                for k in (*LIG, "img", "wp", "terra"):
                    if v.get(k) and not artistas[s].get(k):
                        artistas[s][k] = v[k]
    for v in artistas.values():
        for k, val in lig.get(v["q"], {}).items():
            if k == "web" and v.get("web"):
                continue
            v[k] = val
    if not sem_wd:
        diz("5/5 A juntar a MusicBrainz…")
        mbc = musicbrainz(ler_json("_cache_mb.json", {}))
        gravar("_cache_mb.json", mbc)
    else:
        mbc = ler_json("_cache_mb.json", {})
    por_mb = {v.get("mb"): s for s, v in artistas.items() if v.get("mb")}
    por_nome = {}
    for s_, v in artistas.items():
        por_nome.setdefault(slug(v["n"]), s_)
    novos = 0
    for m, n in mbc.get("nomes", {}).items():
        l = mbc.get("lig", {}).get(m, {})
        alvo = por_mb.get(m) or por_nome.get(slug(n))
        if alvo:
            artistas[alvo]["mb"] = m
            for k, val in l.items():
                if k == "fim" and not artistas[alvo].get("so_wd"):
                    continue  # tem concertos marcados: está em atividade
                artistas[alvo].setdefault(k, val)
                if not artistas[alvo][k]:
                    artistas[alvo][k] = val
            continue
        s_ = slug(n) or m[:8]
        if s_ in artistas:
            s_ = f"{s_}-{m[:6]}"
        artistas[s_] = dict({"n": n, "q": "", "mb": m, "so_wd": 1}, **l)
        por_nome[slug(n)] = s_
        novos += 1
    diz(f"  MusicBrainz acrescentou {novos} músicos novos")
    so_portugueses(artistas, wd_mus, cache, antigos, sem_wd)
    gravar("_cache_lagenda.json", cache)
    # quem não tem datas nem nenhuma ligação não acrescenta nada ao site
    # entram todos, mesmo sem ligações: a ficha fica pronta para quando houver datas

    hoje = date.today().isoformat()
    vistos = ler_json("_vistos.json", {})
    for c in conc:
        k = c["pg"] or f'{c["l"]}|{c["n"]}'
        c["nv"] = vistos.setdefault(k, hoje)  # dia em que o concerto apareceu pela primeira vez
    atuais = {c["pg"] or f'{c["l"]}|{c["n"]}' for c in conc}
    gravar("_vistos.json", {k: v for k, v in vistos.items() if k in atuais})
    gravar("concertos.json", {"gerado": hoje, "cats": cats, "dists": dists, "salas": salas, "concertos": conc})
    gravar("artistas.json", {"gerado": hoje, "artistas": artistas})
    # páginas das terras: os músicos de cada concelho (nascimento ou formação, segundo a Wikidata)
    mun = ler_json("_municipios.json", {})
    terras = {}
    for k, v in sorted(artistas.items(), key=lambda x: x[1]["n"]):
        if v.get("terra"):
            t = slug(v["terra"])
            x = terras.setdefault(t, {"n": v["terra"], "m": []})
            x["m"].append(k)
    for t, x in terras.items():
        m = mun.get(x["n"])
        if m:
            x["lat"], x["lon"] = round(m["lat"], 4), round(m["lon"], 4)
    gravar("terras.json", terras)
    diz(f"  Terras: {len(terras)} concelhos com músicos de lá ({sum(len(x['m']) for x in terras.values())} músicos)")
    n_lig = sum(1 for v in artistas.values() if any(v.get(k) for k in LIG))
    diz(f"Pronto: {len(conc)} concertos, {len(salas)} salas, {len(artistas)} artistas ({n_lig} com ligações).")


if __name__ == "__main__":
    main()
