mkdir -p out
U="Mozilla/5.0 (X11; Linux x86_64) Chrome/131.0"
{
for p in manifest.webmanifest "push.php?chave" sw.js icone-512.png icone-maskable-512.png icone-badge.png perto; do curl -s -m 30 -A "$U" -o /dev/null -w "$p %{http_code} %{size_download} %{content_type}\n" "https://musitu.pt/$p"; done
curl -s -m 30 -A "$U" "https://musitu.pt/" | grep -o 'app.js?v=[0-9]*\|binstalar'
curl -s -m 30 -A "$U" "https://musitu.pt/push.php?chave"; echo
# servidor assina e envia: um endereço inventado do Google deve dar 410 (403 seria assinatura má)
curl -s -m 30 -A "$U" -H 'Content-Type: application/json' -d '{"acao":"ligar","sub":{"endpoint":"https://fcm.googleapis.com/fcm/send/diag:teste"},"a":[]}' https://musitu.pt/push.php; echo
curl -s -m 30 -A "$U" -o /dev/null -w "notificar.php %{http_code}\n" https://musitu.pt/notificar.php
} > out/site.txt 2>&1
cat > out/t.py <<'PY'
import asyncio
from playwright.async_api import async_playwright
async def main():
    async with async_playwright() as p:
        b = await p.chromium.launch()
        for w, h, n in [(1280, 800, "pc"), (390, 844, "tel")]:
            c = await b.new_context(viewport={"width": w, "height": h}, permissions=["geolocation"], geolocation={"latitude": 38.7369, "longitude": -9.1427}, locale="pt-PT")
            pg = await c.new_page(); erros = []
            pg.on("pageerror", lambda e: erros.append(str(e)))
            await pg.goto("https://musitu.pt/#inicio", wait_until="domcontentloaded"); await pg.wait_for_selector("#ini-perto", timeout=60000); await pg.wait_for_timeout(2500)
            print(n, await pg.get_attribute("#ini-perto", "aria-pressed"), await pg.text_content(".pc h2"), erros)
            await pg.screenshot(path=f"out/{n}.png")
            if n == "tel":
                await pg.goto("https://musitu.pt/xutos-e-pontapes", wait_until="domcontentloaded"); await pg.wait_for_selector(".ficha .botoes", timeout=60000)
                print("ficha", await pg.eval_on_selector_all(".ficha .botoes button", "b => b.slice(0,3).map(x => x.textContent.trim())"))
                await pg.goto("https://musitu.pt/perto", wait_until="domcontentloaded"); await pg.wait_for_timeout(4000)
                print("perto", pg.url, await pg.text_content("#c-agenda"))
                sw = await pg.evaluate("navigator.serviceWorker.getRegistration().then(r => r && r.active && r.active.scriptURL)")
                print("sw", sw)
            await c.close()
        await b.close()
asyncio.run(main())
PY
python3 out/t.py >> out/site.txt 2>&1
cat out/site.txt
