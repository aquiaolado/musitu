mkdir -p out
timeout 2200 python3 -u diag/teste.py > out/log.txt 2>&1
tail -150 out/log.txt
