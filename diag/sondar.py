"""Diagnóstico (temporário): abre páginas com Chromium e grava HTML, texto e respostas JSON."""
import json, os, re, sys
sys.path.insert(0, "scripts")
import agendas_fontes as af
import agendas_navegador as an
from playwright.sync_api import sync_playwright
alvos = json.load(open("diag/alvos.json"))
os.makedirs("out", exist_ok=True)
with sync_playwright() as p:
    b = p.chromium.launch()
    ctx = b.new_context(user_agent=af.am.UA, locale="pt-PT", viewport={"width": 1280, "height": 900})
    for nome, url in alvos:
        slug = re.sub(r"\W+", "_", nome)
        reg = {"nome": nome, "url": url}
        pg = ctx.new_page()
        js = []
        def resp(r, js=js):
            try:
                ct = r.headers.get("content-type", "")
                if r.request.resource_type in ("xhr", "fetch") or "json" in ct:
                    js.append({"u": r.url, "ct": ct, "m": r.request.method, "post": (r.request.post_data or "")[:500], "t": r.text()[:60000]})
            except Exception:
                pass
        pg.on("response", resp)
        try:
            html, final = an.ler_pagina(pg, url, 3000)
            reg["final"] = final
            open(f"out/{slug}.html", "w").write(html)
            open(f"out/{slug}.txt", "w").write(pg.evaluate("document.body.innerText"))
            reg["jsonld"] = len(af.am.jsonld(html)); reg["texto"] = len(af.agenda_texto(html, final, nome)); reg["ecra"] = len(an.eventos_da_pagina(pg, nome))
            reg["cands"] = an.candidatos_agenda(html, final)[:20]
        except Exception as e:
            reg["erro"] = repr(e)[:300]
        reg["json"] = js[:60]
        pg.close()
        json.dump(reg, open(f"out/{slug}.json", "w"), ensure_ascii=False, indent=1)
        print(nome, reg.get("erro", ""), reg.get("final"), reg.get("jsonld"), reg.get("texto"), reg.get("ecra"), len(js), flush=True)
    b.close()
