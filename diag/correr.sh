python3 -u diag/testar_fontes.py
python3 -u scripts/agendas_fontes.py | tee out/fontes.log
cp data/_cache_fontes.json data/concertos_fontes.json out/
# 1796406239
