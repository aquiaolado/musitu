mkdir -p out
for u in data/concertos_fontes.json data/concertos.json; do curl -s -m 30 -A "Mozilla/5.0 Chrome/131.0" "https://musitu.pt/$u?x=$(date +%s)" > out/x.json; python3 -c "
import json,collections; d=json.load(open('out/x.json')); c=d.get('concertos',[])
print('$u', d.get('gerado'), len(c), collections.Counter(x.get('f','') for x in c).most_common(6))" >> out/site.txt 2>&1; done
curl -s -m 30 -A "Mozilla/5.0 Chrome/131.0" -o /dev/null -w 'home %{http_code}\n' https://musitu.pt/ >> out/site.txt
cat out/site.txt
# Tue Dec 15 12:23:33 UTC 2026
