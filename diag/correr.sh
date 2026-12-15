mkdir -p out
timeout 2100 python3 -u diag/sondar.py 2>&1 | tail -300 | tee out/log.txt
