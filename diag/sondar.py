import json, os, re, urllib.request, urllib.parse
os.makedirs("out", exist_ok=True)
UA = "Musitu/1.0 (https://musitu.pt)"
def get(url, data=None, ct="application/json"):
    try:
        req = urllib.request.Request(url, data=data, headers={"User-Agent": UA, "Content-Type": ct})
        with urllib.request.urlopen(req, timeout=40) as r:
            return r.status, r.read().decode("utf-8", "replace")
    except Exception as e:
        return "ERR", str(e)
rel = {}
def guarda(nome, url, data=None, n=4000):
    s, t = get(url, data)
    rel[nome] = [s, len(t)]
    open(f"out/{nome}.txt", "w").write(f"{s} {url}\n\n{t[:n] if n else t}")
    return t
# bandcamp: paginação e total
cur, nomes, locs = "*", {}, {}
for i in range(5):
    t = get("https://bandcamp.com/api/discover/1/discover_web", json.dumps({"category_id": 0, "cursor": cur, "geoname_id": 2264397, "include_result_types": ["a", "s"], "size": 60, "slice": "top", "tag_norm_names": [], "time_facet_id": None}).encode())[1]
    try: d = json.loads(t)
    except Exception: open("out/bc_err.txt","w").write(t[:3000]); break
    if i == 0: open("out/bc_keys.txt","w").write(json.dumps({k: v for k, v in d.items() if k != "results"})[:3000])
    for r in d.get("results", []):
        nomes[r["bandUrl"].split("?")[0]] = r["bandName"]; locs[r.get("bandLocation")] = locs.get(r.get("bandLocation"), 0) + 1
    cur = d.get("cursor")
    if not cur: break
open("out/bc_pag.txt","w").write(f"{len(nomes)} bandas\n{json.dumps(locs, ensure_ascii=False)}\n" + "\n".join(f"{u} {n}" for u, n in nomes.items()))
guarda("bc_label", "https://omnichordrecords.bandcamp.com/artists", n=0)
# discogs sem chave
guarda("dg_search", "https://api.discogs.com/database/search?country=Portugal&type=release&per_page=5")
guarda("dg_artist", "https://api.discogs.com/artists/1065795")
guarda("dg_dumps", "https://discogs-data-dumps.s3.amazonaws.com/index.html")
# wikipédia: subcategorias
guarda("wp_sub", "https://pt.wikipedia.org/w/api.php?action=query&list=categorymembers&cmtype=subcat&cmtitle=" + urllib.parse.quote("Categoria:Músicos de Portugal") + "&cmlimit=500&format=json", n=8000)
guarda("wp_sub2", "https://pt.wikipedia.org/w/api.php?action=query&list=categorymembers&cmtype=subcat&cmtitle=" + urllib.parse.quote("Categoria:Música de Portugal") + "&cmlimit=500&format=json", n=8000)
# AFP e Antena 3
t = guarda("afp", "https://www.audiogest.pt/tabelas-oficiais-de-vendas-?lang=pt", n=0)
for i, u in enumerate(["https://antena3.rtp.pt/playlists", "https://antena3.rtp.pt/playlist/a3-30/", "https://antena3.rtp.pt/playlist/avenidas-novas/", "https://antena3.rtp.pt/playlist/sexta-da-musica-nova/"]):
    guarda(f"a3_{i}", u, n=0)
# festivais
FEST = {"bonssons": "https://www.bonssons.com/", "fmm": "https://fmm.sines.pt/", "coura": "https://www.paredesdecoura.com/", "sbsr": "https://superbocksuperrock.pt/", "alive": "https://nosalive.com/", "primavera": "https://www.primaverasound.com/pt/porto", "tremor": "https://www.tremor-azores.com/", "westway": "https://westwaylab.pt/", "mil": "https://millisboa.com/", "emstock": "https://superbockemstock.pt/", "termometro": "https://festivaltermometro.pt/", "avante": "https://www.festadoavante.pcp.pt/", "med": "https://festivalmed.pt/", "iminente": "https://festivaliminente.pt/", "sudoeste": "https://meosudoeste.pt/", "f": "https://festivalf.pt/", "vilar": "https://www.vodafoneparedesdecoura.com/"}
for k, u in FEST.items():
    t = guarda(f"fest_{k}", u, n=0)
json.dump(rel, open("out/estado.json", "w"), indent=1)
