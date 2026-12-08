#!/usr/bin/env python3
"""Descoberta de músicos portugueses noutras fontes (corre uma vez por semana).

Fontes que só têm portugueses (ou quem vive cá):
  - Bandcamp: a página «Descobrir» com a localização Portugal (endereço que o robots.txt do Bandcamp autoriza)
    e as listas de artistas das editoras portuguesas que lá aparecem.
  - Wikipédia em português: categorias de músicos, bandas, coros, orquestras e tunas de Portugal.
  - MusicBrainz: pesquisa por país Portugal (apanha quem tem como área Lisboa, Porto, etc.).
  - Discogs: lançamentos com país Portugal (precisa de DISCOGS_TOKEN, chave pessoal gratuita).
  - Spotify: géneros portugueses (precisa de SPOTIFY_ID e SPOTIFY_SECRET).
Fontes mistas (portugueses e estrangeiros): só entra quem a MusicBrainz ou a Wikidata dizem português,
ou quem também aparece numa das fontes acima.
  - Playlists da Antena 3, tops oficiais da AFP (Audiogest), cartazes de festivais.

Grava data/_descobertos.json, que o recolher.py junta ao repositório (sem repetidos).
Uso: python3 scripts/descobrir.py [--so FONTE,FONTE] [--sem-navegador]
"""
import gzip, html, json, os, re, subprocess, sys, time, unicodedata, urllib.parse, urllib.request, base64

RAIZ = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DADOS = os.path.join(RAIZ, "data")
UA = "Musitu/1.0 (https://musitu.pt; descoberta semanal) python-urllib"
INICIO = time.time()


def diz(msg):
    print(time.strftime("%H:%M:%S"), msg, flush=True)


def norm(t):
    return unicodedata.normalize("NFKD", t or "").encode("ascii", "ignore").decode().lower().strip()


def slug(t):
    return re.sub(r"[^a-z0-9]+", "-", norm(t)).strip("-")


def obter(url, dados=None, cab=None, tentativas=2, timeout=60, bruto=False):
    h = {"User-Agent": UA, "Accept": "application/json, text/html, */*", "Accept-Encoding": "gzip"}
    if dados is not None:
        h["Content-Type"] = "application/json"
    h.update(cab or {})
    for i in range(tentativas):
        try:
            req = urllib.request.Request(url, data=dados, headers=h)
            with urllib.request.urlopen(req, timeout=timeout) as r:
                b = r.read()
                if r.headers.get("Content-Encoding") == "gzip":
                    b = gzip.decompress(b)
                return b if bruto else b.decode("utf-8", "replace")
        except urllib.error.HTTPError as e:
            if e.code in (401, 403, 404):
                raise
            time.sleep(5 * (i + 1))
        except Exception:
            time.sleep(5 * (i + 1))
    raise RuntimeError(f"não consegui obter {url}")


def ler_json(nome, vazio):
    try:
        with open(os.path.join(DADOS, nome), encoding="utf-8") as f:
            return json.load(f)
    except Exception:
        return vazio


def gravar(nome, obj):
    caminho = os.path.join(DADOS, nome)
    with open(caminho + ".tmp", "w", encoding="utf-8") as f:
        json.dump(obj, f, ensure_ascii=False, separators=(",", ":"))
    os.replace(caminho + ".tmp", caminho)
    diz(f"  gravado data/{nome} ({os.path.getsize(caminho) // 1024} KB)")


def texto(h):
    h = re.sub(r"<(script|style)\b.*?</\1>", " ", h or "", flags=re.S | re.I)
    return html.unescape(re.sub(r"<[^>]+>", " ", h)).strip()


CACHE = ler_json("_cache_descobrir.json", {})
PAIS = CACHE.setdefault("pais", {})  # nome normalizado -> "pt", "fora" ou ""


# ------------------------------------------------------------ verificação de origem
def mb_get(caminho):
    time.sleep(1.1)  # regra da MusicBrainz: um pedido por segundo
    return json.loads(obter("https://musicbrainz.org/ws/2/" + caminho, tentativas=2))


def pais_mb(nome):
    try:
        d = mb_get("artist?fmt=json&limit=5&query=" + urllib.parse.quote(f'artist:"{nome}"'))
    except Exception:
        return None
    for a in d.get("artists", []):
        if a.get("score", 0) >= 95 and norm(a.get("name")) == norm(nome):
            area = a.get("area") or {}
            p = a.get("country") or (area.get("iso-3166-1-codes") or [""])[0]
            if p:
                return "pt" if p == "PT" else "fora"
            if area.get("name"):  # área sem país (ex.: uma cidade): a pesquisa devolve o país em «life-span»? não; segue
                if re.search(r"portugal|lisbo|porto|coimbra|braga|faro|aveiro|madeira|a[cç]ores", norm(area["name"])):
                    return "pt"
    return ""


def pais_wd(nome):
    try:
        d = json.loads(obter("https://www.wikidata.org/w/api.php?action=wbsearchentities&format=json&language=pt&type=item&limit=5&search="
                             + urllib.parse.quote(nome)))
    except Exception:
        return None
    qs = [x["id"] for x in d.get("search", []) if norm(x.get("label")) == norm(nome)]
    if not qs:
        return ""
    q = ("SELECT ?a ?pt ?tem WHERE { VALUES ?a {" + " ".join("wd:" + x for x in qs) + "} "
         "?a wdt:P106|wdt:P31 ?o . "
         "BIND(EXISTS{?a wdt:P27|wdt:P495 wd:Q45} || EXISTS{?a wdt:P740/wdt:P17 wd:Q45} || EXISTS{?a wdt:P19/wdt:P17 wd:Q45} AS ?pt) "
         "BIND(EXISTS{?a wdt:P27|wdt:P495 []} AS ?tem) }")
    try:
        r = sparql(q)
    except Exception:
        return None
    if any(b["pt"]["value"] == "true" for b in r):
        return "pt"
    if any(b["tem"]["value"] == "true" for b in r):
        return "fora"
    return ""


def origem(nome):
    """'pt', 'fora' ou '' (não se sabe). Guarda em cache entre semanas."""
    k = norm(nome)
    if k in PAIS:
        return PAIS[k]
    r = pais_mb(nome)
    if r == "" or r is None:
        r2 = pais_wd(nome)
        r = r2 if r2 else r
    if r is not None:
        PAIS[k] = r
    return r or ""


def sparql(q):
    return json.loads(obter("https://query.wikidata.org/sparql?format=json&query=" + urllib.parse.quote(q), timeout=90))["results"]["bindings"]


# ------------------------------------------------------------------- Bandcamp
GEO_PT = 2264397  # Portugal no GeoNames, a localização que o Bandcamp usa


def terra_de(loc, mun):
    """«Porto, Portugal» -> «Porto», se for nome de concelho."""
    if not loc:
        return ""
    cid = norm(loc.split(",")[0]).replace(" municipality", "")
    cid = {"lisbon": "lisboa", "oporto": "porto", "guimaraes": "guimaraes"}.get(cid, cid)
    return mun.get(cid, "")


def bandcamp(mun, limite=40 * 60):
    diz("Bandcamp: página «Descobrir», localização Portugal…")
    bandas, editoras = {}, {}
    url = "https://bandcamp.com/api/discover/1/discover_web"
    t0 = time.time()
    # vários cortes (mais vendidos, novidades, recomendados) e cada género, para passar do limite de cada lista
    for cat in [0] + list(range(1, 27)):
        for corte in ("top", "new", "rec"):
            cursor, paginas = "*", 0
            while cursor and paginas < 40 and time.time() - t0 < limite:
                corpo = {"category_id": cat, "cursor": cursor, "geoname_id": GEO_PT, "include_result_types": ["a", "s"],
                         "size": 60, "slice": corte, "tag_norm_names": [], "time_facet_id": None}
                try:
                    d = json.loads(obter(url, json.dumps(corpo).encode()))
                except Exception as e:
                    diz(f"  falhou (género {cat}, {corte}): {e}")
                    break
                res = d.get("results", [])
                for r in res:
                    sub = re.match(r"https?://([a-z0-9-]+)\.bandcamp\.com", r.get("bandUrl") or "")
                    if not sub:
                        continue
                    loc = r.get("bandLocation") or ""
                    if loc and not loc.endswith("Portugal"):
                        continue
                    art = (r.get("albumArtist") or "").strip()
                    if art and norm(art) != norm(r.get("bandName")):
                        editoras[sub.group(1)] = r.get("bandName")  # quem publica discos de outros é editora
                        continue
                    bandas.setdefault(sub.group(1), {"n": r.get("bandName", "").strip(), "bc": sub.group(1), "terra": terra_de(loc, mun)})
                paginas += 1
                cursor = d.get("cursor") if res else None
                time.sleep(1)
        diz(f"  género {cat}: {len(bandas)} artistas, {len(editoras)} editoras até agora")
    diz(f"  Bandcamp: {len(bandas)} artistas e {len(editoras)} editoras com localização Portugal")
    return bandas, editoras


def bandcamp_editoras(editoras, mun):
    diz(f"Bandcamp: artistas de {len(editoras)} editoras portuguesas…")
    bandas = {}
    for sub in sorted(editoras):
        try:
            h = obter(f"https://{sub}.bandcamp.com/artists", tentativas=1, timeout=30)
        except Exception:
            continue
        for m in re.finditer(r"<a href='https://([a-z0-9-]+)\.bandcamp\.com[^']*'>.*?artists-grid-name\">([^<]+)</div>.*?(?:artists-grid-location[^>]*>([^<]*)</div>)?\s*</li>", h, re.S):
            b, nome, loc = m.group(1), html.unescape(m.group(2)).strip(), html.unescape(m.group(3) or "").strip()
            if loc and not loc.endswith("Portugal"):
                continue  # editora portuguesa com um artista de fora
            bandas.setdefault(b, {"n": nome, "bc": b, "terra": terra_de(loc, mun), "sem_loc": not loc})
        time.sleep(1.5)
    diz(f"  editoras: {len(bandas)} artistas")
    return bandas


# ------------------------------------------------------------------ Wikipédia
WP = "https://pt.wikipedia.org/w/api.php"
RAIZES = ["Categoria:Músicos de Portugal", "Categoria:Bandas de Portugal", "Categoria:Coros de Portugal",
          "Categoria:Orquestras de Portugal", "Categoria:Tunas académicas de Portugal", "Categoria:Rap de Portugal"]
CAT_FORA = re.compile(r"letrist|organeir|musicolog|predefini|^categoria:!|album|canc|discografi|instrumentos|editoras|casas de|festiva|premi|listas|televis|radialist|danca", re.I)


def wikipedia():
    diz("Wikipédia: categorias de músicos e bandas de Portugal…")
    vistas, paginas, fila = set(), {}, [(c, 0) for c in RAIZES]
    while fila:
        cat, nivel = fila.pop(0)
        if cat in vistas or (nivel and CAT_FORA.search(norm(cat))):
            continue
        vistas.add(cat)
        cont = {}
        while True:
            p = {"action": "query", "format": "json", "generator": "categorymembers", "gcmtitle": cat, "gcmlimit": "500",
                 "gcmtype": "page|subcat", "prop": "pageprops", "ppprop": "wikibase_item|disambiguation", **cont}
            try:
                d = json.loads(obter(WP + "?" + urllib.parse.urlencode(p)))
            except Exception as e:
                diz(f"  {cat}: falhou ({e})")
                break
            for pg in d.get("query", {}).get("pages", {}).values():
                if pg["ns"] == 14:
                    if nivel < 4:
                        fila.append((pg["title"], nivel + 1))
                elif pg["ns"] == 0 and "disambiguation" not in pg.get("pageprops", {}):
                    q = pg.get("pageprops", {}).get("wikibase_item")
                    if q:
                        paginas.setdefault(q, re.sub(r"\s*\([^)]*\)$", "", pg["title"]))
            if "continue" not in d:
                break
            cont = d["continue"]
            time.sleep(0.3)
    diz(f"  {len(vistas)} categorias, {len(paginas)} artigos; a confirmar na Wikidata que são músicos ou grupos…")
    # só quem a Wikidata diz que tem uma profissão da música, ou que é um grupo musical
    ok = {}
    qs = sorted(paginas)
    for i in range(0, len(qs), 200):
        lote = " ".join("wd:" + q for q in qs[i:i + 200])
        q = (f"SELECT DISTINCT ?a ?fim WHERE {{ VALUES ?a {{{lote}}} "
             "{ ?a wdt:P106/wdt:P279* wd:Q639669 } UNION { ?a wdt:P106/wdt:P279* wd:Q177220 } UNION { ?a wdt:P106/wdt:P279* wd:Q36834 } "
             "UNION { ?a wdt:P106/wdt:P279* wd:Q158852 } UNION { ?a wdt:P31/wdt:P279* wd:Q2088357 } "
             "BIND(EXISTS{?a wdt:P570|wdt:P576 []} AS ?fim) }")
        try:
            for b in sparql(q):
                ok[b["a"]["value"].rsplit("/", 1)[1]] = b["fim"]["value"] == "true"
        except Exception as e:
            diz(f"  Wikidata falhou neste lote ({e})")
        time.sleep(2)
    out = {q: {"n": paginas[q], "q": q, **({"fim": 1} if fim else {})} for q, fim in ok.items()}
    diz(f"  Wikipédia: {len(out)} músicos e grupos portugueses")
    return out


# ---------------------------------------------------------------- MusicBrainz
def musicbrainz_pais(limite=30 * 60):
    """A recolha diária só lista os artistas com a área «Portugal»; aqui apanham-se os de Lisboa, Porto, etc."""
    diz("MusicBrainz: pesquisa por país Portugal…")
    out, off, total, t0 = {}, 0, None, time.time()
    while (total is None or off < total) and time.time() - t0 < limite:
        d = None
        for espera in (0, 30, 90):  # a MusicBrainz recusa quando está ocupada: espera e tenta de novo
            time.sleep(espera)
            try:
                d = mb_get(f"artist?fmt=json&limit=100&offset={off}&query=" + urllib.parse.quote("country:PT"))
                break
            except Exception as e:
                diz(f"  falhou em {off} ({e})")
        if d is None:
            break
        total = d.get("count", 0)
        for a in d.get("artists", []):
            if a.get("type") in ("Person", "Group", "Orchestra", "Choir", None):
                out[a["id"]] = {"n": a["name"], "mb": a["id"], **({"fim": 1} if (a.get("life-span") or {}).get("ended") else {})}
        off += 100
    diz(f"  MusicBrainz: {len(out)} de {total} artistas com país Portugal")
    return out


# ------------------------------------------------------------------- Discogs
def discografia(rs):
    """[[ano, título, editora ou formato, id], …] dos discos em que o artista é o principal, sem títulos repetidos."""
    out, vistos = [], set()
    for r in rs.get("releases", []):
        if r.get("role") != "Main" or not r.get("title"):
            continue
        k = norm(r["title"])
        if k in vistos:
            continue
        vistos.add(k)
        out.append([r.get("year") or 0, r["title"], (r.get("label") or r.get("format") or "")[:60], r.get("id"), r.get("type", "")[:1]])
    return out[:120]


def gravar_discos(det):
    """Discografias do Discogs em 32 ficheiros (data/discos/NN.json, NN = id do Discogs % 32): o site só lê o que precisa."""
    os.makedirs(os.path.join(DADOS, "discos"), exist_ok=True)
    partes = {}
    for x in det.values():
        if x.get("id") and (x.get("d") or x.get("m") or x.get("gr")):
            partes.setdefault(x["id"] % 32, {})[str(x["id"])] = {"d": x.get("d", []), "m": x.get("m", []), "gr": x.get("gr", [])}
    for n in range(32):
        gravar(f"discos/{n:02d}.json", partes.get(n, {}))


def discogs(prioridade, limite=90 * 60):
    """Discos com país Portugal (pesquisa oficial do Discogs, com chave). Por artista guarda os géneros e estilos dos discos
    e, para os mais importantes, a ficha do Discogs: membros, grupos de que faz parte e ligações."""
    tok = os.environ.get("DISCOGS_TOKEN")
    if not tok:
        diz("Discogs: sem DISCOGS_TOKEN, fica de fora (ver README)")
        return None
    diz("Discogs: lançamentos com país Portugal…")
    cab = {"Authorization": f"Discogs token={tok}"}
    dg = CACHE.setdefault("discogs", {})
    dg.setdefault("anos", []); dg.setdefault("det", {})
    if any(not isinstance(v, dict) for v in dg.get("nomes", {}).values()):
        dg["nomes"], dg["anos"] = {}, []  # formato antigo
    nomes = dg.setdefault("nomes", {})  # nome normalizado -> {n, c (discos), g {género: n}, e {estilo: n}, r (um disco)}
    ano_atual = int(time.strftime("%Y"))
    # a pesquisa só deixa ver as primeiras 100 páginas de cada lista: divide-se por ano; os anos já lidos ficam guardados
    anos = [a for a in range(ano_atual, 1899, -1) if a not in dg["anos"]]
    t0 = time.time()
    pedir = lambda url: json.loads(obter(url, cab=cab, tentativas=3))
    for ano in anos:
        completo, vistos = True, {}
        for pag in range(1, 101):
            if time.time() - t0 > limite * 0.5:
                completo = False
                break
            try:
                d = pedir("https://api.discogs.com/database/search?" + urllib.parse.urlencode(
                    {"country": "Portugal", "type": "release", "year": ano, "per_page": 100, "page": pag}))
            except Exception as e:
                diz(f"  {ano} p{pag}: {e}")
                completo = pag > 1
                break
            for r in d.get("results", []):
                art = (r.get("title") or "").split(" - ")[0]
                art = re.sub(r"\s*\(\d+\)$", "", art).strip("* ")
                if not art or norm(art) in ("various", "unknown artist", "no artist", "various artists"):
                    continue
                x = vistos.setdefault(norm(art), {"n": art, "c": 0, "g": {}, "e": {}, "r": r.get("id")})
                x["c"] += 1
                for g in r.get("genre") or []:
                    x["g"][g] = x["g"].get(g, 0) + 1
                for e in r.get("style") or []:
                    x["e"][e] = x["e"].get(e, 0) + 1
            time.sleep(1.05)  # 60 pedidos por minuto
            if pag >= (d.get("pagination") or {}).get("pages", 0):
                break
        if not completo:
            break
        for k, x in vistos.items():  # só se soma um ano depois de lido por inteiro
            y = nomes.setdefault(k, {"n": x["n"], "c": 0, "g": {}, "e": {}, "r": x["r"]})
            y["c"] += x["c"]
            for c in ("g", "e"):
                for k2, v in x[c].items():
                    y[c][k2] = y[c].get(k2, 0) + v
        if ano < ano_atual:
            dg["anos"].append(ano)  # o ano corrente lê-se sempre de novo
        diz(f"  {ano}: {len(nomes)} artistas no total")
    gravar("_cache_descobrir.json", CACHE)
    # fichas do Discogs (membros, grupos, ligações): primeiro os músicos que já estão no Musitu, os que têm mais discos
    fila = sorted((k for k in nomes if k not in dg["det"] or (dg["det"][k].get("id") and "d" not in dg["det"][k])), key=lambda k: (k not in prioridade, -nomes[k]["c"]))
    feitos = 0
    for k in fila:
        if time.time() - t0 > limite:
            break
        x = nomes[k]
        try:
            rel = pedir(f"https://api.discogs.com/releases/{x['r']}")
            time.sleep(1.05)
            aid = next((a["id"] for a in rel.get("artists", []) if norm(re.sub(r"\s*\(\d+\)$", "", a.get("name", ""))) == k), None)
            if not aid:
                dg["det"][k] = {}
                continue
            a = pedir(f"https://api.discogs.com/artists/{aid}")
            time.sleep(1.05)
            # discografia (dados CC0 do Discogs): só os discos em que é o artista principal
            rs = pedir(f"https://api.discogs.com/artists/{aid}/releases?sort=year&sort_order=asc&per_page=100")
            time.sleep(1.05)
        except Exception as e:
            if "429" in str(e):
                time.sleep(60)
            continue
        limpa = lambda n: re.sub(r"\s*\(\d+\)$", "", n or "")
        dg["det"][k] = {"id": aid,
                        "m": [limpa(m["name"]) for m in a.get("members", [])][:30],
                        "gr": [limpa(m["name"]) for m in a.get("groups", [])][:30],
                        "u": [u for u in a.get("urls", []) if u][:10],
                        "d": discografia(rs)}
        feitos += 1
    diz(f"  Discogs: {len(nomes)} artistas com discos editados em Portugal; fichas lidas agora {feitos}, no total {len(dg['det'])}")
    gravar("_cache_descobrir.json", CACHE)
    gravar_discos(dg["det"])
    out = {}
    for k, x in nomes.items():
        top = lambda d, n: [g for g, _ in sorted(d.items(), key=lambda i: -i[1])][:n]
        f = {"n": x["n"], "gen": top(x["g"], 3), "est": top(x["e"], 6)}
        det = dg["det"].get(k) or {}
        if det.get("id"):
            f["dg"] = det["id"]
            if det.get("m"): f["membros"] = det["m"]
            if det.get("gr"): f["grupos"] = det["gr"]
            for u in det.get("u", []):
                m = re.search(r"https?://([a-z0-9-]+)\.bandcamp\.com", u)
                if m: f.setdefault("bc", m.group(1))
                m = re.search(r"open\.spotify\.com/artist/([A-Za-z0-9]+)", u)
                if m: f.setdefault("sp", m.group(1))
                m = re.search(r"instagram\.com/([^/?#]+)", u)
                if m: f.setdefault("ig", m.group(1))
        out[k] = f
    return out


# ------------------------------------------------------------------- Spotify
GENEROS_SP = ["fado", "portuguese rock", "portuguese indie", "portuguese pop", "portuguese hip hop", "pimba", "musica popular portuguesa",
              "portuguese jazz", "portuguese folk", "kizomba portuguese", "portuguese metal", "portuguese punk", "portuguese electronic",
              "portuguese singer-songwriter", "cante alentejano", "portuguese classical"]


def spotify():
    cid, seg = os.environ.get("SPOTIFY_ID"), os.environ.get("SPOTIFY_SECRET")
    if not (cid and seg):
        diz("Spotify: sem SPOTIFY_ID/SPOTIFY_SECRET, fica de fora (ver README)")
        return None
    diz("Spotify: artistas dos géneros portugueses…")
    try:
        tok = json.loads(obter("https://accounts.spotify.com/api/token", b"grant_type=client_credentials",
                               cab={"Authorization": "Basic " + base64.b64encode(f"{cid}:{seg}".encode()).decode(),
                                    "Content-Type": "application/x-www-form-urlencoded"}))["access_token"]
    except Exception as e:
        diz(f"  sem acesso ({e})")
        return None
    out = {}
    for g in GENEROS_SP:
        for off in range(0, 1000, 10):  # em modo de desenvolvimento a pesquisa devolve 10 de cada vez
            try:
                d = json.loads(obter("https://api.spotify.com/v1/search?" + urllib.parse.urlencode(
                    {"q": f'genre:"{g}"', "type": "artist", "limit": 10, "offset": off, "market": "PT"}), cab={"Authorization": "Bearer " + tok}))
            except Exception:
                break
            itens = d.get("artists", {}).get("items", [])
            for a in itens:
                out.setdefault(a["id"], {"n": a["name"], "sp": a["id"]})
            if len(itens) < 10:
                break
            time.sleep(0.3)
        diz(f"  {g}: {len(out)} artistas até agora")
    return out


# ------------------------------------------------- fontes mistas: rádio, tops e cartazes
def antena3():
    diz("Antena 3: playlists…")
    nomes = set()
    try:
        h = obter("https://antena3.rtp.pt/playlists")
    except Exception as e:
        diz(f"  falhou ({e})")
        return nomes
    pls = sorted(set(re.findall(r'href="(https://antena3\.rtp\.pt/playlist/[a-z0-9-]+/?)"', h)))
    for u in pls:
        try:
            p = obter(u)
        except Exception:
            continue
        for sp in set(re.findall(r"open\.spotify\.com/embed/playlist/([A-Za-z0-9]+)", p)):
            try:
                e = obter(f"https://open.spotify.com/embed/playlist/{sp}")
            except Exception:
                continue
            m = re.search(r'<script id="__NEXT_DATA__"[^>]*>(.*?)</script>', e, re.S)
            if not m:
                continue
            for faixa in re.findall(r'"subtitle":"([^"]+)"', m.group(1)):
                for n in re.split(r",\s*|\s+feat\.?\s+|\s+&\s+", json.loads(f'"{faixa}"')):
                    if n.strip():
                        nomes.add(n.strip())
        time.sleep(1)
    diz(f"  Antena 3: {len(pls)} playlists, {len(nomes)} nomes")
    return nomes


def afp():
    diz("AFP/Audiogest: tops oficiais…")
    nomes = set()
    base = "https://www.audiogest.pt/"
    try:
        h = obter(base + "tabelas-oficiais-de-vendas-?lang=pt")
    except Exception as e:
        diz(f"  falhou ({e})")
        return nomes
    ano = time.strftime("%Y")
    paginas = sorted({p for p in re.findall(r'href="(/[^"]*tops?-[^"]*)"', h) if ano in p})
    pdfs = []
    for p in paginas:
        try:
            pdfs += re.findall(r'href="(/uploads/files/file_\d{4}-\d\d-\d\d[^"]*\.pdf)"', obter(urllib.parse.urljoin(base, p)))
        except Exception:
            pass
        time.sleep(1)
    pdfs = sorted(set(pdfs))[-10:]  # as tabelas mais recentes chegam (o nome do ficheiro tem a data)
    for p in pdfs:
        try:
            b = obter(urllib.parse.urljoin(base, p.replace(" ", "%20")), bruto=True)
            with open("/tmp/afp.pdf", "wb") as f:
                f.write(b)
            txt = subprocess.run(["pdftotext", "-layout", "/tmp/afp.pdf", "-"], capture_output=True, text=True).stdout
        except Exception:
            continue
        for linha in txt.splitlines():
            # linhas da tabela: posição … ARTISTA  TÍTULO  EDITORA (colunas separadas por 2+ espaços)
            cols = [c.strip() for c in re.split(r"\s{2,}", linha.strip()) if c.strip()]
            cols = [c for c in cols if not re.fullmatch(r"[\d=+\-.,%*NE()]+|RE|NEW|NOVO|NOVA|ENT", c)]
            if len(cols) >= 2 and 1 < len(cols[0]) < 60:
                for n in re.split(r",\s*|\s+feat\.?\s+|\s+ft\.?\s+|\s+x\s+|\s+&\s+|\s+/\s+", cols[0]):
                    if n.strip():
                        nomes.add(n.strip().title() if n.isupper() else n.strip())
    diz(f"  AFP: {len(pdfs)} tabelas, {len(nomes)} nomes")
    return nomes


FESTIVAIS = {
    "Bons Sons": "https://www.bonssons.pt/cartaz/",
    "Festa do Avante!": "https://www.festadoavante.pcp.pt/2026/programa",
    "Festival F": "https://festivalf.pt/pt/menu/1017/cartaz.aspx",
    "Vodafone Paredes de Coura": "https://www.vodafoneparedesdecoura.com/",
    "Super Bock Super Rock": "https://superbocksuperrock.pt/",
    "Super Bock em Stock": "https://superbockemstock.pt/",
    "MIL Lisboa": "https://www.millisboa.com/artistas",
    "NOS Alive": "https://nosalive.com/cartaz/",
    "Primavera Sound Porto": "https://www.primaverasound.com/pt/porto/lineup",
    "MEO Sudoeste": "https://meosudoeste.pt/",
    "Festival Med": "https://festivalmed.pt/",
    "Rock in Rio Lisboa": "https://rockinriolisboa.pt/pt/line-up",
}


def festivais():
    diz("Cartazes dos festivais (navegador)…")
    nomes = set()
    try:
        from playwright.sync_api import sync_playwright
    except Exception:
        diz("  sem Playwright: fica de fora")
        return nomes
    with sync_playwright() as p:
        b = p.chromium.launch()
        pg = b.new_page(user_agent="Mozilla/5.0 (X11; Linux x86_64) Chrome/130 Safari/537.36 Musitu/1.0 (https://musitu.pt)")
        for fest, u in FESTIVAIS.items():
            try:
                pg.goto(u, timeout=60000, wait_until="domcontentloaded")
                pg.wait_for_timeout(6000)
                txt = pg.inner_text("body")
                ligs = pg.eval_on_selector_all("a", "els => els.map(e => [e.href, e.innerText])")
            except Exception as e:
                diz(f"  {fest}: falhou ({str(e)[:80]})")
                continue
            antes = len(nomes)
            # 1.º as ligações para páginas de artista; se não houver, as linhas curtas do texto
            cand = [t for h, t in ligs if re.search(r"/(artist|artista|artistas|bandas?)/[^/?#]+", h or "", re.I)]
            if len(cand) < 3:
                cand = txt.splitlines()
            for linha in cand:
                l = (linha or "").strip(" -–·|•\t")
                # um nome de artista: linha curta, sem pontuação de frase nem horas/datas
                if 2 <= len(l) <= 40 and len(l.split()) <= 5 and not re.search(r"[.!?:]$|\d{1,2}[:hH]\d\d|\d\d\.\d\d|^(palco|audit[óo]rio|campismo|anima[çc][ãa]o|tbd)\b|\b(bilhetes?|cookies?|programa|cartaz|palco|horário|informa[çc]|contactos?|newsletter|comprar|ver mais|ver todos|saber mais|festival|edi[çc][õo]es|imprensa)\b", l, re.I):
                    for n in re.split(r"\s+(?:feat\.?|ft\.?|com|&|x|\+|b2b)\s+|\s+\((?:dj set|live|ao vivo)\)", l, flags=re.I):
                        n = n.strip()
                        if len(n) >= 2:
                            nomes.add(n.title() if n.isupper() and len(n) > 3 else n)
            diz(f"  {fest}: {len(nomes) - antes} candidatos")
        b.close()
    return nomes


# ------------------------------------------------------------------ principal
def main():
    so = set(sys.argv[sys.argv.index("--so") + 1].split(",")) if "--so" in sys.argv else None
    corre = lambda f: so is None or f in so
    mun = {norm(k): k for k in ler_json("_municipios.json", {})}
    antigos = ler_json("artistas.json", {"artistas": {}})["artistas"]
    anterior = ler_json("_descobertos.json", {"artistas": {}, "fontes": {}})
    # índice do que já existe: nome, QID, MusicBrainz, Bandcamp
    ja = {"n": {}, "q": {}, "mb": {}, "bc": {}}
    for s, v in antigos.items():
        ja["n"].setdefault(slug(v["n"]), s)
        for k in ("q", "mb", "bc"):
            if v.get(k):
                ja[k][v[k]] = s
    for m, n in ler_json("_cache_mb.json", {}).get("nomes", {}).items():
        ja["mb"].setdefault(m, slug(n))
        ja["n"].setdefault(slug(n), slug(n))

    seguros = {}  # nome normalizado -> ficha, de fontes só com portugueses
    fontes = dict(anterior.get("fontes", {}))

    def junta(fonte, fichas):
        if not fichas:
            diz(f"  → {fonte}: sem resultados esta semana (fica o que se tinha)")
            return
        n_novos = 0
        for f in fichas:
            if not f.get("n") or len(f["n"]) > 80:
                continue
            k = slug(f["n"])
            if not k:
                continue
            ex = seguros.get(k)
            if ex:
                for c, v in f.items():
                    ex.setdefault(c, v)
                if fonte not in ex["f"]:
                    ex["f"].append(fonte)
                continue
            novo = not (k in ja["n"] or ja["q"].get(f.get("q")) or ja["mb"].get(f.get("mb")) or ja["bc"].get(f.get("bc")))
            n_novos += novo
            seguros[k] = dict(f, f=[fonte])
        fontes[fonte] = {"vistos": len(fichas), "novos": n_novos, "dia": time.strftime("%Y-%m-%d")}
        diz(f"  → {fonte}: {len(fichas)} vistos, {n_novos} novos no Musitu")
        # grava já, para não se perder nada se a corrida for interrompida
        gravar("_cache_descobrir.json", CACHE)
        gravar("_descobertos.json", {"gerado": time.strftime("%Y-%m-%d"), "fontes": fontes, "artistas": seguros})

    # mantém o que se descobriu antes, se uma fonte falhar esta semana
    for k, v in anterior.get("artistas", {}).items():
        seguros[k] = v

    if corre("wikipedia"):
        junta("wikipedia", list(wikipedia().values()))
    if corre("musicbrainz"):
        junta("musicbrainz", list(musicbrainz_pais().values()))
    # fontes mistas: só entra quem já é conhecido como português
    mistos = {}
    if corre("antena3"):
        mistos["antena3"] = antena3()
    if corre("afp"):
        mistos["afp"] = afp()
    if corre("festivais") and "--sem-navegador" not in sys.argv:
        mistos["festivais"] = festivais()
    for fonte, nomes in mistos.items():
        lista = []
        for n in sorted(nomes):
            k = slug(n)
            if not k or len(k) < 2:
                continue
            if k in ja["n"] or k in seguros:
                lista.append({"n": n})  # já conhecido: conta, mas não muda nada
                continue
            if time.time() - INICIO > 5 * 3600:
                break
            if origem(n) == "pt":
                lista.append({"n": n})
        junta(fonte, lista)
        gravar("_cache_descobrir.json", CACHE)

    if corre("discogs"):
        d = discogs(set(ja["n"]), limite=min(150 * 60, max(0, 4 * 3600 - (time.time() - INICIO))))
        if d is not None:
            # a maior parte dos discos com país Portugal são de cá; os estrangeiros editados cá (ex.: edições portuguesas
            # de discos de fora) ficam de fora quando a MusicBrainz ou a Wikidata dizem outro país
            lista = []
            for v in d.values():
                if slug(v["n"]) in ja["n"]:
                    lista.append(v)
                elif norm(v["n"]) in PAIS or time.time() - INICIO < 3.2 * 3600:
                    if origem(v["n"]) != "fora":
                        lista.append(v)
            junta("discogs", lista)
    if corre("bandcamp"):
        bandas, editoras = bandcamp(mun)
        bandas2 = bandcamp_editoras(editoras, mun)
        # quem vive cá mas é de fora (ex.: Panda Bear): a MusicBrainz ou a Wikidata dizem outro país
        lista = []
        for b, f in {**bandas2, **bandas}.items():
            k = slug(f["n"])
            if k in ja["n"] or ja["bc"].get(b):
                lista.append(f)
                continue
            if time.time() - INICIO < 4.3 * 3600:
                o = origem(f["n"])
                if o == "fora" or (f.get("sem_loc") and o != "pt"):
                    continue
            f.pop("sem_loc", None)
            lista.append(f)
        junta("bandcamp", lista)
    if corre("spotify"):
        d = spotify()
        if d is not None:
            junta("spotify", [v for v in d.values() if slug(v["n"]) in ja["n"] or origem(v["n"]) != "fora"])

    gravar("_cache_descobrir.json", CACHE)
    gravar("_descobertos.json", {"gerado": time.strftime("%Y-%m-%d"), "fontes": fontes, "artistas": seguros})
    novos = sum(1 for k, v in seguros.items() if not (k in ja["n"] or ja["q"].get(v.get("q")) or ja["mb"].get(v.get("mb")) or ja["bc"].get(v.get("bc"))))
    diz(f"Pronto: {len(seguros)} músicos portugueses nas fontes, {novos} ainda não estavam no Musitu.")


if __name__ == "__main__":
    main()
