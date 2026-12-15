import sys, os, re, json
sys.path.insert(0, "scripts")
import agendas_fontes as af
from agendas_musicos import jsonld, obter
os.makedirs("out/html", exist_ok=True)
def guarda(nome, h): open(f"out/html/{nome}", "w").write(h)
# BOL
for i, u in enumerate(["https://www.bol.pt/musica_festivais", "https://www.bol.pt/Comprar/Bilhetes/Lista", "https://www.bol.pt"]):
    try:
        h = obter(u, timeout=30)[0]; guarda(f"bol{i}.html", h)
        evs = jsonld(h)
        print("BOL", u, len(h), "jsonld", len(evs))
        for e in evs[:40]:
            print("  ", json.dumps({k: e.get(k) for k in ("name", "startDate", "offers", "eventStatus", "url")}, ensure_ascii=False)[:500])
        for m in list(re.finditer(r"(?i)esgot|[úu]ltimos bilhetes|soldout|sold out|LimitedAvail", h))[:15]:
            print("   ctx:", re.sub(r"\s+", " ", h[max(0, m.start()-200):m.end()+100]))
        # algumas páginas de eventos
        ls = list(dict.fromkeys(re.findall(r'href="(/Comprar/Bilhetes/[^"]+)"', h)))[:6]
        for j, l in enumerate(ls):
            try:
                h2 = obter("https://www.bol.pt" + l, timeout=30)[0]; guarda(f"bol{i}-ev{j}.html", h2)
                print("  EV", l, [json.dumps(e.get("offers"), ensure_ascii=False)[:300] for e in jsonld(h2)][:3])
                for m in list(re.finditer(r"(?i)esgot|[úu]ltimos|soldout|LimitedAvail|pre[çc]o", h2))[:8]:
                    print("     ctx:", re.sub(r"\s+", " ", h2[max(0, m.start()-150):m.end()+80]))
            except Exception as e: print("  EV falhou", l, e)
    except Exception as e:
        print("BOL falhou", u, e)
# Ticketline
try:
    h = obter("https://www.ticketline.pt/pesquisa/?month=1&year=2027&page=0", timeout=30)[0]; guarda("tl.html", h)
    print("TL", len(h))
    for m in list(re.finditer(r"(?i)esgot|[úu]ltimos|soldout|LimitedAvail|price|pre[çc]o", h))[:20]:
        print("   ctx:", re.sub(r"\s+", " ", h[max(0, m.start()-200):m.end()+100]))
    evs = af.microdados(h, "https://www.ticketline.pt")
    for k, e in enumerate(evs[:5]):
        h2 = obter(e["url"], timeout=30)[0]; guarda(f"tl-ev{k}.html", h2)
        print(" TLEV", e["url"], [json.dumps(x.get("offers"), ensure_ascii=False)[:300] for x in jsonld(h2)][:3])
        for m in list(re.finditer(r"(?i)esgot|[úu]ltimos|soldout|LimitedAvail|pre[çc]o|€", h2))[:12]:
            print("     ctx:", re.sub(r"\s+", " ", h2[max(0, m.start()-150):m.end()+80]))
    # procurar esgotados explicitamente
    h3 = obter("https://www.ticketline.pt/pesquisa/?query=esgotado", timeout=30)[0]; guarda("tl-esg.html", h3)
except Exception as e:
    print("TL falhou", e)
