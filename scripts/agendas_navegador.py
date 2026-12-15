#!/usr/bin/env python3
"""Segunda passagem pelas agendas das câmaras e outras fontes, agora com um navegador a sério (Chromium).

Muitos sites só mostram a agenda depois de a página abrir (JavaScript). Esta passagem abre esses sites
como uma pessoa faria, espera que a agenda apareça, e lê-a com os mesmos leitores (JSON-LD e texto).
Por dia lê até LIMITE fontes que ainda não deram concertos, começando pelas que foram vistas há mais tempo.
Junta o resultado a data/concertos_fontes.json.
"""
import os, re, sys, time, urllib.parse
from datetime import date, timedelta

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
import agendas_fontes as af  # noqa: E402
from agendas_musicos import Ligacoes, diz, jsonld  # noqa: E402

LIMITE = 90
NAVV = 5  # sobe quando o leitor melhora: todas as fontes voltam a ser abertas
ORCAMENTO = 25 * 60


def candidatos_agenda(html, final):
    p = Ligacoes()
    try:
        p.feed(html)
    except Exception:
        pass
    out = []
    for href, txt in p.links:
        u = af.junta(final, href)
        if not u or u in out or not af.mesmo_dominio(u, final) or af.NAO_AGENDA.search(u):
            continue
        cauda = " ".join(u.rstrip("/").rsplit("/", 2)[-2:])
        if af.AGENDA.search(urllib.parse.urlparse(u).netloc.split(".")[0] + " " + cauda + " " + (txt or "")):
            out.append(u)
    out.sort(key=af.prioridade)
    return out


# no navegador: cada ligação com texto, e a primeira data que aparece no bloco à volta dela
JS_EVENTOS = r"""() => {
  const re = /\b\d{1,2}\s*(de\s+)?(jan|fev|mar|abr|mai|jun|jul|ago|set|out|nov|dez)|\b\d{1,2}[\/.]\d{1,2}[\/.]\d{2,4}|\b\d{4}-\d{2}-\d{2}/i;
  const out = [], vistos = new Set();
  for (const a of document.querySelectorAll("a[href]")) {
    const t = (a.innerText || "").trim().replace(/\s+/g, " ");
    if (t.length < 4 || t.length > 160) continue;
    let el = a, txt = "";
    for (let i = 0; i < 5 && el; i++) { const x = el.innerText || ""; if (x.length > 700) break; if (re.test(x)) { txt = x; break; } el = el.parentElement; }
    if (!txt) continue;
    const h = el.querySelector && el.querySelector("h1,h2,h3,h4,h5,.title,.titulo,[class*=title],[class*=titulo]");
    const tit = ((h && h.innerText) || t).trim().replace(/\s+/g, " ");
    const k = tit + "|" + a.href; if (vistos.has(k)) continue; vistos.add(k);
    const img = el.querySelector && el.querySelector("img");
    out.push({t: tit, x: txt.slice(0, 500), u: a.href, i: img ? (img.currentSrc || img.src || "") : ""});
  }
  return out;
}"""


def eventos_da_pagina(pg, terra):
    """Eventos tirados do que está no ecrã: título, data no bloco à volta, ligação. Música pelo título ou pela etiqueta."""
    out = []
    try:
        brutos = pg.evaluate(JS_EVENTOS)
    except Exception:
        return out
    for b in brutos:
        d = af.data_texto(b["x"])
        if not d or d[:10] < af.HOJE or af.LIXO.match(af.norm(b["t"])) or af.data_texto(b["t"]):
            continue
        etiquetas = " ".join(l for l in b["x"].split("\n") if 0 < len(l.strip()) <= 25)
        musica = af.MUSICA.search(af.norm(b["t"])) or af.MUSICA.search(af.norm(etiquetas))
        if not musica:
            continue
        out.append({"@type": "MusicEvent", "name": b["t"][:160], "startDate": d, "url": b["u"], "image": b.get("i", ""),
                    "location": {"name": "", "address": {"addressLocality": terra, "addressCountry": "PT"}}})
    return out


def ler_pagina(pg, u, espera=2500):
    pg.goto(u, timeout=25000, wait_until="domcontentloaded")
    try:
        pg.wait_for_load_state("networkidle", timeout=6000)
    except Exception:
        pass
    pg.wait_for_timeout(espera)
    for _ in range(3):  # agendas que carregam mais eventos ao descer
        pg.mouse.wheel(0, 4000)
        pg.wait_for_timeout(500)
    return pg.content(), pg.url


def main():
    from playwright.sync_api import sync_playwright
    inicio = time.time()
    salas, cidades, fontes, cache = af.carregar()
    limite = (date.today() + timedelta(days=300)).isoformat()
    sem14 = (date.today() - timedelta(days=14)).isoformat()
    fila = [k for k in fontes if not cache.get(k, {}).get("evs") and (cache.get(k, {}).get("nav", "") < sem14 or cache.get(k, {}).get("navv") != NAVV) and not fontes[k].get("leitor")]
    fila.sort(key=lambda k: cache.get(k, {}).get("nav", ""))
    fila = fila[:LIMITE]
    diz(f"Navegador: {len(fila)} fontes a abrir hoje (das que ainda não deram concertos)")
    com = 0
    estados = {}
    with sync_playwright() as p:
        b = p.chromium.launch()
        ctx = b.new_context(user_agent=af.am.UA, locale="pt-PT", viewport={"width": 1280, "height": 900})
        ctx.route(re.compile(r".*\.(png|jpe?g|gif|webp|svg|woff2?|mp4|mp3)(\?.*)?$", re.I), lambda r: r.abort())
        for i, k in enumerate(fila, 1):
            if time.time() - inicio > ORCAMENTO:
                diz("  Tempo esgotado: as restantes ficam para amanhã")
                break
            f = fontes[k]
            terra = "" if f.get("nacional") else f.get("cidade") or f["n"]
            c = cache.setdefault(k, {})
            c["nav"] = af.HOJE
            c["navv"] = NAVV
            pg = ctx.new_page()
            brutos, final = [], f["web"]
            try:
                html, final = ler_pagina(pg, f["web"], 1200)
                brutos += jsonld(html)
                cands = candidatos_agenda(html, final)
                proprias = f.get("agenda") or []
                proprias = [proprias] if isinstance(proprias, str) else proprias
                cands = proprias + [c for c in cands if c not in proprias]
                estado = "sem ligação para a agenda" if not cands else "agenda sem eventos de música"
                for u in cands[:max(2, len(proprias))]:
                    h2, u2 = ler_pagina(pg, u)
                    achados = jsonld(h2) or af.microdados(h2, u2)
                    brutos += achados or af.agenda_texto(h2, u2, terra) or eventos_da_pagina(pg, terra) or af.eventos_por_ligacoes(h2, u2, terra)
                estados[estado] = estados.get(estado, 0) + 1
            except Exception as e:
                diz(f"  {f['n']}: não abriu ({type(e).__name__})")
            finally:
                pg.close()
            evs = af.filtrar(brutos, f, cidades, limite, final) if brutos else []
            c["evs_nav"] = evs
            if evs:
                com += 1
                diz(f"  {f['n']}: {len(evs)} concertos (com o navegador)")
            if i % 10 == 0:
                diz(f"  {i}/{len(fila)} abertas, {com} com concertos · {int(time.time() - inicio)} s")
        b.close()
    diz(f"Navegador: {com} fontes novas com concertos · " + ", ".join(f"{k}: {v}" for k, v in estados.items()))
    af.gravar_saida(salas, fontes, cache)


if __name__ == "__main__":
    main()
