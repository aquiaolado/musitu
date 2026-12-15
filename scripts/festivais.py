#!/usr/bin/env python3
"""Festivais de música em Portugal (páginas /festival/<nome> e /festivais do Musitu).

Parte de data/festivais_lista.json (lista feita à mão, com a fonte de cada data e cartaz) e junta-lhe:
  - a Wikidata: ano de fundação, fotografia, artigo da Wikipédia e site oficial;
  - os sites oficiais (com o navegador, porque muitos só mostram o cartaz com JavaScript): nomes do cartaz
    e datas da próxima edição, só quando a página fala desse ano.
Liga cada nome do cartaz à página do músico português no Musitu (data/artistas.json); os estrangeiros ficam
só com o nome. Nada é inventado: o que não se consegue ler fica como estava.

Grava data/festivais.json, que o site lê (seo.php e assets/app.js).
Uso: python3 scripts/festivais.py [--sem-rede] [--so slug1,slug2]
"""
import json, os, re, sys, unicodedata, urllib.parse, urllib.request
from datetime import date

RAIZ = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
DADOS = os.path.join(RAIZ, "data")
UA = "Musitu/1.0 (https://musitu.pt; festivais) python-urllib"
HOJE = date.today().isoformat()
MESES = {"jan": 1, "janeiro": 1, "january": 1, "fev": 2, "fevereiro": 2, "feb": 2, "february": 2, "mar": 3, "marco": 3, "march": 3,
         "abr": 4, "abril": 4, "apr": 4, "april": 4, "mai": 5, "maio": 5, "may": 5, "jun": 6, "junho": 6, "june": 6,
         "jul": 7, "julho": 7, "july": 7, "ago": 8, "agosto": 8, "aug": 8, "august": 8, "set": 9, "setembro": 9, "sep": 9, "sept": 9, "september": 9,
         "out": 10, "outubro": 10, "oct": 10, "october": 10, "nov": 11, "novembro": 11, "november": 11, "dez": 12, "dezembro": 12, "dec": 12, "december": 12}
PATROCINIOS = {"nos", "meo", "vodafone", "ageas", "edp", "sumol", "festival", "fest", "the", "de", "do", "da", "music", "musica"}
NAO_NOME = re.compile(r"\b(bilhetes?|tickets?|cookies?|programa|cartaz|line ?-?up|palco|stage|hor[áa]rios?|informa[çc]|contact|newsletter|comprar|buy|ver mais|ver todos|see all|"
                      r"saber mais|read more|imprensa|press|faq|campismo|camping|mapa|como chegar|parceiros|partners|politica|privacidade|termos|login|menu|"
                      r"inscri|voluntari|merch|loja|shop|contrabaix\w*|percussionist\w*|cantor\w*|compositor\w*|maestr\w*|designer|pianist\w*|violinist\w*|violoncelist\w*|guitarrist\w*|baterist\w*|diretor\w*|director\w*|produtor\w*|m[úu]sicos?|solist\w*|galeria|v[íi]deos?|not[íi]cias|news|sobre|about|edi[çc][õo]es|anteriores|artistas?|artists?|todos|all|dia \d|day \d)\b", re.I)


def diz(*a):
    print(*a, flush=True)


def norm(s):
    s = unicodedata.normalize("NFD", str(s or ""))
    return "".join(c for c in s if unicodedata.category(c) != "Mn").lower().strip()


def chave(s):
    return re.sub(r"[^a-z0-9]+", " ", norm(s)).strip()


def ler_json(nome, vazio):
    try:
        with open(os.path.join(DADOS, nome), encoding="utf-8") as f:
            return json.load(f)
    except Exception:
        return vazio


def gravar(nome, obj):
    with open(os.path.join(DADOS, nome), "w", encoding="utf-8") as f:
        json.dump(obj, f, ensure_ascii=False, separators=(",", ":"))


def pedir(url, dados=None, cab=None):
    r = urllib.request.Request(url, data=dados, headers={"User-Agent": UA, **(cab or {})})
    with urllib.request.urlopen(r, timeout=60) as f:
        return f.read().decode("utf-8", "replace")


# ------------------------------------------------------------------ Wikidata
def wikidata():
    q = """SELECT ?f ?fLabel ?site ?img ?ini ?wp (GROUP_CONCAT(DISTINCT ?alt; separator="|") AS ?alts) WHERE {
      ?f wdt:P31/wdt:P279* wd:Q868557; wdt:P17 wd:Q45.
      OPTIONAL { ?f wdt:P856 ?site } OPTIONAL { ?f wdt:P18 ?img } OPTIONAL { ?f wdt:P571 ?ini }
      OPTIONAL { ?wp schema:about ?f; schema:isPartOf <https://pt.wikipedia.org/> }
      OPTIONAL { ?f skos:altLabel ?alt FILTER(LANG(?alt) IN ("pt", "en")) }
      SERVICE wikibase:label { bd:serviceParam wikibase:language "pt,en". }
    } GROUP BY ?f ?fLabel ?site ?img ?ini ?wp"""
    try:
        txt = pedir("https://query.wikidata.org/sparql?" + urllib.parse.urlencode({"query": q, "format": "json"}), cab={"Accept": "application/sparql-results+json"})
        linhas = json.loads(txt)["results"]["bindings"]
    except Exception as e:
        diz(f"  Wikidata falhou ({str(e)[:80]})")
        return []
    r = {}
    for b in linhas:
        g = lambda k: b.get(k, {}).get("value", "")
        qid = g("f").rsplit("/", 1)[-1]
        x = r.setdefault(qid, {"q": qid, "n": g("fLabel"), "alts": set()})
        for a in g("alts").split("|"):
            if a:
                x["alts"].add(a)
        if g("site") and not x.get("site"):
            x["site"] = g("site")
        if g("img") and not x.get("img"):
            x["img"] = urllib.parse.unquote(g("img").rsplit("/", 1)[-1])
        if g("ini")[:4].isdigit() and not x.get("desde"):
            x["desde"] = int(g("ini")[:4])
        if g("wp") and not x.get("wp"):
            x["wp"] = urllib.parse.unquote(g("wp").rsplit("/", 1)[-1]).replace("_", " ")
    diz(f"  Wikidata: {len(r)} festivais de música em Portugal")
    return list(r.values())


def palavras(n):
    return {w for w in chave(n).split() if w not in PATROCINIOS and len(w) > 1}


def casar_wikidata(lista, wd):
    """O mesmo festival na Wikidata: o nome sem patrocinadores igual (ou um contido no outro, com 2+ palavras)."""
    for s, f in lista.items():
        if f.get("q"):
            continue
        p = palavras(f["n"])
        if not p:
            continue
        melhor = None
        for x in wd:
            for nome in [x["n"], *x["alts"]]:
                o = palavras(nome)
                if not o:
                    continue
                if o == p or (min(len(o), len(p)) >= 2 and (o <= p or p <= o)):
                    melhor = x
                    break
            if melhor:
                break
        if melhor:
            for k in ("q", "img", "desde", "wp"):
                if melhor.get(k) and not f.get(k):
                    f[k] = melhor[k]
            if melhor.get("site") and not f.get("site"):
                f["site"] = melhor["site"]


# ------------------------------------------------------------------ sites oficiais
def ano_alvo(f):
    """O ano da próxima edição: o da lista se ainda não acabou; senão este ano (até agosto) ou o próximo."""
    for y, e in sorted(f.get("ed", {}).items(), reverse=True):
        if fim_ed(e) >= HOJE:
            return y
    h = date.today()
    return str(h.year if h.month <= 8 else h.year + 1)


def fim_ed(e):
    if e.get("d"):
        return e["d"][-1]
    if e.get("dias"):
        return e["dias"][-1]
    if e.get("mes"):
        return e["mes"] + "-31"
    return ""


def datas_texto(txt, ano):
    """Datas da edição no texto da página: «8, 9 e 10 de julho de 2027», «8 a 10 JUL 2027», «08.07 – 10.07.2027»."""
    t = norm(txt)
    a = int(ano)
    cand = []
    mes = r"(jan(?:eiro|uary)?|fev(?:ereiro)?|feb(?:ruary)?|mar(?:co|ch)?|abr(?:il)?|apr(?:il)?|mai(?:o)?|may|jun(?:ho|e)?|jul(?:ho|y)?|ago(?:sto)?|aug(?:ust)?|set(?:embro)?|sep(?:t|tember)?|out(?:ubro)?|oct(?:ober)?|nov(?:embro|ember)?|dez(?:embro)?|dec(?:ember)?)\.?"
    # 8, 9 e 10 de julho (de) 2027 / 8 a 10 jul 2027 / 8-10 july 2027
    for m in re.finditer(rf"\b(\d{{1,2}})((?:\s*(?:,|e|a|-|–|—|/|and|to)\s*\d{{1,2}})+)\s*(?:de\s+)?{mes}\s*(?:de\s+|,\s*)?{a}\b", t):
        dias = [int(m.group(1))] + [int(x) for x in re.findall(r"\d{1,2}", m.group(2))]
        cand.append((MESES.get(m.group(3).rstrip("."), 0), dias[0], MESES.get(m.group(3).rstrip("."), 0), dias[-1]))
    # 30 julho a 2 agosto 2027
    for m in re.finditer(rf"\b(\d{{1,2}})\s*(?:de\s+)?{mes}\s*(?:a|-|–|—|to)\s*(\d{{1,2}})\s*(?:de\s+)?{mes}\s*(?:de\s+|,\s*)?{a}\b", t):
        cand.append((MESES.get(m.group(2).rstrip("."), 0), int(m.group(1)), MESES.get(m.group(4).rstrip("."), 0), int(m.group(3))))
    # 08.07 - 10.07.2027 / 08/07 a 10/07/2027
    for m in re.finditer(rf"\b(\d{{1,2}})[./](\d{{1,2}})\s*(?:a|-|–|—)\s*(\d{{1,2}})[./](\d{{1,2}})[./]{a}\b", t):
        cand.append((int(m.group(2)), int(m.group(1)), int(m.group(4)), int(m.group(3))))
    boas = []
    for m1, d1, m2, d2 in cand:
        try:
            i, f = date(a, m1, d1), date(a, m2, d2)
        except ValueError:
            continue
        if 0 <= (f - i).days <= 31:
            boas.append((i.isoformat(), f.isoformat()))
    if not boas:
        return None
    # a mais repetida (o mesmo intervalo aparece no topo e no rodapé)
    return list(max(set(boas), key=boas.count))


def nome_bom(t):
    t = re.sub(r"\s+", " ", (t or "")).strip(" -–·|•\t\n")
    if not (2 <= len(t) <= 40) or len(t.split()) > 6:
        return ""
    if NAO_NOME.search(t) or re.search(r"[.!?:]$|\d{1,2}[:hH]\d\d|\d\d[./]\d\d|^\d+$|^(sexta|s[áa]bado|domingo|segunda|ter[çc]a|quarta|quinta|friday|saturday|sunday)", t, re.I):
        return ""
    return t.title() if t.isupper() and len(t) > 4 and " " in t else t


def ler_sites(lista, so):
    try:
        from playwright.sync_api import sync_playwright
    except Exception:
        diz("  sem Playwright: os sites oficiais ficam para a próxima")
        return {}
    lidos = {}
    with sync_playwright() as p:
        b = p.chromium.launch()
        pg = b.new_page(user_agent="Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 Chrome/130 Safari/537.36 Musitu/1.0 (https://musitu.pt)")
        for s, f in lista.items():
            if so and s not in so:
                continue
            urls = [u for u in [f.get("cartaz_url"), f.get("site")] if u]
            if not urls:
                continue
            ano = ano_alvo(f)
            r = {"ano": ano, "cartaz": [], "d": None}
            for u in dict.fromkeys(urls):
                try:
                    pg.goto(u, timeout=60000, wait_until="domcontentloaded")
                    pg.wait_for_timeout(5000)
                    txt = pg.inner_text("body")
                    ligs = pg.eval_on_selector_all("a", "els => els.map(e => [e.href, e.innerText])")
                    lds = pg.eval_on_selector_all('script[type="application/ld+json"]', "els => els.map(e => e.textContent)")
                except Exception as e:
                    diz(f"  {f['n']}: {u} falhou ({str(e)[:70]})")
                    continue
                fala = re.search(rf"\b{ano}\b", txt) is not None
                # dados estruturados (schema.org): eventos com datas e artistas
                for t in lds:
                    try:
                        j = json.loads(t)
                    except Exception:
                        continue
                    pilha = j if isinstance(j, list) else [j]
                    while pilha:
                        o = pilha.pop()
                        if isinstance(o, list):
                            pilha.extend(o)
                            continue
                        if not isinstance(o, dict):
                            continue
                        pilha.extend(v for v in o.values() if isinstance(v, (dict, list)))
                        if re.search(r"Event|Festival", str(o.get("@type", ""))) and str(o.get("startDate", ""))[:4] == ano:
                            ini, fim = str(o["startDate"])[:10], str(o.get("endDate") or o["startDate"])[:10]
                            if re.match(r"\d{4}-\d\d-\d\d$", ini) and re.match(r"\d{4}-\d\d-\d\d$", fim) and ini <= fim:
                                r["d"] = [min(ini, (r["d"] or [ini])[0]), max(fim, (r["d"] or [fim, fim])[-1])]
                            perf = o.get("performer") or []
                            for x in perf if isinstance(perf, list) else [perf]:
                                n = nome_bom(x.get("name") if isinstance(x, dict) else x)
                                if n:
                                    r["cartaz"].append(n)
                if not fala:
                    diz(f"  {f['n']}: {u} ainda não fala de {ano}")
                    continue
                # ligações para as páginas dos artistas
                for h, t in ligs:
                    if re.search(r"/(artist|artista|artistas|artists|bandas?|lineup|line-up|cartaz)/[^/?#]+/?$", h or "", re.I):
                        n = nome_bom((t or "").split("\n")[0])
                        if n:
                            r["cartaz"].append(n)
                if not r["d"]:
                    r["d"] = datas_texto(txt, ano)
            r["cartaz"] = list(dict.fromkeys(r["cartaz"]))
            if len(r["cartaz"]) < 3:  # duas ou menos ligações costumam ser lixo (menus), não um cartaz
                r["cartaz"] = []
            if r["cartaz"] or r["d"]:
                r["lido"] = HOJE
                r["url"] = urls[0]
                lidos[s] = r
            diz(f"  {f['n']}: {len(r['cartaz'])} nomes, datas {r['d']}")
        b.close()
    return lidos


# ------------------------------------------------------------------ juntar e ligar aos músicos
def indice_musicos():
    art = ler_json("artistas.json", {"artistas": {}})
    idx = {}
    for s, v in art.get("artistas", {}).items():
        k = chave(v.get("n"))
        if len(k) >= 2:
            idx.setdefault(k, s)
    for velho, novo in (art.get("alias") or {}).items():
        if novo in art.get("artistas", {}):
            idx.setdefault(chave(velho.replace("-", " ")), novo)
    return idx


def main():
    so = set(sys.argv[sys.argv.index("--so") + 1].split(",")) if "--so" in sys.argv else None
    rede = "--sem-rede" not in sys.argv
    lista = ler_json("festivais_lista.json", {"festivais": {}})["festivais"]
    antes = ler_json("festivais.json", {"f": {}}).get("f", {})
    # o que se leu nos sites oficiais em dias anteriores não se perde se hoje o site falhar
    oficiais = {s: f.get("_site") for s, f in antes.items() if f.get("_site") and (lista.get(s, {}).get("site") or lista.get(s, {}).get("cartaz_url"))}
    extra = {s: {k: f[k] for k in ("q", "img", "desde", "wp") if f.get(k)} for s, f in antes.items()}
    for s, f in lista.items():
        for k, v in extra.get(s, {}).items():
            f.setdefault(k, v)
    if rede:
        diz("Wikidata…")
        casar_wikidata(lista, wikidata())
        diz("Sites oficiais…")
        oficiais.update(ler_sites(lista, so))
    idx = indice_musicos()
    saida = {}
    for s, f in lista.items():
        o = {k: v for k, v in f.items() if k not in ("ed", "cartaz_url")}
        eds = {y: dict(e) for y, e in f.get("ed", {}).items()}
        st = oficiais.get(s)
        if st and st.get("ano"):
            e = eds.setdefault(st["ano"], {"fontes": []})
            if st.get("d") and not (e.get("d") or e.get("dias")):
                e["d"] = st["d"]
            novos = [n for n in st.get("cartaz", []) if nome_bom(n) if chave(n) not in {chave(x) for x in e.get("cartaz", [])}]
            if novos:
                e["cartaz"] = e.get("cartaz", []) + novos
            if st.get("url") and st["url"] not in e.get("fontes", []):
                e["fontes"] = [st["url"]] + e.get("fontes", [])
                e["oficial"] = st.get("lido")
            o["_site"] = dict(st, cartaz=[n for n in st.get("cartaz", []) if nome_bom(n)])
        for y, e in eds.items():
            # «nao_ligar»: homónimos estrangeiros de músicos portugueses (ex.: os Blasphemy do Canadá)
            fora = {chave(n) for n in e.pop("nao_ligar", [])}
            liga = lambda n: "" if chave(n) in fora else idx.get(chave(n), "")
            e["cartaz"] = [[n, liga(n)] for n in e.get("cartaz", [])]
            if e.get("por_dia"):
                e["por_dia"] = {d: [[n, liga(n)] for n in ns] for d, ns in e["por_dia"].items()}
        o["ed"] = eds
        saida[s] = o
    gravar("festivais.json", {"gerado": HOJE, "f": saida})
    pt = sum(1 for f in saida.values() for e in f["ed"].values() for n, a in e["cartaz"] if a)
    diz(f"Festivais: {len(saida)}, {pt} presenças de músicos portugueses com página.")


if __name__ == "__main__":
    main()
