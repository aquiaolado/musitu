import json, re
from playwright.sync_api import sync_playwright
F = {"sbsr": "https://superbocksuperrock.pt/", "mil": "https://millisboa.com/", "primavera": "https://www.primaverasound.com/pt/porto/lineup", "emstock": "https://superbockemstock.pt/", "alive": "https://nosalive.com/cartaz/", "avante": "https://www.festadoavante.pcp.pt/2026/programa", "bonssons": "https://www.bonssons.pt/cartaz/", "f": "https://festivalf.pt/pt/menu/1017/cartaz.aspx", "fmm": "https://fmm.sines.pt/", "sudoeste": "https://meosudoeste.pt/", "med": "https://festivalmed.pt/", "iminente": "https://festivaliminente.pt/", "tremor": "https://www.tremor-azores.com/", "westway": "https://westwaylab.pt/", "termometro": "https://festivaltermometro.pt/", "coura": "https://www.paredesdecoura.com/", "rir": "https://rockinriolisboa.pt/pt/line-up"}
with sync_playwright() as p:
    b = p.chromium.launch(); pg = b.new_page(user_agent="Mozilla/5.0 (X11; Linux x86_64) Chrome/130 Safari/537.36 Musitu")
    for k, u in F.items():
        try:
            pg.goto(u, timeout=45000, wait_until="networkidle")
            txt = pg.inner_text("body")
            links = pg.eval_on_selector_all("a", "els => els.map(e => e.href)")
            open(f"out/nav_{k}.txt", "w").write(pg.url + "\n\n" + txt[:15000] + "\n\nLINKS\n" + "\n".join(sorted(set(links)))[:6000])
        except Exception as e:
            open(f"out/nav_{k}.txt", "w").write("ERR " + str(e)[:500])
    b.close()
