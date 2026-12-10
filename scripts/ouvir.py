#!/usr/bin/env python3
"""Onde ouvir cada músico: Spotify, Bandcamp, YouTube, Apple Music, Deezer e SoundCloud.

Junta três fontes:
  1. o que já está em data/artistas.json (sp, bc, yt);
  2. a Wikidata (um pedido por cada 150 músicos, rápido);
  3. as ligações da MusicBrainz de cada músico (1 pedido por segundo, por rotação:
     cada dia lê os que nunca foram lidos ou foram lidos há mais tempo, até OUVIR_MINUTOS).

Grava data/ouvir.json = {slug: {sp, bc, yt, am, dz, sc}} e a memória em data/_cache_ouvir.json.
"""
import json, os, re, sys, time, urllib.error, urllib.parse, urllib.request
from datetime import date

DADOS = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "data")
UA = "Musitu/1.0 (https://musitu.pt; ligacoes para ouvir) python-urllib"
MINUTOS = float(os.environ.get("OUVIR_MINUTOS", "25"))
SO_CACHE = os.environ.get("OUVIR_SO_CACHE") == "1"
CHAVES = ("sp", "bc", "yt", "am", "dz", "sc")
WDP = {"sp": "P1902", "bc": "P3283", "yt": "P2397", "am": "P2850", "dz": "P2722", "sc": "P3040"}


def diz(t):
    print(t, flush=True)


def ler(n, vazio):
    try:
        return json.load(open(os.path.join(DADOS, n), encoding="utf-8"))
    except Exception:
        return vazio


def grava(n, x):
    tmp = os.path.join(DADOS, n + ".tmp")
    json.dump(x, open(tmp, "w", encoding="utf-8"), ensure_ascii=False, separators=(",", ":"), sort_keys=True)
    os.replace(tmp, os.path.join(DADOS, n))


def obter(url, timeout=60):
    req = urllib.request.Request(url, headers={"User-Agent": UA, "Accept": "application/json"})
    with urllib.request.urlopen(req, timeout=timeout) as r:
        return json.loads(r.read().decode("utf-8"))


def de_url(u):
    """Uma ligação qualquer → (chave, valor) se for de um sítio onde se ouve música."""
    m = re.search(r"open\.spotify\.com/(?:intl-[a-z]+/)?artist/([A-Za-z0-9]{22})", u)
    if m: return "sp", m.group(1)
    m = re.search(r"https?://([a-z0-9-]+)\.bandcamp\.com", u)
    if m and m.group(1) not in ("daily", "www"): return "bc", m.group(1)
    m = re.search(r"youtube\.com/channel/(UC[A-Za-z0-9_-]{22})", u)
    if m: return "yt", m.group(1)
    if re.search(r"youtube\.com/(@|c/|user/)[^/?#]+", u): return "yt", re.sub(r"[?#].*$", "", u.replace("http://", "https://"))
    m = re.search(r"music\.apple\.com/.*?/artist/(?:[^/]+/)?(\d+)", u) or re.search(r"itunes\.apple\.com/.*?/artist/(?:[^/]+/)?id(\d+)", u)
    if m: return "am", m.group(1)
    m = re.search(r"deezer\.com/(?:[a-z]{2}/)?artist/(\d+)", u)
    if m: return "dz", m.group(1)
    m = re.search(r"soundcloud\.com/([A-Za-z0-9_-]+)/?$", u)
    if m and m.group(1) not in ("discover", "search", "stream"): return "sc", m.group(1)
    return None


def wikidata(qids):
    out = {}
    qids = sorted(set(q for q in qids if re.fullmatch(r"Q\d+", q or "")))
    for i in range(0, len(qids), 150):
        lote = qids[i:i + 150]
        sel = " ".join(f"(SAMPLE(?{k}) AS ?{k}_)" for k in WDP)
        opt = " ".join(f"OPTIONAL{{?a wdt:{p} ?{k}}}" for k, p in WDP.items())
        q = f"SELECT ?a {sel} WHERE {{ VALUES ?a {{{' '.join('wd:' + x for x in lote)}}} {opt} }} GROUP BY ?a"
        try:
            d = obter("https://query.wikidata.org/sparql?format=json&query=" + urllib.parse.quote(q), timeout=90)
            for b in d["results"]["bindings"]:
                l = {k: b[k + "_"]["value"] for k in WDP if k + "_" in b}
                if l: out[b["a"]["value"].rsplit("/", 1)[1]] = l
        except Exception as e:
            diz(f"  Wikidata falhou neste lote ({e})")
        time.sleep(1.5)
    return out


def main():
    art = ler("artistas.json", {"artistas": {}})["artistas"]
    cache = ler("_cache_ouvir.json", {"mb": {}, "wd": {}})
    cache.setdefault("mb", {}); cache.setdefault("wd", {})
    hoje = date.today().isoformat()

    if not SO_CACHE:
        diz(f"Wikidata: ligações para ouvir de {sum(1 for v in art.values() if v.get('q'))} músicos…")
        wd = wikidata([v.get("q") for v in art.values()])
        if wd: cache["wd"] = wd
        diz(f"  {len(cache['wd'])} com alguma ligação")

        # MusicBrainz por rotação: primeiro os nunca lidos, depois os mais antigos (relidos ao fim de 60 dias)
        mbs = sorted({v["mb"] for v in art.values() if v.get("mb")}, key=lambda m: cache["mb"].get(m, {}).get("t", ""))
        mbs = [m for m in mbs if cache["mb"].get(m, {}).get("t", "") < date.fromordinal(date.today().toordinal() - 60).isoformat()]
        fim, lidos, falhas = time.time() + MINUTOS * 60, 0, 0
        diz(f"MusicBrainz: {len(mbs)} por ler (até {MINUTOS:.0f} min)…")
        for m in mbs:
            if time.time() > fim or falhas >= 20:
                break
            time.sleep(1.5)  # regra da MusicBrainz: no máximo 1 pedido por segundo (com folga, o IP do GitHub é partilhado)
            try:
                d = obter(f"https://musicbrainz.org/ws/2/artist/{m}?inc=url-rels&fmt=json", timeout=30)
            except urllib.error.HTTPError as e:
                if e.code == 404:
                    cache["mb"][m] = {"t": hoje, "l": {}}
                else:  # 503 = ocupada ou demasiados pedidos: espera cada vez mais
                    falhas += 1; diz(f"  MusicBrainz respondeu {e.code}; espera {15 * falhas} s"); time.sleep(15 * falhas)
                continue
            except Exception as e:
                falhas += 1; diz(f"  falhou ({e}); espera {15 * falhas} s"); time.sleep(15 * falhas); continue
            falhas = max(0, falhas - 1)
            l = {}
            for r in d.get("relations", []):
                if r.get("ended"):
                    continue
                x = de_url((r.get("url") or {}).get("resource", ""))
                if x: l.setdefault(*x)
            cache["mb"][m] = {"t": hoje, "l": l}
            lidos += 1
            if lidos % 200 == 0:
                diz(f"  {lidos} lidos"); grava("_cache_ouvir.json", cache)
        diz(f"  {lidos} lidos hoje, {len(cache['mb'])} na memória")
        grava("_cache_ouvir.json", cache)

    out = {}
    for s, v in art.items():
        l = {}
        for k in ("sp", "bc", "yt"):
            if v.get(k): l[k] = v[k]
        for fonte in (cache["wd"].get(v.get("q") or "", {}), cache["mb"].get(v.get("mb") or "", {}).get("l", {})):
            for k, x in fonte.items():
                if k in CHAVES and x: l.setdefault(k, x)
        if l: out[s] = l
    grava("ouvir.json", out)
    cont = {k: sum(1 for l in out.values() if k in l) for k in CHAVES}
    diz(f"Ouvir: {len(out)} músicos com pelo menos uma ligação · " + ", ".join(f"{k} {n}" for k, n in cont.items()))


if __name__ == "__main__":
    sys.exit(main())
