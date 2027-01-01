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
UA = "Musitu/1.0 (https://musitu.pt; recolha diaria) python-urllib"
CATS_MUSICA = {"musica", "classica", "coros", "jazz", "rock", "hiphop", "fado-mundo", "noite", "experimental", "opera"}


SUBCATS = {"classica", "coros", "jazz", "rock", "hiphop", "fado-mundo", "noite", "experimental", "opera"}
OUTRAS = {"cinema", "literatura", "exposicoes", "oficinas", "conversas", "ciencia", "academia", "visitas-guiadas", "masterclasses",
          "ilustracao", "pensamento", "patrimonio", "teatro", "circo", "marionetas", "humor", "magia", "roteiros", "natureza", "jogos", "moda", "feiras-culturais"}
NAO_MUSICA = re.compile(r"\b(conferencia|palestra|coloquio|seminario|exposicao|workshop|oficina|apresentacao do livro|lancamento do livro|visita guiada|regime juridico|tertulia literaria|feira|mercado|cinema|filme|teatro infantil|hora do conto|formacao|curso de|aulas?|escola de|leitura|banda desenhada|bienal|vestuario|o musical|teatro musical|teatro musicado|revista|circo|visita|stand ?up|humor|comedia|magia|ilusionismo|ilusionista|danca contemporanea|talk|assembleia|peddy.?paper|museologia|paleontologia|matchmaker|musical infantil|um musical pop)\b")
HUMOR = re.compile(r"\b(night live|stand ?up|comedy|comedia|humor|humorista|ilusionismo|ilusionista|magia|magico|impossivel ao vivo)\b")  # humor e magia
NAO_INICIO = re.compile(r"^\W*(visitas?|oficinas?|workshop|exposicao|festival (de )?circo|circo|cinema|filme|feira|mercado|mercadinho)\b")  # o título começa por outra coisa
MUSICA = re.compile(r"\b(concertos?|recital|orquestra|banda|coro|coral|fado|fadistas?|jazz|dj|tributo|quarteto|quinteto|trio|ensemble|filarmonica|tuna|cante|cantares|musica|musicas|em concerto|gospel|piano|guitarra)\b")


def limpar_titulo(t):
    """Tira do título as datas e etiquetas que algumas agendas lá põem («04.12.2026 [Concerto]», «Temporada 26/27 sex 26 fev. 21:00»)."""
    t = re.sub(r"^\s*(temporada|ensaio geral)\s+\d\d/\d\d\s+(entrada livre\s+)?\w{3}\.?\s+\d{1,2}\s+\w{3}\.?\s+\d{1,2}:\d\d\s+", "", t or "", flags=re.I)
    t = re.sub(r"^\s*(\d{1,2}[./-]\d{1,2}[./-]\d{2,4}|20[23]\d|'\d\d)\s+", "", t)
    t = re.sub(r"^\s*\[(concerto|música|musica|espetáculo)\]\s*", "", t, flags=re.I)
    t = re.sub(r"^\s*((extra ?programação|extraprogramação|música|musica|concertos?|cultura|agenda)\s*[|:]\s*)+", "", t, flags=re.I)
    t = re.sub(r"\s*[|·–-]?\s*\d{1,2}[ -](jan|fev|mar|abr|mai|jun|jul|ago|set|out|nov|dez)[a-z]*\.?([ -]\d{4})?\s*$", "", t, flags=re.I)
    t = re.sub(r"^\s*(continuar a ler|info\s*[—–-])\s*", "", t, flags=re.I)  # «Continuar a ler …», «info — …»
    # datas no princípio: «01 - 17 dez 13º Festival…», «06-07 MAR 2027 Salvador Sobral…», «25 Abr - 25 Abr Banda…», «12 - DEZ | Voar…», «12 - Christmas Jazz»
    M = r"(jan|fev|mar|abr|mai|jun|jul|ago|set|out|nov|dez)[a-zç]*\.?"
    t = re.sub(rf"^\s*\d{{1,2}}\s*[-–]\s*\d{{1,2}}\s+{M}(\s+\d{{4}})?\s+", "", t, flags=re.I)
    t = re.sub(rf"^\s*\d{{1,2}}\s+{M}\s*[-–]\s*\d{{1,2}}\s+{M}\s+", "", t, flags=re.I)
    t = re.sub(rf"^\s*\d{{1,2}}\s*[-–]\s*({M}\s*[|/:–-]\s*)?(?=[^\W\d_])", "", t, flags=re.I)
    t = re.sub(rf"^\s*\d{{1,2}}\s+{M}\s*[|/:–-]\s*", "", t, flags=re.I)  # «12 DEZ/ Concerto…»
    t = re.sub(r"\s+\d{1,2}-\d{1,2}-\d{4}\s*$", "", t)
    # etiquetas: «Música ANTÓNIO CARVALHO», «Circular Informativa …: Concerto…»
    t = re.sub(r"^\s*circular informativa[^:]*:\s*", "", t, flags=re.I)
    t = re.sub(r"^\s*M[uú]sica\s+(?=[A-ZÀ-Ý]{2,}\b)", "", t)
    t = re.sub(r"\s+\d{1,2}-[A-Za-z]{3}-\d{4}\s+\d{1,2}:\d\dh?(\s*-\s*\d{1,2}:\d\dh?)?\s*$", "", t)  # «… 15-DEZ-2026 18:30h - 19:30h»
    return t.strip(" |·–-") or (t or "").strip()


GENERICOS = set("musica musicas concerto concertos infantil ambiente agenda programacao cultura espetaculo espetaculos evento eventos "
                "dez jan fev mar abr mai jun jul ago set out nov".split())
MESES = set("janeiro fevereiro marco abril maio junho julho agosto setembro outubro novembro dezembro de em".split())


def titulo_mau(t):
    """Títulos que não são concertos: a lista à mão data/nao_concertos.json (palestras, festas temáticas, musicais
    infantis, humoristas que as fontes marcam como «música»…) e títulos vazios de sentido («Música», «2026», «Infantil»)."""
    n = norm(t)
    if any(x in n for x in _lista_nao()):
        return True
    palavras = [w for w in re.split(r"[^a-z0-9]+", n) if len(w) >= 2 and not w.isdigit()]
    if not palavras or all(w in GENERICOS for w in palavras):
        return True
    # cabeçalhos da agenda: «Janeiro 2027», «Programação de janeiro e fevereiro», «Club»; mas «Janeiro» sozinho é um músico
    if n.strip() in ("live", "club"):
        return True
    return all(w in GENERICOS or w in MESES for w in palavras) and bool(re.search(r"\b(20\d\d|programacao|agenda)\b", n)) and not re.search(r"\b(concertos?|musicas?)\b", n)


_NAO = []


def _lista_nao():
    if not _NAO:
        _NAO.extend(norm(x) for x in ler_json("nao_concertos.json", []) or ["\x00"])
    return _NAO


def norm(t):
    import unicodedata
    return unicodedata.normalize("NFKD", t or "").encode("ascii", "ignore").decode().lower()


_DIS = {}


def distrito(s):
    """Distrito de uma sala pelo concelho (data/distritos.json), ou pelo centro de concelho mais perto. Antes copiava-se o
    da sala do Lagenda mais próxima, e Leiria inteira aparecia no distrito de Santarém."""
    if not _DIS:
        _DIS["c"] = {norm(c): d for d, cs in ler_json("distritos.json", {}).items() if d != "Açores" for c in cs}
        _DIS["l"] = [(la, lo, _DIS["c"].get(norm(n), "")) for n, la, lo in ler_json("concelhos.json", [])]
    la, lo = s.get("lat"), s.get("lon")
    if lo and lo < -15:
        return "Açores" if lo < -20 else "Madeira"
    d = _DIS["c"].get(norm(s.get("c")))
    if not d and la and lo:
        d = min(_DIS["l"], key=lambda x: (x[0] - la) ** 2 + ((x[1] - lo) * 0.77) ** 2)[2]
    return d or s.get("dist", "")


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
        if NAO_INICIO.search(norm(e["n"])) or ("humor" in e["c"] or "magia" in e["c"] or HUMOR.search(txt)) and not MUSICA.search(norm(e["n"])):
            continue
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
        titulo = limpar_titulo(e["n"])
        if titulo_mau(titulo):
            if not e["s"].strip() or titulo_mau(e["s"]) or any(x in norm(e["n"]) for x in _lista_nao()):
                continue
            titulo = e["s"].strip()  # «Música» com o nome do músico no subtítulo
        conc.append({
            "n": titulo, "s": e["s"] if titulo != e["s"].strip() else "", "c": [c for c in e["c"] if c in CATS_MUSICA and c != "musica"],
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
    # pessoas com outra nacionalidade além da portuguesa (ex.: brasileiros com cidadania portuguesa) só entram se nasceram cá
    so_pt = "FILTER(NOT EXISTS{?a wdt:P27 ?np FILTER(?np NOT IN (wd:Q45, wd:Q45670))} || EXISTS{?a wdt:P19/wdt:P17 wd:Q45})"
    for nome, sel in (("pessoas", f"VALUES ?o {{{occ}}} ?a wdt:P106 ?o; wdt:P27 wd:Q45 . {so_pt} BIND(EXISTS{{?a wdt:P570 []}} AS ?fim)"),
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
    # também quem nasceu em Portugal ou bandas formadas cá, mesmo sem a nacionalidade registada na Wikidata
    for nome, sel in (("nascidos em Portugal", f"VALUES ?o {{{occ}}} ?a wdt:P106 ?o; wdt:P19/wdt:P17 wd:Q45 . BIND(EXISTS{{?a wdt:P570 []}} AS ?fim)"),
                      ("bandas formadas em Portugal", f"VALUES ?t {{{tipos}}} ?a wdt:P31 ?t; wdt:P740/wdt:P17 wd:Q45 . BIND(EXISTS{{?a wdt:P576 []}} AS ?fim)")):
        q = f"SELECT DISTINCT ?a ?l ?fim WHERE {{ {sel} ?a rdfs:label ?l FILTER(LANG(?l)='pt') }}"
        try:
            antes = len(res)
            for b in sparql(q):
                res.setdefault(b["a"]["value"].rsplit("/", 1)[1], (b["l"]["value"], b.get("fim", {}).get("value") == "true"))
            diz(f"  {nome}: mais {len(res) - antes} ({len(res)} no total)")
        except Exception as e:
            diz(f"  {nome}: Wikidata falhou ({e}); fica para a próxima recolha")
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
            # onde nasceu ou onde a banda começou (begin-area) e a área do artista: servem para a terra
            areas = [[x["id"], x.get("name", "")] for x in (a.get("begin-area") or a.get("begin_area"), a.get("area")) if isinstance(x, dict) and x.get("id")]
            res[a["id"]] = (a["name"], l, areas)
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
        cache = {"nomes": {m: v[0] for m, v in lista.items()}, "lig": {m: v[1] for m, v in lista.items()},
                 "areas": {m: v[2] for m, v in lista.items() if v[2]}, "mun": cache.get("mun", {})}
    return cache


EN_PT = {"lisbon": "lisboa", "oporto": "porto", "setubal": "setubal", "evora": "evora"}


def terra_mb(areas, mbc, mun, inicio, limite_s=15 * 60):
    """Concelho de uma lista de áreas da MusicBrainz. Se a área for uma freguesia ou cidade, sobe na hierarquia
    («part of») até encontrar um concelho. Guarda o resultado de cada área em mbc["mun"]."""
    nomes = {norm(k): k for k in mun}
    memo = mbc.setdefault("mun", {})
    for aid, nome in areas:
        n = EN_PT.get(norm(nome), norm(nome))
        if n in nomes:
            return nomes[n]
        if aid not in memo:
            if time.time() - inicio > limite_s:
                continue  # sem tempo hoje: fica para a próxima recolha
            memo[aid] = ""
            atual, vistos = aid, set()
            for _ in range(4):
                if atual in vistos:
                    break
                vistos.add(atual)
                try:
                    d = mb_get(f"area/{atual}?inc=area-rels&fmt=json")
                except Exception:
                    memo.pop(aid, None)
                    break
                n2 = EN_PT.get(norm(d.get("name", "")), norm(d.get("name", "")))
                if n2 in nomes:
                    memo[aid] = nomes[n2]
                    break
                if d.get("type") in ("Country", "District", "Subdivision"):
                    break
                pai = next((r["area"]["id"] for r in d.get("relations", []) if r.get("type") == "part of" and r.get("direction") == "backward" and r.get("area")), None)
                if not pai:
                    break
                atual = pai
        if memo.get(aid):
            return memo[aid]
    return ""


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


# nomes próprios portugueses comuns: ajudam a decidir quando nem a Wikidata nem a MusicBrainz sabem a origem
NOMES_PT = set("""afonso alexandre ana andre antonio armando artur beatriz bernardo bruno carla carlos carolina catarina claudia
cristina daniel david diana diogo duarte eduardo emanuel fernando filipa filipe francisca francisco gabriel goncalo guilherme
helena henrique hugo ines isabel joana joao joaquim jorge jose leonor luis luisa lucia madalena manuel manuela margarida maria
mariana marta matilde miguel nuno patricia paula paulo pedro raquel ricardo rita rodrigo rui salvador sandra sara silvana sofia
susana teresa tiago tomas vasco vitor""".split())
PT_PALAVRAS = re.compile(r"\b(quarteto|quinteto|sexteto|orquestra|banda|grupo|coro|tuna|fado|cantares|de|do|da|dos|das|e o|e a)\b")


def parece_portugues(nome):
    """Pistas no próprio nome: acentos portugueses, um nome próprio português ou palavras portuguesas."""
    b = (nome or "").lower()
    if re.search(r"[ãõçâêô]", b) or (re.search(r"[áéíóú]", b) and not re.search(r"ñ|ez\b", b)):  # «López» é espanhol
        return True
    n = norm(nome)
    if n.split(" ")[0] in NOMES_PT or PT_PALAVRAS.search(n) or LOCAL.search(n):
        return True
    return any(re.search(rf"\b{re.escape(t)}\b", n) for t in terras_pt())  # «Coimbra Gospel Choir», «Cistermúsica»…


_TERRAS = []


def terras_pt():
    if not _TERRAS:
        _TERRAS.extend(t for t in (norm(k) for k in ler_json("_municipios.json", {})) if len(t) >= 5)
    return _TERRAS


def pais_mb(nome):
    """País do artista na MusicBrainz, pelo nome exato (PT, outro código, ou '' se não se encontra)."""
    try:
        d = mb_get("artist?query=" + urllib.parse.quote(f'artist:"{nome}"') + "&fmt=json&limit=5")
    except Exception:
        return None
    for a in d.get("artists", []):
        if a.get("score", 0) >= 95 and norm(a.get("name", "")) == norm(nome):
            area = a.get("area") or {}
            pais = a.get("country") or ((area.get("iso-3166-1-codes") or [""])[0])
            if pais:
                return pais
    return ""


# ocupações que não são de músico: humorista, humorista de stand-up, mágico, ilusionista, ator, atriz, apresentador
# (escritores, investigadores e outros não entram aqui: a Wikidata liga muitos nomes do Lagenda à pessoa errada
#  e tirava concertos verdadeiros, ex. Bruno Monteiro, violinista. Esses casos vão para data/nao_musicos.json.)
NAO_OCUP = "wd:Q245068 wd:Q18545066 wd:Q148401 wd:Q1150268 wd:Q33999 wd:Q10800557 wd:Q947873 wd:Q2405480"
MUS_OCUP = "wd:Q639669 wd:Q177220 wd:Q488205 wd:Q36834 wd:Q855091 wd:Q486748 wd:Q2252262 wd:Q130857 wd:Q386854 wd:Q584301 wd:Q158852 wd:Q183945 wd:Q753110 wd:Q1259917 wd:Q806349"


def nao_musicos(conc, artistas, cache, sem_wd):
    """Humoristas, mágicos e atores que o Lagenda marca como «música»: saem dos músicos e dos concertos.
    Conta a ocupação na Wikidata (tem uma ocupação destas e nenhuma de músico) e a lista à mão data/nao_musicos.json."""
    mao = set(ler_json("nao_musicos.json", []))
    qs = sorted({cache[s]["q"] for c in conc for s in c["a"] if cache.get(s, {}).get("q") and "nm" not in cache[s]})
    for i in range(0, 0 if sem_wd else len(qs), 150):
        lote = " ".join("wd:" + q for q in qs[i:i + 150])
        q = (f"SELECT ?a ?nao ?mus WHERE {{ VALUES ?a {{{lote}}} BIND(EXISTS{{VALUES ?o {{{NAO_OCUP}}} ?a wdt:P106 ?o}} AS ?nao) "
             f"BIND(EXISTS{{VALUES ?o {{{MUS_OCUP}}} ?a wdt:P106 ?o}} || EXISTS{{?a wdt:P31 wd:Q215380}} AS ?mus) }}")
        try:
            r = {b["a"]["value"].rsplit("/", 1)[1]: b["nao"]["value"] == "true" and b["mus"]["value"] != "true" for b in sparql(q)}
            for s_, v in cache.items():
                if isinstance(v, dict) and v.get("q") in r:
                    v["nm"] = int(r[v["q"]])
        except Exception as e:
            diz(f"  Wikidata (ocupações) falhou neste lote ({e})")
        time.sleep(2)
    nao = mao | {s_ for s_, v in cache.items() if isinstance(v, dict) and v.get("nm")}
    antes = len(conc)
    conc[:] = [c for c in conc if not (c["a"] and all(a in nao for a in c["a"]))]
    # slugs e ocupações valem para os do Lagenda; QID ou MusicBrainz na lista valem para todos (reis, escritores…
    # que só vêm da Wikidata/MusicBrainz). Um slug não chega: «manuel-cardoso» humorista ≠ Manuel Cardoso, o compositor.
    fora = sorted(s_ for s_, v in artistas.items() if v.get("q") in mao or v.get("mb") in mao
                  or (s_ in nao and not v.get("so_wd")))
    for s_ in fora:
        del artistas[s_]
    diz(f"  Humor, magia e teatro: {antes - len(conc)} eventos e {len(fora)} fichas tiradas ({', '.join(fora)})")


# Figuras que a Wikidata/MusicBrainz trazem como «compositor» ou «letrista» ocasional mas não são músicos:
# reis e príncipes (D. Pedro IV, D. João IV, D. Dinis…), poetas cujos versos foram cantados (Pessoa, Camões…),
# atores, humoristas, futebolistas. Na dúvida fica: só sai quem a Wikidata descreve como outra coisa.
MUS_DESC = re.compile(r"cantor|cantora|cantador|músic|music|pianist|guitarr|guitarist|maestr|fadist|rapper|\bDJ\b|disc jockey|organist|violin|"
                      r"capela|vocal|baterista|drummer|baixista|bassist|acordeon|accordion|percuss|saxof|tecladista|arranjador|flautista|"
                      r"harpista|trompet|clarinet|cravista|contrabaix|violoncel|cellist|compositor|composer|letrista|lyricist|songwriter|"
                      r"singer|\bband\b|\bbanda\b|grupo|\bduo\b|fado|trovador|rock|jazz|hip.hop|orquestra|orchestra|\bcoro\b|choir|ensemble|"
                      r"soprano|tenor|barítono|baritone|mezzo|conductor|orfeão|orpheon|sound|sonor|produtor", re.I)
NAO_DESC = re.compile(r"\b(poeta|poetisa|escritor|escritora|ator|atriz|actor|actriz|humorista|comediante|político|política|jornalista|"
                      r"romancista|dramaturgo|pintor|pintora|filósofo|historiador|historiadora|futebolista|apresentador|apresentadora|"
                      r"realizador|realizadora|cineasta|arquiteto|médico|advogado|writer|poet|actress|comedian|politician|journalist|"
                      r"novelist|dramatist|playwright|painter|footballer|philosopher|historian|film director|filmmaker|architect|"
                      r"physician|screenwriter|roteirista|guionista|diplomata|diplomat)\b", re.I)
REAL_DESC = re.compile(r"^\s*(último\s+)?(rei|rainha|imperador|imperatriz|príncipe|princesa|infante|infanta|beato católico e imperador)\b", re.I)
REAL_OCUP = "wd:Q116 wd:Q2304859 wd:Q719039 wd:Q2478141"
MUS_RAIZ = "wd:Q639669 wd:Q36834 wd:Q822146 wd:Q753110 wd:Q183945 wd:Q130857 wd:Q158852 wd:Q177220 wd:Q488205"


def figuras_nao_musicos(artistas, conc, sem_wd):
    """Tira reis, escritores, atores e afins que entram como «compositor» (Wikidata) ou como autores de letras (MusicBrainz).
    Sai quem é rei/rainha/príncipe, ou quem não tem nenhuma ocupação musical na Wikidata e é descrito como poeta, ator,
    político, futebolista… Guarda o veredicto em data/_cache_figuras.json (q → 1 sai / 0 fica; mb → q)."""
    cf = ler_json("_cache_figuras.json", {"q": {}, "mb": {}})
    if not sem_wd:
        mbs = sorted({v["mb"] for v in artistas.values() if v.get("mb") and not v.get("q") and v["mb"] not in cf["mb"]})
        for i in range(0, len(mbs), 80):
            lote = " ".join(f'"{m}"' for m in mbs[i:i + 80])
            try:
                achou = {b["m"]["value"]: b["a"]["value"].rsplit("/", 1)[1] for b in sparql(f"SELECT ?m ?a WHERE {{ VALUES ?m {{{lote}}} ?a wdt:P434 ?m }}")}
                for m in mbs[i:i + 80]:
                    cf["mb"][m] = achou.get(m, "")
            except Exception as e:
                diz(f"  Wikidata (MusicBrainz → QID) falhou neste lote ({e})")
            time.sleep(1)
        qs = sorted({q for q in [v.get("q") or cf["mb"].get(v.get("mb", ""), "") for v in artistas.values()] if q and q not in cf["q"]})
        for i in range(0, len(qs), 150):
            lote = " ".join("wd:" + q for q in qs[i:i + 150])
            q = (f"SELECT ?a ?hum ?real ?mus ?pt ?en WHERE {{ VALUES ?a {{{lote}}} BIND(EXISTS{{?a wdt:P31 wd:Q5}} AS ?hum) "
                 f"BIND(EXISTS{{VALUES ?r {{{REAL_OCUP}}} ?a wdt:P106 ?r}} AS ?real) "
                 f"BIND(EXISTS{{VALUES ?m {{{MUS_RAIZ}}} ?a wdt:P106/wdt:P279* ?m}} AS ?mus) "
                 "OPTIONAL{?a schema:description ?pt FILTER(LANG(?pt)='pt')} OPTIONAL{?a schema:description ?en FILTER(LANG(?en)='en')} }")
            try:
                res = sparql(q)
                for k in qs[i:i + 150]:
                    cf["q"].setdefault(k, 0)
                for b in res:
                    k = b["a"]["value"].rsplit("/", 1)[1]
                    pt, en = b.get("pt", {}).get("value", ""), b.get("en", {}).get("value", "")
                    desc = pt + " | " + en
                    hum = b["hum"]["value"] == "true"
                    real = b["real"]["value"] == "true" or bool(REAL_DESC.search(pt))
                    so_outra = b["mus"]["value"] != "true" and not MUS_DESC.search(desc) and bool(NAO_DESC.search(desc))
                    cf["q"][k] = int(hum and (real or so_outra)) or cf["q"].get(k, 0)
            except Exception as e:
                diz(f"  Wikidata (figuras) falhou neste lote ({e})")
            time.sleep(2)
        gravar("_cache_figuras.json", cf)
    com_conc = {a for c in conc for a in c["a"]}  # quem tem concertos marcados fica (atores que também cantam)
    fora = sorted(s_ for s_, v in artistas.items() if s_ not in com_conc and cf["q"].get(v.get("q") or cf["mb"].get(v.get("mb", ""), "")))
    for s_ in fora:
        del artistas[s_]
    diz(f"  Reis, escritores e atores que não são músicos: {len(fora)} fichas tiradas")


def juntar_repetidos(artistas, conc):
    """O mesmo músico com duas páginas: a do Lagenda («carlao», sem dados) e a da Wikidata ou MusicBrainz
    («carlao-q124348094», com fotografia e biografia); ou o mesmo nome escrito de outra maneira («Lena d'Água»/«Lena d’Água»).
    Junta-as quando têm a mesma MusicBrainz, ou o mesmo nome sem nada que as distinga (dois QID ou duas MusicBrainz
    diferentes são pessoas diferentes: «Filipe Pinto» e «Filipe Pinto (fadista)» ficam separados).
    Fica o endereço que os concertos usam (ou o mais curto); o outro passa a redirecionar (artistas.json → alias)."""
    com_conc = {a for c in conc for a in c["a"]}
    chave = lambda v: re.sub(r"[^a-z0-9]", "", norm(v["n"]))
    grupos = {}
    for s_, v in artistas.items():
        grupos.setdefault(chave(v), []).append(s_)
        if v.get("mb"):
            grupos.setdefault("mb:" + v["mb"], []).append(s_)
    alias, feitos = {}, set()
    for k, ss in grupos.items():
        ss = [x for x in dict.fromkeys(ss) if x in artistas and x not in feitos]
        while len(ss) > 1:
            ss.sort(key=lambda x: (x not in com_conc, not artistas[x].get("q"), len(x)))
            fica = ss[0]
            for sai in ss[1:]:
                a, b = artistas[fica], artistas[sai]
                if not k.startswith("mb:") and any(a.get(c) and b.get(c) and a[c] != b[c] for c in ("q", "mb")):
                    continue  # pessoas diferentes com o mesmo nome
                for c, val in b.items():
                    if c in ("n", "so_wd"):
                        continue
                    if c == "fim" and fica in com_conc:
                        continue  # tem concertos: está em atividade
                    if not a.get(c):
                        a[c] = val
                if fica in com_conc:
                    a.pop("fim", None)
                if a.get("so_wd") and not b.get("so_wd") and fica not in com_conc:
                    a.pop("so_wd", None)
                del artistas[sai]
                feitos.add(sai)
                alias[sai] = fica
            ss = []
    for c in conc:
        c["a"] = list(dict.fromkeys(alias.get(a, a) for a in c["a"]))
    for velho, novo in list(alias.items()):
        while novo in alias:
            novo = alias[novo]
        alias[velho] = novo
    diz(f"  Páginas repetidas juntas: {len(alias)} ({', '.join(f'{a}→{b}' for a, b in list(alias.items())[:12])}…)")
    return alias


def so_portugueses(artistas, wd_mus, cache, antigos, sem_wd):
    """O repositório só guarda músicos portugueses. Os estrangeiros continuam nos concertos, mas sem ficha.
    Português: a Wikidata diz que é (nacionalidade, origem, nascimento ou formação). Estrangeiro: a Wikidata diz outro país.
    Quando a Wikidata não sabe: pergunta-se à MusicBrainz pelo nome; se também não sabe, ficam os que têm nome português
    (o Lagenda é uma agenda portuguesa, por isso na dúvida um nome português é de cá)."""
    por_saber = sorted({v["q"] for s, v in artistas.items() if not v.get("so_wd") and v.get("q") and v["q"] not in wd_mus
                        and "pt" not in cache.get(s, {})})
    nac = {} if sem_wd or not por_saber else nacionalidade(por_saber)
    fora, salvos = [], []
    for s, v in list(artistas.items()):
        if v.get("so_wd"):
            continue  # veio da Wikidata (portugueses) ou da MusicBrainz (área Portugal)
        c = cache.setdefault(s, {})
        if v.get("q") and v["q"] in nac:
            c["pt"] = nac[v["q"]]
        estado = "pt" if v.get("q") in wd_mus else c.get("pt", "")
        if estado == "pt" or (estado == "" and v.get("mb")):
            continue
        if estado == "":
            if "mbp" not in c and not sem_wd:
                r = pais_mb(v["n"])
                if r is not None:
                    c["mbp"] = r
            mbp = c.get("mbp", "")
            if mbp == "PT" or (not mbp and parece_portugues(v["n"])):
                salvos.append(v["n"])
                continue
        fora.append(v["n"])
        del artistas[s]
    # lista à mão: estrangeiros que a Wikidata ou outras fontes dão como portugueses (ex.: brasileiros com cidadania portuguesa)
    for s_ in ler_json("nao_portugueses.json", []):
        if s_ in artistas:
            fora.append(artistas.pop(s_)["n"])
    diz(f"  Sem origem na Wikidata mas portugueses (MusicBrainz ou nome): {len(salvos)} (ex.: {', '.join(salvos[:8])})")
    diz(f"  Ficaram fora do repositório {len(fora)} músicos estrangeiros ou sem origem conhecida: {', '.join(fora)}")


NAO_ARTISTA = re.compile(r"\b(records?|recordings|rec\.|prod\.?|productions?|producoes|label|netlabel|editora|discos|distro|tapes|music group)\s*$|^(discos|editora)\b", re.I)
VARIOS = re.compile(r",\s|\s/\s|\smeets\s|\s\+\s|\svs\.?\s|\(\d+\)|\*|\sfeat\.?\s", re.I)  # discos a vários no Discogs


def juntar_descobertos(artistas):
    """Junta os músicos portugueses encontrados pelo descobrir.py (Bandcamp, Wikipédia, MusicBrainz, Discogs, Spotify,
    Antena 3, AFP, festivais). Quem já existe (mesmo QID, MusicBrainz, Bandcamp ou nome) só ganha as ligações que faltam."""
    desc = ler_json("_descobertos.json", {}).get("artistas", {})
    if not desc:
        return
    idx = {"q": {}, "mb": {}, "bc": {}, "n": {}}
    for s, v in artistas.items():
        idx["n"].setdefault(slug(v["n"]), s)
        for k in ("q", "mb", "bc"):
            if v.get(k):
                idx[k].setdefault(v[k], s)
    novos = 0
    for k, f in desc.items():
        alvo = next((idx[c][f[c]] for c in ("q", "mb", "bc") if f.get(c) and f[c] in idx[c]), None) or idx["n"].get(slug(f["n"]))
        extra = {c: f[c] for c in ("q", "mb", "bc", "sp", "ig", "terra", "fim", "dg", "gen", "est") if f.get(c)}
        if alvo:
            for c, val in extra.items():
                if c != "fim" and not artistas[alvo].get(c):
                    artistas[alvo][c] = val
            continue
        if NAO_ARTISTA.search(f["n"]) or "_" in f["n"] or (VARIOS.search(f["n"]) and set(f.get("f", [])) <= {"discogs"}):
            continue  # editoras, produtoras e discos a vários (só entram se já existirem)
        s = slug(f["n"]) or k
        if s in artistas:
            s = f"{s}-{f['f'][0]}"
        artistas[s] = dict({"n": f["n"], "q": "", "web": "", "so_wd": 1, "fd": f.get("f", [])}, **extra)
        idx["n"][slug(f["n"])] = s
        for c in ("q", "mb", "bc"):
            if f.get(c):
                idx[c][f[c]] = s
        novos += 1
    diz(f"  Outras fontes (descobrir.py): mais {novos} músicos portugueses")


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

    juntar_descobertos(artistas)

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
    # terra (concelho) pela MusicBrainz para quem a Wikidata não a tem: onde nasceu ou onde a banda começou
    mun = ler_json("_municipios.json", {})
    t0, ganhos = time.time(), 0
    for s_, v in artistas.items():
        if v.get("terra") or not v.get("mb") or not mbc.get("areas", {}).get(v["mb"]):
            continue
        t = terra_mb(mbc["areas"][v["mb"]], mbc, mun, t0, 0 if sem_wd else 15 * 60)
        if t:
            v["terra"] = t
            ganhos += 1
    gravar("_cache_mb.json", mbc)
    diz(f"  MusicBrainz: mais {ganhos} músicos com terra ({sum(1 for v in artistas.values() if v.get('terra'))} no total)")
    alias = juntar_repetidos(artistas, conc)
    nao_musicos(conc, artistas, cache, sem_wd)
    figuras_nao_musicos(artistas, conc, sem_wd)
    so_portugueses(artistas, wd_mus, cache, antigos, sem_wd)
    # endereços antigos de páginas juntas continuam a funcionar (os de recolhas anteriores também)
    alias = {k: v for k, v in {**ler_json("artistas.json", {}).get("alias", {}), **alias}.items() if k not in artistas and v in artistas}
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
    gravar("artistas.json", {"gerado": hoje, "artistas": artistas, "alias": alias})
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
