mkdir -p out
curl -s https://musitu.pt/ | grep -o 'app.js?v=[0-9]*' > out/site.txt
curl -s https://musitu.pt/assets/app.js | grep -c "segunda passagem" >> out/site.txt
curl -s https://musitu.pt/data/concertos_fontes.json | python3 -c "import json,sys; d=json.load(sys.stdin); print('fontes', d['gerado'], len(d['concertos']))" >> out/site.txt
python3 - <<'PY' >> out/site.txt
from playwright.sync_api import sync_playwright
with sync_playwright() as p:
    b = p.chromium.launch(); pg = b.new_page()
    erros = []; pg.on("pageerror", lambda e: erros.append(str(e)))
    pg.goto("https://musitu.pt/#agenda", wait_until="networkidle", timeout=60000); pg.wait_for_timeout(4000)
    print("agenda:", pg.evaluate("document.querySelector('#l-agenda') ? document.querySelector('#l-agenda').innerText.slice(0,600) : 'sem #l-agenda'"))
    print("total C:", pg.evaluate("typeof C !== 'undefined' ? C.length : 'C indisponível'"))
    print("erros:", erros)
    pg.screenshot(path="out/agenda.png")
    b.close()
PY
