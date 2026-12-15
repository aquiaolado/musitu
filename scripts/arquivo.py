#!/usr/bin/env python3
"""Guarda a memória dos concertos: cada dia junta ao arquivo os concertos de cada músico,
para a ficha poder mostrar «Já tocou em…». Grava data/arquivo.json = {slug: [[data, sala, terra], …]}."""
import json, os, re, unicodedata

DADOS = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "data")


def ler(n, vazio):
    try:
        return json.load(open(os.path.join(DADOS, n), encoding="utf-8"))
    except Exception:
        return vazio


arq = ler("arquivo.json", {})
art = ler("artistas.json", {"artistas": {}})["artistas"]


def norm(t):
    return unicodedata.normalize("NFD", str(t or "")).encode("ascii", "ignore").decode().lower()


# como no site (app.js): ligar concertos a músicos pelo nome. Nomes de várias palavras em qualquer parte
# do título; nomes de uma só palavra só quando o título começa por eles, para não apanhar outros.
nomes = []
for k, v in art.items():
    n = norm(v.get("n")).strip()
    if v.get("fim") or len(n) < 5:
        continue
    varias = " " in n and len(n) >= 6
    q = re.escape(n)
    nomes.append((k, re.compile(rf"(^|[^a-z0-9]){q}([^a-z0-9]|$)" if varias else rf"^{q}\s*([-–—:|,(/+&]|e\s|$)"), varias))


def musicos(c):
    ar = [a for a in c.get("a", []) if a in art]
    t, t1 = norm(c.get("n", "") + " " + c.get("s", "")), norm(c.get("n", "")).strip()
    for k, rx, varias in nomes:
        if k not in ar and rx.search(t if varias else t1):
            ar.append(k)
    return ar


novas = 0
for fx in ("concertos.json", "concertos_musicos.json", "concertos_fontes.json"):
    d = ler(fx, {})
    salas = d.get("salas", {})
    for c in d.get("concertos", []):
        if c.get("x"):  # cancelado ou adiado: não tocou
            continue
        s = salas.get(c["l"], {})
        for a in musicos(c):
            lst = arq.setdefault(a, [])
            ja = {(x[0], norm(x[2] or x[1])) for x in lst}
            for dia in c["d"]:
                e = [dia, s.get("n", ""), s.get("c", "")]
                if (dia, norm(e[2] or e[1])) not in ja:  # o mesmo dia na mesma terra é o mesmo concerto
                    lst.append(e); ja.add((dia, norm(e[2] or e[1]))); novas += 1
for a in list(arq):
    if a not in art:
        del arq[a]
    else:
        vistos, lst = set(), []
        for x in sorted(arq[a], reverse=True):
            k = (x[0], norm(x[2] or x[1]))
            if k not in vistos:
                vistos.add(k); lst.append(x)
        arq[a] = lst[:150]
json.dump(arq, open(os.path.join(DADOS, "arquivo.json"), "w", encoding="utf-8"), ensure_ascii=False, separators=(",", ":"))
print(f"Arquivo: {sum(len(v) for v in arq.values())} concertos de {len(arq)} músicos ({novas} novos hoje)", flush=True)
