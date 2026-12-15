mkdir -p out
sleep 60
B=https://musitu.pt; UA="Mozilla/5.0 Chrome/131.0"
for u in "/newsletter.php?estado" "/newsletter.php?ver" "/painel.php" "/semana" "/edicoes.php" "/semanal.php" "/gestao.php" "/"; do curl -s -m 40 -A "$UA" -o /dev/null -w "$u %{http_code}\n" "$B$u" >> out/site.txt; done
curl -s -m 40 -A "$UA" "$B/" | grep -o 'app.js?v=[0-9]*' >> out/site.txt
curl -s -m 40 -A "$UA" "$B/assets/app.js?v=60" | grep -c "function preco(c)\|newsletterForm\|painel.php?a=" >> out/site.txt
curl -s -m 40 -A "$UA" "$B/newsletter.php?estado" >> out/site.txt; echo >> out/site.txt
curl -s -m 40 -A "$UA" "$B/painel.php" | grep -o "<h1>[^<]*" >> out/site.txt
curl -s -m 40 -A "$UA" "$B/newsletter.php?ver" | grep -o "<h1[^>]*>[^<]*\|concertos em [^.]*" | head -3 >> out/site.txt
cat out/site.txt
