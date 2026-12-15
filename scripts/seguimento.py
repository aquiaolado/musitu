#!/usr/bin/env python3
"""Confiança nos dados: corre no fim da recolha diária, depois de todas as agendas.

- Marca os concertos cancelados ou adiados quando a própria fonte o diz (no título, «CANCELADO – …», ou no
  eventStatus dos dados estruturados, que agendas_fontes.py já guarda em «x»). Nada se deduz: um concerto que
  deixa de aparecer numa agenda não passa a «cancelado».
- Deteta datas mudadas entre recolhas: o mesmo concerto (mesma página do Lagenda, ou mesmo endereço/título na
  mesma fonte) que tinha datas futuras e hoje aparece só com outras datas → campo «dm» com as datas antigas.
- Põe em cada concerto «vf», o último dia em que a fonte o mostrou (agendas_fontes.py já o põe nos das fontes,
  conforme o dia em que cada fonte foi lida com sucesso; aqui completa os outros com o dia da recolha).

Memória entre recolhas: data/_seguimento.json.
"""
import json, os, re, sys
from datetime import date

sys.path.insert(0, os.path.dirname(os.path.abspath(__file__)))
DADOS = os.path.join(os.path.dirname(os.path.abspath(__file__)), "..", "data")
HOJE = date.today().isoformat()

PAL = r"(cancelad[oa]s?|anulad[oa]s?|adiad[oa]s?|cancell?ed|postponed)"
INICIO = re.compile(rf"^\s*[\[(]?\s*{PAL}\s*[\])]?\s*[:|–—-]*\s*", re.I)
FIM = re.compile(rf"\s*[-–—|:,]*\s*[\[(]?\s*{PAL}\s*[\])!]?\s*$", re.I)
MEIO = re.compile(rf"\s*[\[(]\s*{PAL}\s*[\])]\s*", re.I)


def norm(t):
    import unicodedata
    t = unicodedata.normalize("NFD", str(t or "").lower())
    return "".join(ch for ch in t if unicodedata.category(ch) != "Mn")


def estado_no_titulo(n):
    """«CANCELADO - Fulano», «Fulano (adiado)», «Fulano | Cancelado» → ('cancelado', 'Fulano')."""
    for rx in (INICIO, FIM, MEIO):
        m = rx.search(n)
        if m:
            p = norm(m.group(1))
            resto = (n[:m.start()] + " " + n[m.end():]).strip(" |·–—-:")
            if len(resto) < 3:
                return None, n
            return ("adiado" if p.startswith(("adiad", "postpon")) else "cancelado"), re.sub(r"\s{2,}", " ", resto)
    return None, n


def ler(nome, vazio):
    try:
        with open(os.path.join(DADOS, nome), encoding="utf-8") as f:
            return json.load(f)
    except (FileNotFoundError, ValueError):
        return vazio


def gravar(nome, obj):
    caminho = os.path.join(DADOS, nome)
    with open(caminho + ".tmp", "w", encoding="utf-8") as f:
        json.dump(obj, f, ensure_ascii=False, separators=(",", ":"))
    os.replace(caminho + ".tmp", caminho)


def chaves(fx, conc):
    """Identidade de cada concerto entre recolhas. O endereço da página do evento serve quando é só de um título
    (há agendas em que todos os eventos levam ao mesmo endereço); senão, fonte + sala + título."""
    titulos = {}
    for c in conc:
        if c.get("u"):
            titulos.setdefault(c["u"], set()).add(norm(c["n"])[:40])
    out = []
    for c in conc:
        if c.get("pg"):
            out.append("pg:" + c["pg"])
        elif c.get("u") and len(titulos.get(c["u"], ())) == 1:
            out.append(f"{fx}|u:{c['u']}")
        else:
            out.append(f"{fx}|{c.get('f', '')}|{c['l']}|{norm(c['n'])[:40]}")
    return out


def main():
    mem = ler("_seguimento.json", {})
    antes, mud = mem.get("dias", {}), mem.get("mud", {})
    agora, canc, novas_mud = {}, 0, 0
    ficheiros = {}
    for fx in ("concertos.json", "concertos_fontes.json", "concertos_musicos.json"):
        d = ler(fx, None)
        if not d or not d.get("concertos"):
            continue
        ficheiros[fx] = d
        conc = d["concertos"]
        for c in conc:
            # o estado escrito no título é da fonte: guarda-se e tira-se do título
            for campo in ("n", "s"):
                if c.get(campo):
                    e, t = estado_no_titulo(c[campo])
                    if e:
                        c[campo] = t
                        c["x"] = c.get("x") or e
            if c.get("x"):
                canc += 1
            c["vf"] = c.get("vf") or d.get("gerado") or HOJE
        ks = chaves(fx, conc)
        for k, c in zip(ks, conc):
            agora.setdefault(k, set()).update(c["d"])
        d["_ks"] = ks

    # datas mudadas: tinha só datas futuras (depois de hoje), hoje tem outras tantas, todas diferentes
    for k, ds in agora.items():
        velhas = antes.get(k)
        if not velhas or not ds:
            continue
        velhas = set(velhas)
        if velhas & ds or min(velhas) <= HOJE or len(velhas) != len(ds) or len(ds) > 3:
            continue
        orig = mud.get(k, {}).get("de") or sorted(velhas)
        if set(orig) == ds:  # voltou à data de antes
            mud.pop(k, None)
            continue
        mud[k] = {"de": orig, "a": sorted(ds), "em": HOJE}
        novas_mud += 1
    # só ficam as mudanças de concertos que ainda existem e ainda não passaram, com as mesmas datas novas
    mud = {k: v for k, v in mud.items() if k in agora and set(v["a"]) == agora[k] and max(v["a"]) >= HOJE}

    for fx, d in ficheiros.items():
        ks = d.pop("_ks")
        for k, c in zip(ks, d["concertos"]):
            c.pop("dm", None)
            if k in mud:
                c["dm"] = mud[k]["de"]
            elif c.get("dmf"):  # a própria fonte diz a data anterior (previousStartDate)
                c["dm"] = c["dmf"]
        gravar(fx, d)

    # memória: as datas de cada concerto visto hoje; os que hoje não vieram ficam até a data passar (uma fonte pode falhar uns dias)
    dias = {k: v for k, v in antes.items() if k not in agora and v and max(v) >= HOJE}
    dias.update({k: sorted(v) for k, v in agora.items()})
    gravar("_seguimento.json", {"gerado": HOJE, "dias": dias, "mud": mud})
    print(f"Seguimento: {canc} concertos cancelados ou adiados segundo a fonte, {len(mud)} com data mudada ({novas_mud} detetadas hoje)", flush=True)


if __name__ == "__main__":
    main()
