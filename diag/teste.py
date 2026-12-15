import json, os, re, sys, time, hashlib, concurrent.futures as cf
sys.path.insert(0, "scripts")
import agendas_fontes as af
import agendas_navegador as an
from datetime import date, timedelta
os.makedirs("out/html", exist_ok=True)
salas, cidades, fontes, cache = af.carregar()
limite = (date.today() + timedelta(days=300)).isoformat()
NOMES = set(json.load(open("diag/nomes.json")))
alvo = {k: f for k, f in fontes.items() if f["n"] in NOMES}
res = {}
def um(k):
    t0 = time.time(); k, evs, est = af.ler(k, alvo[k], cidades, limite)
    return k, evs, est, time.time() - t0
with cf.ThreadPoolExecutor(8) as ex:
    for k, evs, est, t in ex.map(um, alvo):
        f = alvo[k]
        res[f["n"]] = {"n": len(evs or []), "estado": est, "t": int(t), "ex": [(x["d"], x["h"], x["n"][:70], x["sala"][:30], x["cidade"]) for x in (evs or [])[:6]]}
        print(f["n"], len(evs or []), est, int(t), res[f["n"]]["ex"][:2], flush=True)
def slug(u): return re.sub(r"[^a-z0-9]+", "-", u.lower().split("//")[-1])[:60] + "-" + hashlib.md5(u.encode()).hexdigest()[:4]
from playwright.sync_api import sync_playwright
with sync_playwright() as p:
    b = p.chromium.launch()
    ctx = b.new_context(user_agent=af.am.UA, locale="pt-PT", viewport={"width": 1280, "height": 900})
    for k, f in alvo.items():
        if res[f["n"]]["n"] or f.get("leitor"):
            continue
        ags = f.get("agenda") or f["web"]
        ags = [ags] if isinstance(ags, str) else ags
        terra = "" if f.get("nacional") else f.get("cidade")
        tot = []
        for u in ags[:2]:
            pg = ctx.new_page()
            try:
                h, u2 = an.ler_pagina(pg, u)
                open(f"out/html/{slug(u)}.js.html", "w").write(h)
                br = af.jsonld(h) or af.microdados(h, u2) or af.agenda_texto(h, u2, terra) or an.eventos_da_pagina(pg, terra) or af.eventos_por_ligacoes(h, u2, terra)
                tot += br
            except Exception as e:
                print("  nav falhou", u, e)
            pg.close()
            try:
                open(f"out/html/{slug(u)}.raw.html", "w").write(af.obter(u, 30)[0])
            except Exception as e:
                print("  raw falhou", u, e)
        evs = af.filtrar(tot, f, cidades, limite, ags[0]) if tot else []
        res[f["n"]]["nav"] = len(evs); res[f["n"]]["nav_brutos"] = len(tot)
        res[f["n"]]["nav_ex"] = [(x["d"], x["n"][:70]) for x in evs[:5]]
        res[f["n"]]["brutos_ex"] = [(e.get("startDate"), str(e.get("name"))[:60]) for e in tot[:6]]
        print("NAV", f["n"], len(tot), len(evs), res[f["n"]]["nav_ex"][:2], flush=True)
    b.close()
# songkick: que zonas são portuguesas
sk = {}
for i in range(31790, 31830):
    try:
        h, u = af.obter(f"https://www.songkick.com/metro-areas/{i}", 20)
        t = re.search(r"<title>(.*?)</title>", h, re.S)
        sk[i] = [u, t[1].strip()[:80] if t else "", len(af.jsonld(h))]
    except Exception as e:
        sk[i] = str(e)[:60]
    print("SK", i, sk[i], flush=True)
res["_songkick"] = sk
for u in json.load(open("diag/extra.json")):
    try:
        open(f"out/html/{slug(u)}.raw.html", "w").write(af.obter(u, 30)[0]); print("EXTRA ok", u)
    except Exception as e:
        print("EXTRA falhou", u, e)
json.dump(res, open("out/res.json", "w"), ensure_ascii=False, indent=1)
