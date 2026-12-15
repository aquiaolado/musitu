#!/usr/bin/env python3
"""Recolha de concertos feita no computador do Paulo, para os sites que bloqueiam o GitHub Actions.

Fontes (todas abertas com um navegador a sério, Chromium com Playwright):
  1. Viral Agenda (viralagenda.com): categorias «Concertos» e «Clubbing», todo o país, todas as páginas.
  2. Agenda Cultural de Lisboa (agendalx.pt): categoria «música» (se a lista não abrir, os cartões da página inicial).
  3. Resident Advisor (ra.co): Lisboa e Porto (se o site pedir CAPTCHA, fica de fora nesse dia).

Cada evento fica com a terra e a sala reais. Só música, só datas futuras, só Portugal.
Grava data/concertos_local.json no mesmo formato de data/concertos_fontes.json; a recolha diária do site
(agendas_fontes.gravar_saida) junta-o aos concertos das outras fontes.

Uso: python scripts/recolha_local.py [--visivel] [--so viral,agendalx,ra]
"""
import hashlib, json, os, re, sys, time
from datetime import date, timedelta

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import agendas_fontes as af  # noqa: E402
import agendas_navegador as an  # noqa: E402
from agendas_musicos import DADOS, diz, jsonld, norm  # noqa: E402
from recolher import limpar_titulo, titulo_mau  # noqa: E402

UA = "Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36"
HOJE = af.HOJE
LIMITE = (date.today() + timedelta(days=300)).isoformat()
SAIDA = os.path.join(DADOS, "concertos_local.json")
MAX_PAGINAS_VIRAL = 120  # 20 eventos por página


# ------------------------------------------------------------------ salas conhecidas
_SALAS = None


def sala_conhecida(nome, terra):
    """Coordenadas de uma sala que o Musitu já conhece (pelo nome, na mesma terra), para pôr o concerto no sítio certo."""
    global _SALAS
    if _SALAS is None:
        _SALAS = []
        for s in json.load(open(os.path.join(DADOS, "concertos.json"), encoding="utf-8"))["salas"].values():
            if s.get("lat") and s.get("n"):
                _SALAS.append((norm(s["n"]), norm(s.get("c") or s.get("dist") or ""), s))
    n, t = norm(nome), norm(terra)
    if len(n) < 5:
        return None
    for sn, sc, s in _SALAS:
        if (sn == n or (len(n) >= 8 and (n in sn or sn in n))) and (not t or not sc or sc == t):
            return s
    return None


def evento_bruto(nome, inicio, url, sala, terra, imagem="", tipo="MusicEvent", etiquetas=""):
    """Um evento no formato schema.org que af.filtrar entende."""
    loc = {"name": sala or "", "address": {"addressLocality": terra or "", "addressCountry": "PT"}}
    s = sala_conhecida(sala, terra)
    if s:
        loc["geo"] = {"latitude": s["lat"], "longitude": s["lon"]}
    return {"@type": tipo, "name": nome, "startDate": inicio, "url": url, "image": imagem, "keywords": etiquetas, "location": loc}


# ------------------------------------------------------------------ navegador
def abrir(pg, u, espera=2500, timeout=45000):
    r = pg.goto(u, timeout=timeout, wait_until="domcontentloaded")
    try:
        pg.wait_for_load_state("networkidle", timeout=8000)
    except Exception:
        pass
    pg.wait_for_timeout(espera)
    return (r.status if r else 0), pg.content()


def bloqueado(html):
    """Páginas de verificação (CAPTCHA, «Just a moment…»). Não se tenta passar por elas."""
    return bool(re.search(r"captcha-delivery\.com|challenges\.cloudflare\.com/turnstile|<title>Just a moment|cf-chl-|Attention Required", html[:20000], re.I))


# ------------------------------------------------------------------ 1. Viral Agenda
JS_VIRAL = r"""async ([caminho, pagina]) => {
  const r = await fetch(caminho + '?ajax=1&page=' + pagina + '&past=0&ongoing=0&perpage=20', {headers: {'X-Requested-With': 'XMLHttpRequest'}});
  if (!r.ok) return {erro: r.status};
  const j = await r.json();
  const doc = new DOMParser().parseFromString(j.html || '', 'text/html');
  const out = [];
  for (const li of doc.querySelectorAll('li.viral-event[data-url]')) {
    const q = s => { const e = li.querySelector(s); return e ? (e.textContent || '').trim().replace(/\s+/g, ' ') : ''; };
    const img = li.querySelector('[data-img]');
    out.push({u: li.getAttribute('data-url'), d: li.getAttribute('data-date-start') || '',
              t: (li.querySelector('.viral-event-title a[aria-label]') || {ariaLabel: ''}).getAttribute?.('aria-label') || q('.viral-event-title'),
              h: q('.viral-event-hour'), terra: q('.node-name'), sala: q('.viral-event-place'),
              cat: q('.viral-event-box-cat'), i: img ? img.getAttribute('data-img') : ''});
  }
  return {total: j.pageTotal, evs: out};
}"""


def viral(ctx):
    pg = ctx.new_page()
    brutos, vistos = [], set()
    try:
        estado, html = abrir(pg, "https://www.viralagenda.com/pt/concerts", 3000)
        if bloqueado(html) or estado >= 400:
            diz(f"  Viral Agenda: não abriu (HTTP {estado}{', verificação anti-robôs' if bloqueado(html) else ''})")
            return []
        for cat in ("concerts", "clubbing"):
            n = 0
            for p in range(MAX_PAGINAS_VIRAL):
                try:
                    r = pg.evaluate(JS_VIRAL, [f"/pt/{cat}", p * 20])
                except Exception as e:
                    diz(f"  Viral Agenda/{cat}: página {p} falhou ({type(e).__name__})")
                    break
                if r.get("erro") or not r.get("evs"):
                    break
                passou = False
                for e in r["evs"]:
                    d = e["d"][:16]
                    if d[:10] > LIMITE:
                        passou = True
                        continue
                    k = (e["u"], d)
                    if k in vistos or not e["t"]:
                        continue
                    vistos.add(k)
                    n += 1
                    # a hora que vem em data-date-start já é a hora local (é a que aparece no cartão)
                    brutos.append(evento_bruto(e["t"], d, "https://www.viralagenda.com" + e["u"], e["sala"], e["terra"],
                                               e["i"], etiquetas=e["cat"]))
                if passou or not r.get("total"):
                    break
                pg.wait_for_timeout(400)
            diz(f"  Viral Agenda/{cat}: {n} eventos")
    finally:
        pg.close()
    return brutos


# ------------------------------------------------------------------ 2. Agenda Cultural de Lisboa
JS_AGENDALX = r"""() => [...document.querySelectorAll('article.card')].map(c => {
  const q = s => { const e = c.querySelector(s); return e ? (e.textContent || '').trim().replace(/\s+/g, ' ') : ''; };
  const a = c.querySelector('a[href]'), im = c.querySelector('.card__image');
  const m = im && (im.getAttribute('style') || '').match(/url\(["']?([^"')]+)/);
  return {u: a ? a.href : '', t: q('.card__title'), sub: q('.card__subtitle'), cat: q('.signpost__subject'),
          d: q('.signpost__date'), sala: q('.signpost__venue'), i: m ? m[1] : ''};
})"""
MES = {m: i + 1 for i, m in enumerate("jan fev mar abr mai jun jul ago set out nov dez".split())}


def datas_agendalx(t):
    """«15 dezembro 2026», «11 dezembro a 27 dezembro 2026», «28 novembro 2026 a 3 janeiro 2027» → (início, fim)."""
    n = norm(t)
    ach = [(int(m[1]), MES[m[2][:3]], int(m[3]) if m[3] else None)
           for m in re.finditer(r"(\d{1,2})\s*(?:de\s+)?(jan|fev|mar|abr|mai|jun|jul|ago|set|out|nov|dez)[a-z]*\.?(?:\s*(?:de\s+)?(\d{4}))?", n)]
    if not ach:
        return None, None
    ano = next((a for _, _, a in reversed(ach) if a), date.today().year)
    try:
        fim = date(ach[-1][2] or ano, ach[-1][1], ach[-1][0])
        y0 = ach[0][2] or (ano if ach[0][1] <= ach[-1][1] else ano - 1)
        ini = date(y0, ach[0][1], ach[0][0])
    except ValueError:
        return None, None
    return ini, fim


def agendalx(ctx):
    pg = ctx.new_page()
    cartoes, origem = [], ""
    try:
        listas = ["https://www.agendalx.pt/?categories=musica&s=&type=event&archive=m%C3%BAsica"]
        for u in listas:
            for pag in range(1, 16):
                v = u if pag == 1 else u + f"&paged={pag}"
                try:
                    estado, html = abrir(pg, v)
                except Exception as e:
                    diz(f"  AgendaLx: {v} não abriu ({type(e).__name__})")
                    break
                if bloqueado(html) or estado >= 400:
                    if pag == 1:
                        diz(f"  AgendaLx: a lista de música não abriu (HTTP {estado}{', verificação anti-robôs' if bloqueado(html) else ''})")
                    break
                novos = [c for c in pg.evaluate(JS_AGENDALX) if c["u"] not in {x["u"] for x in cartoes}]
                if not novos:
                    break
                cartoes += novos
                origem = "lista de música"
        if not cartoes:  # a página inicial também tem cartões (destaques da semana, com a categoria de cada evento)
            estado, html = abrir(pg, "https://www.agendalx.pt/", 3000, 60000)
            if bloqueado(html) or estado >= 400:
                diz(f"  AgendaLx: a página inicial também não abriu (HTTP {estado})")
                return []
            cartoes = pg.evaluate(JS_AGENDALX)
            origem = "página inicial"
    finally:
        pg.close()
    brutos, vistos, hoje = [], set(), date.today()
    for c in cartoes:
        if c["u"] in vistos or not c["t"] or (c["cat"] and "music" not in norm(c["cat"])):
            continue
        vistos.add(c["u"])
        ini, fim = datas_agendalx(c["d"])
        if not ini or fim < hoje or (fim - ini).days > 21:
            continue  # mais de 3 semanas é uma programação («Dezembro na Quinta Alegre»), não um concerto
        d = max(ini, hoje)  # temporadas já começadas: a próxima data é hoje
        nome = c["t"] + (f" | {c['sub']}" if c["sub"] and len(c["t"]) < 40 and norm(c["sub"]) not in norm(c["t"]) else "")
        brutos.append(evento_bruto(nome, d.isoformat(), c["u"], c["sala"], "Lisboa", c["i"], etiquetas=c["cat"]))
    diz(f"  AgendaLx ({origem or 'nada'}): {len(brutos)} eventos de música")
    return brutos


# ------------------------------------------------------------------ 3. Resident Advisor
def ra(ctx):
    pg = ctx.new_page()
    brutos = []
    try:
        for area, terra in (("lisbon", "Lisboa"), ("porto", "Porto")):
            u = f"https://ra.co/events/pt/{area}"
            try:
                estado, html = abrir(pg, u, 4000)
            except Exception as e:
                diz(f"  Resident Advisor/{terra}: não abriu ({type(e).__name__})")
                continue
            if bloqueado(html) or estado >= 400:
                diz(f"  Resident Advisor/{terra}: bloqueado (HTTP {estado}{', CAPTCHA' if bloqueado(html) else ''}); fica de fora hoje")
                continue
            achados = []
            for e in jsonld(html):
                if "Event" not in str(e.get("@type", "")):
                    continue
                e = af.preparar(e, {"n": "Resident Advisor", "cidade": terra})
                achados.append(dict(e, **{"@type": "MusicEvent"}))
            if not achados:
                achados = [dict(e, **{"@type": "MusicEvent"}) for e in an.eventos_da_pagina(pg, terra)]
            # a cidade da área nem sempre é a terra do evento: se a sala é conhecida, fica a terra dela
            for e in achados:
                loc = e.get("location") or {}
                s = sala_conhecida(loc.get("name", ""), "")
                if s and not loc.get("geo"):
                    loc["geo"] = {"latitude": s["lat"], "longitude": s["lon"]}
            diz(f"  Resident Advisor/{terra}: {len(achados)} eventos")
            brutos += achados
    finally:
        pg.close()
    return brutos


FONTES = {
    "viral": ("Viral Agenda", viral, "https://www.viralagenda.com/pt/concerts"),
    "agendalx": ("Agenda Cultural de Lisboa", agendalx, "https://www.agendalx.pt/"),
    "ra": ("Resident Advisor", ra, "https://ra.co/events/pt/lisbon"),
}


# ------------------------------------------------------------------ saída
def gravar(por_fonte, salas_musitu):
    """Mesma lógica de chaves de sala de agendas_fontes.gravar_saida."""
    conc, sl, vistos = [], {}, set()
    perto_de = [s for s in salas_musitu.values() if s.get("lat")]
    for nome_fonte, evs in por_fonte:
        for x in evs:
            x = dict(x, n=limpar_titulo(x["n"]))
            k = (x["d"], norm(x["n"])[:40])
            if x["d"] < HOJE or k in vistos or titulo_mau(x["n"]):
                continue
            vistos.add(k)
            sk = "f" + hashlib.md5(f"{norm(x['sala'])}|{x['lat']:.3f}|{x['lon']:.3f}".encode()).hexdigest()[:10]
            if sk not in sl:
                perto = min(perto_de, key=lambda s: (s["lat"] - x["lat"]) ** 2 + (s["lon"] - x["lon"]) ** 2, default={})
                sl[sk] = {"n": x["sala"] or x["cidade"], "c": x["cidade"] or perto.get("c", ""), "lat": x["lat"], "lon": x["lon"],
                          "dist": perto.get("dist", ""), "web": "", "mor": ""}
            conc.append({"n": x["n"], "s": "", "c": [], "l": sk, "d": [x["d"]], "h": x["h"], "p": x["p"], "g": x["g"], **({"b": x["b"]} if x.get("b") else {}),
                         "a": [], "i": x.get("i", ""), "pg": "", "u": x["u"], "f": nome_fonte})
    conc.sort(key=lambda c: (c["d"][0], c["h"]))
    json.dump({"gerado": HOJE, "salas": sl, "concertos": conc}, open(SAIDA, "w", encoding="utf-8"),
              ensure_ascii=False, separators=(",", ":"))
    return conc


def main():
    from playwright.sync_api import sync_playwright
    visivel = "--visivel" in sys.argv
    so = sys.argv[sys.argv.index("--so") + 1].split(",") if "--so" in sys.argv else list(FONTES)
    t0 = time.time()
    # só a lista guardada das câmaras (a da Wikidata reescreveria data/_municipios.json, que não é desta recolha)
    af.municipios = lambda: json.load(open(os.path.join(DADOS, "_municipios.json"), encoding="utf-8"))
    salas, cidades, _fontes, _cache = af.carregar()
    anterior = {}
    try:  # se uma fonte falhar hoje, ficam os concertos dela da última recolha (os que ainda são futuros)
        velho = json.load(open(SAIDA, encoding="utf-8"))
        for c in velho.get("concertos", []):
            anterior.setdefault(c.get("f"), []).append((c, velho["salas"].get(c["l"])))
    except Exception:
        pass
    por_fonte, contas = [], {}
    with sync_playwright() as p:
        b = p.chromium.launch(headless=not visivel)
        ctx = b.new_context(user_agent=UA, locale="pt-PT", timezone_id="Europe/Lisbon", viewport={"width": 1366, "height": 900})
        ctx.route(re.compile(r".*\.(png|jpe?g|gif|webp|svg|woff2?|mp4|mp3)(\?.*)?$", re.I), lambda r: r.abort())
        for chave in so:
            nome, leitor, base = FONTES[chave]
            diz(f"{nome}…")
            try:
                brutos = leitor(ctx)
            except Exception as e:
                diz(f"  {nome}: falhou ({type(e).__name__}: {str(e)[:120]})")
                brutos = []
            evs = af.filtrar(brutos, {"n": nome, "musica": True, "nacional": True}, cidades, LIMITE, base) if brutos else []
            contas[nome] = len(evs)
            diz(f"  {nome}: {len(evs)} concertos")
            por_fonte.append((nome, evs))
        b.close()
    # fontes que hoje não deram nada: mantêm-se os concertos futuros da última recolha
    guardados = []
    for nome, evs in por_fonte:
        if not evs and anterior.get(nome):
            velhos = [(c, s) for c, s in anterior[nome] if c["d"][0] >= HOJE and s]
            if velhos:
                diz(f"  {nome}: sem leitura hoje; ficam {len(velhos)} concertos da recolha anterior")
                guardados += velhos
    conc = gravar(por_fonte, salas)
    if guardados:
        d = json.load(open(SAIDA, encoding="utf-8"))
        ja = {(c["d"][0], norm(c["n"])[:40]) for c in d["concertos"]}
        for c, s in guardados:
            if (c["d"][0], norm(c["n"])[:40]) not in ja:
                d["concertos"].append(c)
                d["salas"][c["l"]] = s
        d["concertos"].sort(key=lambda c: (c["d"][0], c["h"]))
        json.dump(d, open(SAIDA, "w", encoding="utf-8"), ensure_ascii=False, separators=(",", ":"))
        conc = d["concertos"]
    diz("Pronto: " + ", ".join(f"{k}: {v}" for k, v in contas.items()) + f" · {len(conc)} concertos gravados em data/concertos_local.json · {int(time.time() - t0)} s")


if __name__ == "__main__":
    main()
