import json, os, re, subprocess, time, urllib.request, urllib.parse
os.makedirs("out", exist_ok=True)
UA = "Musitu/1.0 (https://musitu.pt)"
def get(url, data=None, ct="application/json", raw=False):
    try:
        req = urllib.request.Request(url, data=data, headers={"User-Agent": UA, "Content-Type": ct, "Accept": "application/json, text/html, */*"})
        with urllib.request.urlopen(req, timeout=60) as r:
            b = r.read(); return r.status, (b if raw else b.decode("utf-8", "replace"))
    except Exception as e:
        return "ERR", str(e)
rel = {}
def guarda(nome, url, data=None, n=4000):
    s, t = get(url, data)
    rel[nome] = [s, len(t)]
    open(f"out/{nome}.txt", "w").write(f"{s} {url}\n\n{t[:n] if n else t}")
    return t
for q in ("country:PT", "area:Portugal", "area:Lisboa", "area:Lisbon", "area:Porto"):
    t = guarda("mb_" + re.sub(r"\W", "_", q), "https://musicbrainz.org/ws/2/artist?fmt=json&limit=5&query=" + urllib.parse.quote(q), n=1500); time.sleep(1.2)
    try: rel["mb_" + q] = json.loads(t).get("count")
    except Exception: pass
t = guarda("afp_sem", "https://www.audiogest.pt/top-airplay-2026-197?lang=pt", n=0)
guarda("afp_tops", "https://www.audiogest.pt/tops-semanais-2026?lang=pt", n=0)
pdfs = re.findall(r'href="([^"]+\.pdf)"', t)
open("out/afp_pdfs.txt", "w").write("\n".join(pdfs))
if pdfs:
    s, b = get(urllib.parse.urljoin("https://www.audiogest.pt/", pdfs[-1].replace(" ", "%20")), raw=True)
    if s == 200:
        open("out/x.pdf", "wb").write(b); subprocess.run("pdftotext -layout out/x.pdf out/afp_pdf.txt", shell=True)
t = guarda("a3_lista", "https://antena3.rtp.pt/playlists", n=0)
s, t = get("https://open.spotify.com/embed/playlist/6KCHFNBcq2OwLdb1Yszllf")
rel["sp_embed"] = [s, len(t)]
m = re.search(r'<script id="__NEXT_DATA__"[^>]*>(.*?)</script>', t, re.S)
open("out/sp_embed.txt", "w").write(m.group(1)[:20000] if m else t[:5000])
json.dump(rel, open("out/estado.json", "w"), indent=1)
