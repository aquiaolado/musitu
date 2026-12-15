mkdir -p out
python3 diag/bilhetes.py > out/log.txt 2>&1
tail -50 out/log.txt
