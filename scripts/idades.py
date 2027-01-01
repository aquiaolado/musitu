"""Data de nascimento (e de morte) dos músicos, da Wikidata → data/idades.json {slug: [nascimento, morte]}.
Só pessoas (Q5) ligadas pelo QID da sua página, com uma única data de melhor grau: se a Wikidata tem duas datas, fica de fora.
Datas completas ficam «1977-06-09»; quando só se sabe o ano, «1977»."""
import json
import os
import time
import urllib.parse

from recolher import DADOS, diz, ler_json, obter

API = "https://www.wikidata.org/w/api.php?action=wbgetentities&props=claims&format=json&ids="


def data_de(claims, prop):
    cs = [c for c in claims.get(prop, []) if c.get("rank") != "deprecated" and c["mainsnak"].get("snaktype") == "value"]
    cs = [c for c in cs if c["rank"] == "preferred"] or cs
    ds = set()
    for c in cs:
        v = c["mainsnak"]["datavalue"]["value"]
        if v["precision"] < 9 or not v["time"].startswith("+"):
            return ""
        ds.add(v["time"][1:11] if v["precision"] >= 11 else v["time"][1:5])
    return ds.pop() if len(ds) == 1 else ""


def main():
    porq = {}
    for k, v in ler_json("artistas.json", {"artistas": {}})["artistas"].items():
        if v.get("q"):
            porq.setdefault(v["q"], []).append(k)
    qs, sai = sorted(porq), {}
    for i in range(0, len(qs), 50):
        try:
            es = json.loads(obter(API + urllib.parse.quote("|".join(qs[i:i + 50])))).get("entities", {})
        except RuntimeError:
            diz("Idades: a Wikidata não respondeu; fica o que havia.")
            return
        for q, e in es.items():
            c = e.get("claims", {})
            if not any(x["mainsnak"].get("datavalue", {}).get("value", {}).get("id") == "Q5" for x in c.get("P31", [])):
                continue
            nas = data_de(c, "P569")
            # morreu, mas sem data certa: não se mostra idade
            if nas and (not c.get("P570") or data_de(c, "P570")):
                for k in porq.get(q, []):
                    sai[k] = [nas, data_de(c, "P570")]
        time.sleep(2)
    if len(sai) < 0.7 * len(ler_json("idades.json", {})):
        diz("Idades: vieram poucas; fica o que havia.")
        return
    with open(os.path.join(DADOS, "idades.json"), "w", encoding="utf-8") as f:
        json.dump(dict(sorted(sai.items())), f, ensure_ascii=False, separators=(",", ":"))
    diz(f"Idades: {len(sai)} músicos.")


if __name__ == "__main__":
    main()
