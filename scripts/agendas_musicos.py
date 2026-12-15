#!/usr/bin/env python3
"""Lê os concertos publicados nos sites oficiais dos músicos.

Muitos sites de músicos publicam a agenda em dados estruturados (schema.org «Event»
ou «MusicEvent», em JSON-LD), que é o mesmo formato que o Google usa. Este script
abre o site de cada músico, procura esses dados na página inicial e nas páginas
de concertos/agenda/datas, e guarda os concertos futuros em Portugal.

É incremental: cada site é revisto de 7 em 7 dias (todos os dias se tiver concertos).
Grava data/concertos_musicos.json, que o site junta à agenda.
"""
import concurrent.futures as cf, hashlib, json, os, re, time, unicodedata, urllib.parse, urllib.request
from datetime import date, timedelta
from html.parser import HTMLParser

RAIZ = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DADOS = os.path.join(RAIZ, "data")
UA = "Mozilla/5.0 (compatible; Musitu/1.0; +https://musitu.pt)"
PALAVRAS = re.compile(r"concert|agenda|datas|dates|tour|live|ao-vivo|espet|shows?\b|eventos?|gigs?", re.I)
MAX_SITES = 1500
PT_PAIS = {"pt", "portugal", "prt"}


def diz(msg):
    print(time.strftime("%H:%M:%S"), msg, flush=True)


def norm(t):
    return re.sub(r"\s+", " ", unicodedata.normalize("NFKD", t or "").encode("ascii", "ignore").decode().lower()).strip()


def obter(url, timeout=15):
    req = urllib.request.Request(url, headers={"User-Agent": UA, "Accept": "text/html,application/xhtml+xml"})
    with urllib.request.urlopen(req, timeout=timeout) as r:
        if "html" not in (r.headers.get("Content-Type") or "html"):
            return "", r.geturl()
        return r.read(4_000_000).decode("utf-8", "replace"), r.geturl()


class Ligacoes(HTMLParser):
    def __init__(self):
        super().__init__(); self.links = []; self._a = None; self._txt = ""
    def handle_starttag(self, tag, attrs):
        if tag == "a":
            self._a = dict(attrs).get("href"); self._txt = ""
    def handle_data(self, d):
        if self._a is not None: self._txt += d
    def handle_endtag(self, tag):
        if tag == "a" and self._a:
            self.links.append((self._a, self._txt.strip())); self._a = None


def jsonld(html):
    out = []
    for bloco in re.findall(r'<script[^>]+application/ld\+json[^>]*>(.*?)</script>', html, re.S | re.I):
        try:
            d = json.loads(bloco.strip())
        except Exception:
            continue
        pilha = [d]
        while pilha:
            x = pilha.pop()
            if isinstance(x, list):
                pilha.extend(x)
            elif isinstance(x, dict):
                t = x.get("@type", "")
                t = " ".join(t) if isinstance(t, list) else str(t)
                if "Event" in t and x.get("startDate"):
                    out.append(x)
                for k in ("@graph", "event", "events", "itemListElement", "item"):
                    if k in x:
                        pilha.append(x[k])
    return out


def texto(x):
    if isinstance(x, list):
        x = x[0] if x else ""
    if isinstance(x, dict):
        return x.get("name") or x.get("streetAddress") or ""
    return str(x or "")


def precos_bilhetes(ofs, b=""):
    """Preço e estado dos bilhetes a partir das ofertas schema.org (Offer/AggregateOffer).
    Devolve (texto, estado, mínimo): «12 €» ou «desde 12 €» quando há vários preços; estado «esgotado»
    (todas as ofertas SoldOut) ou «ultimos» (LimitedAvailability); mínimo 0 quer dizer entrada livre.
    Preços de 9999 € ou mais são marcadores das bilheteiras, não preços."""
    vals, estados = [], []
    for o in ofs:
        for k in ("price", "lowPrice", "highPrice"):
            try:
                v = float(str(o.get(k, "")).replace(",", ".").replace("€", "").strip())
            except ValueError:
                continue
            if 0 <= v < 9999:
                vals.append(v)
        a = str(o.get("availability", "")).rsplit("/", 1)[-1].lower()
        if a:
            estados.append(a)
    if not b and estados and all(a in ("soldout", "outofstock") for a in estados):
        b = "esgotado"
    elif not b and any(a == "limitedavailability" for a in estados):
        b = "ultimos"
    if not vals:
        return "", b, None
    pos = [v for v in vals if v > 0]
    if not pos:
        return "", b, 0.0
    lo = min(pos)
    txt = (f"{lo:.0f}" if lo == int(lo) else f"{lo:.2f}".replace(".", ",")) + " €"
    return ("desde " + txt if max(pos) > lo else txt), b, lo


def evento(e, cidades, hoje, limite):
    d = str(e.get("startDate", ""))[:10]
    if not re.match(r"\d{4}-\d{2}-\d{2}$", d) or d < hoje or d > limite:
        return None
    h = re.search(r"T(\d{2}):(\d{2})", str(e.get("startDate", "")))
    loc = e.get("location") or {}
    if isinstance(loc, list):
        loc = loc[0] if loc else {}
    if not isinstance(loc, dict):
        loc = {"name": str(loc)}
    adr = loc.get("address") or {}
    if isinstance(adr, str):
        adr = {"streetAddress": adr}
    pais = norm(texto(adr.get("addressCountry")))
    terra = texto(adr.get("addressLocality")) or texto(adr.get("streetAddress"))
    geo = loc.get("geo") or {}
    try:
        lat, lon = float(geo.get("latitude")), float(geo.get("longitude"))
    except Exception:
        lat = lon = None
    em_pt = pais in PT_PAIS or (lat is not None and 36.8 < lat < 42.2 and -9.6 < lon < -6.1) \
        or (lat is not None and (32.3 < lat < 33.2 or 36.9 < lat < 39.8) and -31.5 < lon < -16.2)
    cid = None
    for campo in (terra, texto(loc.get("name")), texto(adr.get("streetAddress"))):
        n = norm(campo)
        for c in cidades:
            if re.search(rf"(^|[^a-z]){re.escape(c)}([^a-z]|$)", n):
                cid = c; break
        if cid: break
    if not em_pt and not (cid and pais in ("", *PT_PAIS)):
        return None
    if lat is None and cid:
        lat, lon = cidades[cid]
    if lat is None:
        return None
    ofs = e.get("offers") or {}
    ofs = [o for o in (ofs if isinstance(ofs, list) else [ofs]) if isinstance(o, dict)]
    of = ofs[0] if ofs else {}
    preco, bilhetes, minimo = precos_bilhetes(ofs, e.get("_b", ""))
    gratis = 1 if minimo == 0 or re.search(r"grat|livre|free", norm(str(e.get("isAccessibleForFree", "")) + " " + str(e.get("name", "")))) else 0
    if str(e.get("isAccessibleForFree", "")).lower() == "true":
        gratis = 1
    return {"n": str(e.get("name") or "")[:160], "d": d, "h": f"{h.group(1)}h{h.group(2)}" if h and h.group(1) != "00" else "",
            "sala": texto(loc.get("name"))[:120] or (terra or "")[:80], "cidade": (terra or cid or "").strip()[:60],
            "lat": round(lat, 5), "lon": round(lon, 5), "p": "" if gratis else preco, "g": gratis, "b": "" if gratis else bilhetes,
            "u": str(e.get("url") or of.get("url", "") if isinstance(of, dict) else e.get("url") or "")[:300]}


def ler_site(slug_, url, cidades, hoje, limite):
    vistos, evs = set(), []
    try:
        html, final = obter(url)
    except Exception as e:
        return slug_, None, f"{type(e).__name__}"
    paginas = [(final, html)]
    p = Ligacoes()
    try:
        p.feed(html)
    except Exception:
        pass
    base = urllib.parse.urlparse(final).netloc
    cands = []
    for href, txt in p.links:
        u = urllib.parse.urljoin(final, href or "")
        if urllib.parse.urlparse(u).netloc != base or u in vistos or u == final:
            continue
        if PALAVRAS.search(u.rsplit("/", 1)[-1] + " " + txt):
            cands.append(u); vistos.add(u)
    for u in cands[:2]:
        try:
            paginas.append((u, obter(u)[0]))
        except Exception:
            pass
    for u, h in paginas:
        for e in jsonld(h):
            x = evento(e, cidades, hoje, limite)
            if x:
                if not x["u"]:
                    x["u"] = u
                evs.append(x)
    unicos = {(x["d"], norm(x["sala"])): x for x in evs}
    return slug_, list(unicos.values()), "ok"


def main():
    with open(os.path.join(DADOS, "artistas.json"), encoding="utf-8") as f:
        A = json.load(f)["artistas"]
    with open(os.path.join(DADOS, "concertos.json"), encoding="utf-8") as f:
        salas = json.load(f)["salas"]
    # centro aproximado de cada terra, a partir das salas que já conhecemos
    soma = {}
    for s in salas.values():
        if s.get("lat") and s.get("c"):
            k = norm(s["c"]); a = soma.setdefault(k, [0, 0, 0]); a[0] += s["lat"]; a[1] += s["lon"]; a[2] += 1
    cidades = {k: (v[0] / v[2], v[1] / v[2]) for k, v in soma.items() if len(k) >= 4}
    try:
        cache = json.load(open(os.path.join(DADOS, "_cache_sites.json"), encoding="utf-8"))
    except Exception:
        cache = {}
    hoje = date.today().isoformat(); limite = (date.today() + timedelta(days=400)).isoformat()
    sem7 = (date.today() - timedelta(days=7)).isoformat()
    sites = [(s, v["web"]) for s, v in A.items() if v.get("web", "").startswith("http") and not v.get("fim")
             and not re.search(r"facebook|instagram|youtube|myspace|spotify|bandcamp|soundcloud|twitter|tiktok|wikipedia", v["web"])]
    fila = [(s, u) for s, u in sites if cache.get(s, {}).get("visto", "") < sem7 or cache.get(s, {}).get("evs")]
    fila = fila[:MAX_SITES]
    diz(f"Sites dos músicos: {len(sites)} no total, {len(fila)} a ler hoje")
    feitos = com = 0
    with cf.ThreadPoolExecutor(max_workers=10) as ex:
        futs = [ex.submit(ler_site, s, u, cidades, hoje, limite) for s, u in fila]
        for fu in cf.as_completed(futs):
            s, evs, estado = fu.result()
            feitos += 1
            if evs is not None:
                cache[s] = {"visto": hoje, "evs": evs}
                com += bool(evs)
            else:
                cache.setdefault(s, {})["visto"] = hoje
                cache[s].setdefault("evs", [])
            if feitos % 50 == 0 or feitos == len(fila):
                diz(f"  {feitos}/{len(fila)} sites lidos, {com} com concertos em Portugal")
    # montar os concertos para o site
    conc, sl = [], {}
    for s, v in cache.items():
        if s not in A:
            continue
        for x in v.get("evs", []):
            if x["d"] < hoje:
                continue
            k = "m" + hashlib.md5(f"{norm(x['sala'])}|{x['lat']:.3f}|{x['lon']:.3f}".encode()).hexdigest()[:10]
            if k not in sl:
                perto = min((v2 for v2 in salas.values() if v2.get("lat")), key=lambda v2: (v2["lat"] - x["lat"]) ** 2 + (v2["lon"] - x["lon"]) ** 2, default={})
                sl[k] = {"n": x["sala"] or x["cidade"], "c": x["cidade"] or perto.get("c", ""), "lat": x["lat"], "lon": x["lon"],
                         "dist": perto.get("dist", ""), "web": "", "mor": ""}
            conc.append({"n": x["n"] or A[s]["n"], "s": "", "c": [], "l": k, "d": [x["d"]], "h": x["h"], "p": x["p"], "g": x["g"], **({"b": x["b"]} if x.get("b") else {}),
                         "a": [s], "i": "", "pg": "", "u": x["u"], "f": "site do músico"})
    with open(os.path.join(DADOS, "_cache_sites.json"), "w", encoding="utf-8") as f:
        json.dump(cache, f, ensure_ascii=False, separators=(",", ":"))
    with open(os.path.join(DADOS, "concertos_musicos.json"), "w", encoding="utf-8") as f:
        json.dump({"gerado": hoje, "salas": sl, "concertos": conc}, f, ensure_ascii=False, separators=(",", ":"))
    diz(f"Pronto: {len(conc)} concertos tirados dos sites de {sum(1 for v in cache.values() if v.get('evs'))} músicos.")


if __name__ == "__main__":
    main()
