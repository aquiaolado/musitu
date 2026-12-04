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
ORCAMENTO = 25 * 60


def candidatos_agenda(html, final):
    p = Ligacoes()
    try:
        p.feed(html)
    except Exception:
        pass
    host = urllib.parse.urlparse(final).netloc.removeprefix("www.")
    out = []
    for href, txt in p.links:
        u = af.junta(final, href)
        if not u or u in out or urllib.parse.urlparse(u).netloc.removeprefix("www.") != host:
            continue
        cauda = " ".join(u.rstrip("/").rsplit("/", 2)[-2:])
        if af.AGENDA.search(cauda + " " + (txt or "")):
            out.append(u)
    out.sort(key=lambda u: (0 if re.search(r"agenda|eventos", u, re.I) else 1, len(u)))
    return out


def ler_pagina(pg, u, espera=2500):
    pg.goto(u, timeout=25000, wait_until="domcontentloaded")
    try:
        pg.wait_for_load_state("networkidle", timeout=8000)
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
    fila = [k for k in fontes if not cache.get(k, {}).get("evs") and cache.get(k, {}).get("nav", "") < sem14 and not fontes[k].get("leitor")]
    fila.sort(key=lambda k: cache.get(k, {}).get("nav", ""))
    fila = fila[:LIMITE]
    diz(f"Navegador: {len(fila)} fontes a abrir hoje (das que ainda não deram concertos)")
    com = 0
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
            pg = ctx.new_page()
            brutos, final = [], f["web"]
            try:
                html, final = ler_pagina(pg, f["web"], 1500)
                brutos += jsonld(html)
                for u in candidatos_agenda(html, final)[:2]:
                    h2, u2 = ler_pagina(pg, u)
                    achados = jsonld(h2)
                    brutos += achados or af.agenda_texto(h2, u2, terra)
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
    diz(f"Navegador: {com} fontes novas com concertos")
    af.gravar_saida(salas, fontes, cache)


if __name__ == "__main__":
    main()
