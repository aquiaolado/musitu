#!/usr/bin/env python3
"""Lançamentos novos dos músicos portugueses: discos, EPs e singles das últimas semanas e os já anunciados.

Fontes:
  1. MusicBrainz: pesquisa de «release groups» com data de saída na janela, 40 músicos por pedido
     (arid:(…) AND firstreleasedate:[…]), 1 pedido por segundo. Capa da Cover Art Archive quando existe.
  2. Discogs (dados CC0, precisa de DISCOGS_TOKEN): para os músicos que só têm Discogs, por rotação,
     a discografia mais recente e a data de saída de cada disco novo. Imagens do Discogs NÃO se usam.

Grava data/lancamentos.json = {gerado, l: [{a: [slugs], t, d (AAAA-MM-DD), ty (a|e|s|o), v (ao vivo), mb | dg, c (capa)}]}
e a memória em data/_cache_lancamentos.json. Guarda um ano para trás e o que está anunciado até 90 dias à frente.
"""
import json, os, re, time, urllib.error, urllib.parse, urllib.request
from datetime import date, timedelta

DADOS = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), "data")
UA = "Musitu/1.0 (https://musitu.pt; lancamentos novos) python-urllib"
DIAS_ATRAS = int(os.environ.get("LANC_DIAS", "400"))      # a primeira vez lê um ano; depois chega menos
DIAS_DEPOIS = 90
DISCOGS_MIN = float(os.environ.get("LANC_DISCOGS_MINUTOS", "15"))
TIPOS = {"Album": "a", "EP": "e", "Single": "s"}
FORA = {"Compilation", "DJ-mix", "Remix", "Interview", "Audiobook", "Audio drama", "Spokenword", "Field recording"}


def diz(t):
    print(t, flush=True)


def ler(n, vazio):
    try:
        return json.load(open(os.path.join(DADOS, n), encoding="utf-8"))
    except Exception:
        return vazio


def grava(n, x):
    tmp = os.path.join(DADOS, n + ".tmp")
    json.dump(x, open(tmp, "w", encoding="utf-8"), ensure_ascii=False, separators=(",", ":"))
    os.replace(tmp, os.path.join(DADOS, n))


def obter(url, cab=None, timeout=60, tentativas=4):
    for i in range(tentativas):
        try:
            req = urllib.request.Request(url, headers={"User-Agent": UA, "Accept": "application/json", **(cab or {})})
            with urllib.request.urlopen(req, timeout=timeout) as r:
                return json.loads(r.read().decode("utf-8"))
        except urllib.error.HTTPError as e:
            if e.code in (429, 503) and i < tentativas - 1:
                time.sleep(8 * (i + 1)); continue
            raise
        except Exception:
            if i < tentativas - 1:
                time.sleep(3); continue
            raise


def tem_capa(rg):
    """A Cover Art Archive responde 307 (redireciona para a imagem) quando há capa, 404 quando não há."""
    class SemSeguir(urllib.request.HTTPRedirectHandler):
        def redirect_request(self, *a, **k):
            return None
    op = urllib.request.build_opener(SemSeguir)
    try:
        op.open(urllib.request.Request(f"https://coverartarchive.org/release-group/{rg}/front-250", method="HEAD", headers={"User-Agent": UA}), timeout=30)
        return True
    except urllib.error.HTTPError as e:
        return e.code in (302, 307)
    except Exception:
        return None


def musicbrainz(art, cache, ini, fim):
    por_mb = {}
    for s, v in art.items():
        if v.get("mb"):
            por_mb.setdefault(v["mb"], []).append(s)
    ids = sorted(por_mb)
    diz(f"MusicBrainz: {len(ids)} músicos, de {ini} a {fim}…")
    out, falhas = {}, 0
    lotes = [ids[i:i + 40] for i in range(0, len(ids), 40)]
    tentou = {}
    while lotes:
        lote = lotes.pop(0)
        q = f"arid:({' OR '.join(lote)}) AND firstreleasedate:[{ini} TO {fim}]"
        off = 0
        while True:
            try:
                d = obter("https://musicbrainz.org/ws/2/release-group?fmt=json&limit=100&offset=%d&query=%s" % (off, urllib.parse.quote(q)))
            except Exception as e:
                # a MusicBrainz responde 503 quando está ocupada: o lote volta para o fim da fila (até 3 vezes)
                tentou[lote[0]] = tentou.get(lote[0], 0) + 1
                if tentou[lote[0]] <= 3 and off == 0:
                    lotes.append(lote)
                else:
                    falhas += 1; diz(f"  falhou um lote ({e})")
                time.sleep(10); break
            time.sleep(1.1)
            for g in d.get("release-groups", []):
                dt = g.get("first-release-date", "")
                if not re.fullmatch(r"\d{4}-\d{2}-\d{2}", dt) or not (ini <= dt <= fim):
                    continue
                sec = set(g.get("secondary-types") or [])
                if sec & FORA:
                    continue
                meus = []
                for c in g.get("artist-credit", []):
                    aid = (c.get("artist") or {}).get("id") if isinstance(c, dict) else None
                    for s in por_mb.get(aid, []):
                        if s not in meus: meus.append(s)
                if not meus:
                    continue
                out[g["id"]] = {"a": meus, "t": g.get("title", "")[:140], "d": dt, "ty": TIPOS.get(g.get("primary-type"), "o"),
                                **({"v": 1} if "Live" in sec else {}), "mb": g["id"]}
            off += 100
            if off >= d.get("count", 0) or off >= 400:
                break
    diz(f"  {len(out)} lançamentos encontrados ({falhas} lotes falharam)")
    # capas (Cover Art Archive); quem não tinha volta a ser visto ao fim de 7 dias
    capas = cache.setdefault("capas", {})
    hoje = date.today().isoformat(); n = 0
    for rg, x in out.items():
        c = capas.get(rg)
        if not c or (not c[0] and c[1] < (date.today() - timedelta(days=7)).isoformat()):
            r = tem_capa(rg); n += 1
            if r is not None:
                capas[rg] = [1 if r else 0, hoje]
            time.sleep(0.3)
        if capas.get(rg, [0])[0]:
            x["c"] = 1
    diz(f"  capas vistas agora: {n}, com capa: {sum(1 for x in out.values() if x.get('c'))}")
    return out


def discogs(art, cache, ini, fim):
    tok = os.environ.get("DISCOGS_TOKEN")
    if not tok:
        diz("Discogs: sem DISCOGS_TOKEN, fica de fora"); return {}
    cab = {"Authorization": f"Discogs token={tok}"}
    vistos = cache.setdefault("dg_vistos", {})   # id do Discogs -> dia em que foi lido
    rel = cache.setdefault("dg_rel", {})        # "r123" -> [data, tipo] (ou [] se não tem data)
    novos = cache.setdefault("dg_novos", {})    # "r123" -> {a, t, d, ty, dg}
    por_dg = {}
    for s, v in art.items():
        if v.get("dg") and not v.get("mb"):
            por_dg.setdefault(str(v["dg"]), []).append(s)
    fila = sorted(por_dg, key=lambda k: vistos.get(k, ""))
    ano_min = int(ini[:4])
    t0, feitos = time.time(), 0
    diz(f"Discogs: {len(por_dg)} músicos só com Discogs; lê até {DISCOGS_MIN:g} minutos…")
    for k in fila:
        if time.time() - t0 > DISCOGS_MIN * 60:
            break
        try:
            rs = obter(f"https://api.discogs.com/artists/{k}/releases?sort=year&sort_order=desc&per_page=15", cab=cab)
            time.sleep(1.05)
        except Exception as e:
            if "429" in str(e): time.sleep(60)
            continue
        vistos[k] = date.today().isoformat(); feitos += 1
        for r in rs.get("releases", []):
            if r.get("role") != "Main" or not r.get("year") or int(r["year"]) < ano_min:
                continue
            rid = r.get("main_release") if r.get("type") == "master" else r.get("id")
            if not rid:
                continue
            chave = f"r{rid}"
            if chave not in rel:
                try:
                    d = obter(f"https://api.discogs.com/releases/{rid}", cab=cab)
                    time.sleep(1.05)
                except Exception:
                    continue
                dt = d.get("released") or ""
                desc = " ".join(" ".join(f.get("descriptions") or []) for f in d.get("formats") or [])
                ty = "a" if re.search(r"\bAlbum\b|\bLP\b", desc) else "e" if re.search(r"\bEP\b", desc) else "s" if re.search(r"\bSingle\b", desc) else "o"
                if re.search(r"\bCompilation\b", desc):
                    ty = "x"
                rel[chave] = [dt, ty] if re.fullmatch(r"\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])", dt) else []
            if rel[chave] and rel[chave][1] != "x":
                novos[chave] = {"a": por_dg[k], "t": (r.get("title") or "")[:140], "d": rel[chave][0], "ty": rel[chave][1], "dg": chave}
    diz(f"  lidos agora {feitos}; com data na janela: {sum(1 for x in novos.values() if ini <= x['d'] <= fim)}")
    return {k: x for k, x in novos.items() if ini <= x["d"] <= fim}


def main():
    art = ler("artistas.json", {}).get("artistas", {})
    cache = ler("_cache_lancamentos.json", {})
    antes = ler("lancamentos.json", {}).get("l", [])
    hoje = date.today()
    # a primeira vez lê um ano para trás; depois só os últimos 60 dias (a MusicBrainz vai recebendo datas atrasadas)
    # aos domingos volta a ler o ano todo (apanha datas acrescentadas tarde e lotes que falharam)
    atras = DIAS_ATRAS if not antes or hoje.weekday() == 6 else int(os.environ.get("LANC_DIAS_DEPOIS", "60"))
    ini, fim = (hoje - timedelta(days=atras)).isoformat(), (hoje + timedelta(days=DIAS_DEPOIS)).isoformat()
    novos = musicbrainz(art, cache, ini, fim)
    novos.update(discogs(art, cache, ini, fim))
    # junta com o que já estava guardado (até um ano), sem repetir o mesmo título do mesmo músico
    corte = (hoje - timedelta(days=370)).isoformat()
    tudo = {}
    for x in antes:
        k = x.get("mb") or x.get("dg")
        if k and x["d"] >= corte:
            tudo[k] = x
    tudo.update(novos)
    vistos, l = set(), []
    for x in sorted(tudo.values(), key=lambda x: (x["d"], 0 if x.get("mb") else 1)):
        x["a"] = [s for s in x["a"] if s in art]
        k = (x["a"][0] if x["a"] else "", re.sub(r"\W+", "", x["t"].lower()))
        if not x["a"] or k in vistos or not re.fullmatch(r"\d{4}-(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])", x["d"]) or re.search(r"various artists|vários artistas", x["t"], re.I):
            continue
        vistos.add(k); l.append(x)
    l.sort(key=lambda x: x["d"], reverse=True)
    grava("lancamentos.json", {"gerado": hoje.isoformat(), "l": l})
    grava("_cache_lancamentos.json", cache)
    sem = (hoje - timedelta(days=7)).isoformat()
    diz(f"Gravado: {len(l)} lançamentos; últimos 7 dias: {sum(1 for x in l if sem <= x['d'] <= hoje.isoformat())}; anunciados: {sum(1 for x in l if x['d'] > hoje.isoformat())}")


if __name__ == "__main__":
    main()
