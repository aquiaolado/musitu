#!/usr/bin/env python3
"""Concertos passados e alinhamentos (as músicas tocadas) de cada músico, a partir do setlist.fm.

Precisa da chave gratuita da API do setlist.fm no segredo SETLISTFM_KEY (sem chave, não faz nada).
O setlist.fm deixa 2 pedidos por segundo e cerca de 1440 por dia: lê por rotação até ALIN_MAX pedidos.
Ordem: músicos nunca lidos com mais notoriedade primeiro; quem tem alinhamentos volta ao fim de 14 dias
(7 se tem concertos marcados), quem não tem nada volta ao fim de 120 dias.

Grava data/alinhamentos/NN.json (NN = soma dos códigos das letras do slug % 32, como data/historia)
  {slug: {n: total no setlist.fm, l: [[data, sala, terra, país, digressão, endereço (sem https://www.setlist.fm/setlist/), [[encore, [música | [música, original de]]], …]], …]}}
e a memória em data/_cache_alinhamentos.json.
"""
import json, os, time, urllib.error, urllib.request
from datetime import date, timedelta

DADOS = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "data")
KEY = os.environ.get("SETLISTFM_KEY", "").strip()
MAX = int(os.environ.get("ALIN_MAX", "1300"))
SO = [s.strip() for s in os.environ.get("ALIN_SO", "").split(",") if s.strip()]


def diz(t):
    print(t, flush=True)


def ler(n, vazio):
    try:
        return json.load(open(os.path.join(DADOS, n), encoding="utf-8"))
    except Exception:
        return vazio


def grava(n, x):
    p = os.path.join(DADOS, n); os.makedirs(os.path.dirname(p), exist_ok=True)
    json.dump(x, open(p + ".tmp", "w", encoding="utf-8"), ensure_ascii=False, separators=(",", ":"), sort_keys=True)
    os.replace(p + ".tmp", p)


def parte(s):
    return "%02d" % (sum(ord(c) for c in s) % 32)


def pedir(url):
    req = urllib.request.Request(url, headers={"x-api-key": KEY, "Accept": "application/json", "Accept-Language": "pt",
                                               "User-Agent": "Musitu/1.0 (https://musitu.pt)"})
    for i in range(3):
        try:
            with urllib.request.urlopen(req, timeout=40) as r:
                return json.loads(r.read().decode("utf-8"))
        except urllib.error.HTTPError as e:
            if e.code == 404:
                return {}
            if e.code == 429 and i < 2:
                time.sleep(5 * (i + 1)); continue
            raise


def resumo(s):
    d = s.get("eventDate", "")  # dd-MM-aaaa
    if len(d) != 10:
        return None
    iso = f"{d[6:]}-{d[3:5]}-{d[:2]}"
    v = s.get("venue") or {}; c = v.get("city") or {}
    sets = []
    for st in (s.get("sets") or {}).get("set", []) or []:
        mus = []
        for m in st.get("song", []) or []:
            n = (m.get("name") or "").strip()
            if not n or m.get("tape"):
                continue
            cov = (m.get("cover") or {}).get("name")
            mus.append([n[:120], cov[:80]] if cov else n[:120])
        if mus:
            sets.append([int(st.get("encore") or 0), mus])
    return [iso, (v.get("name") or "")[:100], (c.get("name") or "")[:60], ((c.get("country") or {}).get("code") or ""),
            ((s.get("tour") or {}).get("name") or "")[:80], (s.get("url") or "").replace("https://www.setlist.fm/setlist/", ""), sets]


def main():
    if not KEY:
        diz("setlist.fm: sem SETLISTFM_KEY, fica para quando houver chave."); return
    art = ler("artistas.json", {}).get("artistas", {})
    ordem = ler("ordem.json", {}).get("o", {})
    cache = ler("_cache_alinhamentos.json", {})
    com_datas = set()
    for f in ("concertos.json", "concertos_fontes.json", "concertos_musicos.json"):
        x = ler(f, {})
        for c in x.get("concertos", []) if isinstance(x, dict) else []:
            com_datas.update(c.get("a") or [])
    com_datas.update(ler("arquivo.json", {}).keys())  # quem já tocou desde que o Musitu guarda
    hoje = date.today()
    def vencido(s):
        c = cache.get(s)
        if not c: return True
        dias = (7 if s in com_datas else 14) if c[1] else 120
        return c[0] < (hoje - timedelta(days=dias)).isoformat()
    cand = [s for s, v in art.items() if v.get("mb") and (s in SO if SO else vencido(s))]
    cand.sort(key=lambda s: (s in cache, -(s in com_datas), -(ordem.get(s, [0])[0] or 0)))
    diz(f"setlist.fm: {len(cand)} músicos por ler; leio até {MAX}.")
    partes, feitos, com = {}, 0, 0
    for s in cand[:MAX]:
        try:
            d = pedir(f"https://api.setlist.fm/rest/1.0/artist/{art[s]['mb']}/setlists?p=1")
        except Exception as e:
            diz(f"  parou em {s}: {e}"); break
        time.sleep(0.6)
        feitos += 1
        l = [r for r in (resumo(x) for x in d.get("setlist", []) or []) if r and r[0] <= hoje.isoformat()]
        p = parte(s)
        if p not in partes:
            partes[p] = ler(f"alinhamentos/{p}.json", {})
        if l:
            partes[p][s] = {"n": d.get("total", len(l)), "l": l}; com += 1
        else:
            partes[p].pop(s, None)
        cache[s] = [hoje.isoformat(), 1 if l else 0]
        if feitos % 100 == 0:
            diz(f"  {feitos} lidos, {com} com concertos")
    for p, x in partes.items():
        grava(f"alinhamentos/{p}.json", x)
    grava("_cache_alinhamentos.json", cache)
    diz(f"setlist.fm: lidos {feitos}, {com} com concertos no setlist.fm. No total: {sum(1 for c in cache.values() if c[1])} músicos com alinhamentos.")


if __name__ == "__main__":
    main()
