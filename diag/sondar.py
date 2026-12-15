"""Guarda o HTML (cru e com JavaScript) e os JSON pedidos pela página, para estudar cada site."""
import json, os, re, sys, time, urllib.parse, hashlib
sys.path.insert(0, "scripts")
import agendas_fontes as af
from agendas_navegador import candidatos_agenda
from playwright.sync_api import sync_playwright
alvos = json.load(open("diag/alvos.json"))
os.makedirs("out", exist_ok=True)
res = {}
def slug(u): return re.sub(r"[^a-z0-9]+", "-", u.lower().split("//")[-1])[:60] + "-" + hashlib.md5(u.encode()).hexdigest()[:4]
with sync_playwright() as p:
    br = p.chromium.launch()
    ctx = br.new_context(user_agent=af.am.UA.replace(" Musitu/1.0", ""), locale="pt-PT")
    for a in alvos:
        u = a if isinstance(a, str) else a["web"]
        info = {"u": u}
        try:
            h, final = af.obter(u, timeout=30)
            info["raw"] = len(h); info["final"] = final
            open(f"out/{slug(u)}.raw.html", "w").write(h)
            info["cands"] = candidatos_agenda(h, final)[:8]
        except Exception as e:
            info["raw_err"] = f"{type(e).__name__} {e}"[:200]
        pg = ctx.new_page(); xhr = []
        def resp(r):
            try:
                ct = r.headers.get("content-type", "")
                if ("json" in ct or "ical" in ct) and len(xhr) < 40:
                    xhr.append({"u": r.url, "s": r.status, "b": r.text()[:20000]})
            except Exception:
                pass
        pg.on("response", resp)
        try:
            pg.goto(u, timeout=45000, wait_until="domcontentloaded"); pg.wait_for_timeout(6000)
            open(f"out/{slug(u)}.js.html", "w").write(pg.content()); info["js"] = pg.url
        except Exception as e:
            info["js_err"] = f"{type(e).__name__} {e}"[:200]
        json.dump(xhr, open(f"out/{slug(u)}.xhr.json", "w"), ensure_ascii=False)
        info["xhr"] = len(xhr)
        pg.close()
        res[u] = info; print(json.dumps(info, ensure_ascii=False)[:300], flush=True)
    br.close()
json.dump(res, open("out/indice.json", "w"), ensure_ascii=False, indent=1)
