#!/usr/bin/env python3
"""História e fotografias de cada músico, só a partir de fontes abertas (nada inventado).

  - Texto: Wikipédia em português (introdução e secções de história/biografia/carreira), CC BY-SA.
  - Factos: Wikidata (ano de formação e de fim, onde se formou, membros com datas).
  - Fotografias ao longo dos anos: Wikimedia Commons (categoria do músico na Wikidata), com autor e licença.
    Só entram fotografias com ano conhecido. Nunca imagens de outros sítios.

Corre por rotação: cada dia lê os nunca lidos e depois os lidos há mais de 45 dias, até HISTORIA_MINUTOS.
HISTORIA_SO=slug1,slug2 lê só esses (para testar).

Grava data/historia/NN.json = {slug: {...}}, NN = soma dos códigos das letras do slug % 32
(o site faz a mesma conta), e a memória das datas em data/_cache_historia.json.
"""
import html, json, os, re, sys, time, unicodedata, urllib.error, urllib.parse, urllib.request
from datetime import date

RAIZ = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DADOS = os.path.join(RAIZ, "data")
PASTA = os.path.join(DADOS, "historia")
UA = "Musitu/1.0 (https://musitu.pt; historia dos musicos) python-urllib"
MINUTOS = float(os.environ.get("HISTORIA_MINUTOS", "40"))
SO = [s for s in os.environ.get("HISTORIA_SO", "").split(",") if s]
RELER_DIAS = 45
# desde dez 2026 o Openverse recusa pedidos sem chave (401): segredos OPENVERSE_CLIENT_ID e OPENVERSE_CLIENT_SECRET
# (registo gratuito em https://api.openverse.org/v1/#tag/auth/operation/register); a chave de cada corrida pede-se no início
OV_TOKEN = os.environ.get("OPENVERSE_TOKEN", "")
if not OV_TOKEN and os.environ.get("OPENVERSE_CLIENT_ID") and os.environ.get("OPENVERSE_CLIENT_SECRET"):
    try:
        _rq = urllib.request.Request("https://api.openverse.org/v1/auth_tokens/token/", method="POST", headers={"User-Agent": UA},
                                     data=urllib.parse.urlencode({"grant_type": "client_credentials", "client_id": os.environ["OPENVERSE_CLIENT_ID"],
                                                                  "client_secret": os.environ["OPENVERSE_CLIENT_SECRET"]}).encode())
        with urllib.request.urlopen(_rq, timeout=30) as _r:
            OV_TOKEN = json.loads(_r.read().decode()).get("access_token", "")
    except Exception as _e:
        print(f"Openverse: não deu a chave ({_e})", flush=True)
SEM_OV = not OV_TOKEN
PARTES = 32
ANO_HOJE = date.today().year

LEAD_MAX = 1600       # caracteres da introdução
HIST_MAX = 5000       # caracteres das secções de história
FOTOS_MAX = 18        # fotografias por músico
FOTOS_ANO = 2         # no máximo por ano

SEC_SIM = re.compile(r"hist|biograf|carreira|percurso|forma[cç][aã]o da banda|in[ií]cio|origem|anos \d|d[eé]cada|trajet|vida", re.I)
SEC_NAO = re.compile(r"discograf|membros|integrantes|forma[cç][aã]o$|refer[eê]ncias|liga[cç][oõ]es|bibliograf|pr[eé]mios|ver tamb|notas|fontes|filmograf|digress|concertos|tourn|videograf|singles|[aá]lbuns|can[cç][oõ]es|galeria", re.I)
FICH_NAO = re.compile(r"logo|log[oó]tipo|signature|assinatura|autograph|aut[oó]grafo|album|[aá]lbum|capa|cover|poster|cartaz|flyer|ticket|bilhete|setlist|map|mapa|stamp|selo|\.(svg|pdf|tif|tiff|gif|ogg|oga|webm|ogv|mp3|wav|flac|djvu)$", re.I)


def diz(t):
    print(t, flush=True)


def ler(caminho, vazio):
    try:
        return json.load(open(caminho, encoding="utf-8"))
    except Exception:
        return vazio


def grava(caminho, x):
    tmp = caminho + ".tmp"
    json.dump(x, open(tmp, "w", encoding="utf-8"), ensure_ascii=False, separators=(",", ":"), sort_keys=True)
    os.replace(tmp, caminho)


def parte(slug):
    return sum(ord(c) for c in slug) % PARTES


def norm(t):
    return re.sub(r"[^a-z0-9]+", " ", unicodedata.normalize("NFD", str(t or "")).encode("ascii", "ignore").decode().lower()).strip()


_ultimo = [0.0]
INTERVALO = float(os.environ.get("HISTORIA_INTERVALO", "0.5"))  # segundos entre pedidos (um de cada vez)


def obter(url, timeout=60, tentativas=3, cab=None):
    for i in range(tentativas):
        espera = INTERVALO - (time.time() - _ultimo[0])
        if espera > 0:
            time.sleep(espera)
        _ultimo[0] = time.time()
        try:
            req = urllib.request.Request(url, headers={"User-Agent": UA, "Accept": "application/json", **(cab or {})})
            with urllib.request.urlopen(req, timeout=timeout) as r:
                return json.loads(r.read().decode("utf-8"))
        except urllib.error.HTTPError as e:
            if e.code in (404, 400):
                return {}
            if e.code in (401, 403) or (e.code == 429 and "openverse" in url):
                _ov["n"] = OV_MAX if "openverse" in url else _ov["n"]  # sem acesso: não insistir hoje
                return {}
            diz(f"  {e.code} em {url[:90]}; espera {10 * (i + 1)} s"); time.sleep(10 * (i + 1))
        except Exception as e:
            diz(f"  falhou ({e}); espera {10 * (i + 1)} s"); time.sleep(10 * (i + 1))
    return {}


def api(base, **p):
    p.update(format="json", formatversion="2")
    return obter(base + "?" + urllib.parse.urlencode(p))


WD = "https://www.wikidata.org/w/api.php"
WP = "https://pt.wikipedia.org/w/api.php"
CM = "https://commons.wikimedia.org/w/api.php"


# ---------- Wikidata ----------
def ano(claim):
    try:
        t = claim["mainsnak"]["datavalue"]["value"]["time"]
        prec = claim["mainsnak"]["datavalue"]["value"].get("precision", 9)
        a = int(t[1:5]) if t[0] in "+-" else int(t[:4])
        return a if prec >= 9 and 1800 < a <= ANO_HOJE else None
    except Exception:
        return None


def valor(claim):
    try:
        v = claim["mainsnak"]["datavalue"]["value"]
        return v["id"] if isinstance(v, dict) and "id" in v else v
    except Exception:
        return None


def qual_ano(claim, p):
    for q in claim.get("qualifiers", {}).get(p, []):
        try:
            t = q["datavalue"]["value"]["time"]
            a = int(t[1:5])
            if 1800 < a <= ANO_HOJE:
                return a
        except Exception:
            pass
    return None


def boas(cl):
    """Afirmações válidas: sem as obsoletas (deprecated); se houver «preferidas», só essas."""
    cl = [c for c in cl if c.get("rank") != "deprecated"]
    pref = [c for c in cl if c.get("rank") == "preferred"]
    return pref or cl


def entidades(qids, props="claims|sitelinks"):
    out = {}
    qids = sorted(set(qids))
    for i in range(0, len(qids), 50):
        d = api(WD, action="wbgetentities", ids="|".join(qids[i:i + 50]), props=props, languages="pt|en", sitefilter="ptwiki")
        out.update(d.get("entities", {}) or {})
    return out


def rotulos(qids):
    out = {}
    for q, e in entidades(qids, "labels").items():
        l = e.get("labels", {})
        n = (l.get("pt") or l.get("en") or {}).get("value")
        if n: out[q] = n
    return out


def membros_inversos(qids):
    """Pessoas que dizem «membro de» (P463) estes grupos, com datas."""
    out = {}
    qids = sorted(set(qids))
    for i in range(0, len(qids), 100):
        lote = " ".join("wd:" + q for q in qids[i:i + 100])
        sp = f"""SELECT ?g ?m ?s ?e WHERE {{ VALUES ?g {{{lote}}} ?m p:P463 ?st. ?st ps:P463 ?g.
          FILTER NOT EXISTS {{ ?st wikibase:rank wikibase:DeprecatedRank }}
          OPTIONAL {{ ?st pq:P580 ?s }} OPTIONAL {{ ?st pq:P582 ?e }} }}"""
        d = obter("https://query.wikidata.org/sparql?format=json&query=" + urllib.parse.quote(sp), timeout=90)
        for b in (d.get("results") or {}).get("bindings", []):
            g, m = b["g"]["value"].rsplit("/", 1)[1], b["m"]["value"].rsplit("/", 1)[1]
            a = lambda k: int(b[k]["value"][:4]) if k in b and re.match(r"\d{4}", b[k]["value"]) else None
            out.setdefault(g, {}).setdefault(m, [a("s"), a("e")])
    return out


# ---------- Wikipédia ----------
def paragrafos(txt):
    out = []
    for l in txt.split("\n"):
        l = re.sub(r"\s+", " ", l).strip()
        if (len(l) >= 40 and re.search(r"[.!?»)\"]$", l)) or len(l) >= 140:
            out.append(l)
    return out


def corta(pars, maximo):
    r, n = [], 0
    for p in pars:
        if n + len(p) > maximo and r:
            break
        if len(p) > maximo:
            p = p[:maximo - 20].rsplit(" ", 1)[0] + "…"
        r.append(p); n += len(p)
    return r


def wikipedia(titulo):
    d = api(WP, action="query", prop="extracts|info", explaintext=1, exsectionformat="wiki", redirects=1, titles=titulo)
    pgs = (d.get("query") or {}).get("pages") or []
    if not pgs or pgs[0].get("missing") or not pgs[0].get("extract"):
        return None
    pg = pgs[0]
    partes = re.split(r"^(={2,4})\s*(.+?)\s*\1\s*$", pg["extract"], flags=re.M)
    lead = corta(paragrafos(partes[0]), LEAD_MAX)
    hist, dentro, total = [], False, 0
    for i in range(1, len(partes) - 2, 3):
        nivel, tit, corpo = len(partes[i]), partes[i + 1].strip(), partes[i + 2]
        if nivel == 2:
            dentro = bool(SEC_SIM.search(tit)) and not SEC_NAO.search(tit)
        elif dentro and SEC_NAO.search(tit):
            continue
        if not dentro or total >= HIST_MAX:
            continue
        ps = corta(paragrafos(corpo), HIST_MAX - total)
        if ps:
            hist.append([tit, ps]); total += sum(len(p) for p in ps)
    if not lead and not hist:
        return None
    r = {"w": pg["title"]}
    if lead: r["t"] = lead
    if hist: r["h"] = hist
    return r


# ---------- Commons ----------
def limpa(t, maximo=90):
    t = html.unescape(re.sub(r"<[^>]+>", " ", str(t or "")))
    t = re.sub(r"\s+", " ", t).strip()
    return t if len(t) <= maximo else t[:maximo - 1].rsplit(" ", 1)[0] + "…"


def ano_de(t):
    m = re.search(r"(?<!\d)(19[0-9]{2}|20[0-9]{2})(?!\d)", str(t or ""))
    return int(m.group(1)) if m and 1900 < int(m.group(1)) <= ANO_HOJE else None


def ficheiros_cat(cat, maximo=300):
    out, cont = [], {}
    while len(out) < maximo:
        p = dict(action="query", generator="categorymembers", gcmtitle="Category:" + cat, gcmtype="file", gcmlimit="50",
                 prop="imageinfo", iiprop="extmetadata|size|mime", iiextmetadatafilter="DateTimeOriginal|Artist|LicenseShortName|LicenseUrl|Credit")
        p.update(cont)
        d = api(CM, **p)
        out += (d.get("query") or {}).get("pages") or []
        if "continue" not in d:
            break
        cont = d["continue"]
    return out


def subcategorias(cat, nome):
    d = api(CM, action="query", list="categorymembers", cmtitle="Category:" + cat, cmtype="subcat", cmlimit="100")
    n = norm(nome)
    r = []
    for m in (d.get("query") or {}).get("categorymembers") or []:
        t = m["title"].split(":", 1)[1]
        if n and n in norm(t) and not re.search(r"album|logo|cover|discograph|song|video|audio|members|membros", t, re.I):
            r.append(t)
    return r[:15]


def info_ficheiros(nomes):
    out = []
    for i in range(0, len(nomes), 50):
        d = api(CM, action="query", titles="|".join("File:" + n for n in nomes[i:i + 50]), prop="imageinfo",
                iiprop="extmetadata|size|mime", iiextmetadatafilter="DateTimeOriginal|Artist|LicenseShortName|LicenseUrl|Credit")
        out += (d.get("query") or {}).get("pages") or []
    return out


PALAVRAS_NAO = {"e", "and", "the", "os", "as", "o", "a", "de", "do", "da", "dos", "das", "banda", "band"}


def fotografias(cat, nome, principal):
    vistos, cand = set(), []
    # na categoria principal há às vezes fotografias só de um membro ou de outras bandas: só entram as que têm o nome no ficheiro
    palavras = [w for w in norm(nome).split() if w not in PALAVRAS_NAO and len(w) > 1] or norm(nome).split()

    def tem_nome(t):
        nt = norm(t).replace(" ", "")
        return all(w in nt for w in palavras)

    def junta(paginas, ano_cat=None, prioridade=0, filtrar=False):
        for pg in paginas:
            t = pg.get("title", "").split(":", 1)[-1]
            ii = (pg.get("imageinfo") or [None])[0]
            if not ii or t in vistos or FICH_NAO.search(t) or (filtrar and not tem_nome(t)):
                continue
            if ii.get("mime") not in ("image/jpeg", "image/png", "image/webp") or ii.get("width", 0) < 500 or ii.get("height", 0) < 350:
                continue
            md = ii.get("extmetadata") or {}
            lic = limpa((md.get("LicenseShortName") or {}).get("value"), 40)
            if not lic or re.search(r"fair|non-free|copyright", lic, re.I):
                continue
            a = ano_de(limpa((md.get("DateTimeOriginal") or {}).get("value"), 200)) or ano_de(t) or ano_cat
            if not a:
                continue
            autor = limpa((md.get("Artist") or {}).get("value"), 80) or limpa((md.get("Credit") or {}).get("value"), 80)
            vistos.add(t)
            cand.append({"f": t, "a": a, "au": autor, "l": lic, "lu": (md.get("LicenseUrl") or {}).get("value", ""),
                         "p": prioridade, "px": ii.get("width", 0) * ii.get("height", 0)})

    if principal:
        junta(info_ficheiros(principal), prioridade=2)
    if cat:
        junta(ficheiros_cat(cat), filtrar=True)
        for sc in subcategorias(cat, nome):
            junta(ficheiros_cat(sc, 150), ano_cat=ano_de(sc), prioridade=0, filtrar=True)
    por_ano = {}
    for c in sorted(cand, key=lambda c: (-c["p"], not c["au"], -c["px"])):
        if len(por_ano.setdefault(c["a"], [])) < FOTOS_ANO:
            por_ano[c["a"]].append(c)
    anos = sorted(por_ano)
    if len(anos) > FOTOS_MAX:  # muitos anos: espalhar pelo tempo, com o primeiro e o último
        passo = (len(anos) - 1) / (FOTOS_MAX - 1)
        anos = sorted({anos[round(i * passo)] for i in range(FOTOS_MAX)})
    r = []
    for a in anos:
        r += por_ano[a]
    while len(r) > FOTOS_MAX:  # tirar segundas fotografias dos anos com duas, das mais recentes para trás
        dup = [i for i in range(len(r) - 1, 0, -1) if r[i]["a"] == r[i - 1]["a"]]
        if not dup:
            r = r[:FOTOS_MAX]; break
        r.pop(dup[0])
    return [[c["f"], c["a"], c["au"], c["l"], c["lu"]] for c in r]


# ---------- Openverse (fotografias com licença livre do Flickr e de outros arquivos) ----------
# 15 dez 2026: testado em 1521 músicos sem fotografia: 79 «encontrados», quase todos outras coisas com o mesmo nome
# (pequenos-almoços, processadores, políticos). Desligado: só com OPENVERSE_MAX > 0 e com muito cuidado.
OV_MAX = int(os.environ.get("OPENVERSE_MAX", "0"))   # pedidos por corrida (o Openverse limita pedidos anónimos por dia)
OV_LIC = {"by", "by-sa", "cc0", "pdm"}
MUSICA = re.compile(r"concert|concerto|live|ao vivo|band|banda|festival|music|musica|gig|stage|palco|tour|show|fado|rock|jazz|hip ?hop|rap|metal|punk|dj|singer|cantor|cantora|fadista|guitar|guitarra", re.I)
_ov = {"n": 0, "pausa": 0.0}


def openverse(nome):
    """Fotografias com o nome exato no título; nomes de uma só palavra precisam também de uma palavra de música."""
    if _ov["n"] >= OV_MAX:
        return None  # sem orçamento hoje: fica o que já havia
    n = norm(nome)
    if len(n) < 4:
        return []
    espera = 1.5 - (time.time() - _ov["pausa"])
    if espera > 0:
        time.sleep(espera)
    _ov["pausa"] = time.time(); _ov["n"] += 1
    d = obter("https://api.openverse.org/v1/images/?" + urllib.parse.urlencode(
        {"q": f'"{nome}"', "license": ",".join(sorted(OV_LIC)), "category": "photograph", "page_size": "40", "mature": "false"}), timeout=40, tentativas=2,
        cab={"Authorization": "Bearer " + OV_TOKEN})
    r = []
    uma = len(n.split()) == 1
    for x in d.get("results") or []:
        if (x.get("provider") or "") in ("wikimedia", "wikimedia_commons") or x.get("license") not in OV_LIC:
            continue
        tit = x.get("title") or ""
        tags = " ".join(t.get("name", "") for t in x.get("tags") or [])
        if not re.search(rf"(^| ){re.escape(n)}( |$)", norm(tit)):
            continue
        if uma and not MUSICA.search(norm(tit + " " + tags)):
            continue
        if (x.get("width") or 800) < 400:
            continue
        lic = ("CC0" if x["license"] == "cc0" else "Domínio público" if x["license"] == "pdm" else f'CC {x["license"].upper()} {x.get("license_version") or ""}'.strip())
        r.append([x.get("url"), ano_de(tit) or ano_de(tags), limpa(x.get("creator"), 80), lic, x.get("license_url") or "",
                  x.get("foreign_landing_url") or "", limpa(tit, 120)])
        if len(r) >= 6:
            break
    return [y for y in r if y[0] and y[5]]


# ---------- tudo junto ----------
def main():
    os.makedirs(PASTA, exist_ok=True)
    art = ler(os.path.join(DADOS, "artistas.json"), {"artistas": {}})["artistas"]
    cache = ler(os.path.join(DADOS, "_cache_historia.json"), {})
    hist = {}
    for i in range(PARTES):
        hist.update(ler(os.path.join(PASTA, f"{i:02d}.json"), {}))
    hoje = date.today().isoformat()
    limite = date.fromordinal(date.today().toordinal() - RELER_DIAS).isoformat()

    todos = [s for s, v in art.items() if re.fullmatch(r"Q\d+", v.get("q") or "") or v.get("wp")]
    if SO == ["sem-fotos"]:  # só quem ainda não tem fotografia nenhuma (para o Openverse)
        fila = [s for s in todos if not art[s].get("img") and not hist.get(s, {}).get("f") and not hist.get(s, {}).get("o")]
    elif SO:
        fila = [s for s in SO if s in art]
    else:
        fila = sorted((s for s in todos if cache.get(s, "") < limite), key=lambda s: (cache.get(s, ""), not art[s].get("img"), s))
    diz(f"História: {len(todos)} músicos com Wikidata ou Wikipédia; {len(fila)} por ler (até {MINUTOS:.0f} min)")

    fim, lidos = time.time() + MINUTOS * 60, 0
    for i in range(0, len(fila), 40):
        if time.time() > fim:
            break
        lote = fila[i:i + 40]
        qs = {s: art[s]["q"] for s in lote if re.fullmatch(r"Q\d+", art[s].get("q") or "")}
        ents = entidades(list(qs.values()))
        grupos = [q for q, e in ents.items() if not any(valor(c) == "Q5" for c in e.get("claims", {}).get("P31", []))]
        inv = membros_inversos(grupos) if grupos else {}
        precisa = set()
        por_s = {}
        for s in lote:
            e = ents.get(qs.get(s, ""), {})
            cl = e.get("claims", {})
            x = {}
            for k, ps in (("ini", ("P571", "P2031")), ("fim", ("P576", "P2032"))):
                for p in ps:
                    a = next((ano(c) for c in boas(cl.get(p, [])) if ano(c)), None)
                    if a: x[k] = a; break
            de = next((valor(c) for c in boas(cl.get("P740", [])) if valor(c)), None)
            if de: x["de"] = de; precisa.add(de)
            if qs.get(s) in grupos:
                x["g"] = 1
                ms = {}
                for c in boas(cl.get("P527", [])):
                    m = valor(c)
                    if isinstance(m, str) and m.startswith("Q"):
                        ms[m] = [qual_ano(c, "P580"), qual_ano(c, "P582")]
                for m, d in inv.get(qs[s], {}).items():
                    ms.setdefault(m, d)
                if ms: x["m"] = ms; precisa.update(ms)
            x["_cat"] = next((valor(c) for c in cl.get("P373", []) if valor(c)), None)
            x["_img"] = [valor(c).replace("_", " ") for c in boas(cl.get("P18", []))[:1] if valor(c)]
            x["_wp"] = (e.get("sitelinks", {}).get("ptwiki") or {}).get("title") or art[s].get("wp")
            por_s[s] = x
        nomes = rotulos(precisa) if precisa else {}
        for s in lote:
            if time.time() > fim:
                break
            x, v = por_s[s], art[s]
            r = {}
            for k in ("ini", "fim"):
                if x.get(k): r[k] = x[k]
            if x.get("de") in nomes: r["de"] = nomes[x["de"]]
            if x.get("m"):
                r["m"] = sorted(([nomes[m], m, d[0], d[1]] for m, d in x["m"].items() if m in nomes),
                                key=lambda t: (t[2] or 9999, t[0]))
                if not r["m"]: del r["m"]
            if x.get("_wp"):
                w = wikipedia(x["_wp"])
                if w: r.update(w)
            img = x["_img"] or ([urllib.parse.unquote(v["img"])] if v.get("img") else [])
            if x.get("_cat") or img:
                f = fotografias(x.get("_cat"), v.get("n", ""), img)
                if f: r["f"] = f
            if len(r.get("f", [])) < 3 and not SEM_OV and OV_MAX > 0:
                o = openverse(v.get("n", ""))
                if o is None and hist.get(s, {}).get("o"):
                    r["o"] = hist[s]["o"]
                elif o:
                    r["o"] = o
            if r and x.get("g"):
                r["g"] = 1
            if r:
                hist[s] = r
            else:
                hist.pop(s, None)
            cache[s] = hoje
            lidos += 1
            diz(f"  {s}: " + ", ".join(f"{k} {len(r[k]) if isinstance(r[k], list) else r[k]}" for k in sorted(r)) if r else f"  {s}: nada")
        if lidos and lidos % 200 < 40:
            guardar(hist, art, cache)
    guardar(hist, art, cache)
    diz(f"  {lidos} lidos hoje; {len(hist)} músicos com história ou fotografias "
        f"({sum(1 for h in hist.values() if h.get('t'))} com texto, {sum(1 for h in hist.values() if h.get('f'))} com fotografias)")


def guardar(hist, art, cache):
    partes = [{} for _ in range(PARTES)]
    for s, h in hist.items():
        if s in art:
            partes[parte(s)][s] = h
    for i, p in enumerate(partes):
        grava(os.path.join(PASTA, f"{i:02d}.json"), p)
    grava(os.path.join(DADOS, "_cache_historia.json"), {s: d for s, d in cache.items() if s in art})


if __name__ == "__main__":
    main()
