#!/usr/bin/env python3
"""Guarda a memória dos concertos: cada dia junta ao arquivo os concertos de cada músico,
para a ficha poder mostrar «Já tocou em…». Grava data/arquivo.json = {slug: [[data, sala, terra], …]}."""
import json, os

DADOS = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "data")


def ler(n, vazio):
    try:
        return json.load(open(os.path.join(DADOS, n), encoding="utf-8"))
    except Exception:
        return vazio


arq = ler("arquivo.json", {})
art = ler("artistas.json", {"artistas": {}})["artistas"]
novas = 0
for fx in ("concertos.json", "concertos_musicos.json"):
    d = ler(fx, {})
    salas = d.get("salas", {})
    for c in d.get("concertos", []):
        s = salas.get(c["l"], {})
        for a in c.get("a", []):
            if a not in art:
                continue
            lst = arq.setdefault(a, [])
            for dia in c["d"]:
                e = [dia, s.get("n", ""), s.get("c", "")]
                if e not in lst:
                    lst.append(e); novas += 1
for a in list(arq):
    if a not in art:
        del arq[a]
    else:
        arq[a] = sorted(arq[a], reverse=True)[:150]
json.dump(arq, open(os.path.join(DADOS, "arquivo.json"), "w", encoding="utf-8"), ensure_ascii=False, separators=(",", ":"))
print(f"Arquivo: {sum(len(v) for v in arq.values())} concertos de {len(arq)} músicos ({novas} novos hoje)", flush=True)
