import json, sys, time, re
sys.path.insert(0, "scripts")
import agendas_fontes as af
from datetime import date, timedelta
salas, cidades, fontes, cache = af.carregar()
limite = (date.today() + timedelta(days=300)).isoformat()
res = {}
for f in json.load(open("diag/candidatos.json")):
    t0 = time.time()
    try:
        h, final = af.obter(f["web"])
        tit = re.search(r"<title[^>]*>(.*?)</title>", h, re.S | re.I)
        tit = re.sub(r"\s+", " ", tit[1]).strip()[:80] if tit else ""
        ok = "ok"
    except Exception as e:
        final, tit, ok = "", "", f"erro {type(e).__name__} {str(e)[:80]}"
    k, evs, estado = af.ler("f:" + f["web"], f, cidades, limite)
    res[f["web"]] = {"n": f["n"], "ok": ok, "final": final, "titulo": tit, "evs": len(evs or []), "estado": estado, "ex": [(x["d"], x["n"][:60]) for x in (evs or [])[:4]]}
    print(f["n"], "|", ok, "|", final, "|", tit, "|", len(evs or []), estado, "|", res[f["web"]]["ex"][:2], f"{time.time()-t0:.0f}s", flush=True)
import os
os.makedirs("out", exist_ok=True)
json.dump(res, open("out/candidatos.json", "w"), ensure_ascii=False, indent=1)
