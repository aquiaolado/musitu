mkdir -p out
sleep 90
B=https://musitu.pt; UA="Mozilla/5.0 Chrome/131.0"
O=out/site.txt
for u in "/en" "/en/lisbon" "/en/porto" "/en/fado" "/en/fado/lisbon" "/en/nada" "/terra/lisboa" "/sitemap.xml" "/"; do curl -s -m 60 -A "$UA" -o /dev/null -w "$u %{http_code}\n" "$B$u" >> $O; done
curl -s -m 40 -A "$UA" "$B/" | grep -o 'app.js?v=[0-9]*\|app.css?v=[0-9]*\|In English' >> $O
curl -s -m 60 -A "$UA" "$B/en/fado/lisbon" | grep -o '<h1>[^<]*\|<h2>[^<]*' >> $O
ID=$(curl -s -m 60 -A "$UA" "$B/en/porto" | grep -o '/en/concert/[^"]*' | head -1); echo "concerto: $ID" >> $O
curl -s -m 60 -A "$UA" "$B$ID" | grep -o '<h1[^>]*>[^<]*\|hreflang="[^"]*" href="[^"]*"\|Last confirmed[^.]*' >> $O
curl -s -m 60 -A "$UA" "$B${ID/en\/concert/concerto}" | grep -o 'hreflang="[^"]*" href="[^"]*"\|Confirmado na fonte[^<]*' >> $O
curl -s -m 60 -A "$UA" "$B/sitemap.xml" | grep -c "/en/" >> $O
curl -s -m 60 -A "$UA" "$B/data/concertos_fontes.json" | head -c 300 >> $O; echo >> $O
cat $O
