python3 -u diag/sondar.py
curl -s -A "Musitu/1.0 (https://musitu.pt)" "https://musicbrainz.org/ws/2/artist?area=781b0c54-3d54-362d-a941-8a617def4992&fmt=json&limit=3" > out/mb_browse.json
sleep 1.2; curl -s -A "Musitu/1.0 (https://musitu.pt)" "https://musicbrainz.org/ws/2/area/f03d09b3-39dc-4083-afd6-159e3f0d462f?inc=area-rels&fmt=json" > out/mb_area.json
curl -s https://lagenda.pt/dados.json | python3 -c "
import json,sys; d=json.load(sys.stdin)
print(d.keys())
for e in d['ev']:
    if any(x in (e['n']+e.get('s','')).lower() for x in ['tribeca','impossível','impossivel','dylan moran','soresi','generation abba','mahler']): print(json.dumps(e, ensure_ascii=False)[:600])
" > out/lagenda.txt
