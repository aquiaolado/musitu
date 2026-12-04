"""Diagnóstico (temporário): abre agendas com Chromium e grava HTML, texto e pedidos JSON."""
import json, os, re, sys
sys.path.insert(0, "scripts")
import agendas_fontes as af
import agendas_navegador as an
from playwright.sync_api import sync_playwright
alvos = json.loads(os.environ.get("ALVOS", "[]"))
os.makedirs("out", exist_ok=True)
with sync_playwright() as p:
    b = p.chromium.launch()
    ctx = b.new_context(user_agent=af.am.UA, locale="pt-PT", viewport={"width": 1280, "height": 900})
    for nome, url in alvos:
        slug = re.sub(r"\W+", "_", nome)
        reg = {"nome": nome, "url": url, "paginas": []}
        pg = ctx.new_page()
        js = []
        def resp(r, js=js):
            try:
                ct = r.headers.get("content-type", "")
                if ("json" in ct or "calendar" in ct) and r.request.resource_type in ("xhr", "fetch", "document"):
                    js.append({"u": r.url, "t": r.text()[:1500]})
            except Exception:
                pass
        pg.on("response", resp)
        try:
            html, final = an.ler_pagina(pg, url, 1500)
            cands = an.candidatos_agenda(html, final)
            reg["final"] = final; reg["cands"] = cands[:15]
            open(f"out/{slug}_0.html", "w").write(html)
            for i, u in enumerate(cands[:2], 1):
                h2, u2 = an.ler_pagina(pg, u)
                open(f"out/{slug}_{i}.html", "w").write(h2)
                txt = pg.evaluate("document.body.innerText")
                open(f"out/{slug}_{i}.txt", "w").write(txt)
                reg["paginas"].append({"u": u, "final": u2, "jsonld": len(af.am.jsonld(h2)), "texto": len(af.agenda_texto(h2, u2, nome)), "ecra": len(an.eventos_da_pagina(pg, nome)), "brutos_ecra": pg.evaluate(an.JS_EVENTOS)[:8]})
        except Exception as e:
            reg["erro"] = repr(e)[:300]
        reg["json"] = js[:40]
        pg.close()
        json.dump(reg, open(f"out/{slug}.json", "w"), ensure_ascii=False, indent=1)
        print(nome, reg.get("erro", ""), [(x["u"], x["jsonld"], x["texto"], x["ecra"]) for x in reg["paginas"]], flush=True)
    b.close()
