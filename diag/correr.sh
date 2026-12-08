mkdir -p out
sleep 120
for u in data/concertos.json data/artistas.json; do curl -s "https://musitu.pt/$u?x=$(date +%s)" | python3 -c "
import json,sys; d=json.load(sys.stdin); t=json.dumps(d,ensure_ascii=False)
print('$u', d.get('gerado'), [n for n in ['TRIBECA NIGHT LIVE','Impossível ao Vivo','Dylan Moran','Soresi','luis-de-matos','luis-franco-bastos','daniela-ruah'] if n in t])"; done > out/site.txt
for s in luis-de-matos luis-franco-bastos xutos-pontapes; do echo "$s $(curl -s -o /dev/null -w '%{http_code}' https://musitu.pt/$s)"; done >> out/site.txt
