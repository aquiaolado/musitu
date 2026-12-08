mkdir -p out
{ getent hosts musitu.pt; curl -sS -m 30 -o /dev/null -w 'home %{http_code}\n' https://musitu.pt/ 2>&1; curl -sS -m 30 -A "Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/131.0" -o /dev/null -w 'home-ua %{http_code}\n' https://musitu.pt/ 2>&1; } > out/site.txt
for u in data/concertos.json data/artistas.json; do curl -s -m 30 -A "Mozilla/5.0 Chrome/131.0" "https://musitu.pt/$u?x=$(date +%s)" > out/x.json; python3 -c "
import json; d=json.load(open('out/x.json')); t=json.dumps(d,ensure_ascii=False)
print('$u', d.get('gerado'), len(d.get('concertos',d.get('artistas',[]))), [n for n in ['TRIBECA NIGHT LIVE','Impossível ao Vivo','Dylan Moran','Soresi','luis-de-matos','luis-franco-bastos','daniela-ruah'] if n in t])" >> out/site.txt 2>&1; done
for s in luis-de-matos luis-franco-bastos xutos-pontapes; do echo "$s $(curl -s -m 30 -A 'Mozilla/5.0 Chrome/131.0' -o /dev/null -w '%{http_code}' https://musitu.pt/$s)"; done >> out/site.txt
