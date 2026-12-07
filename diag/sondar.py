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
    rel[nome] = s
    open(f"out/{nome}.txt", "w").write(f"{s} {url}\n\n{t[:n] if n else t}")
    return t
guarda("bc_robots", "https://bandcamp.com/robots.txt")
guarda("bc_geo", "https://bandcamp.com/api/location/1/geoname_search", json.dumps({"q": "Portugal", "n": 5, "geocoder_fallback": True}).encode())
for g in ("2264397", "2267057", "2735943"):
    guarda(f"bc_disc_{g}", "https://bandcamp.com/api/discover/1/discover_web", json.dumps({"category_id": 0, "cursor": "*", "geoname_id": int(g), "include_result_types": ["a", "s"], "size": 60, "slice": "new", "tag_norm_names": [], "time_facet_id": None}).encode(), 6000)
guarda("dg_list", "https://discogs-data-dumps.s3.us-west-2.amazonaws.com/?list-type=2&prefix=data/2026/", n=0)
guarda("dg_page", "https://data.discogs.com/")
guarda("wp_cat", "https://pt.wikipedia.org/w/api.php?action=query&list=categorymembers&cmtitle=" + urllib.parse.quote("Categoria:Músicos de Portugal") + "&cmlimit=500&format=json")
guarda("wp_cat2", "https://pt.wikipedia.org/w/api.php?action=query&list=categorymembers&cmtitle=" + urllib.parse.quote("Categoria:Bandas de Portugal") + "&cmlimit=500&format=json")
for i, u in enumerate(["https://www.rtp.pt/antena3/", "https://www.rtp.pt/antena3/playlist", "https://media.rtp.pt/antena3/playlist/", "https://www.rtp.pt/play/direto/antena3"]):
    t = guarda(f"a3_{i}", u, n=1500)
    open(f"out/a3_{i}_links.txt", "w").write("\n".join(sorted(set(re.findall(r'href="([^"]*(?:playlist|lista|top)[^"]*)"', t, re.I)))))
for i, u in enumerate(["https://portuguesecharts.com/", "https://portuguesecharts.com/weekchart.asp?cat=a", "https://www.audiogest.pt/", "https://www.afp.org.pt/"]):
    t = guarda(f"top_{i}", u, n=3000)
    open(f"out/top_{i}_links.txt", "w").write("\n".join(sorted(set(re.findall(r'href="([^"]*)"', t)))[:400]))
json.dump(rel, open("out/estado.json", "w"), indent=1)
