#!/usr/bin/env python3
"""Ordem dos músicos: em vez de A–Z, os mais conhecidos primeiro (e outras ordens à escolha).

Grava data/ordem.json = {"gerado": data, "o": {slug: [notoriedade, concertos, km, ano, tipo]},
                          "mes": {"m": "AAAA-MM", "conc": [[slug, n]…], "km": [[slug, km]…]}} (rankings do mês)
  - notoriedade: índice (0–100 mais ou menos) feito só com sinais abertos, nada inventado:
      visitas à Wikipédia (PT e EN, média mensal dos últimos 12 meses), número de Wikipédias e de
      dados na Wikidata, votos na MusicBrainz, ligações (site, Spotify, Bandcamp…), fotografia,
      discos no Discogs e concertos registados no Musitu.
  - concertos: concertos registados no Musitu (data/arquivo.json: os já tocados desde que o Musitu existe
      e os marcados).
  - km: soma das distâncias entre concertos seguidos (coordenadas das terras/salas), por data.
  - ano: ano de formação (grupos) ou de nascimento (pessoas), da Wikidata ou da MusicBrainz;
      tipo "f" (formação) ou "n" (nascimento), "" se não se sabe.

Lê a Wikidata (todos, poucos pedidos), as visitas da Wikipédia e a MusicBrainz (1 pedido/s) por rotação:
os nunca lidos primeiro, depois os lidos há mais de RELER_DIAS, até ORDEM_MINUTOS. Memória em
data/_cache_ordem.json. Sem rede (ORDEM_SEM_REDE=1) calcula só com o que já está guardado.
"""
import glob, json, math, os, re, time, unicodedata, urllib.error, urllib.parse, urllib.request
from datetime import date, timedelta

RAIZ = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DADOS = os.path.join(RAIZ, "data")
UA = "Musitu/1.0 (https://musitu.pt; ordem dos musicos) python-urllib"
MINUTOS = float(os.environ.get("ORDEM_MINUTOS", "25"))
SEM_REDE = os.environ.get("ORDEM_SEM_REDE") == "1"
RELER_DIAS = 30
HOJE = date.today()
INICIO = time.time()


def diz(t):
    print(t, flush=True)


def ler(n, vazio):
    try:
        return json.load(open(os.path.join(DADOS, n), encoding="utf-8"))
    except Exception:
        return vazio


def grava(n, x, **kw):
    c = os.path.join(DADOS, n)
    json.dump(x, open(c + ".tmp", "w", encoding="utf-8"), ensure_ascii=False, separators=(",", ":"), **kw)
    os.replace(c + ".tmp", c)


def norm(t):
    return re.sub(r"[^a-z0-9]+", " ", unicodedata.normalize("NFD", str(t or "")).encode("ascii", "ignore").decode().lower()).strip()


def tempo():
    return (time.time() - INICIO) / 60 < MINUTOS


def velho(t):
    try:
        return (HOJE - date.fromisoformat(t)).days >= RELER_DIAS
    except Exception:
        return True


_ult = {}


def obter(url, intervalo=1.0, tentativas=3):
    host = urllib.parse.urlparse(url).netloc
    for i in range(tentativas):
        espera = intervalo - (time.time() - _ult.get(host, 0))
        if espera > 0:
            time.sleep(espera)
        _ult[host] = time.time()
        try:
            req = urllib.request.Request(url, headers={"User-Agent": UA, "Accept": "application/json"})
            with urllib.request.urlopen(req, timeout=60) as r:
                return json.loads(r.read().decode("utf-8"))
        except urllib.error.HTTPError as e:
            if e.code in (400, 404):
                return {}
            diz(f"  {e.code} em {url[:90]}; espera {10 * (i + 1)} s"); time.sleep(10 * (i + 1))
        except Exception as e:
            diz(f"  erro {e} em {url[:90]}"); time.sleep(5 * (i + 1))
    return None


def ano(s):
    m = re.match(r"[+]?(\d{3,4})", str(s or ""))
    return int(m.group(1)) if m else 0


art = ler("artistas.json", {"artistas": {}})["artistas"]
cache = ler("_cache_ordem.json", {})
WD, PV, MB = (cache.setdefault(k, {}) for k in ("wd", "pv", "mb"))

# ---------- Wikidata: Wikipédias (sitelinks), número de dados, título inglês, ano ----------
if not SEM_REDE:
    qs = sorted({v["q"] for v in art.values() if v.get("q")})
    falta = [q for q in qs if velho(WD.get(q, {}).get("t"))]
    diz(f"Wikidata: {len(falta)} de {len(qs)} por ler")
    for i in range(0, len(falta), 50):
        if not tempo():
            break
        lote = falta[i:i + 50]
        r = obter("https://www.wikidata.org/w/api.php?action=wbgetentities&format=json&props=sitelinks|claims&ids=" + "|".join(lote), 0.5)
        if r is None:
            continue
        for q in lote:
            e = (r.get("entities") or {}).get(q) or {}
            cl, sl = e.get("claims") or {}, e.get("sitelinks") or {}

            def tempo_de(p):
                for c in cl.get(p, []):
                    a = ano(((c.get("mainsnak") or {}).get("datavalue") or {}).get("value", {}).get("time"))
                    if a:
                        return a
                return 0
            humano = any(((c.get("mainsnak") or {}).get("datavalue") or {}).get("value", {}).get("id") == "Q5" for c in cl.get("P31", []))
            nasc, form, inicio = tempo_de("P569"), tempo_de("P571"), tempo_de("P2031")
            a, k = (nasc, "n") if humano and nasc else (form or inicio, "f") if (form or inicio) else (nasc, "n") if nasc else (0, "")
            WD[q] = {"t": HOJE.isoformat(), "sl": len([s for s in sl if s.endswith("wiki")]),
                     "cl": sum(len(v) for v in cl.values()), "en": (sl.get("enwiki") or {}).get("title", ""), "a": a, "k": k}
    grava("_cache_ordem.json", cache)

# ---------- Visitas à Wikipédia (PT e EN), média mensal dos últimos 12 meses ----------
if not SEM_REDE:
    fim = HOJE.replace(day=1) - timedelta(days=1)
    ini = (fim.replace(day=1) - timedelta(days=330)).replace(day=1)
    titulos = set()
    for v in art.values():
        if v.get("wp"):
            titulos.add("pt:" + v["wp"])
        en = WD.get(v.get("q") or "", {}).get("en")
        if en:
            titulos.add("en:" + en)
    falta = sorted((t for t in titulos if velho(PV.get(t, {}).get("t"))), key=lambda t: PV.get(t, {}).get("t", ""))
    diz(f"Wikipédia (visitas): {len(falta)} de {len(titulos)} por ler")
    for t in falta:
        if not tempo():
            break
        lg, tit = t.split(":", 1)
        url = (f"https://wikimedia.org/api/rest_v1/metrics/pageviews/per-article/{lg}.wikipedia/all-access/user/"
               f"{urllib.parse.quote(tit.replace(' ', '_'), safe='')}/monthly/{ini:%Y%m%d}00/{fim:%Y%m%d}00")
        r = obter(url, 0.15)
        if r is None:
            continue
        PV[t] = {"t": HOJE.isoformat(), "v": round(sum(x.get("views", 0) for x in r.get("items", [])) / 12)}
    grava("_cache_ordem.json", cache)

# ---------- MusicBrainz: ano (life-span) e votos ----------
if not SEM_REDE:
    mbs = sorted({v["mb"] for v in art.values() if v.get("mb")})
    falta = sorted((m for m in mbs if velho(MB.get(m, {}).get("t"))), key=lambda m: MB.get(m, {}).get("t", ""))
    diz(f"MusicBrainz: {len(falta)} de {len(mbs)} por ler")
    lidos = 0
    for m in falta:
        if not tempo():
            break
        r = obter(f"https://musicbrainz.org/ws/2/artist/{m}?inc=ratings&fmt=json", 1.05)
        if r is None:
            continue
        a = ano((r.get("life-span") or {}).get("begin"))
        MB[m] = {"t": HOJE.isoformat(), "a": a, "k": ("n" if r.get("type") == "Person" else "f") if a else "",
                 "r": (r.get("rating") or {}).get("votes-count") or 0}
        lidos += 1
        if lidos % 200 == 0:
            grava("_cache_ordem.json", cache)
    grava("_cache_ordem.json", cache)

# ---------- Sinais já guardados no repositório ----------
arq = ler("arquivo.json", {})
lig_mb = ler("_cache_mb.json", {}).get("lig", {})
discos = {}
for f in glob.glob(os.path.join(DADOS, "discos", "*.json")):
    for k, v in ler(os.path.relpath(f, DADOS), {}).items():
        discos[k] = len(v.get("d", []))
hist = {}
for f in glob.glob(os.path.join(DADOS, "historia", "*.json")):
    hist.update(ler(os.path.relpath(f, DADOS), {}))

# coordenadas: concelhos e salas
coord = {norm(n): (la, lo) for n, la, lo in ler("concelhos.json", [])}
for fx in ("concertos.json", "concertos_musicos.json", "concertos_fontes.json"):
    for s in ler(fx, {}).get("salas", {}).values():
        if s.get("lat") and s.get("lon"):
            coord.setdefault("s:" + norm(s.get("n")), (s["lat"], s["lon"]))
            if s.get("c"):
                coord.setdefault(norm(s["c"]), (s["lat"], s["lon"]))
for t in ler("terras.json", {}).values():
    if t.get("lat") and t.get("lon"):
        coord.setdefault(norm(t.get("n")), (t["lat"], t["lon"]))


def dist(p, q):
    (a1, o1), (a2, o2) = p, q
    f1, f2, df, dl = map(math.radians, (a1, a2, a2 - a1, o2 - o1))
    h = math.sin(df / 2) ** 2 + math.cos(f1) * math.cos(f2) * math.sin(dl / 2) ** 2
    return 6371 * 2 * math.asin(math.sqrt(min(1, h)))


def km(lista):
    tot, ant = 0.0, None
    for dia, sala, terra in sorted(lista):
        p = coord.get(norm(terra)) or coord.get("s:" + norm(sala))
        if not p:
            continue
        if ant:
            tot += dist(ant, p)
        ant = p
    return round(tot)


o = {}
for s, v in art.items():
    wd = WD.get(v.get("q") or "", {})
    mb = MB.get(v.get("mb") or "", {})
    vistas = PV.get("pt:" + v["wp"], {}).get("v", 0) if v.get("wp") else 0
    if wd.get("en"):
        vistas += 0.35 * PV.get("en:" + wd["en"], {}).get("v", 0)  # a inglesa pesa menos: o Musitu é para cá
    conc = len(arq.get(s, []))
    ligs = len({k for k in ("web", "sp", "bc", "yt", "ig", "fb") if v.get(k)} | set((lig_mb.get(v.get("mb") or "") or {}).keys()))
    h = hist.get(s, {})
    foto = bool(v.get("img") or h.get("f"))
    nd = discos.get(str(v.get("dg") or ""), 0)
    nt = (11 * math.log10(1 + vistas) + 3.5 * math.log(1 + wd.get("sl", 0)) + 1.2 * math.log(1 + wd.get("cl", 0))
          + (5 if v.get("wp") else 0) + (2 if foto else 0) + 0.5 * min(ligs, 8) + 2.5 * math.log(1 + nd)
          + 1.5 * math.log(1 + mb.get("r", 0)) + 3 * math.log(1 + conc))
    a, k = (wd.get("a"), wd.get("k")) if wd.get("a") else (mb.get("a"), mb.get("k")) if mb.get("a") else (h.get("ini") or 0, "f" if h.get("ini") else "")
    if a and not (1000 < a <= HOJE.year):
        a, k = 0, ""
    if a and k == "n" and a < 1850:
        nt -= 20  # reis e compositores antigos: famosos por outras razões, não são os músicos que se procuram
    o[s] = [round(nt, 1), conc, km(arq.get(s, [])), a or 0, k or ""]

# rankings do mês (para partilhar): concertos e quilómetros só com as datas deste mês
mes = HOJE.strftime("%Y-%m")
doMes = {s: [x for x in arq.get(s, []) if x[0].startswith(mes)] for s in art}
rk = {"m": mes,
      "conc": sorted(([s, len(l)] for s, l in doMes.items() if len(l) > 1), key=lambda x: (-x[1], -o[x[0]][0]))[:20],
      "km": sorted(([s, k] for s in doMes if (k := km(doMes[s])) > 0), key=lambda x: (-x[1], -o[x[0]][0]))[:20]}
grava("ordem.json", {"gerado": HOJE.isoformat(), "o": o, "mes": rk}, sort_keys=True)
top = sorted(o, key=lambda s: -o[s][0])[:15]
diz("Mais conhecidos: " + ", ".join(f"{art[s]['n']} ({o[s][0]})" for s in top))
diz(f"Com ano: {sum(1 for x in o.values() if x[3])}; com km: {sum(1 for x in o.values() if x[2])}")
